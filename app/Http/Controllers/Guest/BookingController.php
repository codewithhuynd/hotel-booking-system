<?php

namespace App\Http\Controllers\Guest;

use App\Enums\BookingStatus;
use App\Enums\UserRole;
use App\Exceptions\CancellationRejectedException;
use App\Exceptions\RoomUnavailableException;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreBookingRequest;
use App\Models\Booking;
use App\Models\BookingCancellation;
use App\Models\Room;
use App\Services\BookingCancellationService;
use App\Services\BookingPlacementService;
use App\Support\BookingQuote;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Khách quản lý booking của chính mình: xem, đặt phòng, huỷ và gửi thông tin nhận hoàn cọc.
 */
class BookingController extends Controller
{
    /**
     * UC08 bước 1-3: danh sách phiếu đặt phòng CỦA CHÍNH KHÁCH (QĐ02: lọc theo user_id).
     * A2: chưa có phiếu nào thì view hiện "Bạn chưa có lịch sử đặt phòng".
     */
    public function index(Request $request)
    {
        try {
            $bookings = Booking::with([
                'room',
                'depositPayment',
                'finalPayment',
                'cancellation',
                'review',
            ])
                ->where('user_id', Auth::id())
                ->latest()
                ->get();
        } catch (\Throwable $exception) {
            return $this->loadFailed($request, $exception);
        }

        return view('guest.bookings.index', compact('bookings'));
    }

    /** UC08 bước 4-7: chi tiết một phiếu. A4: phiếu của người khác -> 403. */
    public function show(Request $request, Booking $booking)
    {
        $this->ensureOwnBooking($booking);

        try {
            $booking->load([
                'room',
                'depositPayment',
                'finalPayment',
                'payments',
                'cancellation',
                'review',
            ]);

            $liveVersion = $booking->liveVersion();
        } catch (\Throwable $exception) {
            return $this->loadFailed($request, $exception);
        }

        return view('guest.bookings.show', compact('booking', 'liveVersion'));
    }

    /**
     * UC08 bước 8: trang chi tiết gọi định kỳ địa chỉ này (JSON) để biết phiếu có thay đổi chưa
     * (khách sạn duyệt đơn, xác nhận cọc, check-in...). Có thay đổi thì trang nhắc tải lại.
     */
    public function status(Booking $booking)
    {
        $this->ensureOwnBooking($booking);

        return response()->json([
            'version' => $booking->liveVersion(),
            'status' => $booking->status,
            'status_label' => $booking->displayStatusLabel(),
        ]);
    }

    /** UC06 bước 1-2: hiển thị form đặt phòng (ngày và số khách điền sẵn nếu đến từ trang tìm phòng). */
    public function create(Request $request, Room $room)
    {
        if (! $room->isBookable()) {
            return redirect()
                ->route('rooms.show', $room)
                ->with('error', 'Phòng đang bảo trì, tạm thời không nhận đặt phòng.');
        }

        return view('guest.bookings.create', [
            'room' => $room,
            'checkIn' => $request->query('check_in'),
            'checkOut' => $request->query('check_out'),
            'depositPercent' => (float) getSetting('deposit_percent', 30),
        ]);
    }

