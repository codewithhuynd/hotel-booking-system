<?php

namespace App\Services;

use App\Exceptions\RoomStatusRejectedException;
use App\Models\Room;
use App\Models\RoomStatusLog;
use Illuminate\Support\Facades\DB;

/**
 * UC13 - Cập nhật trạng thái phòng (bước 6-8), dùng chung cho trang quản lý trạng thái,
 * nút "Đánh dấu sẵn sàng" và form sửa phòng của chủ khách sạn.
 */
class RoomStatusService
{
    /**
     * @throws RoomStatusRejectedException
     */
    public function change(Room $room, string $status, ?string $note = null, string $source = RoomStatusLog::SOURCE_MANUAL): Room
    {
        // Transaction: lỗi ở bất kỳ bước nào thì trạng thái phòng giữ nguyên như trước (A7).
        return DB::transaction(function () use ($room, $status, $note, $source) {
            // Khoá dòng phòng rồi kiểm tra lại: tránh trường hợp lễ tân chuyển "Bảo trì"
            // đúng lúc người khác đang check-in khách vào phòng này.
            $room = Room::query()->whereKey($room->id)->lockForUpdate()->firstOrFail();

            if ($problem = $room->statusChangeProblem($status)) {
                throw new RoomStatusRejectedException($problem);
            }

            $room->changeStatus($status, ['source' => $source, 'note' => $note]); // bước 8 + QĐ08

            return $room;
        });
    }
}
