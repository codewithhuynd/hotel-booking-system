<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Một khoản thanh toán của booking: tiền cọc (deposit) hoặc phần còn lại (final).
 *
 * Lưu ý về tên cột (giữ nguyên để không phải đổi dữ liệu cũ):
 *  - deposit_amount   : số tiền của khoản thanh toán (cả cọc lẫn thanh toán cuối).
 *                       Nên đọc qua thuộc tính $payment->amount cho dễ hiểu.
 *  - deposit_deadline : hạn thanh toán của khoản này.
 */
class Payment extends Model
{
    use HasFactory;

    protected $fillable = [
        'booking_id',
        'type',
        'transaction_code',
        'deposit_amount',
        'payment_method',
        'status',
        'paid_at',
        'proof_image',
        'deposit_deadline',
    ];

    protected $casts = [
        'paid_at' => 'datetime',
        'deposit_deadline' => 'datetime',
    ];

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    /** Số tiền của khoản thanh toán (tên dễ hiểu cho cột deposit_amount). */
    protected function amount(): Attribute
    {
        return Attribute::get(fn () => (float) $this->deposit_amount);
    }

    public function scopeDeposit($query)
    {
        return $query->where('type', PaymentType::Deposit->value);
    }

    public function scopeFinal($query)
    {
        return $query->where('type', PaymentType::Final->value);
    }

    public function isDeposit(): bool
    {
        return $this->type === PaymentType::Deposit->value;
    }

    public function isFinal(): bool
    {
        return $this->type === PaymentType::Final->value;
    }

    public function isPaid(): bool
    {
        return $this->status === PaymentStatus::Paid->value;
    }

    public function isExpired(): bool
    {
        return $this->status === PaymentStatus::Expired->value;
    }

    /** Khách vẫn còn được gửi (hoặc gửi lại) minh chứng thanh toán. */
    public function canReceiveProof(): bool
    {
        return in_array($this->status, PaymentStatus::awaitingProofValues(), true);
    }

    public function isOverdue(): bool
    {
        return ! $this->isPaid()
            && $this->deposit_deadline
            && now()->greaterThan($this->deposit_deadline);
    }

    public function displayTypeLabel(): string
    {
        return PaymentType::tryFrom((string) $this->type)?->label() ?? 'Không xác định';
    }

    public function displayStatusLabel(): string
    {
        return PaymentStatus::labelOf($this->status);
    }
}
