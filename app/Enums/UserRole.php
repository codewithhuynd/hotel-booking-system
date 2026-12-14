<?php

namespace App\Enums;

/**
 * Vai trò của tài khoản (cột users.role).
 *
 * - Host (chủ khách sạn): toàn quyền, kế thừa mọi quyền của lễ tân.
 * - Receptionist (lễ tân): vận hành hằng ngày (booking, thanh toán, liên hệ).
 * - Guest (khách hàng): đặt phòng.
 *
 * Host và lễ tân gọi chung là "nhân viên" (staff), cùng làm việc ở khu vực /host.
 */
enum UserRole: string
{
    case Host = 'host';
    case Receptionist = 'receptionist';
    case Guest = 'guest';

    public function label(): string
    {
        return match ($this) {
            self::Host => 'Chủ khách sạn',
            self::Receptionist => 'Lễ tân',
            self::Guest => 'Khách hàng',
        };
    }

    /** Mảng [giá trị => nhãn] để hiển thị trong ô chọn / bộ lọc. */
    public static function options(): array
    {
        return array_column(
            array_map(fn (self $role) => ['value' => $role->value, 'label' => $role->label()], self::cases()),
            'label',
            'value',
        );
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** Các vai trò được vào khu vực quản trị /host. */
    public static function staffValues(): array
    {
        return [self::Host->value, self::Receptionist->value];
    }

    public static function labelOf(?string $value): string
    {
        return self::tryFrom((string) $value)?->label() ?? 'Không xác định';
    }
}
