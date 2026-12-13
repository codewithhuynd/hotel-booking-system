<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;

/**
 * Xử lý các khoản cọc quá hạn.
 * Được gọi bởi lệnh `payments:expire-deposits` (scheduler chạy mỗi 5 phút)
 * và mỗi khi host mở trang danh sách thanh toán.
 */
class DepositPaymentService
{
    /**
     * Khách không chuyển cọc trước hạn → khoản cọc "Hết hạn" và booking bị huỷ.
     *
     * @return int Số khoản cọc vừa bị đánh dấu hết hạn.
     */
    public function expireOverduePayments(): int
    {
        $payments = Payment::query()
            ->deposit()
            // Chỉ hết hạn khoản chưa thanh toán; khoản 'pending' (khách đã gửi minh chứng) chờ host xử lý.
            ->where('status', PaymentStatus::Unpaid->value)
            ->whereNotNull('deposit_deadline')
            ->where('deposit_deadline', '<=', now())
            ->with('booking')
            ->get();

        $count = 0;

        foreach ($payments as $payment) {
            DB::transaction(function () use ($payment) {
                $payment->update([
                    'status' => PaymentStatus::Expired->value,
                ]);

                $booking = $payment->booking;

                if ($booking?->hasStatus(BookingStatus::Pending, BookingStatus::AwaitingDeposit)) {
                    $booking->update([
                        'status' => BookingStatus::Cancelled->value,
                    ]);
                }
            });

            $count++;
        }

        return $count;
    }
}
