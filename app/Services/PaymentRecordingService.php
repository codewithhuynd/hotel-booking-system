<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\PaymentRejectedException;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use Illuminate\Support\Facades\DB;

/**
 * UC10 bước 9-10: ghi nhận một lần khách trả tiền và cập nhật trạng thái liên quan.
 *
 * Sau khi ghi giao dịch:
 *   - Booking "Chờ đặt cọc" và đã trả >= tiền cọc  -> khoản cọc "Đã thanh toán", booking "Đã xác nhận".
 *   - Booking "Đã check-out" và đã trả đủ           -> khoản cuối "Đã thanh toán", booking "Hoàn tất".
 */
class PaymentRecordingService
{
    /**
     * @param  array{amount: float|int|string, method: string, reference_code?: ?string, note?: ?string, idempotency_key: string}  $data
     *
     * @throws PaymentRejectedException Booking không nhận thêm tiền (A2...) hoặc số tiền vượt mức còn lại (QĐ05).
     */
    public function record(Booking $booking, array $data, ?int $staffId): PaymentTransaction
    {
        // Transaction: lỗi ở bất kỳ bước nào thì mọi thay đổi bị huỷ, dữ liệu giữ nguyên như trước (A6).
        return DB::transaction(function () use ($booking, $data, $staffId) {
            // QĐ07: form này đã được gửi rồi (bấm 2 lần / tải lại trang) -> trả về giao dịch cũ, không ghi thêm.
            $existing = PaymentTransaction::where('idempotency_key', $data['idempotency_key'])->first();

            if ($existing) {
                return $existing;
            }

            // Khoá dòng booking: 2 lễ tân cùng ghi nhận cho một booking thì làm lần lượt,
            // người sau tính "còn lại" theo số liệu mới nhất -> không thu vượt tổng tiền.
            $booking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($reason = $booking->paymentBlockReason()) {
                throw new PaymentRejectedException($reason);
            }

            $amount = round((float) $data['amount'], 2);
            $remaining = $booking->remainingToPay();

            // QĐ05: lớn hơn 0 và không vượt quá số còn phải trả (kiểm tra lại sau khi khoá).
            if ($amount <= 0 || $amount > $remaining) {
                throw new PaymentRejectedException('Số tiền thanh toán phải lớn hơn 0 và không vượt quá số tiền còn lại ('
                    .number_format($remaining, 0, ',', '.').' VND).');
            }

            $transaction = $booking->transactions()->create([
                'transaction_code' => PaymentTransaction::generateCode(),
                'payment_id' => $this->currentObligation($booking)?->id,
                'amount' => $amount,
                'method' => $data['method'],
                'reference_code' => $data['reference_code'] ?? null,
                'status' => PaymentTransaction::STATUS_SUCCESS,
                'note' => $data['note'] ?? null,
                'idempotency_key' => $data['idempotency_key'],
                'recorded_by_user_id' => $staffId,
                'recorded_at' => now(),
            ]);

            $this->applyToBooking($booking, $data['method']);

            return $transaction;
        });
    }

    /** Khoản phải trả hiện tại mà giao dịch này góp vào: cọc khi đang chờ cọc, khoản cuối sau check-out. */
    private function currentObligation(Booking $booking): ?Payment
    {
        return match ($booking->status) {
            BookingStatus::AwaitingDeposit->value => $booking->depositPayment()->first(),
            BookingStatus::CheckedOut->value => $booking->finalPayment()->first(),
            default => null,
        };
    }

    /** Bước 10: cập nhật khoản phải trả và trạng thái booking theo tổng tiền đã trả. */
    private function applyToBooking(Booking $booking, string $method): void
    {
        $paid = $booking->paidAmount();
        $paymentMethod = $method === PaymentTransaction::METHOD_CASH ? 'cash' : 'banking';

        if ($booking->hasStatus(BookingStatus::AwaitingDeposit) && $paid >= (float) $booking->deposit_amount) {
            $booking->depositPayment()->first()?->update([
                'status' => PaymentStatus::Paid->value,
                'paid_at' => now(),
                'payment_method' => $paymentMethod,
            ]);

            $booking->update(['status' => BookingStatus::Confirmed->value]);
        }

        if ($booking->hasStatus(BookingStatus::CheckedOut) && $paid >= $booking->grandTotal()) {
            $booking->finalPayment()->first()?->update([
                'status' => PaymentStatus::Paid->value,
                'paid_at' => now(),
                'payment_method' => $paymentMethod,
            ]);

            $booking->update(['status' => BookingStatus::Completed->value]);
        }
    }
}
