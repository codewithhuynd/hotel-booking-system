<?php

namespace Tests;

use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    /**
     * UC15: dữ liệu hợp lệ của form check-in (hồ sơ khách lưu trú, tên trùng người đặt phòng).
     *
     * @return array<string, string>
     */
    protected function checkInData(Booking $booking, array $overrides = []): array
    {
        return array_merge([
            'full_name' => $booking->customerName(),
            'date_of_birth' => '1990-05-20',
            'document_type' => 'cccd',
            'document_number' => '001090012345',
            'nationality' => 'Việt Nam',
            'phone' => '0912345678',
            'document_verified' => '1',
        ], $overrides);
    }

    /**
     * Form duyệt khoản cọc (trang Thanh toán): số tiền thực nhận mặc định = phần cọc còn thiếu,
     * kèm mã giao dịch ngân hàng (không trùng) và ô xác nhận đã nhận tiền.
     *
     * @return array<string, mixed>
     */
    protected function confirmDepositData(Payment $payment, array $overrides = []): array
    {
        $booking = $payment->booking()->first();

        return array_merge([
            'amount' => (int) min($booking->depositShortfall(), $booking->remainingToPay()),
            'transaction_code' => 'FT'.strtoupper(Str::random(10)),
            'received_confirmed' => '1',
            'idempotency_key' => (string) Str::uuid(),
        ], $overrides);
    }
}
