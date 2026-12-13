<?php

namespace App\Enums;

/**
 * Trạng thái hiện tại của phòng (cột rooms.status).
 * Khác với lịch đặt phòng: trạng thái này cho biết tình trạng phòng "ngay lúc này".
 */
enum RoomStatus: string
{
    case Available = 'available';     // Phòng trống, sẵn sàng đón khách
    case Occupied = 'occupied';       // Đang có khách ở (sau khi check-in)
    case Cleaning = 'cleaning';       // Đang dọn sau khi khách check-out
    case Maintenance = 'maintenance'; // Bảo trì: ẩn khỏi trang khách, không nhận đặt

    public function label(): string
    {
        return match ($this) {
            self::Available => 'Còn trống',
            self::Occupied => 'Có khách',
            self::Cleaning => 'Đang dọn',
            self::Maintenance => 'Bảo trì',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
