<?php

namespace App\Http\Controllers\Host;

use App\Enums\BookingStatus;
use App\Exceptions\CheckInRejectedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CheckInRequest;
use App\Models\Booking;
use App\Services\CheckInService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * UC15 - Check-in (Nhận phòng): lễ tân xem giấy tờ của khách, ghi hồ sơ lưu trú và xác nhận nhận phòng.
 */
class CheckInController extends Controller
{
    /** Bước 1-3: đặt phòng đến ngày nhận phòng (hôm nay hoặc đến muộn nhưng chưa qua ngày trả phòng). */
    public function index(Request $request)
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $keyword = trim((string) ($filters['q'] ?? ''));

        // Gõ đúng mã đặt phòng -> mở thẳng trang check-in.
        if (preg_match('/^BK-[A-Z0-9]{4,}$/i', $keyword)) {
            if ($exact = Booking::where('booking_code', strtoupper($keyword))->first()) {
                return redirect()->route('host.check-in.show', $exact);
            }
        }

        $bookings = Booking::query()
            ->with(['user', 'room'])
            ->whereIn('status', [BookingStatus::AwaitingDeposit->value, BookingStatus::Confirmed->value])
            ->whereDate('check_in_date', '<=', today())
            ->whereDate('check_out_date', '>', today())
            ->when($keyword !== '', function (Builder $query) use ($keyword) {
                $like = '%'.$keyword.'%';

                $query->where(fn (Builder $query) => $query->where('booking_code', 'like', $like)
                    ->orWhere('contact_name', 'like', $like)
                    ->orWhere('contact_phone', 'like', $like)
                    ->orWhereHas('user', fn ($user) => $user->where('full_name', 'like', $like)));
            })
            ->orderBy('check_in_date')
            ->get();

        // A2
        $notFoundMessage = $bookings->isEmpty() && $keyword !== ''
            ? (preg_match('/^BK-/i', $keyword) ? 'Không tìm thấy thông tin đặt phòng có mã "'.$keyword.'".' : 'Không tìm thấy đặt phòng nào phù hợp.')
            : null;

        return view('host.check-in.index', compact('bookings', 'notFoundMessage'));
    }

    /** Bước 4-7: thông tin đặt phòng, phòng được phân, các điều kiện check-in và form hồ sơ khách. */
    public function show(Booking $booking)
    {
        $booking->load(['user', 'room', 'assignedBy', 'checkedInBy', 'stayGuests.recordedBy']);

        return view('host.check-in.show', [
            'booking' => $booking,
            'problems' => $booking->checkInProblems(),
        ]);
    }

    /** Bước 8-12. A9: bấm "Hủy" -> không gửi form, đặt phòng và phòng giữ nguyên. */
    public function store(Request $request, Booking $booking, CheckInService $checkIns)
    {
        // Điều kiện đặt phòng / phòng / thanh toán chưa đạt thì báo ngay, chưa cần xét giấy tờ.
        if ($problems = $booking->checkInProblems()) {
            return back()->withInput()->withErrors(['booking' => $problems[0][1]]);
        }

        $validated = app(CheckInRequest::class)->validated();

        try {
            $booking = $checkIns->checkIn($booking, $validated, Auth::user());
        } catch (CheckInRejectedException $exception) {
            return back()->withInput()->withErrors(['booking' => $exception->getMessage()]);
        } catch (\Throwable $exception) {
            // A10: transaction bị huỷ -> đặt phòng và phòng giữ nguyên trạng thái.
            Log::error('Check-in thất bại.', ['booking_id' => $booking->id, 'staff_id' => Auth::id(), 'exception' => $exception]);

            return back()->withInput()->withErrors(['booking' => 'Check-in thất bại do lỗi hệ thống. Trạng thái đặt phòng và phòng chưa thay đổi, vui lòng thử lại.']);
        }

        notifyUser($booking->user, 'Đã check-in thành công', 'Chào mừng bạn đến khách sạn! Bạn đã nhận phòng '
            .$booking->room->room_name.' cho booking #'.$booking->booking_code.'.', 'success', [
                'booking_id' => $booking->id,
                'booking_code' => $booking->booking_code,
                'url' => route('guest.bookings.show', ['booking' => $booking->id]),
            ]);

        // Bước 12
        return redirect()->route('host.bookings.show', $booking)
            ->with('success', 'Check-in thành công: khách '.$validated['full_name'].' đã nhận phòng '.$booking->room->room_code
                .' lúc '.$booking->checked_in_at->format('H:i d/m/Y').'.');
    }
}
