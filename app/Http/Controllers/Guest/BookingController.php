<?php

namespace App\Http\Controllers\Guest;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreBookingRequest;
use App\Models\Booking;
use App\Models\BookingCancellation;
use App\Models\Room;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Khách quản lý booking của chính mình: xem, đặt phòng, huỷ và gửi thông tin nhận hoàn cọc.
 */
class BookingController extends Controller
{
    public function index()
    {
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

        return view('guest.bookings.index', compact('bookings'));
    }

    public function show(Booking $booking)
    {
        $this->ensureOwnBooking($booking);

        $booking->load([
            'room',
            'depositPayment',
            'finalPayment',
            'payments',
            'cancellation',
            'review',
        ]);

        return view('guest.bookings.show', compact('booking'));
    }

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
        ]);
    }

    /**
     * Tạo booking mới ở trạng thái "Chờ xác nhận".
     * Dữ liệu form đã được StoreBookingRequest kiểm tra trước khi vào hàm này.
     */
    public function store(StoreBookingRequest $request, Room $room)
    {
        $validated = $request->validated();

        // Khoá dòng phòng (lockForUpdate) để 2 khách bấm đặt cùng lúc không đặt trùng ngày.
        $booking = DB::transaction(function () use ($room, $validated) {
            $room = Room::query()->whereKey($room->id)->lockForUpdate()->firstOrFail();

            if (! $room->isBookable()) {
                return back()
                    ->withInput()
                    ->withErrors([
                        'room' => 'Phòng đang bảo trì, tạm thời không nhận đặt phòng.',
                    ]);
            }

            $hasConflict = Booking::where('room_id', $room->id)
                ->overlapping($validated['check_in_date'], $validated['check_out_date'])
                ->exists();

            if ($hasConflict) {
                return back()
                    ->withInput()
                    ->withErrors([
                        'room' => 'Phòng đã được đặt trong khoảng thời gian này.',
                    ]);
            }

            $checkIn = Carbon::parse($validated['check_in_date']);
            $checkOut = Carbon::parse($validated['check_out_date']);
            $nights = $checkIn->diffInDays($checkOut);

            $roomPrice = $room->price;
            $totalPrice = $roomPrice * $nights;
            $depositPercent = (float) getSetting('deposit_percent', 30);
            $depositAmount = $totalPrice * $depositPercent / 100;

            $booking = Booking::create([
                'booking_code' => 'BK-'.strtoupper(Str::random(8)),
                'user_id' => Auth::id(),
                'room_id' => $room->id,
                'check_in_date' => $validated['check_in_date'],
                'check_out_date' => $validated['check_out_date'],
                'guest_count' => $validated['guest_count'],
                'contact_name' => $validated['contact_name'],
                'contact_phone' => $validated['contact_phone'],
                'contact_email' => $validated['contact_email'],
                'room_price' => $roomPrice,
                'total_price' => $totalPrice,
                'deposit_amount' => $depositAmount,
                'note' => $validated['note'] ?? null,
                'status' => BookingStatus::Pending->value,
                'booked_at' => now(),
            ]);

            return $booking;
        });

        // Nếu trong transaction phát hiện lỗi thì $booking là response quay lại form.
        if (! $booking instanceof Booking) {
            return $booking;
        }

        notifyRole('host', 'Yêu cầu đặt phòng mới', 'Khách '.Auth::user()->full_name.' vừa tạo booking #'.$booking->booking_code.'.', 'info', [
            'booking_id' => $booking->id,
            'booking_code' => $booking->booking_code,
            'url' => route('host.bookings.index'),
        ]);

        return redirect()
            ->route('guest.bookings.index')
            ->with('success', 'Đặt phòng thành công. Vui lòng chờ host xác nhận.');
    }

    public function showCancelForm(Booking $booking)
    {
        $this->ensureOwnBooking($booking);

        if (! $booking->isCancellable()) {
            return redirect()
                ->route('guest.bookings.index')
                ->with('error', 'Booking này không thể hủy.');
        }

        $booking->load(['room', 'depositPayment', 'finalPayment', 'cancellation']);

        return view('guest.bookings.cancel', compact('booking'));
    }

    /**
     * Khách huỷ booking.
     * - Huỷ sớm (trước hạn miễn phí) mà đã chuyển cọc → bắt buộc nhập tài khoản để host hoàn cọc.
     * - Huỷ muộn → mất cọc, không cần nhập tài khoản.
     */
    public function cancel(Request $request, Booking $booking)
    {
        $this->ensureOwnBooking($booking);

        if (! $booking->isCancellable()) {
            return redirect()
                ->route('guest.bookings.index')
                ->with('error', 'Booking này không thể hủy.');
        }

        // Theo chính sách huỷ: chỉ hoàn cọc khi huỷ đủ sớm trước ngày nhận phòng.
        $needsRefund = $booking->isDepositRefundableOnGuestCancel();
        $depositForfeited = $booking->hasTransferredDeposit() && ! $needsRefund;

        $rules = [
            'reason' => ['required', 'string', 'min:10', 'max:1000', 'regex:/^[\pL\pN\s.,;:!?()\-\/]+$/u'],
        ];

        if ($needsRefund) {
            $rules['bank_name'] = ['required', 'string', 'min:3', 'max:255', 'regex:/^[\pL\pN\s\-\.\/()]+$/u'];
            $rules['bank_account_number'] = ['required', 'string', 'min:6', 'max:30', 'regex:/^[0-9A-Za-z\-\/]+$/u'];
            $rules['bank_account_name'] = ['required', 'string', 'min:5', 'max:255', 'regex:/^[\pL\s\.\'-]+$/u'];
        }

        $validated = $request->validate($rules, [
            'reason.required' => 'Vui lòng nhập lý do hủy phòng.',
            'reason.string' => 'Lý do hủy phải là văn bản hợp lệ.',
            'reason.min' => 'Lý do hủy phải có ít nhất 10 ký tự.',
            'reason.max' => 'Lý do hủy không được vượt quá 1000 ký tự.',
            'reason.regex' => 'Lý do hủy chỉ được chứa chữ, số và các ký tự cơ bản như dấu câu, dấu chấm, dấu gạch.',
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
        ]);

        DB::transaction(function () use ($booking, $validated, $needsRefund, $depositForfeited) {
            BookingCancellation::create([
                'booking_id' => $booking->id,
                'cancelled_by_user_id' => Auth::id(),
                'cancelled_by_type' => 'guest',
                'reason' => $depositForfeited
                    ? $validated['reason'].' [Huỷ muộn: không hoàn cọc theo chính sách]'
                    : $validated['reason'],
                'bank_name' => $needsRefund ? $validated['bank_name'] : null,
                'bank_account_number' => $needsRefund ? $validated['bank_account_number'] : null,
                'bank_account_name' => $needsRefund ? $validated['bank_account_name'] : null,
                'refund_info_submitted_at' => $needsRefund ? now() : null,
                'refund_completed' => ! $needsRefund,
                'cancelled_at' => now(),
            ]);

            $booking->update([
                'status' => BookingStatus::Cancelled->value,
            ]);

            // Khoản nào khách chưa trả thì không cần trả nữa.
            $booking->payments()
                ->where('status', PaymentStatus::Unpaid->value)
                ->update(['status' => PaymentStatus::Expired->value]);
        });

        notifyRole('host', 'Booking bị hủy', 'Khách '.Auth::user()->full_name.' đã hủy booking #'.$booking->booking_code.'.', 'warning', [
            'booking_id' => $booking->id,
            'booking_code' => $booking->booking_code,
            'url' => route('host.bookings.index'),
        ]);

        return redirect()
            ->route('guest.bookings.index')
            ->with('success', $depositForfeited
                ? 'Đã hủy booking. Do hủy trong vòng '.config('hotel.free_cancellation_days', 3).' ngày trước ngày nhận phòng nên tiền cọc không được hoàn lại.'
                : 'Đã hủy booking thành công.');
    }

    /** Booking bị host huỷ sau khi khách đã chuyển cọc: khách bổ sung tài khoản nhận hoàn tiền. */
    public function submitRefundBank(Request $request, Booking $booking)
    {
        $this->ensureOwnBooking($booking);

        if (! $booking->cancellation) {
            return back()->with('error', 'Booking chưa có thông tin hủy.');
        }

        if ($booking->cancellation->refund_completed) {
            return back()->with('error', 'Đã hoàn tiền xong cho booking này.');
        }

        if ($booking->cancellation->cancelled_by_type !== 'host') {
            return back()->with('error', 'Chỉ booking do khách sạn huỷ mới cần bổ sung thông tin nhận hoàn tiền.');
        }

        if (! $booking->hasTransferredDeposit()) {
            return back()->with('error', 'Booking này không cần hoàn tiền cọc.');
        }

        $validated = $request->validate([
            'bank_name' => ['required', 'string', 'max:255'],
            'bank_account_number' => ['required', 'string', 'max:255'],
            'bank_account_name' => ['required', 'string', 'max:255'],
        ]);

        $booking->cancellation->update([
            'bank_name' => $validated['bank_name'],
            'bank_account_number' => $validated['bank_account_number'],
            'bank_account_name' => $validated['bank_account_name'],
            'refund_info_submitted_at' => now(),
        ]);

        return back()->with('success', 'Đã cập nhật thông tin nhận hoàn tiền.');
    }

    /** Khách chỉ được xem / thao tác trên booking của chính mình. */
    private function ensureOwnBooking(Booking $booking): void
    {
        abort_if($booking->user_id !== Auth::id(), 403);
    }
}
