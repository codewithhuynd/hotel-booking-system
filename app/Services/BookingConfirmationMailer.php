<?php

namespace App\Services;

use App\Mail\BookingConfirmedMail;
use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Gửi email "Đặt phòng đã được xác nhận" kèm thông tin đặt cọc. Dùng chung cho:
 *   - UC09: lễ tân xác nhận đơn khách tự đặt online;
 *   - UC07: lễ tân tạo đơn tại quầy / qua điện thoại (khách có thể không có tài khoản).
 */
class BookingConfirmationMailer
{
    /**
     * Gửi tới email tài khoản của khách, nếu không có thì email liên hệ của phiếu.
     * Lỗi gửi mail chỉ ghi log và trả về false: phiếu đã lưu vẫn giữ nguyên (UC09-A6).
     *
     * @return bool true = đã gửi; false = không có email hoặc gửi lỗi.
     */
    public function send(Booking $booking, Payment $deposit): bool
    {
        $email = $booking->user?->email ?? $booking->contact_email;

        if (blank($email)) {
            return false;
        }

        try {
            Mail::to($email)->send(new BookingConfirmedMail($booking, $deposit));

            return true;
        } catch (\Throwable $exception) {
            Log::warning('Không gửi được email xác nhận đặt phòng.', ['booking_id' => $booking->id, 'exception' => $exception]);

            return false;
        }
    }
}
