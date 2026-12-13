<?php

namespace App\Http\Controllers\Guest;

use App\Http\Controllers\Controller;
use App\Models\Room;
use Illuminate\Http\Request;

/**
 * Trang danh sách phòng và chi tiết phòng cho khách.
 */
class RoomController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'check_in' => ['nullable', 'date', 'after_or_equal:today'],
            'check_out' => ['nullable', 'date', 'required_with:check_in', 'after:check_in'],
            'keyword' => ['nullable', 'string', 'max:100'],
        ], [
            'check_in.after_or_equal' => 'Ngày nhận phòng không được trước ngày hôm nay.',
            'check_out.required_with' => 'Vui lòng chọn ngày trả phòng.',
            'check_out.after' => 'Ngày trả phòng phải sau ngày nhận phòng.',
        ]);

        $query = Room::query()->bookable()->with(['mainImage', 'images']);

        // Khách chọn ngày → chỉ hiện phòng chưa có booking nào trùng khoảng ngày đó.
        if (! empty($validated['check_in']) && ! empty($validated['check_out'])) {
            $query->whereDoesntHave('bookings', function ($bookings) use ($validated) {
                $bookings->overlapping($validated['check_in'], $validated['check_out']);
            });
        }

        $query->filter($request->query());

        $rooms = $query->paginate(9)->withQueryString();

        return view('guest.rooms.index', compact('rooms'));
    }

    public function show(Room $room)
    {
        $room->load([
            'images' => fn ($query) => $query->orderByDesc('is_main')->orderBy('id'),
            'mainImage',
        ]);

        $reviews = $room->reviews()
            ->visible()
            ->with('user:id,full_name')
            ->latest()
            ->paginate(5)
            ->withQueryString();

        $reviewStats = $room->reviews()
            ->visible()
            ->selectRaw('COUNT(*) as total, AVG(rating) as average')
            ->first();

        return view('guest.rooms.show', compact('room', 'reviews', 'reviewStats'));
    }
}