    /**
     * UC06 - Đặt phòng trực tuyến. Một địa chỉ, 3 nút bấm (input "action"):
     *   - "review"  (form đặt phòng)  : bước 5-8, kiểm tra rồi hiện trang xem lại chi phí. CHƯA tạo đơn.
     *   - "edit"    (trang xem lại)   : quay lại form, giữ nguyên thông tin đã nhập.
     *   - "confirm" (trang xem lại)   : bước 9-11, tạo đơn "Chờ xác nhận".
     * A6: khách không bấm "confirm" (đóng trang, bấm quay lại) thì không có đơn nào được tạo.
     * Dữ liệu đã được StoreBookingRequest kiểm tra (A2, A3) trước khi vào hàm này.
     */
    public function store(StoreBookingRequest $request, Room $room, BookingPlacementService $placement)
    {
        $validated = $request->validated();
        $action = $request->input('action');
        $backToForm = redirect()->route('guest.bookings.create', [
            'room' => $room,
            'check_in' => $validated['check_in_date'],
            'check_out' => $validated['check_out_date'],
        ]);

        if ($action === 'edit') {
            return $backToForm->withInput();
        }

        // Bước 6: A4 / A5 - phòng bảo trì hoặc đã có người đặt trùng ngày.
        if ($reason = $room->unavailableReason($validated['check_in_date'], $validated['check_out_date'])) {
            return $backToForm->withInput()->withErrors(['room' => $reason]);
        }

        // Bước 7-8: tính chi phí và cho khách xem lại.
        if ($action !== 'confirm') {
            return view('guest.bookings.review', [
                'room' => $room,
                'data' => $validated,
                'quote' => BookingQuote::make($room, $validated['check_in_date'], $validated['check_out_date']),
            ]);
        }

        // Bước 10: tạo phiếu đặt phòng (kiểm tra trùng lịch lần cuối + tính tiền nằm trong service).
        try {
            $booking = $placement->place($room, $validated, [
                'user_id' => Auth::id(),
                'status' => BookingStatus::Pending->value, // QĐ08; QĐ09: chưa tạo khoản thanh toán nào
            ]);
        } catch (RoomUnavailableException $exception) {
            // Trong lúc khách xem lại, người khác đã đặt mất phòng (A4) hoặc phòng chuyển sang bảo trì (A5).
            return $backToForm->withInput()->withErrors(['room' => $exception->getMessage()]);
        } catch (\Throwable $exception) {
            // A7: transaction lỗi thì CSDL tự huỷ mọi thay đổi -> không có đơn dở dang.
            Log::error('Tạo đặt phòng thất bại.', ['room_id' => $room->id, 'user_id' => Auth::id(), 'exception' => $exception]);

            return $backToForm->withInput()
                ->withErrors(['room' => 'Đặt phòng thất bại do lỗi hệ thống. Chưa có đặt phòng nào được tạo, vui lòng thử lại.']);
        }

        notifyRole(UserRole::staffValues(), 'Yêu cầu đặt phòng mới', 'Khách '.Auth::user()->full_name.' vừa tạo booking #'.$booking->booking_code.'.', 'info', [
            'booking_id' => $booking->id,
            'booking_code' => $booking->booking_code,
            'url' => route('host.bookings.index'),
        ]);

        // Bước 11: báo thành công kèm mã đặt phòng.
        return redirect()
            ->route('guest.bookings.show', $booking)
            ->with('success', "Đặt phòng thành công! Mã đặt phòng của bạn là {$booking->booking_code}. "
                .'Đơn đang ở trạng thái "Chờ xác nhận"; khách sạn xác nhận xong bạn sẽ được thông báo để đặt cọc.');
    }

    public function showCancelForm(Booking $booking)
    {
        $this->ensureOwnBooking($booking);

        // A4 / A5: đã huỷ, đang lưu trú hoặc đã hoàn tất -> báo đúng lý do.
        if ($reason = $booking->cancellationBlockReason()) {
            return redirect()->route('guest.bookings.index')->with('error', $reason);
        }

        $booking->load(['room', 'depositPayment', 'finalPayment', 'cancellation']);

        return view('guest.bookings.cancel', compact('booking'));
    }

