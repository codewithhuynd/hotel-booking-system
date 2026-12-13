<?php

namespace App\Http\Controllers\Host;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\RoomStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\ProofFileController;
use App\Mail\RefundCompletedMail;
use App\Models\Booking;
use App\Models\BookingCancellation;
use App\Models\Payment;
use App\Services\BookingExpiryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Host quản lý booking: xem danh sách, duyệt, check-in, check-out, huỷ và hoàn tiền cọc.
 *
 * Vòng đời một booking (xem thêm App\Enums\BookingStatus):
 *   pending → (host duyệt) awaiting_deposit → (host xác nhận cọc) confirmed
 *           → (check-in) checked_in → (check-out) checked_out → completed
 *   Bất kỳ lúc nào trước khi check-in đều có thể chuyển sang cancelled.
 */
class BookingController extends Controller
{
    public function index(Request $request, BookingExpiryService $expiryService)
    {
        // Áp dụng quy tắc tự huỷ ngay khi host mở danh sách (phòng khi scheduler chưa chạy).
        $expiryService->run();

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_keys(BookingStatus::options()))],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ], [
            'to.after_or_equal' => 'Ngày kết thúc phải bằng hoặc sau ngày bắt đầu.',
        ]);

        $bookings = Booking::with([
            'user',
            'room',
            'cancellation',
            'depositPayment',
            'finalPayment',
        ])
            ->when($filters['q'] ?? null, function ($query, string $keyword) {
                $like = '%'.$keyword.'%';

                $query->where(function ($query) use ($like) {
                    $query->where('booking_code', 'like', $like)
                        ->orWhere('contact_name', 'like', $like)
                        ->orWhere('contact_phone', 'like', $like)
                        ->orWhereHas('user', fn ($user) => $user->where('full_name', 'like', $like)->orWhere('email', 'like', $like))
                        ->orWhereHas('room', fn ($room) => $room->where('room_name', 'like', $like)->orWhere('room_code', 'like', $like));
                });
            })
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($filters['from'] ?? null, fn ($query, string $from) => $query->whereDate('check_in_date', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, string $to) => $query->whereDate('check_in_date', '<=', $to))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('host.bookings.index', [
            'bookings' => $bookings,
            'statusOptions' => BookingStatus::options(),
        ]);
    }

    public function show(Booking $booking)
    {
        $booking->load([
            'user',
            'room',
            'depositPayment',
            'finalPayment',
            'payments',
            'cancellation.cancelledBy',
        ]);

        return view('host.bookings.show', compact('booking'));
    }

    /** Host duyệt booking: chuyển sang chờ cọc và tạo sẵn khoản thanh toán cọc cho khách. */
    public function confirm(Booking $booking)
    {
        if (! $booking->hasStatus(BookingStatus::Pending)) {
            return back()->with('error', 'Chỉ xác nhận được booking đang chờ duyệt.');
        }

        DB::transaction(function () use ($booking) {
            $booking->update([
                'status' => BookingStatus::AwaitingDeposit->value,
            ]);

            Payment::firstOrCreate(
                [
                    'booking_id' => $booking->id,
                    'type' => PaymentType::Deposit->value,
                ],
                [
                    'transaction_code' => 'DEP-'.strtoupper(Str::random(10)),
                    'deposit_amount' => $booking->deposit_amount,
                    'payment_method' => 'banking',
                    'status' => PaymentStatus::Unpaid->value,
                    'deposit_deadline' => now()->addHours(config('hotel.deposit_deadline_hours', 24)),
                ]
            );
        });

        notifyUser($booking->user, 'Booking đã được xác nhận', 'Host đã xác nhận booking #'.$booking->booking_code.'. Vui lòng thanh toán cọc.', 'success', [
            'booking_id' => $booking->id,
            'booking_code' => $booking->booking_code,
            'url' => route('guest.bookings.show', ['booking' => $booking->id]),
        ]);

        return back()->with('success', 'Đã xác nhận booking. Chờ khách đặt cọc.');
    }

    /** Khách đến nhận phòng: chỉ cho phép khi đã đặt cọc và đã tới ngày nhận phòng. */
    public function checkIn(Booking $booking)
    {
        if (! $booking->hasStatus(BookingStatus::Confirmed)) {
            return back()->with('error', 'Booking chưa được xác nhận.');
        }

        if (! $booking->depositPayment?->isPaid()) {
            return back()->with('error', 'Khách chưa thanh toán cọc.');
        }

        if ($booking->check_in_date->isFuture()) {
            return back()->with('error', 'Chưa đến ngày nhận phòng ('.$booking->check_in_date->format('d/m/Y').').');
        }

        if ($booking->room?->status === RoomStatus::Occupied->value) {
            return back()->with('error', 'Phòng đang có khách khác lưu trú, chưa thể check-in.');
        }

        $booking->update([
            'status' => BookingStatus::CheckedIn->value,
        ]);

        $booking->room->update([
            'status' => RoomStatus::Occupied->value,
        ]);

        notifyUser($booking->user, 'Đã check-in thành công', 'Host đã xác nhận bạn đã check-in cho booking #'.$booking->booking_code.'.', 'success', [
            'booking_id' => $booking->id,
            'booking_code' => $booking->booking_code,
            'url' => route('guest.bookings.show', ['booking' => $booking->id]),
        ]);

        return back()->with('success', 'Khách đã nhận phòng thành công.');
    }

    /**
     * Khách trả phòng: phòng chuyển sang "Đang dọn", đồng thời tạo khoản thanh toán cuối
     * (tổng tiền - tiền cọc đã trả) nếu khách vẫn còn nợ.
     */
    public function checkOut(Booking $booking)
    {
        if (! $booking->hasStatus(BookingStatus::CheckedIn)) {
            return back()->with('error', 'Booking chưa check-in.');
        }

        $booking->update([
            'status' => BookingStatus::CheckedOut->value,
        ]);

        $booking->room->update([
            'status' => RoomStatus::Cleaning->value,
        ]);

        $depositPaid = (float) $booking->payments()
            ->deposit()
            ->where('status', PaymentStatus::Paid->value)
            ->sum('deposit_amount');

        $remaining = max((float) $booking->total_price - $depositPaid, 0);

        if ($remaining > 0) {
            Payment::firstOrCreate(
                [
                    'booking_id' => $booking->id,
                    'type' => PaymentType::Final->value,
                ],
                [
                    'transaction_code' => 'FIN-'.strtoupper(Str::random(10)),
                    'deposit_amount' => $remaining,
                    'payment_method' => 'cash',
                    'status' => PaymentStatus::Unpaid->value,
                    'deposit_deadline' => now()->addHours(config('hotel.final_deadline_hours', 24)),
                ]
            );
        }

        notifyUser($booking->user, 'Đã checkout thành công', 'Host đã xác nhận bạn đã checkout cho booking #'.$booking->booking_code.'.', 'info', [
            'booking_id' => $booking->id,
            'booking_code' => $booking->booking_code,
            'url' => route('guest.bookings.show', ['booking' => $booking->id]),
        ]);

        return back()->with('success', 'Check-out thành công. Phòng đã được chuyển sang trạng thái dọn phòng.');
    }

    /**
     * Host huỷ booking (khách chưa nhận phòng).
     * Nếu khách đã chuyển cọc thì đánh dấu "chưa hoàn tiền" để host xử lý ở bước refund().
     */
    public function cancel(Request $request, Booking $booking)
    {
        if (! $booking->isCancellable()) {
            return back()->with('error', 'Không thể hủy booking ở trạng thái hiện tại.');
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $hasTransferredDeposit = $booking->hasTransferredDeposit();

        DB::transaction(function () use ($booking, $validated, $hasTransferredDeposit) {
            BookingCancellation::create([
                'booking_id' => $booking->id,
                'cancelled_by_user_id' => Auth::id(),
                'cancelled_by_type' => 'host',
                'reason' => $validated['reason'],
                'refund_completed' => ! $hasTransferredDeposit,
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

        notifyUser($booking->user, 'Booking đã bị hủy', 'Host đã hủy booking #'.$booking->booking_code.'. Vui lòng kiểm tra lý do.', 'warning', [
            'booking_id' => $booking->id,
            'booking_code' => $booking->booking_code,
            'url' => route('guest.bookings.show', ['booking' => $booking->id]),
        ]);

        return back()->with('success', 'Đã hủy booking.');
    }

    /** Host hoàn cọc cho khách sau khi huỷ: lưu mã giao dịch + ảnh minh chứng, rồi gửi mail báo khách. */
    public function refund(Request $request, BookingCancellation $cancellation)
    {
        if ($cancellation->refund_completed) {
            return back()->with('error', 'Khoản hoàn tiền này đã được xử lý.');
        }

        if (
            blank($cancellation->bank_name) ||
            blank($cancellation->bank_account_number) ||
            blank($cancellation->bank_account_name)
        ) {
            return back()->with('error', 'Khách chưa cung cấp thông tin ngân hàng.');
        }

        $validated = $request->validate([
            'refund_transaction_code' => ['required', 'string', 'max:100'],
            'refund_proof_image' => ['required', 'image', 'max:2048'],
        ]);

        $proofPath = $request->file('refund_proof_image')
            ->store('refund_proofs', ProofFileController::DISK);

        DB::transaction(function () use ($cancellation, $validated, $proofPath) {
            $cancellation->update([
                'refund_transaction_code' => $validated['refund_transaction_code'],
                'refund_proof_image' => $proofPath,
                'refund_completed' => true,
                'refund_completed_at' => now(),
            ]);

            $cancellation->booking->payments()
                ->whereIn('status', PaymentStatus::transferredValues())
                ->update(['status' => PaymentStatus::Refunded->value]);
        });

        try {
            if (! empty($cancellation->booking?->user?->email)) {
                Mail::to($cancellation->booking->user->email)
                    ->send(new RefundCompletedMail($cancellation->fresh()));
            }
        } catch (\Throwable $e) {
            // Gửi mail lỗi không được làm hỏng việc hoàn tiền đã lưu ở trên.
            report($e);
        }

        return back()->with('success', 'Đã hoàn tiền thành công.');
    }
}
