<?php

namespace App\Models;

use App\Enums\RoomStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Phòng khách sạn.
 *
 * Trạng thái phòng (cột status) xem trong App\Enums\RoomStatus.
 * Dùng SoftDeletes: xoá phòng chỉ đánh dấu deleted_at để booking cũ vẫn còn tham chiếu.
 */
class Room extends Model
{
    use HasFactory;
    use SoftDeletes;

    /** Chọn "4" trong bộ lọc sức chứa nghĩa là phòng từ 4 khách trở lên. */
    public const LARGE_ROOM_CAPACITY = 4;

    protected $fillable = [
        'room_code',
        'room_name',
        'description',
        'price',
        'capacity',
        'status',
    ];

    // ===== Quan hệ =====

    public function images()
    {
        return $this->hasMany(RoomImage::class);
    }

    public function mainImage()
    {
        return $this->hasOne(RoomImage::class)->where('is_main', true);
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }

    public function reviews()
    {
        return $this->hasMany(Review::class);
    }

    // ===== Scope truy vấn =====

    /** Phòng khách có thể đặt (loại phòng đang bảo trì). */
    public function scopeBookable(Builder $query): Builder
    {
        return $query->where('status', '!=', RoomStatus::Maintenance->value);
    }

    /**
     * Áp dụng bộ lọc tìm phòng từ query string (?keyword=&price=&capacity=&status=&sort_price=&sort_time=).
     *
     * Dùng chung cho trang chủ và trang /rooms để hai nơi lọc giống hệt nhau.
     * Giá trị không hợp lệ (ví dụ ?sort_price=abc) sẽ bị bỏ qua thay vì gây lỗi 500.
     *
     * Ví dụ: Room::bookable()->filter($request->query())->paginate(9);
     */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        $keyword = is_string($filters['keyword'] ?? null) ? trim($filters['keyword']) : '';

        if ($keyword !== '') {
            $query->where('room_name', 'like', '%'.$keyword.'%');
        }

        // Khoảng giá: low = dưới 500k, medium = 500k–1 triệu, high = trên 1 triệu.
        match ($filters['price'] ?? null) {
            'low' => $query->where('price', '<', 500000),
            'medium' => $query->whereBetween('price', [500000, 1000000]),
            'high' => $query->where('price', '>', 1000000),
            default => null, // Không chọn hoặc giá trị lạ → không lọc theo giá.
        };

        $capacity = (int) ($filters['capacity'] ?? 0);

        if ($capacity >= self::LARGE_ROOM_CAPACITY) {
            $query->where('capacity', '>=', self::LARGE_ROOM_CAPACITY);
        } elseif ($capacity > 0) {
            $query->where('capacity', $capacity);
        }

        if (in_array($filters['status'] ?? null, RoomStatus::values(), true)) {
            $query->where('status', $filters['status']);
        }

        // Sắp xếp theo giá được ưu tiên; nếu không chọn thì sắp theo thời gian (mặc định: mới nhất).
        $sortPrice = $filters['sort_price'] ?? null;

        if (in_array($sortPrice, ['asc', 'desc'], true)) {
            return $query->orderBy('price', $sortPrice);
        }

        return ($filters['sort_time'] ?? null) === 'oldest'
            ? $query->oldest()
            : $query->latest();
    }

    // ===== Hàm kiểm tra =====

    public function isBookable(): bool
    {
        return $this->status !== RoomStatus::Maintenance->value;
    }
}
