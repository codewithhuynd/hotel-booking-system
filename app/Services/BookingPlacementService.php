<?php

namespace App\Services;

use App\Exceptions\RoomUnavailableException;
use App\Models\Booking;
use App\Models\Room;
use App\Support\BookingQuote;
use Illuminate\Support\Facades\DB;

/**
 * Tạo phiếu đặt phòng an toàn, dùng chung cho:
 *   - UC06: khách tự đặt trên website;
 *   - UC07: lễ tân nhập đơn tại quầy / qua điện thoại.
 *
 * Gom vào một chỗ để cả hai kênh luôn kiểm tra trùng lịch và tính tiền GIỐNG HỆT nhau.
 */
class BookingPlacementService
{
    /**
     * @param  array{check_in_date: string, check_out_date: string, guest_count: int, contact_name: string, contact_phone: string, contact_email: ?string, note?: ?string}  $data
     * @param  array<string, mixed>  $attributes  Cột riêng của từng kênh: user_id, source, created_by_user_id, status...
     * @param  (callable(Booking): void)|null  $afterCreate  Việc cần làm thêm trong CÙNG transaction (ví dụ tạo khoản cọc).
     *
     * @throws RoomUnavailableException Phòng bảo trì hoặc vừa bị người khác đặt mất.
     */
    public function place(Room $room, array $data, array $attributes = [], ?callable $afterCreate = null): Booking
    {
        // Transaction: nếu bất kỳ bước nào lỗi, CSDL huỷ toàn bộ -> không có đơn dở dang (A7).
        return DB::transaction(function () use ($room, $data, $attributes, $afterCreate) {
            // Khoá dòng phòng (lockForUpdate) rồi mới kiểm tra: 2 người bấm xác nhận cùng lúc
            // thì người sau phải chờ người trước xong, và sẽ thấy phòng đã bị đặt (QĐ04).
            $room = Room::query()->whereKey($room->id)->lockForUpdate()->firstOrFail();

            if ($reason = $room->unavailableReason($data['check_in_date'], $data['check_out_date'])) {
                throw new RoomUnavailableException($reason);
            }

            // QĐ06: giá và tiền cọc tính lại từ CSDL, không tin số liệu gửi lên từ trình duyệt.
            $quote = BookingQuote::make($room, $data['check_in_date'], $data['check_out_date']);

            $booking = Booking::create(array_merge([
                'booking_code' => Booking::generateCode(), // QĐ07: mã duy nhất
                'source' => Booking::SOURCE_ONLINE,
                'room_id' => $room->id,
                'check_in_date' => $data['check_in_date'],
                'check_out_date' => $data['check_out_date'],
                'guest_count' => $data['guest_count'],
                'contact_name' => $data['contact_name'],
                'contact_phone' => $data['contact_phone'],
                'contact_email' => $data['contact_email'] ?? null,
                'room_price' => $quote->roomPrice,
                'total_price' => $quote->totalPrice,
                'deposit_amount' => $quote->depositAmount,
                'note' => $data['note'] ?? null,
                'booked_at' => now(),
            ], $attributes));

            if ($afterCreate) {
                $afterCreate($booking);
            }

            return $booking;
        });
    }
}
