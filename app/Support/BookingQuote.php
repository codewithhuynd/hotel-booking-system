<?php

namespace App\Support;

use App\Models\Room;
use Illuminate\Support\Carbon;

/**
 * UC06 bước 7 - Tính chi phí một lần đặt phòng.
 * Dùng chung cho trang xem lại (bước 8) và lúc tạo đơn (bước 10) để hai nơi luôn ra cùng một con số.
 */
final class BookingQuote
{
    private function __construct(
        public readonly int $nights,
        public readonly float $roomPrice,
        public readonly float $totalPrice,
        public readonly float $depositPercent,
        public readonly float $depositAmount,
    ) {}

    public static function make(Room $room, string $checkIn, string $checkOut): self
    {
        $nights = (int) Carbon::parse($checkIn)->diffInDays(Carbon::parse($checkOut));

        // QĐ06 (UC04): giá lấy từ CSDL lúc tính, không tin giá gửi lên từ trình duyệt.
        $roomPrice = (float) $room->price;
        $totalPrice = $roomPrice * $nights;

        // QĐ06: tỷ lệ cọc do khách sạn cấu hình (Cài đặt khách sạn), làm tròn tới đồng.
        $depositPercent = (float) getSetting('deposit_percent', 30);
        $depositAmount = round($totalPrice * $depositPercent / 100);

        return new self($nights, $roomPrice, $totalPrice, $depositPercent, $depositAmount);
    }

    /** Số tiền còn lại thanh toán sau khi trả phòng. */
    public function remainingAmount(): float
    {
        return $this->totalPrice - $this->depositAmount;
    }
}
