<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\RoomStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Một lượt đặt phòng của khách.
 *
 * Giá phòng được "chụp" lại lúc đặt (room_price) để sau này host đổi giá phòng
 * thì booking cũ không bị thay đổi theo. Xem các trạng thái trong App\Enums\BookingStatus.
 */
class Booking extends Model
{
    use HasFactory;
    use SoftDeletes;

    /** Kênh đặt phòng (cột source): khách tự đặt trên website (UC06). */
    public const SOURCE_ONLINE = 'online';

    /** Kênh đặt phòng (cột source): lễ tân nhập tại quầy / qua điện thoại (UC07). */
    public const SOURCE_WALK_IN = 'walk_in';

    protected $fillable = [
        'booking_code',
        'user_id',
        'source',
        'created_by_user_id',
        'room_id',
        'check_in_date',
        'check_out_date',
        'original_check_out_date',
        'guest_count',
        'contact_name',
        'contact_phone',
        'contact_email',
        'room_price',
        'total_price',
        'extra_charges_total',
        'deposit_amount',
        'note',
        'status',
        'booked_at',
        'confirmed_at',
        'confirmed_by_user_id',
        'assigned_at',
        'assigned_by_user_id',
        'checked_in_at',
        'checked_in_by_user_id',
        'checked_out_at',
        'checked_out_by_user_id',
    ];

    protected $casts = [
        'check_in_date' => 'date',
        'check_out_date' => 'date',
        'original_check_out_date' => 'date',
        'booked_at' => 'datetime',
        'confirmed_at' => 'datetime',
        'assigned_at' => 'datetime',
        'checked_in_at' => 'datetime',
        'checked_out_at' => 'datetime',
    ];

    // ===== Quan hệ =====

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** QĐ08 (UC07): nhân viên đã tiếp nhận đơn đặt phòng trực tiếp. */
    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** QĐ07 (UC09): nhân viên đã xác nhận phiếu. */
    public function confirmedBy()
    {
        return $this->belongsTo(User::class, 'confirmed_by_user_id');
    }

