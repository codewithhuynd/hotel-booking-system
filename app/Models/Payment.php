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

    /**
     * UC10 - QĐ08: mọi khoản chuyển sang "Đã thanh toán" (host duyệt minh chứng chuyển khoản,
     * khách đưa cọc tại quầy...) đều tự sinh MỘT giao dịch trong sổ thu tiền, để
     * "đã trả / còn lại" của booking luôn đúng dù tiền được ghi nhận theo đường nào.
     * Khoản đã có giao dịch gắn kèm (lễ tân ghi nhận qua UC10) thì không sinh thêm (QĐ07).
     */
    protected static function booted(): void
    {
        static::saved(function (Payment $payment) {
            $justPaid = $payment->status === PaymentStatus::Paid->value
                && ($payment->wasRecentlyCreated || $payment->wasChanged('status'));

            if (! $justPaid || $payment->transactions()->exists() || ! $payment->booking) {
                return;
            }

            // Không ghi quá số tiền booking còn phải trả.
            $amount = min($payment->amount, $payment->booking->remainingToPay());

            if ($amount <= 0) {
                return;
            }

            $payment->transactions()->create([
                'transaction_code' => PaymentTransaction::generateCode(),
                'booking_id' => $payment->booking_id,
                'amount' => $amount,
                'method' => $payment->payment_method === 'cash' ? PaymentTransaction::METHOD_CASH : PaymentTransaction::METHOD_BANKING,
                'status' => PaymentTransaction::STATUS_SUCCESS,
                'note' => 'Xác nhận '.mb_strtolower($payment->displayTypeLabel()).' '.$payment->transaction_code.'.',
                'recorded_by_user_id' => auth()->id(),
                'recorded_at' => $payment->paid_at ?? now(),
            ]);
        });
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    /** UC10: các lần trả tiền gắn với khoản này. */
    public function transactions()
    {
        return $this->hasMany(PaymentTransaction::class);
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

    /** Nhãn tiếng Việt của phương thức thanh toán (cột payment_method). */
    public function displayMethodLabel(): string
    {
        return match ($this->payment_method) {
            'cash' => 'Tiền mặt',
            'banking' => 'Chuyển khoản ngân hàng',
            'momo' => 'Ví MoMo',
            'vnpay' => 'VNPay',
            default => 'Không xác định',
        };
    }
}
