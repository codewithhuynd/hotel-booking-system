<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * UC16 - Quản lý thông tin lưu trú.
 *
 * - Người đi cùng (is_primary = false) có thể là trẻ em chưa có giấy tờ -> các cột giấy tờ cho phép null.
 *   Người đứng tên nhận phòng vẫn bắt buộc giấy tờ (kiểm tra ở Form Request).
 * - stay_info_logs (QĐ05): ghi lại mỗi lần lễ tân cập nhật thông tin lưu trú (ai, lúc nào, sửa mục nào).
 *   QĐ06: chỉ ghi TÊN mục đã sửa, không ghi giá trị cũ / mới để không lộ dữ liệu cá nhân.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stay_guests', function (Blueprint $table) {
            $table->string('document_type', 20)->nullable()->change();
            $table->text('document_number')->nullable()->change();
            $table->string('document_last4', 4)->nullable()->change();
        });

        Schema::create('stay_info_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->string('summary', 500);
            $table->foreignId('changed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('changed_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stay_info_logs');
        // Không đổi lại NOT NULL: có thể đã có người đi cùng không giấy tờ.
    }
};
