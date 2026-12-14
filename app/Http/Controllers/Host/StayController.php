<?php

namespace App\Http\Controllers\Host;

use App\Enums\BookingStatus;
use App\Exceptions\StayInfoRejectedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateStayInfoRequest;
use App\Models\Booking;
use App\Models\StayGuest;
use App\Services\StayInfoService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * UC16 - Quản lý thông tin lưu trú của khách: lễ tân xem và cập nhật thông tin khách đang ở
 * (người đứng tên và người đi cùng) sau khi đã check-in.
 */
class StayController extends Controller
{
    /** Bước 1-2: danh sách khách đang lưu trú. */
    public function index(Request $request)
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $keyword = trim((string) ($filters['q'] ?? ''));

        if (preg_match('/^BK-[A-Z0-9]{4,}$/i', $keyword)) {
            if ($exact = Booking::where('booking_code', strtoupper($keyword))->first()) {
                return redirect()->route('host.stays.show', $exact);
            }
        }

        $bookings = Booking::query()
            ->with(['room', 'user', 'primaryStayGuest'])
            ->withCount('stayGuests')
            ->where('status', BookingStatus::CheckedIn->value)
            ->when($keyword !== '', function (Builder $query) use ($keyword) {
                $like = '%'.$keyword.'%';

                $query->where(fn (Builder $query) => $query->where('booking_code', 'like', $like)
                    ->orWhere('contact_name', 'like', $like)
                    ->orWhere('contact_phone', 'like', $like)
                    ->orWhereHas('room', fn ($room) => $room->where('room_code', 'like', $like))
                    ->orWhereHas('stayGuests', fn ($guest) => $guest->where('full_name', 'like', $like)));
            })
            ->orderBy('check_out_date')
            ->get();

        // E2
        $notFoundMessage = $bookings->isEmpty() && $keyword !== ''
            ? 'Không tìm thấy thông tin lưu trú phù hợp với "'.$keyword.'".'
            : null;

        return view('host.stays.index', compact('bookings', 'notFoundMessage'));
    }

    /** Bước 3-4: thông tin đặt phòng, khách, phòng đang ở, thời gian lưu trú và lịch sử cập nhật. */
    public function show(Booking $booking)
    {
        if ($redirect = $this->notStayingYet($booking)) {
            return $redirect;
        }

        $booking->load(['room', 'user', 'checkedInBy', 'stayGuests', 'stayInfoLogs.changedBy']);

        return view('host.stays.show', [
            'booking' => $booking,
            'blockReason' => $booking->stayInfoUpdateBlockReason(),
        ]);
    }

    /** Bước 5-6: biểu mẫu chỉnh sửa. */
    public function edit(Booking $booking)
    {
        if ($redirect = $this->notStayingYet($booking)) {
            return $redirect;
        }

        // QĐ02: đã trả phòng thì chỉ xem.
        if ($reason = $booking->stayInfoUpdateBlockReason()) {
            return redirect()->route('host.stays.show', $booking)->with('error', $reason);
        }

        $booking->load(['room', 'stayGuests']);

        return view('host.stays.edit', [
            'booking' => $booking,
            'primary' => $booking->stayGuests->firstWhere('is_primary', true),
            'companions' => $booking->stayGuests->where('is_primary', false)->values(),
        ]);
    }

    /** Bước 8-10. E6: bấm "Hủy" -> không gửi form, dữ liệu cũ giữ nguyên. */
    public function update(Request $request, Booking $booking, StayInfoService $stays)
    {
        if ($reason = $booking->stayInfoUpdateBlockReason()) {
            return redirect()->route('host.stays.show', $booking)->with('error', $reason);
        }

        $validated = app(UpdateStayInfoRequest::class)->validated();

        try {
            $log = $stays->update($booking, $validated, Auth::user());
        } catch (StayInfoRejectedException $exception) {
            return back()->withInput()->withErrors(['stay' => $exception->getMessage()]);
        } catch (\Throwable $exception) {
            // E7: transaction bị huỷ -> dữ liệu hiện tại giữ nguyên.
            Log::error('Cập nhật thông tin lưu trú thất bại.', ['booking_id' => $booking->id, 'staff_id' => Auth::id(), 'exception' => $exception]);

            return back()->withInput()->withErrors(['stay' => 'Cập nhật thông tin lưu trú thất bại do lỗi hệ thống. Dữ liệu hiện tại chưa thay đổi, vui lòng thử lại.']);
        }

        return redirect()->route('host.stays.show', $booking)->with('success', $log
            ? 'Đã cập nhật thông tin lưu trú của đặt phòng '.$booking->booking_code.': '.$log->summary
            : 'Không có thông tin nào thay đổi.');
    }

    /** E2 / E3: chưa check-in thì chưa có hồ sơ lưu trú. */
    private function notStayingYet(Booking $booking)
    {
        if (! $booking->checked_in_at && ! StayGuest::where('booking_id', $booking->id)->exists()) {
            return redirect()->route('host.stays.index')->with('error', $booking->stayInfoUpdateBlockReason()
                ?? 'Không tìm thấy thông tin lưu trú của đặt phòng '.$booking->booking_code.'.');
        }

        return null;
    }
}
