<?php

/*
|--------------------------------------------------------------------------
| Hàm tiện ích dùng chung toàn hệ thống
|--------------------------------------------------------------------------
| File này được nạp tự động qua "autoload.files" trong composer.json,
| nên có thể gọi các hàm bên dưới ở bất kỳ controller / view nào.
*/

use App\Enums\UserRole;
use App\Models\HotelSetting;
use App\Models\User;
use App\Notifications\SystemNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

if (! function_exists('getSetting')) {
    /**
     * Đọc một cột cấu hình khách sạn (bảng hotel_settings), có cache 1 giờ.
     * Ví dụ: getSetting('deposit_percent', 30).
     *
     * Cache được xoá tự động mỗi khi host lưu cấu hình (xem HotelSetting::booted()).
     */
    function getSetting(string $key, mixed $default = null): mixed
    {
        // Nếu bảng chưa tồn tại (chưa migrate) truy vấn sẽ ném exception và rơi
        // vào catch. Không dùng Schema::hasTable() vì lệnh đó tốn thêm 1 truy vấn
        // ở mỗi lần gọi, làm cache mất tác dụng.
        try {
            return Cache::remember("hotel-setting:{$key}", 3600, function () use ($key, $default) {
                $value = HotelSetting::query()->value($key);

                if (is_numeric($value)) {
                    return (float) $value;
                }

                return $value ?? $default;
            });
        } catch (Throwable $e) {
            return $default;
        }
    }
}

if (! function_exists('notificationUrl')) {
    /**
     * Tìm link chi tiết cho một thông báo dựa trên dữ liệu đi kèm.
     * Host được dẫn tới trang quản trị, khách được dẫn tới trang của khách.
     *
     * @param  array<string, mixed>  $data  Dữ liệu của thông báo (url, booking_id, payment_id)
     * @param  object|null  $user  Người nhận thông báo (cần có thuộc tính role)
     */
    function notificationUrl(array $data, ?object $user): ?string
    {
        if (! empty($data['url'])) {
            return $data['url'];
        }

        // Chủ khách sạn và lễ tân mở trang quản trị, khách hàng mở trang của khách.
        $isStaff = in_array($user?->role, UserRole::staffValues(), true);

        if (! empty($data['booking_id'])) {
            return $isStaff
                ? route('host.bookings.show', $data['booking_id'])
                : route('guest.bookings.show', $data['booking_id']);
        }

        if (! empty($data['payment_id'])) {
            return $isStaff
                ? route('host.payments.show', $data['payment_id'])
                : route('guest.payments.show', $data['payment_id']);
        }

        return null;
    }
}

if (! function_exists('notifyUser')) {
    /**
     * Gửi thông báo trong ứng dụng (lưu vào bảng notifications) cho một người dùng.
     *
     * Lỗi khi gửi thông báo chỉ được ghi log, không làm hỏng nghiệp vụ chính
     * (ví dụ: đặt phòng vẫn thành công dù thông báo lỗi).
     *
     * @param  User|int|string|null  $user  Đối tượng User hoặc id của user
     * @param  string  $type  info | success | warning | error
     * @param  array<string, mixed>  $data  booking_id, payment_id, url...
     */
    function notifyUser(mixed $user, string $title, string $message, string $type = 'info', array $data = []): void
    {
        try {
            if (is_numeric($user) || is_string($user)) {
                $user = User::find($user);
            }

            if (! $user) {
                return;
            }

            $data['url'] = notificationUrl($data, $user);

            $user->notify(new SystemNotification($title, $message, $type, $data));
        } catch (Throwable $e) {
            Log::warning('Không gửi được thông báo trong ứng dụng.', [
                'title' => $title,
                'exception' => $e,
            ]);
        }
    }
}

if (! function_exists('notifyRole')) {
    /**
     * Gửi thông báo cho tất cả người dùng đã xác minh email thuộc một (hoặc nhiều) vai trò.
     * Ví dụ: notifyRole(UserRole::staffValues(), ...) để báo cho chủ khách sạn và lễ tân khi có booking mới.
     *
     * @param  string|array<int, string>  $role
     */
    function notifyRole(string|array $role, string $title, string $message, string $type = 'info', array $data = []): void
    {
        try {
            User::query()
                ->whereIn('role', (array) $role)
                ->whereNotNull('email_verified_at')
                ->whereNull('locked_at') // Nhân viên đã bị khoá không nhận thông báo nữa.
                ->chunkById(100, function ($users) use ($title, $message, $type, $data) {
                    foreach ($users as $user) {
                        notifyUser($user, $title, $message, $type, $data);
                    }
                });
        } catch (Throwable $e) {
            Log::warning('Không gửi được thông báo theo vai trò.', [
                'role' => $role,
                'title' => $title,
                'exception' => $e,
            ]);
        }
    }
}