    public function room()
    {
        return $this->belongsTo(Room::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function depositPayment()
    {
        return $this->hasOne(Payment::class)->where('type', PaymentType::Deposit->value);
    }

    public function finalPayment()
    {
        return $this->hasOne(Payment::class)->where('type', PaymentType::Final->value);
    }

    /** UC10: sổ thu tiền - các lần khách thực sự trả tiền cho booking. */
    public function transactions()
    {
        return $this->hasMany(PaymentTransaction::class);
    }

    public function cancellation()
    {
        return $this->hasOne(BookingCancellation::class);
    }

    public function review()
    {
        return $this->hasOne(Review::class);
    }

    /** Dịch vụ phát sinh trong thời gian lưu trú (minibar, giặt ủi, phụ thu...). */
    public function charges()
    {
        return $this->hasMany(BookingCharge::class)->oldest('id');
    }

    public function checkedOutBy()
    {
        return $this->belongsTo(User::class, 'checked_out_by_user_id');
    }

    // ===== Truy vấn dùng lại (scope) =====

    /**
     * Các booking (chưa huỷ) có khoảng ngày giao với [$checkIn, $checkOut).
     * Hai khoảng giao nhau khi: nhận phòng cũ < trả phòng mới VÀ trả phòng cũ > nhận phòng mới.
     * Ví dụ: booking cũ 10→12 không giao với booking mới 12→14 (khách cũ trả phòng sáng 12).
     */
    public function scopeOverlapping(Builder $query, string $checkIn, string $checkOut): Builder
    {
        return $query->where('status', '!=', BookingStatus::Cancelled->value)
            // whereDate: chỉ so phần NGÀY. SQLite lưu ngày kèm giờ ("2026-12-16 00:00:00") nên so chuỗi trực tiếp
            // với "2026-12-16" sẽ sai, khiến 2 kỳ ở nối tiếp (trả phòng hôm nay - nhận phòng hôm nay) bị coi là trùng.
            ->whereDate('check_in_date', '<', $checkOut)
            ->whereDate('check_out_date', '>', $checkIn);
    }

    /**
     * Khách đang ở QUÁ ngày trả phòng mà chưa làm thủ tục check-out.
     * Phiếu này vẫn chiếm phòng thực tế dù đã qua ngày trả phòng trên phiếu.
     */
    public function scopeOverdueStay(Builder $query): Builder
    {
        return $query->where('status', BookingStatus::CheckedIn->value)
            ->whereDate('check_out_date', '<', today());
    }

    /**
     * Phiếu "Chờ đặt cọc" mà khách ĐÃ gửi minh chứng nhưng nhân viên chưa duyệt, và đã tới / qua
     * ngày nhận phòng. Hệ thống không tự huỷ (tiền có thể đã vào tài khoản) -> phải nhắc nhân viên xử lý.
     */
    public function scopeUnreviewedDepositProof(Builder $query): Builder
    {
        return $query->where('status', BookingStatus::AwaitingDeposit->value)
            ->whereDate('check_in_date', '<=', today())
            ->whereHas('depositPayment', fn (Builder $payment) => $payment->where('status', PaymentStatus::Pending->value));
    }

    public function isOverdueStay(): bool
    {
        return $this->hasStatus(BookingStatus::CheckedIn) && $this->check_out_date->lt(today());
    }

    /** Khách đã trả phòng sớm hơn ngày đã đặt. */
    public function leftEarly(): bool
    {
        return $this->original_check_out_date !== null;
    }

    /**
     * QĐ07: mã đặt phòng riêng biệt, dạng BK-XXXXXXXX (chữ in hoa + số) để khách tra cứu.
     * Cột booking_code có ràng buộc unique trong CSDL; vòng lặp chỉ để chắc chắn không sinh trùng.
     */
    public static function generateCode(): string
    {
        do {
            $code = 'BK-'.strtoupper(Str::random(8));
        } while (static::withTrashed()->where('booking_code', $code)->exists());

        return $code;
    }

    // ===== Trạng thái và quy tắc nghiệp vụ =====

    /** Kiểm tra booking có đang ở một trong các trạng thái truyền vào không. */
    public function hasStatus(BookingStatus ...$statuses): bool
    {
        foreach ($statuses as $status) {
            if ($this->status === $status->value) {
                return true;
            }
        }

        return false;
    }

    /** Khách chưa nhận phòng nên booking vẫn còn huỷ được. */
    public function isCancellable(): bool
    {
        return in_array($this->status, BookingStatus::cancellableValues(), true);
    }

    /** Khách đã ở xong (check-out / hoàn tất) nên được phép đánh giá. */
    public function canBeReviewed(): bool
    {
        return in_array($this->status, BookingStatus::reviewableValues(), true);
    }

    /** Số ngày còn lại tới ngày nhận phòng (âm nếu đã qua). */
    public function daysUntilCheckIn(): int
    {
        return (int) today()->diffInDays($this->check_in_date, false);
    }

    // ===== UC11 - Huỷ đặt phòng =====

    /**
     * Lý do KHÔNG huỷ được (null = huỷ được).
     * A4: đã huỷ rồi. A5 / QĐ04: đang lưu trú hoặc đã hoàn tất thì không huỷ.
     */
    public function cancellationBlockReason(): ?string
    {
        return match ($this->status) {
            BookingStatus::Cancelled->value => 'Đặt phòng '.$this->booking_code.' đã được hủy trước đó.',
            BookingStatus::CheckedIn->value => 'Không thể hủy: khách đang trong thời gian lưu trú.',
            BookingStatus::CheckedOut->value, BookingStatus::Completed->value => 'Không thể hủy: đặt phòng đã hoàn tất (khách đã trả phòng).',
            default => null,
        };
    }

    /**
     * Số tiền khách ĐÃ chuyển cho khách sạn tính tới lúc này:
     * các giao dịch đã ghi nhận (UC10) + khoản cọc khách đã gửi minh chứng nhưng nhân viên chưa duyệt
     * (tiền có thể đã vào tài khoản nên vẫn phải tính khi hoàn).
     */
    public function transferredAmount(): float
    {
        $pendingProof = $this->payments()
            ->where('status', PaymentStatus::Pending->value)
            ->whereDoesntHave('transactions')
            ->sum('deposit_amount');

        return $this->paidAmount() + (float) $pendingProof;
    }

    /**
     * QĐ07 - Chính sách huỷ: chia số tiền khách đã chuyển thành phần HOÀN và phần KHÁCH SẠN GIỮ.
     *   - Khách sạn huỷ                                   -> hoàn toàn bộ.
     *   - Khách huỷ trước ngày nhận phòng >= N ngày        -> hoàn toàn bộ (N = hotel.free_cancellation_days).
     *   - Khách huỷ muộn hơn                               -> mất tiền cọc, phần trả dư so với cọc vẫn được hoàn.
     *
     * @return array{transferred: float, refund: float, forfeited: float, late: bool}
     */
    public function cancellationSettlement(bool $byHotel): array
    {
        $transferred = $this->transferredAmount();
        $late = ! $byHotel && $this->daysUntilCheckIn() < (int) config('hotel.free_cancellation_days', 3);
        $forfeited = $late ? min($transferred, (float) $this->deposit_amount) : 0.0;

        return [
            'transferred' => $transferred,
            'refund' => round($transferred - $forfeited, 2),
            'forfeited' => $forfeited,
            'late' => $late,
        ];
    }

    /** Đơn do lễ tân tạo tại quầy / qua điện thoại (UC07). */
    public function isWalkIn(): bool
    {
        return $this->source === self::SOURCE_WALK_IN;
    }

    /**
     * Tên khách để hiển thị: tên tài khoản nếu có, nếu không thì tên liên hệ
     * (A5 - UC07: khách đặt tại quầy có thể không có tài khoản).
     */
    public function customerName(): string
    {
        return $this->user?->full_name ?? $this->contact_name;
    }

    /**
     * UC09 bước 7 - Những lý do khiến phiếu KHÔNG xác nhận được (mảng rỗng = xác nhận được).
     * Dùng cho cả bảng "Kiểm tra trước khi xác nhận" trên trang chi tiết lẫn lúc bấm xác nhận.
     *
     * @return list<string>
     */
    public function confirmationProblems(): array
    {
        $problems = [];
        $room = $this->room;

        // A2: thông tin phiếu không còn hợp lệ.
        if ($this->check_in_date->lt(today())) {
            $problems[] = 'Ngày nhận phòng ('.$this->check_in_date->format('d/m/Y').') đã qua.';
        }

        if (! $room) {
            $problems[] = 'Phòng của phiếu này không còn tồn tại.';

            return $problems;
        }

        if ($this->guest_count > $room->capacity) {
            $problems[] = "Số khách ({$this->guest_count}) vượt quá sức chứa hiện tại của phòng (tối đa {$room->capacity} khách).";
        }

        // A4: phòng bảo trì / ngừng hoạt động.
        if (! $room->isBookable()) {
            $problems[] = 'Phòng đang bảo trì, không thể nhận khách.';
        }

        // A3 / QĐ03: trùng lịch với một phiếu hợp lệ KHÁC (loại chính phiếu này ra).
        $conflict = $room->bookings()
            ->overlapping($this->check_in_date->toDateString(), $this->check_out_date->toDateString())
            ->whereKeyNot($this->id)
            ->first();

        if ($conflict) {
            $problems[] = "Phòng đã có phiếu {$conflict->booking_code} trùng thời gian lưu trú "
                .'('.$conflict->check_in_date->format('d/m/Y').' - '.$conflict->check_out_date->format('d/m/Y').').';
        }

        return $problems;
    }

    // ===== UC14 - Phân phòng =====

    public function assignedBy()
    {
        return $this->belongsTo(User::class, 'assigned_by_user_id');
    }

    /** QĐ07: lịch sử phân phòng, mới nhất trước. */
    public function roomAssignments()
    {
        return $this->hasMany(RoomAssignment::class)->latest('assigned_at')->latest('id');
    }

    /** Đầu ra UC14: trạng thái phân phòng. */
    public function assignmentStatusLabel(): string
    {
        if (in_array($this->status, [BookingStatus::CheckedIn->value, BookingStatus::CheckedOut->value, BookingStatus::Completed->value], true)) {
            return 'Đã nhận phòng';
        }

        return $this->assigned_at ? 'Đã phân phòng' : 'Chưa phân phòng';
    }

    /** "Loại phòng" khách đặt = loại của phòng khách chọn lúc đặt (suy ra từ sức chứa). */
    public function roomTypeLabel(): string
    {
        return $this->room?->typeLabel() ?? '—';
    }

    /**
     * A3 / QĐ02 - Lý do KHÔNG phân phòng được cho đặt phòng này (null = được).
     */
    public function assignmentBlockReason(): ?string
    {
        return match ($this->status) {
            BookingStatus::Cancelled->value => 'Đặt phòng '.$this->booking_code.' đã bị hủy, không thể phân phòng.',
            BookingStatus::CheckedOut->value, BookingStatus::Completed->value => 'Đặt phòng '.$this->booking_code.' đã hoàn tất, không thể phân phòng.',
            BookingStatus::CheckedIn->value => 'Khách của đặt phòng '.$this->booking_code.' đã nhận phòng, không thể phân lại phòng.',
            default => null,
        };
    }

    /**
     * Bước 7 - Lý do phòng $room KHÔNG phân được cho đặt phòng này (null = phù hợp).
     * A5-A7, QĐ03-QĐ06.
     */
    public function roomAssignmentProblem(Room $room): ?string
    {
        $code = 'Phòng '.$room->room_code;

        // A6 / QĐ05
        if ($room->status === RoomStatus::Maintenance->value) {
            return $code.' đang bảo trì, không thể phân bổ cho khách.';
        }

        // QĐ05: phòng đang dọn / còn khách cũ thì chưa sẵn sàng đón khách vào ở NGAY hôm nay
        // (ngày sau thì phòng đã dọn xong, giống luật ở UC13).
        if ($this->check_in_date->isToday() && in_array($room->status, [RoomStatus::Cleaning->value, RoomStatus::Occupied->value], true)) {
            return $code.' đang ở trạng thái "'.$room->statusLabel().'", chưa sẵn sàng đón khách hôm nay.';
        }

        // A7 / QĐ03: sức chứa
        if ($room->capacity < $this->guest_count) {
            return $code.' chỉ chứa tối đa '.$room->capacity.' khách, không phù hợp với '.$this->guest_count.' khách của đặt phòng.';
        }

        // QĐ03: đúng loại phòng khách đã đặt
        if ($this->room && $room->typeLabel() !== $this->room->typeLabel()) {
            return $code.' là '.mb_strtolower($room->typeLabel()).', không đúng loại '.mb_strtolower($this->room->typeLabel()).' khách đã đặt.';
        }

        // A5 / QĐ04 / QĐ06: trùng thời gian với đặt phòng hợp lệ KHÁC
        $conflict = $room->bookings()
            ->overlapping($this->check_in_date->toDateString(), $this->check_out_date->toDateString())
            ->whereKeyNot($this->id)
            ->first();

        if ($conflict) {
            return $code.' đã có đặt phòng '.$conflict->booking_code.' trùng thời gian ('
                .$conflict->check_in_date->format('d/m/Y').' - '.$conflict->check_out_date->format('d/m/Y').'). Vui lòng chọn phòng khác.';
        }

        return null;
    }

    // ===== UC15 - Check-in =====

    public function checkedInBy()
    {
        return $this->belongsTo(User::class, 'checked_in_by_user_id');
    }

    /** QĐ05: hồ sơ khách lưu trú (người đứng tên nhận phòng trước). */
    public function stayGuests()
    {
        return $this->hasMany(StayGuest::class)->orderByDesc('is_primary')->orderBy('id');
    }

    /** UC16: người đứng tên nhận phòng. */
    public function primaryStayGuest()
    {
        return $this->hasOne(StayGuest::class)->where('is_primary', true);
    }

    /** UC16 - QĐ05: lịch sử cập nhật thông tin lưu trú. */
    public function stayInfoLogs()
    {
        return $this->hasMany(StayInfoLog::class)->latest('changed_at')->latest('id');
    }

    /**
     * UC16 - E3 / QĐ02: lý do KHÔNG được cập nhật thông tin lưu trú (null = được).
     */
    public function stayInfoUpdateBlockReason(): ?string
    {
        return match ($this->status) {
            BookingStatus::CheckedIn->value => null,
            BookingStatus::CheckedOut->value, BookingStatus::Completed->value => 'Khách của đặt phòng '.$this->booking_code.' đã trả phòng. Thông tin lưu trú chỉ được xem, không cập nhật.',
            default => 'Khách của đặt phòng '.$this->booking_code.' chưa check-in, chưa có thông tin lưu trú để cập nhật.',
        };
    }

    /** Số tiền cọc còn thiếu (QĐ08: phải đủ cọc mới được nhận phòng). */
    public function depositShortfall(): float
    {
        return max(round((float) $this->deposit_amount - $this->paidAmount(), 2), 0);
    }

    /**
     * Bước 8 - Các điều kiện CHƯA đạt để check-in (mảng rỗng = check-in được).
     * Mỗi phần tử: [mã lỗi, câu thông báo]. Mã dùng để giao diện gắn nút xử lý (phân phòng, thu tiền...).
     *
     * @return list<array{0: string, 1: string}>
     */
    public function checkInProblems(): array
    {
        $code = $this->booking_code;

        // A3 / QĐ02: trạng thái đặt phòng
        $statusProblem = match ($this->status) {
            BookingStatus::Cancelled->value => 'Đặt phòng '.$code.' đã bị hủy, không thể check-in.',
            BookingStatus::CheckedOut->value, BookingStatus::Completed->value => 'Đặt phòng '.$code.' đã hoàn tất, không thể check-in.',
            BookingStatus::CheckedIn->value => 'Khách của đặt phòng '.$code.' đã nhận phòng rồi.',
            BookingStatus::Pending->value => 'Đặt phòng '.$code.' chưa được xác nhận, chưa thể check-in.',
            default => null,
        };

        if ($statusProblem) {
            return [['status', $statusProblem]];
        }

        $problems = [];

        if ($this->check_in_date->isFuture()) {
            $problems[] = ['date', 'Chưa đến ngày nhận phòng ('.$this->check_in_date->format('d/m/Y').').'];
        } elseif ($this->check_out_date->lte(today())) {
            $problems[] = ['date', 'Đã qua ngày trả phòng ('.$this->check_out_date->format('d/m/Y').'), không thể check-in.'];
        }

        // A4 / QĐ03
        if (! $this->assigned_at) {
            $problems[] = ['assignment', 'Đặt phòng chưa được phân phòng. Vui lòng thực hiện Phân phòng trước khi check-in.'];
        }

        // A7 / QĐ07: phòng được phân phải sẵn sàng đón khách.
        $room = $this->room;

        if (! $room) {
            $problems[] = ['room', 'Phòng của đặt phòng không còn tồn tại. Vui lòng phân phòng lại.'];
        } elseif ($overdue = $room->bookings()->overdueStay()->whereKeyNot($this->id)->first()) {
            // Khách cũ ở quá hạn chưa trả phòng: nói rõ để lễ tân xử lý đúng chỗ.
            $problems[] = ['room', 'Phòng '.$room->room_code.' vẫn còn khách của đặt phòng '.$overdue->booking_code
                .' ở quá hạn trả phòng ('.$overdue->check_out_date->format('d/m/Y').'). '
                .'Vui lòng làm thủ tục trả phòng cho khách đó hoặc phân sang phòng khác.'];
        } elseif ($room->status !== RoomStatus::Available->value) {
            $problems[] = ['room', 'Phòng '.$room->room_code.' đang ở trạng thái "'.$room->statusLabel().'", chưa sẵn sàng đón khách. '
                .'Vui lòng cập nhật trạng thái phòng hoặc phân sang phòng khác.'];
        }

        // A8 / QĐ08: phải đủ tiền cọc.
        if (($shortfall = $this->depositShortfall()) > 0) {
            $problems[] = ['payment', 'Khách chưa thanh toán đủ tiền cọc: còn thiếu '.number_format($shortfall, 0, ',', '.')
                .' VND. Vui lòng thu tiền trước khi nhận phòng.'];
        }

        return $problems;
    }

    // ===== UC10 - Thanh toán =====

    /** QĐ08: tổng tiền khách đã trả (chỉ tính giao dịch thành công, không tính giao dịch đã hoàn). */
    public function paidAmount(): float
    {
        return (float) $this->transactions()->where('status', PaymentTransaction::STATUS_SUCCESS)->sum('amount');
    }

    /** Tổng khách phải trả = tiền phòng (chốt lúc đặt) + dịch vụ phát sinh trong lúc lưu trú. */
    public function grandTotal(): float
    {
        return round((float) $this->total_price + (float) $this->extra_charges_total, 2);
    }

    /** QĐ08: số tiền khách còn phải trả (tính cả dịch vụ phát sinh). */
    public function remainingToPay(): float
    {
        return max(round($this->grandTotal() - $this->paidAmount(), 2), 0);
    }

    /** Tính lại tổng dịch vụ phát sinh từ bảng booking_charges (gọi sau khi thêm / xoá). */
    public function refreshChargesTotal(): void
    {
        $this->update(['extra_charges_total' => (float) $this->charges()->sum('amount')]);
    }

    /**
     * QĐ08: trạng thái thanh toán của cả booking, tính từ số tiền đã trả.
     * (Khác với trạng thái từng khoản Payment.)
     */
    public function paymentStatusLabel(): string
    {
        $paid = $this->paidAmount();

        return match (true) {
            $paid <= 0 => 'Chưa thanh toán',
            $paid >= $this->grandTotal() => 'Đã thanh toán đủ',
            $paid < (float) $this->deposit_amount => 'Đã cọc một phần',
            default => 'Đã đặt cọc, còn nợ',
        };
    }

    /**
     * Lý do booking KHÔNG nhận thêm thanh toán (null = nhận được).
     * Chưa được xác nhận thì chưa thu tiền; đã huỷ / hoàn tất thì không thu nữa; trả đủ rồi thì A2.
     */
    public function paymentBlockReason(): ?string
    {
        return match (true) {
            $this->hasStatus(BookingStatus::Pending) => 'Phiếu đặt phòng chưa được xác nhận nên chưa thể thu tiền.',
            $this->hasStatus(BookingStatus::Cancelled) => 'Phiếu đặt phòng đã bị huỷ, không thể ghi nhận thanh toán.',
            $this->remainingToPay() <= 0 => 'Đặt phòng đã được thanh toán đủ, không còn khoản tiền cần thanh toán.',
            default => null,
        };
    }

    /**
     * Số đêm khách ĐÃ ĐẶT (căn cứ tính tiền phòng). Khách trả phòng sớm thì check_out_date
     * đã bị cắt về ngày trả thật, nên tính theo ngày trả phòng gốc.
     */
    public function nights(): int
    {
        return (int) $this->check_in_date->diffInDays($this->original_check_out_date ?? $this->check_out_date);
    }

    /** Số đêm khách thực ở (khác nights() khi trả phòng sớm). */
    public function stayedNights(): int
    {
        return (int) $this->check_in_date->diffInDays($this->check_out_date);
    }

    /** Số tiền còn lại phải trả sau tiền cọc. */
    public function remainingAmount(): float
    {
        return max((float) $this->total_price - (float) $this->deposit_amount, 0);
    }

    /**
     * UC08 bước 8 - "Dấu vân tay" phiên bản hiện tại của phiếu: đổi khi phiếu, khoản thanh toán
     * hoặc thông tin huỷ của phiếu thay đổi. Trang chi tiết hỏi định kỳ giá trị này;
     * thấy khác lúc mở trang nghĩa là có cập nhật mới -> nhắc người dùng tải lại.
     */
    public function liveVersion(): string
    {
        $parts = [$this->status, $this->updated_at?->timestamp];

        foreach ($this->payments()->orderBy('id')->get(['id', 'status', 'updated_at']) as $payment) {
            $parts[] = $payment->id.':'.$payment->status.':'.$payment->updated_at?->timestamp;
        }

        $parts[] = $this->cancellation()->value('updated_at');

        return md5(implode('|', $parts));
    }

    /** Nhãn tiếng Việt của trạng thái, dùng trong view. */
    public function displayStatusLabel(): string
    {
        return BookingStatus::labelOf($this->status);
    }
}
