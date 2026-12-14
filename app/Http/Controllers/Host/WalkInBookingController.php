<?php

namespace App\Http\Controllers\Host;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\UserRole;
use App\Exceptions\RoomUnavailableException;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreWalkInBookingRequest;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Room;
use App\Models\User;
use App\Services\BookingConfirmationMailer;
use App\Services\BookingPlacementService;
use App\Support\BookingQuote;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * UC07 - Tiếp nhận đặt phòng trực tiếp: lễ tân (hoặc chủ khách sạn) nhập đơn cho khách
 * đến quầy hoặc gọi điện thoại.
 *
 * Khác với khách tự đặt (UC06):
 *   - Lễ tân đã trao đổi trực tiếp với khách nên đơn KHÔNG cần qua bước "Chờ xác nhận";
 *     đơn đi thẳng tới "Chờ đặt cọc", hoặc "Đã xác nhận" nếu khách đã đưa tiền cọc tại quầy.
 *   - Khách có thể chưa có tài khoản (A5): đơn lưu theo họ tên / SĐT / email liên hệ.
 *   - Đơn ghi lại nhân viên tiếp nhận (QĐ08) để tra cứu và đối soát.
 */
class WalkInBookingController extends Controller
{
    /**
     * Bước 1-5: form tiếp nhận. Lễ tân nhập ngày + số khách rồi bấm "Tìm phòng trống",
     * hệ thống liệt kê các phòng còn trống đủ sức chứa để chọn (A6 nếu không có phòng nào).
     */
    public function create(Request $request)
    {
        $maxCapacity = (int) Room::max('capacity');
        $searched = $request->filled('check_in') || $request->filled('check_out');

        if ($searched) {
            $validator = Validator::make($request->only(['check_in', 'check_out', 'guests']), [
                'check_in' => ['required', 'date', 'after_or_equal:today'],
                'check_out' => ['required', 'date', 'after:check_in'],
                'guests' => ['required', 'integer', 'min:1'],
            ], [
                'check_in.required' => 'Vui lòng nhập ngày nhận phòng.',
                'check_in.date' => 'Ngày nhận phòng không đúng định dạng.',
                'check_in.after_or_equal' => 'Ngày nhận phòng không được trước ngày hôm nay.',
                'check_out.required' => 'Vui lòng nhập ngày trả phòng.',
                'check_out.date' => 'Ngày trả phòng không đúng định dạng.',
                'check_out.after' => 'Thời gian lưu trú không hợp lệ: ngày trả phòng phải sau ngày nhận phòng.',
                'guests.required' => 'Vui lòng nhập số lượng khách.',
                'guests.integer' => 'Số lượng khách phải là số nguyên.',
                'guests.min' => 'Số lượng khách tối thiểu là 1.',
            ]);

            if ($validator->fails()) {
                return redirect()->route('host.bookings.create')->withErrors($validator)->withInput();
            }
        }

        $checkIn = $searched ? $request->query('check_in') : null;
        $checkOut = $searched ? $request->query('check_out') : null;
        $guests = $searched ? (int) $request->query('guests') : null;

        // Bước 5: chỉ hiện phòng còn trống trong khoảng ngày (không bảo trì, không trùng lịch) và đủ chỗ.
        $rooms = $searched
            ? Room::query()
                ->availableBetween($checkIn, $checkOut)
                ->where('capacity', '>=', $guests)
                ->orderBy('price')
                ->get()
            : collect();

        $nights = $searched ? (int) Carbon::parse($checkIn)->diffInDays(Carbon::parse($checkOut)) : 0;

        return view('host.bookings.create', [
            'searched' => $searched,
            'checkIn' => $checkIn,
            'checkOut' => $checkOut,
            'guests' => $guests,
            'nights' => $nights,
            'rooms' => $rooms,
            'maxCapacity' => $maxCapacity,
            'depositPercent' => (float) getSetting('deposit_percent', 30),
        ]);
    }

