<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * UC16 - QĐ05: một lần cập nhật thông tin lưu trú (chỉ ghi tên mục đã sửa - QĐ06).
 */
class StayInfoLog extends Model
{
    protected $fillable = ['booking_id', 'summary', 'changed_by_user_id', 'changed_at'];

    protected $casts = ['changed_at' => 'datetime'];

    public function changedBy()
    {
        return $this->belongsTo(User::class, 'changed_by_user_id');
    }
}
