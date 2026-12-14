<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trả phòng thực tế:
 *   - original_check_out_date : ngày trả phòng khách ĐÃ ĐẶT, giữ lại khi khách trả phòng sớm
 *                               (check_out_date được cắt về ngày trả thật để mở lại phòng cho khách khác);
 *   - checked_out_at / checked_out_by_user_id : thời điểm và nhân viên làm thủ tục trả phòng;
 *   - extra_charges_total : tổng tiền dịch vụ phát sinh trong lúc lưu trú (bảng booking_charges),
 *                           lưu sẵn để các truy vấn "còn nợ" tính được bằng SQL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->date('original_check_out_date')->nullable()->after('check_out_date');
            $table->timestamp('checked_out_at')->nullable()->after('checked_in_by_user_id');
            $table->foreignId('checked_out_by_user_id')->nullable()->after('checked_out_at')->constrained('users')->nullOnDelete();
            $table->decimal('extra_charges_total', 12, 2)->default(0)->after('total_price');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('checked_out_by_user_id');
            $table->dropColumn(['original_check_out_date', 'checked_out_at', 'extra_charges_total']);
        });
    }
};
