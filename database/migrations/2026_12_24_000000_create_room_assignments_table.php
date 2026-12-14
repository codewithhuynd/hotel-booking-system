<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * UC14 - Phân phòng.
 *
 * Khi đặt, khách chọn một phòng (bookings.room_id = phòng YÊU CẦU). Lễ tân phân phòng = chốt phòng
 * cụ thể khách sẽ ở (giữ phòng đó hoặc đổi sang phòng khác cùng loại).
 *   - bookings.assigned_at / assigned_by_user_id: trạng thái phân phòng hiện tại (null = chưa phân phòng).
 *   - room_assignments: lịch sử từng lần phân phòng (QĐ07: mã đặt phòng, phòng, thời gian, lễ tân).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->timestamp('assigned_at')->nullable();
            $table->foreignId('assigned_by_user_id')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('room_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_room_id')->nullable()->constrained('rooms')->nullOnDelete(); // phòng trước đó
            $table->foreignId('room_id')->constrained('rooms')->cascadeOnDelete();               // phòng được phân
            $table->string('note', 255)->nullable();
            $table->foreignId('assigned_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('room_assignments');

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assigned_by_user_id');
            $table->dropColumn('assigned_at');
        });
    }
};
