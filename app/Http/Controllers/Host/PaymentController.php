<?php

namespace App\Http\Controllers\Host;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Http\Controllers\Controller;
use App\Mail\PaymentConfirmedMail;
use App\Models\Payment;
use App\Services\DepositPaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

/**
 * Host xem và xác nhận các khoản thanh toán (cọc + thanh toán cuối) của khách.
 */
class PaymentController extends Controller
{
    public function __construct(
        protected DepositPaymentService $depositPaymentService
    ) {}

    public function index(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_keys(PaymentStatus::options()))],
            'type' => ['nullable', Rule::in(array_keys(PaymentType::options()))],
        ]);

        // Huỷ các khoản cọc quá hạn ngay khi host mở trang (phòng khi scheduler chưa chạy).
        $expiredCount = $this->depositPaymentService->expireOverduePayments();

        $payments = Payment::with([
            'booking.user',
            'booking.room',
        ])
            ->when($filters['q'] ?? null, function ($query, string $keyword) {
                $like = '%'.$keyword.'%';

                $query->where(function ($query) use ($like) {
                    $query->where('transaction_code', 'like', $like)
                        ->orWhereHas('booking', function ($booking) use ($like) {
                            $booking->where('booking_code', 'like', $like)
                                ->orWhere('contact_name', 'like', $like)
                                ->orWhereHas('user', fn ($user) => $user->where('full_name', 'like', $like)->orWhere('email', 'like', $like));
                        });
                });
            })
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($filters['type'] ?? null, fn ($query, string $type) => $query->where('type', $type))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('host.payments.index', [
            'payments' => $payments,
            'expiredCount' => $expiredCount,
            'statusOptions' => PaymentStatus::options(),
            'typeOptions' => PaymentType::options(),
        ]);
    }

    public function show(Payment $payment)
    {
        $payment->load([
            'booking.user',
            'booking.room',
            'booking.payments',
        ]);

        return view(
            'host.payments.show',
            compact('payment')
        );
    }

    /**
     * Host xác nhận đã nhận tiền:
     * - Khoản cọc  → booking chuyển sang "Đã xác nhận".
     * - Khoản cuối → booking chuyển sang "Hoàn tất".
     */
    public function confirm(Request $request, Payment $payment)
    {
        $request->validate([
            'transaction_code' => ['nullable', 'string', 'max:100'],
        ]);

        if ($payment->isPaid()) {
            return back()->with('error', 'Khoản thanh toán này đã được xác nhận trước đó.');
        }

        if ($payment->isDeposit() && ! $payment->booking->hasStatus(BookingStatus::AwaitingDeposit)) {
            return back()->with('error', 'Booking chưa ở bước chờ đặt cọc.');
        }

        if ($payment->isFinal() && ! $payment->booking->hasStatus(BookingStatus::CheckedOut)) {
            return back()->with('error', 'Booking chưa check-out nên chưa thể xác nhận thanh toán cuối.');
        }

        $payment->loadMissing(['booking.user', 'booking.room']);

        $payment->update([
            'status' => PaymentStatus::Paid->value,
            'paid_at' => now(),
            'transaction_code' => $request->transaction_code ?? $payment->transaction_code,
        ]);

        if ($payment->isDeposit()) {
            $payment->booking->update([
                'status' => BookingStatus::Confirmed->value,
            ]);
        }

        if ($payment->isFinal()) {
            $payment->booking->update([
                'status' => BookingStatus::Completed->value,
            ]);
        }

        try {
            if (! empty($payment->booking->user?->email)) {
                Mail::to($payment->booking->user->email)->send(new PaymentConfirmedMail($payment));
            }
        } catch (\Throwable $e) {
            // Gửi mail lỗi không được làm hỏng việc xác nhận thanh toán đã lưu ở trên.
            report($e);
        }

        notifyUser($payment->booking->user, 'Thanh toán đã được xác nhận', 'Khoản thanh toán #'.$payment->transaction_code.' đã được xác nhận.', 'success', [
            'payment_id' => $payment->id,
            'booking_id' => $payment->booking_id,
            'url' => route('guest.payments.show', ['payment' => $payment->id]),
        ]);

        return back()->with('success', 'Đã xác nhận thanh toán.');
    }
}
