<?php

namespace App\Http\Controllers\Host;

use App\Enums\BookingStatus;
use App\Enums\RoomStatus;
use App\Exceptions\RoomStatusRejectedException;
use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Services\RoomStatusService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * UC13 - Quản lý trạng thái phòng: lễ tân theo dõi tình trạng các phòng và cập nhật
 * Còn trống / Có khách / Đang dọn / Bảo trì mà không mâu thuẫn với lưu trú và lịch đặt phòng.
 */
class RoomStatusController extends Controller
{
    /** Bước 1-3: danh sách phòng cùng trạng thái hiện tại, tìm theo mã / tên, lọc theo trạng thái. */
    public function index(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(RoomStatus::values())],
        ]);

        $keyword = trim((string) ($filters['q'] ?? ''));

        // Gõ đúng mã phòng -> mở thẳng trang cập nhật của phòng đó.
        if ($keyword !== '' && $exact = Room::where('room_code', $keyword)->first()) {
            return redirect()->route('host.room-status.show', $exact);
        }

        $rooms = Room::query()
            ->with(['statusChangedBy', 'bookings' => fn ($query) => $query
                ->whereIn('status', [BookingStatus::CheckedIn->value, BookingStatus::Confirmed->value, BookingStatus::AwaitingDeposit->value, BookingStatus::Pending->value])
                ->whereDate('check_out_date', '>=', today())
                ->orderBy('check_in_date')
                ->with('user')])
            ->when($keyword !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('room_code', 'like', '%'.$keyword.'%')
                ->orWhere('room_name', 'like', '%'.$keyword.'%')))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->orderBy('room_code')
            ->get();

        // QĐ01 / QĐ02: số phòng theo từng trạng thái.
        $counts = Room::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        // A2: không tìm thấy phòng.
        $notFoundMessage = $rooms->isEmpty() && $keyword !== ''
            ? 'Không tìm thấy phòng có mã hoặc tên "'.$keyword.'". Phòng không tồn tại.'
            : null;

        return view('host.room-status.index', compact('rooms', 'counts', 'notFoundMessage'));
    }

    /** Bước 4-5: thông tin phòng, khách đang ở, lịch đặt sắp tới, chọn trạng thái mới và lịch sử. */
    public function show(Room $room)
    {
        $room->load(['statusChangedBy', 'statusLogs' => fn ($query) => $query->with(['changedBy', 'booking'])->limit(20)]);

        $options = collect(RoomStatus::cases())->map(fn (RoomStatus $status) => [
            'value' => $status->value,
            'label' => $status->label(),
            'current' => $status->value === $room->status,
            // Bước 6 làm sẵn: trạng thái nào không chọn được thì hiện luôn lý do.
            'problem' => $status->value === $room->status ? null : $room->statusChangeProblem($status->value),
        ]);

        return view('host.room-status.show', [
            'room' => $room,
            'options' => $options,
            'currentStay' => $room->currentStay()?->load('user'),
            'upcoming' => $room->upcomingBookings()->load('user'),
        ]);
    }

    /** Bước 6-9: kiểm tra, lưu trạng thái mới và báo kết quả. A6: bấm "Hủy" -> không gửi form. */
    public function update(Request $request, Room $room, RoomStatusService $statuses)
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(RoomStatus::values())],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'status.required' => 'Vui lòng chọn trạng thái mới cho phòng.',
            'status.in' => 'Trạng thái mới không hợp lệ. Vui lòng chọn lại: Còn trống, Có khách, Đang dọn hoặc Bảo trì.',
            'note.max' => 'Ghi chú không được vượt quá 255 ký tự.',
        ]);

        $from = $room->statusLabel();

        try {
            $room = $statuses->change($room, $validated['status'], $validated['note'] ?? null);
        } catch (RoomStatusRejectedException $exception) {
            return back()->withInput()->withErrors(['status' => $exception->getMessage()]);
        } catch (\Throwable $exception) {
            // A7: transaction bị huỷ -> trạng thái phòng giữ nguyên.
            Log::error('Cập nhật trạng thái phòng thất bại.', ['room_id' => $room->id, 'staff_id' => Auth::id(), 'exception' => $exception]);

            return back()->withInput()->withErrors(['status' => 'Cập nhật trạng thái phòng thất bại do lỗi hệ thống. Phòng vẫn giữ trạng thái "'.$from.'", vui lòng thử lại.']);
        }

        // Bước 9
        return redirect()->route('host.room-status.show', $room)
            ->with('success', 'Đã cập nhật phòng '.$room->room_code.': "'.$from.'" → "'.$room->statusLabel().'" lúc '
                .$room->status_changed_at->format('H:i d/m/Y').' bởi '.Auth::user()->full_name.'.');
    }
}
