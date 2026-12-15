<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Enums\RoomStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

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
        'status_changed_at',
        'status_changed_by',
    ];

    protected $casts = [
        'status_changed_at' => 'datetime',
    ];

    /**
     * UC13 - Thông tin kèm theo lần đổi trạng thái sắp lưu (nguồn, đặt phòng liên quan, ghi chú).
     * Không phải cột CSDL; đặt qua changeStatus() rồi hook "updated" ghi vào room_status_logs.
     *
     * @var array{source?: string, booking_id?: int|null, note?: string|null}
     */
    public array $statusChangeContext = [];

    /**
     * QĐ08: BẤT KỲ chỗ nào đổi cột status (lễ tân cập nhật, check-in, check-out, chủ KS sửa phòng)
     * đều tự ghi lịch sử với thời gian và nhân viên đang đăng nhập -> không sót trường hợp nào.
     */
    protected static function booted(): void
    {
        static::updating(function (Room $room) {
            if ($room->isDirty('status')) {
                $room->status_changed_at = now();
                $room->status_changed_by = auth()->id();
            }
        });

        static::updated(function (Room $room) {
            if (! $room->wasChanged('status')) {
                return;
            }

            RoomStatusLog::create([
                'room_id' => $room->id,
                'from_status' => $room->getOriginal('status'),
                'to_status' => $room->status,
                'source' => $room->statusChangeContext['source'] ?? RoomStatusLog::SOURCE_MANUAL,
                'booking_id' => $room->statusChangeContext['booking_id'] ?? null,
                'note' => $room->statusChangeContext['note'] ?? null,
                'changed_by_user_id' => auth()->id(),
                'changed_at' => $room->status_changed_at ?? now(),
            ]);

            $room->statusChangeContext = [];
        });
    }

    /** Đổi trạng thái kèm thông tin để ghi lịch sử (QĐ08). */
    public function changeStatus(RoomStatus|string $status, array $context = []): bool
    {
        $this->statusChangeContext = $context;

        return $this->update(['status' => $status instanceof RoomStatus ? $status->value : $status]);
    }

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

    /** UC13 - QĐ08: lịch sử đổi trạng thái, mới nhất trước. */
    public function statusLogs()
    {
        return $this->hasMany(RoomStatusLog::class)->latest('changed_at')->latest('id');
    }

    public function statusChangedBy()
    {
        return $this->belongsTo(User::class, 'status_changed_by');
    }

    // ===== Scope truy vấn =====

    /** Phòng khách có thể đặt (loại phòng đang bảo trì). */
    public function scopeBookable(Builder $query): Builder
    {
        return $query->where('status', '!=', RoomStatus::Maintenance->value);
    }

    /**
     * UC04 - Phòng còn khả dụng trong khoảng [nhận phòng, trả phòng):
     *   - QĐ03: không đang bảo trì;
     *   - QĐ04 / A5: không có đặt phòng hợp lệ (khác "đã huỷ") trùng thời gian, xem Booking::scopeOverlapping().
     * Phòng đang có khách hoặc đang dọn "lúc này" vẫn có thể trống cho những ngày sau, nên không bị loại.
     */
    public function scopeAvailableBetween(Builder $query, string $checkIn, string $checkOut): Builder
    {
        return $query->bookable()
            // UC13 - QĐ05: phòng đang dọn không nhận khách vào ở NGAY hôm nay (ngày sau thì đã dọn xong).
            ->when(Carbon::parse($checkIn)->isToday(), fn (Builder $query) => $query->where('status', '!=', RoomStatus::Cleaning->value)
                // Khách cũ ở QUÁ ngày trả phòng mà chưa check-out: phòng vẫn còn người, không nhận khách mới hôm nay.
                ->whereDoesntHave('bookings', fn (Builder $bookings) => $bookings->overdueStay()))
            ->whereDoesntHave(
                'bookings',
                fn (Builder $bookings) => $bookings->overlapping($checkIn, $checkOut)
            );
    }

    /**
     * Áp dụng bộ lọc tìm phòng từ query string (?keyword=&price=&guests=&capacity=&status=&sort_price=&sort_time=).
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

        // QĐ02: số khách không vượt sức chứa -> chỉ lấy phòng chứa được từ chừng ấy khách trở lên.
        $guests = (int) ($filters['guests'] ?? 0);

        if ($guests > 0) {
            $query->where('capacity', '>=', $guests);
        }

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

    /**
     * Lý do phòng KHÔNG đặt được trong khoảng ngày này (null = đặt được).
     * UC06: A5 / QĐ05 phòng bảo trì, A4 / QĐ04 đã có đặt phòng hợp lệ trùng thời gian.
     */
    public function unavailableReason(string $checkIn, string $checkOut): ?string
    {
        if (! $this->isBookable()) {
            return 'Phòng đang bảo trì, tạm thời không nhận đặt phòng. Vui lòng chọn phòng khác.';
        }

        // UC13 - QĐ05
        if ($this->status === RoomStatus::Cleaning->value && Carbon::parse($checkIn)->isToday()) {
            return 'Phòng đang được dọn, chưa nhận khách vào ở trong hôm nay. Vui lòng chọn phòng khác.';
        }

        if (Carbon::parse($checkIn)->isToday() && $this->bookings()->overdueStay()->exists()) {
            return 'Phòng vẫn còn khách ở quá hạn trả phòng, chưa nhận khách mới trong hôm nay. Vui lòng chọn phòng khác.';
        }

        if ($this->bookings()->overlapping($checkIn, $checkOut)->exists()) {
            return 'Phòng đã có khách khác đặt trong khoảng thời gian này. Vui lòng chọn ngày khác hoặc phòng khác.';
        }

        return null;
    }

    // ===== UC13 - Quản lý trạng thái phòng =====

    /** Bước 4: "loại phòng" suy ra từ sức chứa (CSDL chưa có cột loại phòng riêng). */
    public function typeLabel(): string
    {
        return match (true) {
            $this->capacity <= 1 => 'Phòng đơn',
            $this->capacity === 2 => 'Phòng đôi',
            $this->capacity <= self::LARGE_ROOM_CAPACITY => 'Phòng gia đình',
            default => 'Phòng tập thể',
        };
    }

    public function statusLabel(): string
    {
        return RoomStatus::tryFrom((string) $this->status)?->label() ?? 'Không xác định';
    }

    /** Màu chữ của trạng thái trên trang khách: xanh = còn trống, vàng đậm = chưa vào ở ngay được. */
    public function statusTextClass(): string
    {
        return $this->status === RoomStatus::Available->value ? 'text-ok' : 'text-wait';
    }

    /** QĐ04: đặt phòng đang lưu trú (đã check-in) tại phòng này, nếu có. */
    public function currentStay(): ?Booking
    {
        return $this->bookings()->where('status', BookingStatus::CheckedIn->value)->latest('check_in_date')->first();
    }

    /**
     * A4: các đặt phòng còn hiệu lực chưa kết thúc (chờ xác nhận / chờ cọc / đã xác nhận)
     * -> chuyển phòng sang bảo trì sẽ ảnh hưởng tới lịch của khách.
     *
     * @return Collection<int, Booking>
     */
    public function upcomingBookings(): Collection
    {
        return $this->bookings()
            ->whereIn('status', [BookingStatus::Pending->value, BookingStatus::AwaitingDeposit->value, BookingStatus::Confirmed->value])
            ->whereDate('check_out_date', '>', today())
            ->orderBy('check_in_date')
            ->get();
    }

    /**
     * Bước 6 - Lý do KHÔNG được chuyển sang trạng thái $new (null = được phép).
     * A3 / A4 / A5 / QĐ04 / QĐ07: không để trạng thái phòng mâu thuẫn với tình trạng lưu trú và lịch đặt phòng.
     */
    public function statusChangeProblem(string $new): ?string
    {
        $target = RoomStatus::tryFrom($new);

        // A5
        if (! $target) {
            return 'Trạng thái mới không hợp lệ. Vui lòng chọn lại: Còn trống, Có khách, Đang dọn hoặc Bảo trì.';
        }

        if ($target->value === $this->status) {
            return 'Phòng đang ở trạng thái "'.$target->label().'". Vui lòng chọn trạng thái khác.';
        }

        // A3 / QĐ07: còn khách đang ở thì phòng phải là "Có khách" cho tới khi khách trả phòng.
        if ($stay = $this->currentStay()) {
            return 'Phòng đang có khách lưu trú (đặt phòng '.$stay->booking_code.', trả phòng '.$stay->check_out_date->format('d/m/Y')
                .'). Không thể chuyển sang "'.$target->label().'"; trạng thái sẽ tự đổi khi khách trả phòng (check-out).';
        }

        // QĐ04: "Có khách" chỉ đúng khi thật sự có khách nhận phòng.
        if ($target === RoomStatus::Occupied) {
            return 'Phòng chỉ chuyển sang "Có khách" khi làm thủ tục nhận phòng (check-in) cho một đặt phòng.';
        }

        // A4 / QĐ06: bảo trì sẽ làm hỏng lịch của các đặt phòng còn hiệu lực.
        if ($target === RoomStatus::Maintenance && ($affected = $this->upcomingBookings())->isNotEmpty()) {
            $list = $affected->take(3)->map(fn (Booking $booking) => $booking->booking_code.' ('
                .$booking->check_in_date->format('d/m').' - '.$booking->check_out_date->format('d/m').')')->implode(', ');

            return 'Không thể chuyển sang "Bảo trì" vì phòng còn '.$affected->count().' đặt phòng hợp lệ: '.$list
                .($affected->count() > 3 ? '...' : '').'. Vui lòng xử lý (đổi phòng hoặc hủy) các đặt phòng này trước.';
        }

        return null;
    }
}
