<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BookingCancellation extends Model
{
    /** Ai huỷ (cột cancelled_by_type). */
    public const BY_GUEST = 'guest';

    public const BY_HOST = 'host';

    /** Hệ thống tự huỷ: quá hạn cọc, quá hạn xác nhận, khách không đến (no-show). */
    public const BY_SYSTEM = 'system';

    protected $fillable = [
        'booking_id',
        'cancelled_by_user_id',
        'cancelled_by_type',
        'reason',
        'refund_amount',
        'forfeited_amount',
        'cancelled_at',
        'bank_name',
        'bank_account_number',
        'bank_account_name',
        'refund_info_submitted_at',
        'refund_completed',
        'refund_completed_at',
        'refund_transaction_code',
        'refund_proof_image',
        'refund_approval_requested_at',
        'refund_approval_requested_by',
        'refund_approved_at',
        'refund_approved_by',
    ];

    protected $casts = [
        'refund_completed' => 'boolean',
        'refund_amount' => 'decimal:2',
        'forfeited_amount' => 'decimal:2',
        'cancelled_at' => 'datetime',
        'refund_info_submitted_at' => 'datetime',
        'refund_completed_at' => 'datetime',
        'refund_approval_requested_at' => 'datetime',
        'refund_approved_at' => 'datetime',
    ];

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function cancelledBy()
    {
        return $this->belongsTo(User::class, 'cancelled_by_user_id');
    }

    /** Nhãn "người huỷ" để hiển thị. */
    public function cancelledByTypeLabel(): string
    {
        return match ($this->cancelled_by_type) {
            self::BY_HOST => 'Khách sạn',
            self::BY_SYSTEM => 'Hệ thống tự động',
            default => 'Khách hàng',
        };
    }

    /**
     * Khách cần tự bổ sung tài khoản nhận hoàn tiền: còn tiền phải hoàn, chưa có tài khoản,
     * và phiếu do khách sạn / hệ thống huỷ (khách tự huỷ thì đã nhập tài khoản lúc huỷ).
     */
    public function awaitsGuestBankInfo(): bool
    {
        return $this->cancelled_by_type !== self::BY_GUEST
            && ! $this->refund_completed
            && (float) $this->refund_amount > 0
            && blank($this->bank_account_number);
    }

    // ===== UC12 - Xử lý hoàn tiền =====

    /** Các lần đã hoàn tiền cho khách (QĐ10). */
    public function refunds()
    {
        return $this->hasMany(RefundTransaction::class)->latest('refunded_at')->latest('id');
    }

    public function approvalRequestedBy()
    {
        return $this->belongsTo(User::class, 'refund_approval_requested_by');
    }

    public function approvedBy()
    {
        return $this->belongsTo(User::class, 'refund_approved_by');
    }

    /** Tổng số tiền đã hoàn thực tế. */
    public function refundedAmount(): float
    {
        return (float) $this->refunds()->sum('amount');
    }

    /** QĐ03: số tiền còn được hoàn = số được hoàn theo chính sách (chốt lúc huỷ) - số đã hoàn. */
    public function remainingRefund(): float
    {
        return max(round((float) $this->refund_amount - $this->refundedAmount(), 2), 0);
    }

    /** QĐ12: khoản hoàn lớn hơn hạn mức của lễ tân thì phải được chủ khách sạn duyệt. */
    public function needsOwnerApproval(): bool
    {
        return (float) $this->refund_amount > (float) config('hotel.refund_approval_threshold', 5000000)
            && ! $this->refund_approved_at;
    }

    /** Trạng thái hoàn tiền để hiển thị (bước 11). */
    public function refundStatusLabel(): string
    {
        if ((float) $this->refund_amount <= 0) {
            return 'Không được hoàn';
        }

        if ($this->refund_completed) {
            return 'Đã hoàn tiền';
        }

        return $this->refundedAmount() > 0 ? 'Đã hoàn một phần' : 'Chờ hoàn tiền';
    }
}
