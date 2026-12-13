<?php

namespace App\Enums;

/**
 * Trạng thái của một booking (cột bookings.status).
 *
 * Vòng đời bình thường:
 *   Pending (khách vừa đặt)
 *     → AwaitingDeposit (host đã duyệt, chờ khách đặt cọc)
 *     → Confirmed (host đã xác nhận tiền cọc)
 *     → CheckedIn (khách nhận phòng)
 *     → CheckedOut (khách trả phòng, chờ thanh toán phần còn lại)
 *     → Completed (đã thanh toán đủ)
 * Từ Pending / AwaitingDeposit / Confirmed booking có thể chuyển sang Cancelled.
 */
enum BookingStatus: string
{
    case Pending = 'pending';
    case AwaitingDeposit = 'awaiting_deposit';
    case Confirmed = 'confirmed';
    case CheckedIn = 'checked_in';
    case CheckedOut = 'checked_out';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    /** Nhãn tiếng Việt để hiển thị trên giao diện. */
    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Chờ xác nhận',
            self::AwaitingDeposit => 'Chờ đặt cọc',
            self::Confirmed => 'Đã xác nhận',
            self::CheckedIn => 'Đã check-in',
            self::CheckedOut => 'Đã check-out',
            self::Completed => 'Hoàn tất',
            self::Cancelled => 'Đã hủy',
        };
    }

    /**
     * Danh sách [giá trị => nhãn], dùng cho ô chọn trong bộ lọc.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $status) => [$status->value => $status->label()])
            ->all();
    }

    /** Nhãn của một giá trị chuỗi (trả về "Không xác định" nếu giá trị lạ). */
    public static function labelOf(?string $value): string
    {
        return self::tryFrom((string) $value)?->label() ?? 'Không xác định';
    }

    /**
     * Các trạng thái mà khách hoặc host vẫn còn được huỷ booking
     * (khách chưa nhận phòng).
     *
     * @return list<string>
     */
    public static function cancellableValues(): array
    {
        return [self::Pending->value, self::AwaitingDeposit->value, self::Confirmed->value];
    }

    /**
     * Các trạng thái booking đã chắc chắn giữ phòng (đã đặt cọc trở đi),
     * dùng khi tính công suất phòng.
     *
     * @return list<string>
     */
    public static function occupyingValues(): array
    {
        return [self::Confirmed->value, self::CheckedIn->value, self::CheckedOut->value, self::Completed->value];
    }

    /**
     * Các trạng thái booking chưa kết thúc (phòng không được xoá khi còn booking này).
     *
     * @return list<string>
     */
    public static function activeValues(): array
    {
        return [self::Pending->value, self::AwaitingDeposit->value, self::Confirmed->value, self::CheckedIn->value];
    }

    /**
     * Booking đã ở xong, khách được phép đánh giá.
     *
     * @return list<string>
     */
    public static function reviewableValues(): array
    {
        return [self::CheckedOut->value, self::Completed->value];
    }
}
