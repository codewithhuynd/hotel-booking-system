<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\CancellationRejectedException;
use App\Models\Booking;
use App\Models\BookingCancellation;
use Illuminate\Support\Facades\DB;

/**
 * UC11 - Huỷ đặt phòng, dùng chung cho khách (tự huỷ) và lễ tân / chủ khách sạn.
 *
 * Bước 8-9: kiểm tra trạng thái (A4, A5) rồi chuyển "Đã hủy" (QĐ05), lưu lý do, thời gian,
 * người thực hiện (QĐ06) và số tiền phải hoàn / được giữ theo chính sách (QĐ07).
 * Việc chuyển tiền hoàn cho khách làm riêng ở UC12 (QĐ08).
 * QĐ09: phiếu "Đã hủy" không còn được tính khi kiểm tra trùng lịch (Booking::scopeOverlapping),
 * nên phòng tự được giải phóng cho khoảng ngày đó.
 */
class BookingCancellationService
{
    /**
     * @param  bool  $byHotel  Chính sách tiền: true = khách sạn chịu (hoàn toàn bộ), false = theo chính sách khách huỷ (QĐ07).
     * @param  int|null  $userId  Người bấm huỷ; null khi HỆ THỐNG tự huỷ ($system = true).
     * @param  array{bank_name?: string, bank_account_number?: string, bank_account_name?: string}|null  $bank  Tài khoản nhận hoàn tiền (khách tự huỷ).
     * @param  bool  $system  Hệ thống tự huỷ (quá hạn cọc / quá hạn xác nhận / khách không đến): chưa có tài khoản
     *                        nhận tiền cũng được, khách bổ sung sau ở trang chi tiết đặt phòng.
     *
     * @throws CancellationRejectedException
     */
    public function cancel(Booking $booking, bool $byHotel, ?int $userId, string $reason, ?array $bank = null, bool $system = false): BookingCancellation
    {
        // Transaction: lỗi ở bất kỳ bước nào thì trạng thái phiếu giữ nguyên như trước (A8).
        return DB::transaction(function () use ($booking, $byHotel, $userId, $reason, $bank, $system) {
            // Khoá dòng phiếu rồi đọc lại: khách bấm huỷ đúng lúc lễ tân xác nhận / check-in
            // thì thao tác sau phải chờ và thấy trạng thái mới nhất.
            $booking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($blockReason = $booking->cancellationBlockReason()) {
                throw new CancellationRejectedException($blockReason);
            }

            $settlement = $booking->cancellationSettlement($byHotel);
            $hasBank = filled($bank['bank_account_number'] ?? null);

            if (! $system && ! $byHotel && $settlement['refund'] > 0 && ! $hasBank) {
                throw new CancellationRejectedException('Vui lòng nhập thông tin tài khoản để nhận hoàn tiền.');
            }

            $cancellation = BookingCancellation::create([
                'booking_id' => $booking->id,
                'cancelled_by_user_id' => $userId,
                'cancelled_by_type' => match (true) {
                    $system => BookingCancellation::BY_SYSTEM,
                    $byHotel => BookingCancellation::BY_HOST,
                    default => BookingCancellation::BY_GUEST,
                },
                'reason' => $settlement['forfeited'] > 0
                    ? $reason.' [Huỷ muộn: không hoàn cọc theo chính sách]'
                    : $reason,
                'refund_amount' => $settlement['refund'],
                'forfeited_amount' => $settlement['forfeited'],
                'bank_name' => $hasBank ? $bank['bank_name'] : null,
                'bank_account_number' => $hasBank ? $bank['bank_account_number'] : null,
                'bank_account_name' => $hasBank ? $bank['bank_account_name'] : null,
                'refund_info_submitted_at' => $hasBank ? now() : null,
                // Không có gì phải hoàn thì coi như đã xong phần hoàn tiền.
                'refund_completed' => $settlement['refund'] <= 0,
                'cancelled_at' => now(),
            ]);

            $booking->update(['status' => BookingStatus::Cancelled->value]); // QĐ05

            // Các khoản khách chưa trả (hoặc mới hẹn trả tiền mặt) thì không cần trả nữa.
            $booking->payments()
                ->whereIn('status', [PaymentStatus::Unpaid->value, PaymentStatus::PendingCash->value])
                ->update(['status' => PaymentStatus::Expired->value]);

            return $cancellation;
        });
    }
}