    /**
     * UC11 - Khách huỷ đặt phòng của chính mình (QĐ02).
     * QĐ07: chính sách huỷ quyết định phần tiền được hoàn / bị giữ (Booking::cancellationSettlement()).
     *   - Có tiền phải hoàn -> bắt buộc nhập tài khoản nhận hoàn tiền.
     *   - Huỷ muộn -> mất tiền cọc.
     */
    public function cancel(Request $request, Booking $booking, BookingCancellationService $cancellations)
    {
        $this->ensureOwnBooking($booking); // A3

        // A4 / A5
        if ($blockReason = $booking->cancellationBlockReason()) {
            return redirect()->route('guest.bookings.index')->with('error', $blockReason);
        }

        $settlement = $booking->cancellationSettlement(byHotel: false);
        $needsRefund = $settlement['refund'] > 0;

        $rules = [
            // A6: bắt buộc có lý do.
            'reason' => ['required', 'string', 'min:10', 'max:1000', 'regex:/^[\pL\pN\s.,;:!?()\-\/]+$/u'],
        ];

        if ($needsRefund) {
            $rules += self::bankRules();
        }

        $validated = $request->validate($rules, [
            'reason.required' => 'Vui lòng nhập lý do hủy phòng.',
            'reason.string' => 'Lý do hủy phải là văn bản hợp lệ.',
            'reason.min' => 'Lý do hủy phải có ít nhất 10 ký tự.',
            'reason.max' => 'Lý do hủy không được vượt quá 1000 ký tự.',
            'reason.regex' => 'Lý do hủy chỉ được chứa chữ, số và các ký tự cơ bản như dấu câu, dấu chấm, dấu gạch.',
        ] + self::bankMessages());

        try {
            $cancellation = $cancellations->cancel(
                $booking,
                byHotel: false,
                userId: Auth::id(),
                reason: $validated['reason'],
                bank: $needsRefund ? $validated : null,
            );
        } catch (CancellationRejectedException $exception) {
            return redirect()->route('guest.bookings.index')->with('error', $exception->getMessage());
        } catch (\Throwable $exception) {
            // A8: transaction bị huỷ -> phiếu giữ nguyên trạng thái trước đó.
            Log::error('Khách huỷ đặt phòng thất bại.', ['booking_id' => $booking->id, 'user_id' => Auth::id(), 'exception' => $exception]);

            return back()->withInput()->with('error', 'Hủy đặt phòng thất bại do lỗi hệ thống. Đặt phòng vẫn giữ nguyên trạng thái, vui lòng thử lại.');
        }

        notifyRole(UserRole::staffValues(), 'Booking bị hủy', 'Khách '.Auth::user()->full_name.' đã hủy booking #'.$booking->booking_code.'.'
            .($cancellation->refund_amount > 0 ? ' Cần hoàn '.number_format((float) $cancellation->refund_amount, 0, ',', '.').' VND.' : ''), 'warning', [
                'booking_id' => $booking->id,
                'booking_code' => $booking->booking_code,
                'url' => route('host.bookings.show', $booking),
            ]);

        // Bước 10: báo kết quả kèm phần tiền hoàn / bị giữ.
        return redirect()
            ->route('guest.bookings.index')
            ->with('success', 'Đã hủy đặt phòng '.$booking->booking_code.' thành công.'
                .($cancellation->forfeited_amount > 0
                    ? ' Do hủy trong vòng '.config('hotel.free_cancellation_days', 3).' ngày trước ngày nhận phòng, khách sạn giữ lại '
                        .number_format((float) $cancellation->forfeited_amount, 0, ',', '.').' VND tiền cọc theo chính sách.'
                    : '')
                .($cancellation->refund_amount > 0
                    ? ' Khách sạn sẽ hoàn '.number_format((float) $cancellation->refund_amount, 0, ',', '.').' VND vào tài khoản bạn đã cung cấp.'
                    : ''));
    }

    /**
     * Phiếu do khách sạn / hệ thống huỷ (quá hạn cọc, no-show...) mà khách đã trả tiền:
     * khách bổ sung tài khoản nhận hoàn tiền ở trang chi tiết đặt phòng.
     */
    public function submitRefundBank(Request $request, Booking $booking)
    {
        $this->ensureOwnBooking($booking);

        $cancellation = $booking->cancellation;

        if (! $cancellation) {
            return back()->with('error', 'Booking chưa có thông tin hủy.');
        }

        if ($cancellation->refund_completed) {
            return back()->with('error', 'Đã hoàn tiền xong cho booking này.');
        }

        if ((float) $cancellation->refund_amount <= 0) {
            return back()->with('error', 'Booking này không có khoản tiền nào cần hoàn.');
        }

        if ($cancellation->cancelled_by_type === BookingCancellation::BY_GUEST) {
            return back()->with('error', 'Bạn đã cung cấp tài khoản nhận hoàn tiền khi hủy. Cần đổi tài khoản vui lòng liên hệ khách sạn.');
        }

        if ($cancellation->refundedAmount() > 0) {
            return back()->with('error', 'Khách sạn đã bắt đầu hoàn tiền, không thể đổi tài khoản nhận tiền. Vui lòng liên hệ khách sạn.');
        }

        // Cùng quy tắc kiểm tra với lúc khách tự huỷ.
        $validated = $request->validate(self::bankRules(), self::bankMessages());

        $cancellation->update([
            'bank_name' => $validated['bank_name'],
            'bank_account_number' => $validated['bank_account_number'],
            'bank_account_name' => $validated['bank_account_name'],
            'refund_info_submitted_at' => now(),
        ]);

        notifyRole(UserRole::staffValues(), 'Khách đã gửi tài khoản nhận hoàn tiền', 'Booking #'.$booking->booking_code.' đã có tài khoản nhận hoàn tiền.', 'info', [
            'booking_id' => $booking->id,
            'booking_code' => $booking->booking_code,
            'url' => route('host.refunds.show', $booking),
        ]);

        return back()->with('success', 'Đã cập nhật thông tin nhận hoàn tiền.');
    }

