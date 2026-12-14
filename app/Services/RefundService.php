<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\RefundRejectedException;
use App\Models\Booking;
use App\Models\BookingCancellation;
use App\Models\PaymentTransaction;
use App\Models\RefundTransaction;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * UC12 - Xử lý hoàn tiền.
 *
 * Số tiền được hoàn đã được CHỐT lúc huỷ (UC11 - BookingCancellationService, cột refund_amount)
 * theo chính sách huỷ (QĐ02, QĐ04-QĐ06). Ở đây lễ tân chỉ ghi nhận việc đã trả tiền thực tế:
 *   - mỗi lần hoàn trích từ một giao dịch thu tiền ban đầu (QĐ09);
 *   - tổng các lần hoàn không vượt số được hoàn (QĐ03) và không vượt số đã thu của từng giao dịch (QĐ11).
 */
class RefundService
{
    private static function money(float $value): string
    {
        return number_format($value, 0, ',', '.').' VND';
    }

    /**
     * Lý do KHÔNG xử lý hoàn tiền được cho đặt phòng này (null = xử lý được). Dùng cho cả trang và lúc lưu.
     */
    public function blockReason(Booking $booking, ?BookingCancellation $cancellation = null): ?string
    {
        $cancellation ??= $booking->cancellation;

        // A2 / QĐ01
        if (! $booking->hasStatus(BookingStatus::Cancelled)) {
            return 'Đặt phòng '.$booking->booking_code.' chưa bị hủy nên không thể xử lý hoàn tiền.';
        }

        // A3 / QĐ01: chưa từng thanh toán gì.
        if (! $cancellation || ((float) $cancellation->refund_amount <= 0 && (float) $cancellation->forfeited_amount <= 0)) {
            return 'Đặt phòng '.$booking->booking_code.' chưa phát sinh thanh toán nên không có khoản tiền cần hoàn.';
        }

        // A4 / QĐ05: huỷ muộn, toàn bộ số đã trả bị giữ theo chính sách.
        if ((float) $cancellation->refund_amount <= 0) {
            return 'Khách hàng không đủ điều kiện hoàn tiền: số tiền được hoàn là 0 VND (khách hủy muộn, khách sạn giữ lại '
                .self::money((float) $cancellation->forfeited_amount).' theo chính sách hủy).';
        }

        if ($cancellation->refund_completed || $cancellation->remainingRefund() <= 0) {
            return 'Đặt phòng '.$booking->booking_code.' đã được hoàn tiền đầy đủ.';
        }

        return null;
    }

    /**
     * Các khoản khách đã trả có thể chọn để hoàn (QĐ09):
     *   - "tx:ID"      giao dịch thu tiền thành công còn phần chưa hoàn;
     *   - "payment:ID" khoản khách đã gửi minh chứng chuyển khoản nhưng chưa được duyệt trước khi huỷ.
     *
     * @return Collection<int, array{key: string, label: string, amount: float, refundable: float}>
     */
    public function sources(Booking $booking): Collection
    {
        $transactions = $booking->transactions()
            ->where('status', PaymentTransaction::STATUS_SUCCESS)
            ->oldest('recorded_at')
            ->get()
            ->map(fn (PaymentTransaction $transaction) => [
                'key' => 'tx:'.$transaction->id,
                'label' => $transaction->transaction_code.' · '.$transaction->methodLabel()
                    .' · '.$transaction->recorded_at->format('d/m/Y H:i'),
                'amount' => (float) $transaction->amount,
                'refundable' => $transaction->refundableAmount(),
            ]);

        $pendingProofs = $booking->payments()
            ->where('status', PaymentStatus::Pending->value)
            ->whereDoesntHave('transactions')
            ->get()
            ->map(fn ($payment) => [
                'key' => 'payment:'.$payment->id,
                'label' => 'Minh chứng chuyển khoản '.$payment->transaction_code.' (chưa duyệt trước khi hủy)',
                'amount' => (float) $payment->deposit_amount,
                'refundable' => (float) $payment->deposit_amount,
            ]);

        return $transactions->concat($pendingProofs)
            ->filter(fn (array $source) => $source['refundable'] > 0)
            ->values();
    }

