<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Khoá tài khoản thay vì xoá: locked_at = NULL là đang hoạt động, có ngày giờ là đã bị khoá từ lúc đó.
 * Giữ lại tài khoản (và mọi dữ liệu liên quan) để còn tra cứu lịch sử sau này.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('locked_at')->nullable()->after('email_verified_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('locked_at');
        });
    }
};
