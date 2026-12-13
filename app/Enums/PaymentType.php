<?php

namespace App\Enums;

/**
 * Loại khoản thanh toán của một booking (cột payments.type).
 * Mỗi booking có tối đa một khoản cọc và một khoản thanh toán cuối.
 */
enum PaymentType: string
{
    case Deposit = 'deposit'; // Tiền cọc, tạo khi host duyệt booking
    case Final = 'final';     // Phần còn lại, tạo khi khách check-out

    public function label(): string
    {
        return match ($this) {
            self::Deposit => 'Đặt cọc',
            self::Final => 'Thanh toán cuối',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $type) => [$type->value => $type->label()])
            ->all();
    }
}
