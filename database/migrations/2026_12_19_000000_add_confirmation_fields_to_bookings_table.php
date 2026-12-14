<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * UC09 - QĐ07: lưu THỜI ĐIỂM xác nhận và NHÂN VIÊN thực hiện xác nhận phiếu đặt phòng.
 * nullOnDelete: lỡ xoá tài khoản nhân viên thì phiếu vẫn còn (chỉ mất tên người xác nhận).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->timestamp('confirmed_at')->nullable()->after('booked_at');

            $table->foreignId('confirmed_by_user_id')
                ->nullable()
                ->after('confirmed_at')
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('confirmed_by_user_id');
            $table->dropColumn('confirmed_at');
        });
    }
};
