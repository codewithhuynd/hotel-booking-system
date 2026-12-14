<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Email mới đang chờ xác nhận (UC03 - đổi email).
 * Email cũ vẫn dùng để đăng nhập cho tới khi khách bấm link xác nhận gửi tới email mới;
 * gõ nhầm email mới thì tài khoản không bị mất.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('pending_email')->nullable()->after('email');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('pending_email');
        });
    }
};
