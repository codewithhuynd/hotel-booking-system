<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\RoomStatus;
use App\Exceptions\CheckInRejectedException;
use App\Models\Booking;
use App\Models\Room;
use App\Models\RoomStatusLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * UC15 bước 8-11: kiểm tra lại điều kiện, lưu hồ sơ khách lưu trú, chuyển đặt phòng sang
 * "Đang lưu trú" và phòng sang "Có khách" (QĐ09) trong cùng một transaction.
 */
class CheckInService
{
    /**
     * @param  array{full_name: string, date_of_birth: string, document_type: string, document_number: string, nationality: string, phone?: ?string, email?: ?string}  $guest
     *
     * @throws CheckInRejectedException
     */
    public function checkIn(Booking $booking, array $guest, User $staff): Booking
    {
        // Lỗi ở bất kỳ bước nào thì không có gì được lưu, đặt phòng và phòng giữ nguyên (A10).
        return DB::transaction(function () use ($booking, $guest, $staff) {
            // Khoá phiếu và phòng: tránh hai lễ tân cùng check-in, hoặc một người đổi phòng sang "Bảo trì"
            // đúng lúc đang làm thủ tục.
            $booking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();
            Room::query()->whereKey($booking->room_id)->lockForUpdate()->first();

            if ($problems = $booking->checkInProblems()) {
                throw new CheckInRejectedException($problems[0][1]);
            }

            // Bước 10 / QĐ05 / QĐ06: số giấy tờ được mã hoá khi lưu.
            $booking->stayGuests()->create([
                'full_name' => $guest['full_name'],
                'date_of_birth' => $guest['date_of_birth'],
                'document_type' => $guest['document_type'],
                'document_number' => $guest['document_number'],
                'document_last4' => substr($guest['document_number'], -4),
                'nationality' => $guest['nationality'],
                'phone' => $guest['phone'] ?? null,
                'email' => $guest['email'] ?? null,
                'is_primary' => true,
                'recorded_by_user_id' => $staff->id,
            ]);

            // Bước 11 / QĐ09 / QĐ10
            $booking->update([
                'status' => BookingStatus::CheckedIn->value,
                'checked_in_at' => now(),
                'checked_in_by_user_id' => $staff->id,
            ]);

            $booking->room->changeStatus(RoomStatus::Occupied, ['source' => RoomStatusLog::SOURCE_CHECK_IN, 'booking_id' => $booking->id]);

            return $booking;
        });
    }
}