    /**
     * Một địa chỉ, 3 nút bấm (input "action"), giống UC06:
     *   - "review"  : bước 6-8, kiểm tra rồi hiện trang xem lại chi phí. CHƯA tạo đơn.
     *   - "edit"    : quay lại form, giữ nguyên thông tin đã nhập.
     *   - "confirm" : bước 9-11, tạo phiếu đặt phòng.
     * A1, A2, A3 đã được StoreWalkInBookingRequest kiểm tra trước khi vào hàm này.
     */
    public function store(StoreWalkInBookingRequest $request, BookingPlacementService $placement, BookingConfirmationMailer $mailer)
    {
        $validated = $request->validated();
        $room = Room::findOrFail($validated['room_id']);

        $backToForm = redirect()->route('host.bookings.create', [
            'check_in' => $validated['check_in_date'],
            'check_out' => $validated['check_out_date'],
            'guests' => $validated['guest_count'],
        ]);

        if ($request->input('action') === 'edit') {
            return $backToForm->withInput();
        }

        // Bước 6: A4 / QĐ05 - phòng đã có đơn trùng ngày hoặc đang bảo trì.
        if ($reason = $room->unavailableReason($validated['check_in_date'], $validated['check_out_date'])) {
            return $backToForm->withInput()->withErrors(['room_id' => $reason]);
        }

        $customerAccount = $this->findCustomerAccount($validated['contact_email']);

        // Bước 7-8: tính chi phí, cho lễ tân kiểm tra lại với khách.
        if ($request->input('action') !== 'confirm') {
            return view('host.bookings.walk-in-review', [
                'room' => $room,
                'data' => $validated,
                'quote' => BookingQuote::make($room, $validated['check_in_date'], $validated['check_out_date']),
                'customerAccount' => $customerAccount,
            ]);
        }

        $depositPaid = $validated['deposit_paid'];
        $deadlineHours = (int) $validated['deposit_deadline_hours'];

        // Bước 10: lưu phiếu đặt phòng.
        try {
            $booking = $placement->place($room, $validated, [
                'user_id' => $customerAccount?->id,               // A5: null nếu khách chưa có tài khoản
                'source' => Booking::SOURCE_WALK_IN,
                'created_by_user_id' => Auth::id(),               // QĐ08
                // Lễ tân tạo phiếu tại quầy cũng chính là người xác nhận (UC09 - QĐ07).
                'confirmed_at' => now(),
                'confirmed_by_user_id' => Auth::id(),
                // UC14: lễ tân chọn phòng cụ thể ngay tại quầy -> coi như đã phân phòng.
                'assigned_at' => now(),
                'assigned_by_user_id' => Auth::id(),
                'status' => $depositPaid
                    ? BookingStatus::Confirmed->value
                    : BookingStatus::AwaitingDeposit->value,
            ], function (Booking $booking) use ($depositPaid, $deadlineHours) {
                $this->createDepositPayment($booking, $depositPaid, $deadlineHours);

                // UC14 - QĐ07: ghi lịch sử phân phòng.
                $booking->roomAssignments()->create([
                    'room_id' => $booking->room_id,
                    'note' => 'Phân phòng khi tiếp nhận đặt phòng tại quầy.',
                    'assigned_by_user_id' => Auth::id(),
                    'assigned_at' => $booking->assigned_at,
                ]);
            });
        } catch (RoomUnavailableException $exception) {
            // Trong lúc đang xem lại, phòng vừa bị đặt mất qua website (A4).
            return $backToForm->withInput()->withErrors(['room_id' => $exception->getMessage()]);
        } catch (\Throwable $exception) {
            // A7: transaction lỗi thì CSDL huỷ hết -> không có phiếu hay khoản cọc dở dang.
            Log::error('Tạo đặt phòng trực tiếp thất bại.', ['room_id' => $room->id, 'staff_id' => Auth::id(), 'exception' => $exception]);

            return $backToForm->withInput()
                ->withErrors(['room_id' => 'Tạo đặt phòng thất bại do lỗi hệ thống. Chưa có dữ liệu nào được lưu, vui lòng thử lại.']);
        }

        // Khách đã có tài khoản thì báo trong ứng dụng để họ thấy đơn ở "Đặt phòng của tôi".
        notifyUser($customerAccount, 'Khách sạn đã tạo đặt phòng cho bạn', 'Lễ tân đã tạo booking #'.$booking->booking_code.' theo yêu cầu của bạn.', 'info', [
            'booking_id' => $booking->id,
            'booking_code' => $booking->booking_code,
            'url' => route('guest.bookings.show', $booking),
        ]);

        // Có email (tài khoản hoặc email liên hệ) thì gửi thư xác nhận kèm thông tin đặt cọc
        // và link tra cứu - khách không có tài khoản vẫn theo dõi được đơn của mình.
        $booking->load(['user', 'room']);
        $mailSent = $mailer->send($booking, $booking->depositPayment()->firstOrFail());

        $mailNote = match (true) {
            $mailSent => ' Đã gửi email xác nhận cho khách.',
            filled($booking->user?->email ?? $booking->contact_email) => ' Lưu ý: chưa gửi được email cho khách.',
            default => '',
        };

        // Bước 11-12: báo thành công + mã đặt phòng để lễ tân đọc lại cho khách.
        return redirect()
            ->route('host.bookings.show', $booking)
            ->with('success', "Tạo đặt phòng thành công! Mã đặt phòng: {$booking->booking_code}. "
                .'Trạng thái: '.$booking->displayStatusLabel().'. Hãy thông báo mã này cho khách'
                .' (khách tra cứu đơn tại trang "Tra cứu đặt phòng" bằng mã + số điện thoại).'.$mailNote);
    }

    /**
     * A5: nếu khách đã có tài khoản KHÁCH với đúng email này thì gắn đơn vào tài khoản đó,
     * ngược lại để trống (không tự tạo tài khoản hộ khách).
     */
    private function findCustomerAccount(?string $email): ?User
    {
        if (blank($email)) {
            return null;
        }

        return User::query()
            ->where('email', $email)
            ->where('role', UserRole::Guest->value)
            ->first();
    }

    /**
     * Tạo sẵn khoản cọc cho phiếu:
     *   - khách đã đưa cọc tại quầy  -> "Đã thanh toán" (tiền mặt);
     *   - chưa đưa cọc               -> "Chưa thanh toán", hạn chót do lễ tân chọn (mặc định 24 giờ,
     *     có thể dài hơn cho khách đặt trước nhiều ngày).
     *     Khi khách trả, lễ tân xác nhận ở trang Thanh toán như bình thường.
     */
    private function createDepositPayment(Booking $booking, bool $paid, int $deadlineHours): void
    {
        Payment::create([
            'booking_id' => $booking->id,
            'type' => PaymentType::Deposit->value,
            'transaction_code' => 'DEP-'.strtoupper(Str::random(10)),
            'deposit_amount' => $booking->deposit_amount,
            'payment_method' => $paid ? 'cash' : 'banking',
            'status' => $paid ? PaymentStatus::Paid->value : PaymentStatus::Unpaid->value,
            'paid_at' => $paid ? now() : null,
            'deposit_deadline' => $paid ? null : now()->addHours($deadlineHours),
        ]);
    }
}