    /**
     * Bước 10-11: ghi nhận MỘT lần hoàn tiền đã thực hiện thực tế (QĐ08).
     *
     * @param  array{source: string, amount: int|float, method: string, reference_code?: ?string, bank_name?: ?string, bank_account_number?: ?string, bank_account_name?: ?string, note?: ?string, idempotency_key: string}  $data
     *
     * @throws RefundRejectedException
     */
    public function record(Booking $booking, array $data, User $staff): RefundTransaction
    {
        // Transaction: lỗi ở bất kỳ bước nào thì không có gì được lưu, trạng thái hoàn tiền giữ nguyên (A9).
        return DB::transaction(function () use ($booking, $data, $staff) {
            // Khoá phiếu huỷ: hai lễ tân cùng bấm hoàn cho một phiếu thì người sau phải chờ
            // và thấy số đã hoàn mới nhất -> không hoàn trùng (QĐ11).
            $booking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $cancellation = BookingCancellation::query()->where('booking_id', $booking->id)->lockForUpdate()->first();

            if ($reason = $this->blockReason($booking, $cancellation)) {
                throw new RefundRejectedException($reason);
            }

            // QĐ12: vượt hạn mức của lễ tân -> phải được chủ khách sạn duyệt trước.
            if (! $staff->isHost() && $cancellation->needsOwnerApproval()) {
                throw new RefundRejectedException('Khoản hoàn '.self::money((float) $cancellation->refund_amount)
                    .' vượt hạn mức lễ tân được xử lý ('.self::money((float) config('hotel.refund_approval_threshold')).'). '
                    .'Vui lòng chuyển chủ khách sạn xác nhận trước khi hoàn tiền.');
            }

            $amount = round((float) $data['amount'], 2);
            $remaining = $cancellation->remainingRefund();

            // A6 / QĐ03
            if ($amount > $remaining) {
                throw new RefundRejectedException('Số tiền hoàn không hợp lệ: theo chính sách hủy, khách chỉ còn được hoàn tối đa '
                    .self::money($remaining).'. Vui lòng kiểm tra lại.', 'amount');
            }

            $transaction = $this->resolveSource($booking, (string) $data['source'], $staff);

            // QĐ11: không hoàn nhiều hơn số đã thu của chính giao dịch đó.
            if ($amount > $transaction->refundableAmount()) {
                throw new RefundRejectedException('Số tiền hoàn vượt quá phần chưa hoàn của giao dịch '.$transaction->transaction_code
                    .' (tối đa '.self::money($transaction->refundableAmount()).'). Vui lòng kiểm tra lại.', 'amount');
            }

            $banking = $data['method'] === PaymentTransaction::METHOD_BANKING;

            $refund = RefundTransaction::create([
                'refund_code' => RefundTransaction::generateCode(),
                'booking_cancellation_id' => $cancellation->id,
                'booking_id' => $booking->id,
                'payment_transaction_id' => $transaction->id,
                'amount' => $amount,
                'method' => $data['method'],
                'reference_code' => $banking ? ($data['reference_code'] ?? null) : null,
                'bank_name' => $banking ? $data['bank_name'] : null,
                'bank_account_number' => $banking ? $data['bank_account_number'] : null,
                'bank_account_name' => $banking ? $data['bank_account_name'] : null,
                'status' => RefundTransaction::STATUS_COMPLETED,
                'note' => $data['note'] ?? null,
                'idempotency_key' => $data['idempotency_key'],
                'refunded_by_user_id' => $staff->id,
                'refunded_at' => now(),
            ]);

            // Giao dịch thu đã được hoàn hết -> đánh dấu "Đã hoàn tiền" (không còn tính vào "đã thanh toán").
            if ($transaction->refundableAmount() <= 0) {
                $transaction->update(['status' => PaymentTransaction::STATUS_REFUNDED]);

                $payment = $transaction->payment;

                if ($payment && ! $payment->transactions()->where('status', PaymentTransaction::STATUS_SUCCESS)->exists()) {
                    $payment->update(['status' => PaymentStatus::Refunded->value]);
                }
            }

            $updates = [];

            // Lưu lại tài khoản nhận tiền nếu phiếu huỷ chưa có (khách tại quầy đọc số tài khoản cho lễ tân).
            if ($banking && blank($cancellation->bank_account_number)) {
                $updates += [
                    'bank_name' => $data['bank_name'],
                    'bank_account_number' => $data['bank_account_number'],
                    'bank_account_name' => $data['bank_account_name'],
                    'refund_info_submitted_at' => now(),
                ];
            }

            // Bước 11: hoàn đủ số được hoàn -> trạng thái hoàn tiền "Đã hoàn tiền".
            if ($cancellation->remainingRefund() <= 0) {
                $updates += [
                    'refund_completed' => true,
                    'refund_completed_at' => now(),
                    'refund_transaction_code' => $refund->reference_code ?? $refund->refund_code,
                ];
            }

            if ($updates) {
                $cancellation->update($updates);
            }

            return $refund;
        });
    }

    /** Tìm giao dịch thu tiền ban đầu từ lựa chọn trên form (QĐ09). */
    private function resolveSource(Booking $booking, string $source, User $staff): PaymentTransaction
    {
        [$type, $id] = array_pad(explode(':', $source, 2), 2, null);

        if ($type === 'tx') {
            $transaction = $booking->transactions()
                ->whereKey((int) $id)
                ->where('status', PaymentTransaction::STATUS_SUCCESS)
                ->lockForUpdate()
                ->first();

            if ($transaction) {
                return $transaction;
            }
        }

        if ($type === 'payment') {
            $payment = $booking->payments()
                ->whereKey((int) $id)
                ->where('status', PaymentStatus::Pending->value)
                ->whereDoesntHave('transactions')
                ->lockForUpdate()
                ->first();

            if ($payment) {
                // Khách đã chuyển khoản (có minh chứng) nhưng phiếu bị huỷ trước khi duyệt:
                // lễ tân hoàn tiền tức là đã xác nhận có nhận khoản này -> ghi vào sổ thu trước,
                // để lần hoàn liên kết được với giao dịch thu ban đầu.
                $payment->forceFill(['status' => PaymentStatus::Paid->value, 'paid_at' => $payment->paid_at ?? now()])
                    ->saveQuietly(); // không chạy hook tự tạo giao dịch của Payment (tạo ngay bên dưới)

                return $payment->transactions()->create([
                    'transaction_code' => PaymentTransaction::generateCode(),
                    'booking_id' => $booking->id,
                    'amount' => $payment->deposit_amount,
                    'method' => PaymentTransaction::METHOD_BANKING,
                    'status' => PaymentTransaction::STATUS_SUCCESS,
                    'note' => 'Ghi nhận khoản chuyển khoản theo minh chứng '.$payment->transaction_code.' khi xử lý hoàn tiền.',
                    'recorded_by_user_id' => $staff->id,
                    'recorded_at' => now(),
                ]);
            }
        }

        throw new RefundRejectedException('Giao dịch thanh toán đã chọn không thuộc đặt phòng này hoặc đã được hoàn tiền. Vui lòng chọn lại.', 'source');
    }
}
