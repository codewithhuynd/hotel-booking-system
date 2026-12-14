<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hệ thống TỰ huỷ phiếu (quá hạn cọc, quá hạn xác nhận, khách không đến) cũng phải để lại hồ sơ huỷ
 * như khi người huỷ, để tiền khách đã trả không bị "mất dấu":
 *   - cancelled_by_user_id được để trống (không có nhân viên nào bấm huỷ);
 *   - cancelled_by_type thêm giá trị "system" (đổi enum sang chuỗi ngắn cho dễ mở rộng).
 * Chỉ nới ràng buộc, dữ liệu cũ giữ nguyên.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_cancellations', function (Blueprint $table) {
            $table->unsignedBigInteger('cancelled_by_user_id')->nullable()->change();
            $table->string('cancelled_by_type', 20)->nullable()->change();
        });
    }

    public function down(): void
    {
        // Không thu hẹp lại: các hồ sơ "system" đã có sẽ vi phạm ràng buộc cũ.
    }
};
