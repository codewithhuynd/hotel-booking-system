<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;

/**
 * Xử lý các khoản cọc quá hạn.
 * Được gọi bởi lệnh `payments:expire-deposits` (scheduler chạy mỗi 5 phút)
 * và khi nhân viên mở trang danh sách thanh toán.
 */
class DepositPaymentService
{
    public function __construct(private BookingCancellationService $cancellations) {}

    /**
     * Khách không trả cọc trước hạn -> khoản cọc "Hết hạn" và phiếu bị huỷ.
     *
     * Quét cả khoản "Chờ thanh toán tiền mặt": khách chỉ HẸN mang tiền tới, chưa trả đồng nào,
     * nên không được giữ phòng quá hạn chót. Khoản "Chờ xác nhận" (khách đã gửi minh chứng chuyển khoản)
     * thì KHÔNG tự huỷ vì tiền có thể đã vào tài khoản -> chờ nhân viên kiểm tra
     * (danh sách đặt phòng hiện cảnh báo, xem Booking::scopeUnreviewedDepositProof()).
     *
     * Phiếu bị huỷ qua chính sách huỷ (BookingCancellationService) với tư cách "hệ thống":
     * nếu khách đã trả một phần cọc thì có hồ sơ huỷ ghi rõ số phải hoàn (hoàn toàn bộ, vì phiếu
     * chưa bao giờ được giữ chỗ chắc chắn) -> lễ tân thấy ngay ở mục Hoàn tiền.
     *
     * @return int Số khoản cọc vừa bị đánh dấu hết hạn.
     */
    public function expireOverduePayments(): int
    {
        $payments = Payment::query()
            ->deposit()
            ->whereIn('status', [PaymentStatus::Unpaid->value, PaymentStatus::PendingCash->value])
            ->whereNotNull('deposit_deadline')
            ->where('deposit_deadline', '<=', now())
            ->with('booking')
            ->get();

        $count = 0;

        foreach ($payments as $payment) {
            $booking = $payment->booking;

            if ($booking?->hasStatus(BookingStatus::Pending, BookingStatus::AwaitingDeposit)) {
                // Huỷ phiếu cũng đánh dấu luôn các khoản chưa trả là "Hết hạn".
                $cancellation = $this->cancellations->cancel(
                    $booking,
                    byHotel: true,
                    userId: null,
                    reason: 'Hệ thống tự hủy: quá hạn đặt cọc ('.$payment->deposit_deadline->format('H:i d/m/Y').').',
                    system: true,
                );

                $refund = (float) $cancellation->refund_amount;
                $refundText = number_format($refund, 0, ',', '.').' VND';

                notifyUser($booking->user, 'Đặt phòng bị hủy do quá hạn đặt cọc', 'Booking #'.$booking->booking_code
                    .' đã tự động hủy vì chưa nhận đủ tiền cọc trước hạn.'
                    .($refund > 0 ? ' Khách sạn sẽ hoàn lại '.$refundText.' bạn đã thanh toán, vui lòng cung cấp tài khoản nhận tiền.' : ''), 'warning', [
                        'booking_id' => $booking->id,
                        'booking_code' => $booking->booking_code,
                        'url' => route('guest.bookings.show', $booking),
                    ]);

                if ($refund > 0) {
                    notifyRole(UserRole::staffValues(), 'Phiếu quá hạn cọc cần hoàn tiền', 'Booking #'.$booking->booking_code
                        .' tự hủy do quá hạn cọc, khách đã trả '.$refundText.' cần hoàn lại.', 'warning', [
                            'booking_id' => $booking->id,
                            'booking_code' => $booking->booking_code,
                            'url' => route('host.refunds.show', $booking),
                        ]);
                }
            } else {
                // Phiếu đã ở bước khác (đã huỷ / đã xác nhận...) -> chỉ đóng khoản cọc treo.
                DB::transaction(fn () => $payment->update(['status' => PaymentStatus::Expired->value]));
            }

            $count++;
        }

        return $count;
    }
}
