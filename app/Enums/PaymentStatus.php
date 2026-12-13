<?php

namespace App\Enums;

/**
 * Trạng thái của một khoản thanh toán (cột payments.status).
 *
 *   Unpaid       → chưa thanh toán
 *   Pending      → khách đã gửi minh chứng chuyển khoản, chờ host kiểm tra
 *   PendingCash  → khách chọn trả tiền mặt, chờ host thu tiền
 *   Paid         → host đã xác nhận nhận tiền
 *   Expired      → quá hạn thanh toán hoặc booking bị huỷ khi chưa trả
 *   Refunded     → đã hoàn tiền cho khách
 */
enum PaymentStatus: string
{
    case Unpaid = 'unpaid';
    case Pending = 'pending';
    case PendingCash = 'pending_cash';
    case CashOnArrival = 'cash_on_arrival';
    case Paid = 'paid';
    case Expired = 'expired';
    case Refunded = 'refunded';

    public function label(): string
    {
        return match ($this) {
            self::Unpaid => 'Chưa thanh toán',
            self::Pending => 'Chờ xác nhận',
            self::PendingCash => 'Chờ thanh toán tiền mặt',
            self::CashOnArrival => 'Thanh toán khi nhận phòng',
            self::Paid => 'Đã thanh toán',
            self::Expired => 'Hết hạn',
            self::Refunded => 'Đã hoàn tiền',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $status) => [$status->value => $status->label()])
            ->all();
    }

    public static function labelOf(?string $value): string
    {
        return self::tryFrom((string) $value)?->label() ?? 'Không xác định';
    }

    /**
     * Khách đã chuyển tiền (đang chờ xác nhận hoặc đã xác nhận):
     * nếu booking bị huỷ thì có thể phải hoàn tiền.
     *
     * @return list<string>
     */
    public static function transferredValues(): array
    {
        return [self::Pending->value, self::Paid->value];
    }

    /**
     * Khách vẫn còn được gửi / gửi lại minh chứng thanh toán.
     *
     * @return list<string>
     */
    public static function awaitingProofValues(): array
    {
        return [self::Unpaid->value, self::Pending->value, self::PendingCash->value];
    }
}
