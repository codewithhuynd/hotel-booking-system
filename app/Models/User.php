<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Auth\MustVerifyEmail as MustVerifyEmailTrait;
use Illuminate\Contracts\Auth\MustVerifyEmail as MustVerifyEmailContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;

/**
 * Tài khoản người dùng. Vai trò (cột role) xem trong App\Enums\UserRole.
 */
class User extends Authenticatable implements MustVerifyEmailContract
{
    use HasFactory, MustVerifyEmailTrait, Notifiable, Prunable;

    /** Lớp chống phá 3: tài khoản khách không xác minh email sau chừng này giờ sẽ bị xoá. */
    public const UNVERIFIED_LIFETIME_HOURS = 24;

    protected $fillable = [
        'full_name',
        'email',
        'password',
        'phone',
        'birthday',
        'role',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'locked_at' => 'datetime',
            'birthday' => 'date',
            'password' => 'hashed',
        ];
    }

    // ===== Dọn tài khoản rác =====

    /**
     * Lệnh "php artisan model:prune" (chạy mỗi giờ, xem routes/console.php) sẽ xoá các tài khoản trả về ở đây:
     * khách (guest) đăng ký quá 24 giờ mà vẫn chưa xác minh email -> thường là email giả hoặc đăng ký phá.
     * Xoá xong thì email đó được "giải phóng", chủ thật của email có thể đăng ký lại.
     */
    public function prunable(): Builder
    {
        return static::query()
            ->where('role', UserRole::Guest->value)
            ->whereNull('email_verified_at')
            ->where('created_at', '<=', now()->subHours(self::UNVERIFIED_LIFETIME_HOURS))
            ->doesntHave('bookings'); // Phòng hờ: không bao giờ xoá người đã có đơn đặt phòng.
    }

    /** Chạy ngay trước khi xoá: dọn luôn thông báo của tài khoản đó (bảng notifications không có khoá ngoại). */
    protected function pruning(): void
    {
        $this->notifications()->delete();
    }

    // ===== Quan hệ =====

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }

    public function reviews()
    {
        return $this->hasMany(Review::class);
    }

    public function contactMessages()
    {
        return $this->hasMany(ContactMessage::class);
    }

    // ===== Kiểm tra vai trò =====

    public function isHost(): bool
    {
        return $this->role === UserRole::Host->value;
    }

    public function isReceptionist(): bool
    {
        return $this->role === UserRole::Receptionist->value;
    }

    public function isGuest(): bool
    {
        return $this->role === UserRole::Guest->value;
    }

    /** Nhân viên khách sạn (chủ hoặc lễ tân): được vào khu vực quản trị /host. */
    public function isStaff(): bool
    {
        return in_array($this->role, UserRole::staffValues(), true);
    }

    protected static function booted(): void
    {
        // Xoá tài khoản (kể cả tự dọn tài khoản rác) thì xoá luôn file ảnh đại diện, không để file mồ côi.
        static::deleted(function (User $user): void {
            if ($user->avatar_path) {
                Storage::disk('public')->delete($user->avatar_path);
            }
        });
    }

    // ===== Ảnh đại diện =====

    /** URL ảnh đại diện, hoặc null nếu chưa tải ảnh. */
    public function avatarUrl(): ?string
    {
        return $this->avatar_path ? asset('storage/'.$this->avatar_path) : null;
    }

    /** Chữ cái đầu của tên (dùng khi chưa có ảnh). mb_ để không cắt hỏng chữ có dấu như "Đ". */
    public function initial(): string
    {
        return mb_strtoupper(mb_substr(trim((string) $this->full_name) ?: '?', 0, 1));
    }

    // ===== Trạng thái tài khoản =====

    /** Chủ khách sạn đã khoá tài khoản này (không đăng nhập được, dữ liệu vẫn giữ nguyên). */
    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }

    /** Nhân viên đã được mời nhưng chưa bấm link trong mail để tự đặt mật khẩu. */
    public function isPendingInvitation(): bool
    {
        return $this->isStaff() && ! $this->hasVerifiedEmail();
    }

    /**
     * Lý do KHÔNG được xoá tài khoản này (null = được xoá).
     * Nguyên tắc: tài khoản đã có lịch sử thì chỉ khoá, không xoá.
     *
     * @param  int|null  $bookingsCount  Truyền vào nếu đã đếm sẵn (trang danh sách) để khỏi truy vấn lại.
     */
    public function deletionBlockReason(?int $bookingsCount = null): ?string
    {
        if ($this->isHost()) {
            return 'Không thể xoá tài khoản chủ khách sạn.';
        }

        if ($this->isStaff() && ! $this->isPendingInvitation()) {
            return 'Nhân viên đã kích hoạt tài khoản chỉ có thể khoá, không xoá.';
        }

        $bookingsCount ??= $this->bookings()->withTrashed()->count();

        if ($bookingsCount > 0) {
            return 'Khách đã có lịch sử đặt phòng nên chỉ có thể khoá, không xoá.';
        }

        return null;
    }

    /**
     * Tên route của trang chính theo vai trò (UC02 bước 8 - chuyển tới giao diện phù hợp):
     * chủ khách sạn -> trang thống kê, lễ tân -> danh sách đặt phòng, khách -> trang chủ.
     */
    public function homeRouteName(): string
    {
        return match ($this->role) {
            UserRole::Host->value => 'host.dashboard',
            UserRole::Receptionist->value => 'host.bookings.index',
            default => 'home',
        };
    }

    public function roleLabel(): string
    {
        return UserRole::labelOf($this->role);
    }
}
