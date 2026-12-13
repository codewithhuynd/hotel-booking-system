<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Một lượt đặt phòng của khách.
 *
 * Giá phòng được "chụp" lại lúc đặt (room_price) để sau này host đổi giá phòng
 * thì booking cũ không bị thay đổi theo. Xem các trạng thái trong App\Enums\BookingStatus.
 */
class Booking extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'booking_code',
        'user_id',
        'room_id',
        'check_in_date',
        'check_out_date',
        'guest_count',
        'contact_name',
        'contact_phone',
        'contact_email',
        'room_price',
        'total_price',
        'deposit_amount',
        'note',
        'status',
        'booked_at',
    ];

    protected $casts = [
        'check_in_date' => 'date',
        'check_out_date' => 'date',
        'booked_at' => 'datetime',
    ];

    // ===== Quan hệ =====

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function room()
    {
        return $this->belongsTo(Room::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function depositPayment()
    {
        return $this->hasOne(Payment::class)->where('type', PaymentType::Deposit->value);
    }

    public function finalPayment()
    {
        return $this->hasOne(Payment::class)->where('type', PaymentType::Final->value);
    }

    public function cancellation()
    {
        return $this->hasOne(BookingCancellation::class);
    }

    public function review()
    {
        return $this->hasOne(Review::class);
    }

    // ===== Truy vấn dùng lại (scope) =====

    /**
     * Các booking (chưa huỷ) có khoảng ngày giao với [$checkIn, $checkOut).
     * Hai khoảng giao nhau khi: nhận phòng cũ < trả phòng mới VÀ trả phòng cũ > nhận phòng mới.
     * Ví dụ: booking cũ 10→12 không giao với booking mới 12→14 (khách cũ trả phòng sáng 12).
     */
    public function scopeOverlapping(Builder $query, string $checkIn, string $checkOut): Builder
    {
        return $query->where('status', '!=', BookingStatus::Cancelled->value)
            ->where('check_in_date', '<', $checkOut)
            ->where('check_out_date', '>', $checkIn);
    }

    // ===== Trạng thái và quy tắc nghiệp vụ =====

    /** Kiểm tra booking có đang ở một trong các trạng thái truyền vào không. */
    public function hasStatus(BookingStatus ...$statuses): bool
    {
        foreach ($statuses as $status) {
            if ($this->status === $status->value) {
                return true;
            }
        }

        return false;
    }

    /** Khách chưa nhận phòng nên booking vẫn còn huỷ được. */
    public function isCancellable(): bool
    {
        return in_array($this->status, BookingStatus::cancellableValues(), true);
    }

    /** Khách đã ở xong (check-out / hoàn tất) nên được phép đánh giá. */
    public function canBeReviewed(): bool
    {
        return in_array($this->status, BookingStatus::reviewableValues(), true);
    }

    /** Khách đã chuyển cọc (đang chờ xác nhận hoặc đã xác nhận). */
    public function hasTransferredDeposit(): bool
    {
        return $this->depositPayment
            && in_array($this->depositPayment->status, PaymentStatus::transferredValues(), true);
    }

    /** Số ngày còn lại tới ngày nhận phòng (âm nếu đã qua). */
    public function daysUntilCheckIn(): int
    {
        return (int) today()->diffInDays($this->check_in_date, false);
    }

    /**
     * Chính sách huỷ: khách tự huỷ trước ngày nhận phòng ít nhất
     * `hotel.free_cancellation_days` ngày thì được hoàn cọc, muộn hơn thì mất cọc.
     */
    public function isDepositRefundableOnGuestCancel(): bool
    {
        return $this->hasTransferredDeposit()
            && $this->daysUntilCheckIn() >= (int) config('hotel.free_cancellation_days', 3);
    }

    /** Nhãn tiếng Việt của trạng thái, dùng trong view. */
    public function displayStatusLabel(): string
    {
        return BookingStatus::labelOf($this->status);
    }
}
