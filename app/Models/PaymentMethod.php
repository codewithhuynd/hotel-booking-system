<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Phương thức thanh toán do host cấu hình (tài khoản ngân hàng, ví MoMo, VNPay, tiền mặt).
 * Khách chọn một phương thức khi gửi minh chứng thanh toán.
 */
class PaymentMethod extends Model
{
    /** Các loại phương thức hệ thống hỗ trợ: giá trị lưu DB => nhãn hiển thị. */
    public const TYPES = [
        'bank_transfer' => 'Chuyển khoản ngân hàng',
        'momo' => 'MoMo',
        'vnpay' => 'VNPay',
        'cash' => 'Tiền mặt',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    protected $fillable = [
        'name',
        'type',
        'bank_name',
        'account_name',
        'account_number',
        'phone_number',
        'qr_image',
        'description',
        'is_active',
    ];
}
