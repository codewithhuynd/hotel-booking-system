<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * UC15 - QĐ05: hồ sơ khách lưu trú (thông tin lễ tân đã đối chiếu với giấy tờ bản gốc).
 * QĐ06: số giấy tờ được mã hoá khi lưu; giao diện chỉ hiện 4 số cuối.
 */
class StayGuest extends Model
{
    public const DOCUMENT_CCCD = 'cccd';

    public const DOCUMENT_PASSPORT = 'passport';

    protected $fillable = [
        'booking_id',
        'full_name',
        'date_of_birth',
        'document_type',
        'document_number',
        'document_last4',
        'nationality',
        'phone',
        'email',
        'is_primary',
        'recorded_by_user_id',
    ];

    protected $casts = [
        'date_of_birth' => 'date',
        'document_number' => 'encrypted',
        'is_primary' => 'boolean',
    ];

    /** Không bao giờ đưa số giấy tờ đầy đủ ra JSON / log. */
    protected $hidden = ['document_number'];

    /** @return array<string, string> */
    public static function documentTypes(): array
    {
        return [
            self::DOCUMENT_CCCD => 'Căn cước công dân (CCCD)',
            self::DOCUMENT_PASSPORT => 'Hộ chiếu',
        ];
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function recordedBy()
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }

    /** Số giấy tờ đã che: ********1234 (QĐ06). */
    public function maskedDocumentNumber(): string
    {
        return $this->document_last4 ? str_repeat('•', 8).$this->document_last4 : 'Không có giấy tờ';
    }

    public function documentTypeLabel(): string
    {
        return $this->document_type ? (self::documentTypes()[$this->document_type] ?? $this->document_type) : '—';
    }
}
