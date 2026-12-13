<?php

namespace App\Http\Controllers;

use App\Models\AboutSection;
use App\Models\HotelSetting;
use App\Models\Room;
use App\Models\Service;
use Illuminate\Http\Request;

/**
 * Trang chủ: thông tin khách sạn, giới thiệu, dịch vụ và 6 phòng nổi bật (có bộ lọc).
 */
class HomeController extends Controller
{
    public function index(Request $request)
    {
        // Ô tìm kiếm in lại từ khoá lên trang, nên từ khoá phải là chuỗi.
        $request->validate(['keyword' => ['nullable', 'string', 'max:100']]);

        $hotelSetting = HotelSetting::current();

        $aboutSections = collect();
        $services = collect();
        $rooms = collect();
        $roomCount = 0;

        try {
            $aboutSections = AboutSection::latest()->get();
            $services = Service::latest()->get();
        } catch (\Throwable $e) {
            // Database chưa sẵn sàng (lúc mới cài đặt) thì vẫn hiển thị trang chủ với danh sách rỗng.
        }

        try {
            // Bộ lọc dùng chung với trang /rooms, xem Room::scopeFilter().
            $query = Room::with('images')->bookable()->filter($request->query());

            $roomCount = Room::count();
            $rooms = $query->take(6)->get();
        } catch (\Throwable $e) {
            $rooms = collect();
            $roomCount = 0;
        }

        return view('home', compact(
            'rooms',
            'hotelSetting',
            'aboutSections',
            'services',
            'roomCount'
        ));
    }
}
