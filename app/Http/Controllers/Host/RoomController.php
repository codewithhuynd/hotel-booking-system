<?php

namespace App\Http\Controllers\Host;

use App\Enums\BookingStatus;
use App\Enums\RoomStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\RoomRequest;
use App\Models\Room;

/**
 * Host quản lý phòng: thêm, sửa, xoá và mở lại phòng sau khi dọn / bảo trì.
 * Dữ liệu form được kiểm tra trong App\Http\Requests\RoomRequest.
 */
class RoomController extends Controller
{
    public function index()
    {
        $rooms = Room::latest()->get();

        return view('host.rooms.index', compact('rooms'));
    }

    public function create()
    {
        return view('host.rooms.create');
    }

    public function store(RoomRequest $request)
    {
        Room::create($request->validated());

        return redirect()->route('host.rooms.index')
            ->with('success', 'Đã thêm phòng mới.');
    }

    public function edit(Room $room)
    {
        return view('host.rooms.edit', compact('room'));
    }

    public function update(RoomRequest $request, Room $room)
    {
        $validated = $request->validated();
        $newStatus = $validated['status'];

        // Phòng đang có khách chỉ được chuyển sang "Đang dọn" (tức là khách đã trả phòng).
        // Đổi sang trạng thái khác khi khách còn ở sẽ làm lệch dữ liệu với booking.
        if ($room->status === RoomStatus::Occupied->value && $newStatus !== RoomStatus::Cleaning->value) {
            $hasGuestStaying = $room->bookings()
                ->whereIn('status', [BookingStatus::Confirmed->value, BookingStatus::CheckedIn->value])
                ->exists();

            if ($hasGuestStaying) {
                return back()->withErrors('Không thể thay đổi trạng thái phòng khi đang có đặt phòng đã xác nhận hoặc khách đang lưu trú.');
            }
        }

        // Chỉ cảnh báo (vẫn cho lưu) nếu host tự chuyển phòng sang "Có khách" trong khi có booking sắp tới.
        if ($newStatus === RoomStatus::Occupied->value) {
            $hasUpcomingBooking = $room->bookings()
                ->where('status', BookingStatus::Confirmed->value)
                ->where('check_in_date', '>', now())
                ->exists();

            if ($hasUpcomingBooking) {
                session()->flash('warning', 'Phòng này có booking sắp tới. Hãy chắc chắn bạn muốn chuyển phòng sang trạng thái "Có khách".');
            }
        }

        $room->update($validated);

        return redirect()->route('host.rooms.index')
            ->with('success', 'Đã cập nhật thông tin phòng.');
    }

    /** Dọn xong hoặc bảo trì xong → mở phòng cho khách đặt lại. */
    public function markAvailable(Room $room)
    {
        if (! in_array($room->status, [RoomStatus::Cleaning->value, RoomStatus::Maintenance->value], true)) {
            return back()->with('error', 'Chỉ có thể mở phòng đang dọn hoặc bảo trì.');
        }

        $room->update(['status' => RoomStatus::Available->value]);

        return redirect()->route('host.rooms.index')->with('success', 'Phòng đã sẵn sàng phục vụ.');
    }

    /** Xoá mềm phòng (SoftDeletes). Không cho xoá khi còn booking chưa kết thúc. */
    public function destroy(Room $room)
    {
        $hasActiveBookings = $room->bookings()
            ->whereIn('status', BookingStatus::activeValues())
            ->exists();

        if ($hasActiveBookings) {
            return back()->withErrors('Không thể xóa phòng vì đang có đặt phòng chưa hoàn tất.');
        }

        $room->delete();

        return redirect()->route('host.rooms.index')
            ->with('success', 'Đã xoá phòng.');
    }
}
