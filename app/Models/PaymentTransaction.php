<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * UC10 - Một lần khách thực sự trả tiền cho booking (một dòng trong "sổ thu tiền").
 *
 * Khác với Payment (khoản PHẢI trả: cọc / phần còn lại), một booking có thể có nhiều
 * giao dịch, mỗi giao dịch một số tiền bất kỳ (khách trả một phần - A7).
 */
class PaymentTransaction extends Model
{
    public const METHOD_CASH = 'cash';

    public const METHOD_BANKING = 'banking';

    public const STATUS_SUCCESS = 'success';

    public const STATUS_REFUNDED = 'refunded';

    protected $fillable = [
        'transaction_code',
        'booking_id',
        'payment_id',
        'amount',
        'method',
        'reference_code',
        'status',
        'note',
        'idempotency_key',
        'recorded_by_user_id',
        'recorded_at',
    ];

    protected $casts = [
        'recorded_at' => 'datetime',
    ];

    /** QĐ02: hai phương thức lễ tân được chọn khi ghi nhận. */
    public static function methodOptions(): array
    {
        return [
            self::METHOD_CASH => 'Tiền mặt',
            self::METHOD_BANKING => 'Chuyển khoản',
        ];
    }

    /** Mã giao dịch nội bộ dạng TT-XXXXXXXX, không trùng. */
    public static function generateCode(): string
    {
        do {
            $code = 'TT-'.strtoupper(Str::random(8));
        } while (static::where('transaction_code', $code)->exists());

        return $code;
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }

    /** QĐ06: lễ tân ghi nhận giao dịch. */
    public function recordedBy()
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }

    public function methodLabel(): string
    {
        return self::methodOptions()[$this->method] ?? 'Khác';
    }

    public function statusLabel(): string
    {
        return $this->status === self::STATUS_REFUNDED ? 'Đã hoàn tiền' : 'Thành công';
    }

    /** UC12 - QĐ09: các lần hoàn tiền trích từ giao dịch thu này. */
    public function refunds()
    {
        return $this->hasMany(RefundTransaction::class);
    }

    /** QĐ11: phần của giao dịch này CHƯA hoàn (không hoàn trùng / hoàn quá số đã thu). */
    public function refundableAmount(): float
    {
        return max(round((float) $this->amount - (float) $this->refunds()->sum('amount'), 2), 0);
    }
}
