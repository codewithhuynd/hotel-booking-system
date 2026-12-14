<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Một dịch vụ phát sinh trong thời gian lưu trú (minibar, giặt ủi, ăn uống, phụ thu trả phòng muộn...).
 * Thành tiền = số lượng × đơn giá, luôn tính ở server (không tin số gửi lên).
 * Cộng dồn vào bookings.extra_charges_total -> khách phải trả đủ trước khi check-out.
 */
class BookingCharge extends Model
{
    protected $fillable = [
        'booking_id',
        'description',
        'quantity',
        'unit_price',
        'amount',
        'note',
        'created_by_user_id',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'unit_price' => 'decimal:2',
        'amount' => 'decimal:2',
    ];

    /** Gợi ý tên dịch vụ hay dùng (lễ tân vẫn gõ tên khác được). */
    public const SUGGESTIONS = [
        'Minibar',
        'Giặt ủi',
        'Ăn sáng thêm',
        'Đồ uống tại quầy bar',
        'Đưa đón sân bay',
        'Phụ thu trả phòng muộn',
        'Phụ thu thêm người',
        'Bồi thường hư hỏng đồ dùng',
    ];

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
