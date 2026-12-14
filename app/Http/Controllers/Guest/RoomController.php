<?php

namespace App\Http\Controllers\Guest;

use App\Http\Controllers\Controller;
use App\Models\Room;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * Trang danh sách phòng và chi tiết phòng cho khách.
 */
class RoomController extends Controller
{
    /**
     * UC04 - Tìm kiếm phòng (khách hàng và lễ tân đều dùng được, không cần đăng nhập).
     * Ngày và số khách không bắt buộc: bỏ trống thì xem toàn bộ phòng; đã chọn ngày thì phải đủ cả hai ngày.
     */
    public function index(Request $request)
    {
        // Sức chứa lớn nhất trong các phòng đang nhận khách, dùng cho QĐ02 / A3.
        $maxCapacity = max(1, (int) Room::bookable()->max('capacity'));

        // Bước 5: kiểm tra tiêu chí tìm kiếm.
        $validator = Validator::make($request->query(), [
            'check_in' => ['nullable', 'required_with:check_out', 'date', 'after_or_equal:today'],
            'check_out' => ['nullable', 'required_with:check_in', 'date', 'after:check_in'],
            'guests' => ['nullable', 'integer', 'min:1', 'max:'.$maxCapacity],
            'keyword' => ['nullable', 'string', 'max:100'],
        ], [
            // A1
            'check_in.required_with' => 'Vui lòng chọn ngày nhận phòng.',
            'check_out.required_with' => 'Vui lòng chọn ngày trả phòng.',
            'check_in.date' => 'Ngày nhận phòng không hợp lệ.',
            'check_out.date' => 'Ngày trả phòng không hợp lệ.',
            'check_in.after_or_equal' => 'Ngày nhận phòng không được trước ngày hôm nay.',
            // A2 + QĐ01
            'check_out.after' => 'Khoảng thời gian lưu trú không hợp lệ: ngày trả phòng phải sau ngày nhận phòng.',
            // A3 + QĐ02
            'guests.integer' => 'Số lượng khách phải là số nguyên.',
            'guests.min' => 'Số lượng khách phải từ 1 người trở lên.',
            'guests.max' => 'Không có phòng nào chứa được quá :max khách. Vui lòng nhập số khách từ 1 đến :max.',
        ]);

        if ($validator->fails()) {
            // Quay về trang tìm phòng (kể cả khi tìm từ trang chủ) để thấy lỗi và sửa lại tiêu chí.
            return redirect()->route('rooms.index')->withErrors($validator)->withInput();
        }

        $criteria = $validator->validated();
        $checkIn = $criteria['check_in'] ?? null;
        $checkOut = $criteria['check_out'] ?? null;
        $nights = $checkIn && $checkOut ? Carbon::parse($checkIn)->diffInDays(Carbon::parse($checkOut)) : null;

        try {
            // Bước 6-7: lọc theo tiêu chí, rồi loại phòng bảo trì và phòng đã có người đặt trùng ngày.
            $query = Room::query()->with(['mainImage', 'images']);

            $checkIn && $checkOut
                ? $query->availableBetween($checkIn, $checkOut)
                : $query->bookable();

            $rooms = $query->filter($request->query())->paginate(9)->withQueryString();
            $searchFailed = false;
        } catch (\Throwable $exception) {
            // A6: lỗi khi tìm -> báo thất bại, vẫn hiện form để người dùng thử lại.
            Log::error('Tìm kiếm phòng thất bại.', ['exception' => $exception]);
            $rooms = new LengthAwarePaginator([], 0, 9);
            $searchFailed = true;
        }

        // Bước 8: hiển thị danh sách phòng kèm giá (lấy từ CSDL - QĐ06) và tình trạng khả dụng.
        return view('guest.rooms.index', compact('rooms', 'checkIn', 'checkOut', 'nights', 'searchFailed', 'maxCapacity'));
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
