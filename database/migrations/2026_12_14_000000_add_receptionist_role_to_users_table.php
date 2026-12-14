<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Thêm vai trò "receptionist" (lễ tân) vào cột users.role.
 *
 * Dùng ->change() của Laravel để sửa cột enum: chạy được trên MySQL (Laragon)
 * lẫn SQLite (khi chạy test), không cần viết câu lệnh SQL riêng cho từng loại database.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['host', 'receptionist', 'guest'])->default('guest')->change();
        });
    }

    public function down(): void
    {
        // Chuyển lễ tân về khách trước khi bỏ giá trị "receptionist" để không lỗi dữ liệu.
        DB::table('users')->where('role', 'receptionist')->update(['role' => 'guest']);

        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['host', 'guest'])->default('guest')->change();
        });
    }
};
