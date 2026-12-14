<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * UC13 - Quản lý trạng thái phòng.
 *
 * QĐ08: mọi lần đổi trạng thái phòng đều được ghi lại (từ trạng thái nào sang trạng thái nào,
 * lúc nào, nhân viên nào, vì sao) vào bảng room_status_logs, kể cả khi đổi tự động lúc check-in / check-out.
 * Hai cột mới ở rooms giữ lần cập nhật gần nhất để hiển thị nhanh ở danh sách phòng (đầu ra của UC).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('room_status_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->string('source', 20)->default('manual');   // manual | check_in | check_out | room_edit
            $table->foreignId('booking_id')->nullable()->constrained()->nullOnDelete(); // đặt phòng liên quan (check-in / check-out)
            $table->string('note', 255)->nullable();
            $table->foreignId('changed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('changed_at');
            $table->timestamps();

            $table->index(['room_id', 'changed_at']);
        });

        Schema::table('rooms', function (Blueprint $table) {
            $table->timestamp('status_changed_at')->nullable();
            $table->foreignId('status_changed_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->dropConstrainedForeignId('status_changed_by');
            $table->dropColumn('status_changed_at');
        });

        Schema::dropIfExists('room_status_logs');
    }
};