    /** Quy tắc kiểm tra tài khoản nhận hoàn tiền (dùng chung khi huỷ và khi bổ sung sau). */
    private static function bankRules(): array
    {
        return [
            'bank_name' => ['required', 'string', 'min:3', 'max:255', 'regex:/^[\pL\pN\s\-\.\/()]+$/u'],
            'bank_account_number' => ['required', 'string', 'min:6', 'max:30', 'regex:/^[0-9A-Za-z\-\/]+$/u'],
            'bank_account_name' => ['required', 'string', 'min:5', 'max:255', 'regex:/^[\pL\s\.\'-]+$/u'],
        ];
    }

    private static function bankMessages(): array
    {
        return [
            'bank_name.required' => 'Vui lòng nhập tên ngân hàng nhận hoàn tiền.',
            'bank_name.string' => 'Tên ngân hàng phải là chuỗi văn bản hợp lệ.',
            'bank_name.min' => 'Tên ngân hàng phải có ít nhất 3 ký tự.',
            'bank_name.max' => 'Tên ngân hàng không được vượt quá 255 ký tự.',
            'bank_name.regex' => 'Tên ngân hàng chỉ được chứa chữ, số, khoảng trắng và các ký tự - . / ().',
            'bank_account_number.required' => 'Vui lòng nhập số tài khoản ngân hàng.',
            'bank_account_number.string' => 'Số tài khoản phải là chuỗi văn bản hợp lệ.',
            'bank_account_number.min' => 'Số tài khoản phải có ít nhất 6 ký tự.',
            'bank_account_number.max' => 'Số tài khoản không được vượt quá 30 ký tự.',
            'bank_account_number.regex' => 'Số tài khoản chỉ được chứa chữ số, chữ cái và các ký tự - /.',
            'bank_account_name.required' => 'Vui lòng nhập tên chủ tài khoản.',
            'bank_account_name.string' => 'Tên chủ tài khoản phải là chuỗi văn bản hợp lệ.',
            'bank_account_name.min' => 'Tên chủ tài khoản phải có ít nhất 5 ký tự.',
            'bank_account_name.max' => 'Tên chủ tài khoản không được vượt quá 255 ký tự.',
            'bank_account_name.regex' => 'Tên chủ tài khoản chỉ được chứa chữ cái, khoảng trắng, dấu chấm, dấu gạch và dấu nháy đơn.',
        ];
    }

    /** QĐ02 / A4 (UC08): khách chỉ được xem / thao tác trên booking của chính mình. */
    private function ensureOwnBooking(Booking $booking): void
    {
        abort_if($booking->user_id !== Auth::id(), 403, 'Bạn không có quyền xem phiếu đặt phòng này vì nó không thuộc tài khoản của bạn.');
    }

    /** A6 (UC08): lỗi khi truy vấn -> trang báo lỗi có nút "Thử lại", chi tiết lỗi chỉ ghi log. */
    private function loadFailed(Request $request, \Throwable $exception)
    {
        Log::error('Không tải được thông tin đặt phòng.', ['user_id' => Auth::id(), 'url' => $request->fullUrl(), 'exception' => $exception]);

        return response()->view('errors.booking-load-failed', [
            'retryUrl' => $request->fullUrl(),
            'backUrl' => route('home'),
        ], 503);
    }
}
