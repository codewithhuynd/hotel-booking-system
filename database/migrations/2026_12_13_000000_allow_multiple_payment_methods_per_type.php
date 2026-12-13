<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Bỏ ràng buộc unique trên payment_methods.type để host có thể tạo nhiều
 * phương thức cùng loại (ví dụ hai tài khoản ngân hàng khác nhau).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_methods', function (Blueprint $table) {
            $table->dropUnique(['type']);
            $table->index('type');
        });
    }

    public function down(): void
    {
        Schema::table('payment_methods', function (Blueprint $table) {
            $table->dropIndex(['type']);
            $table->unique('type');
        });
    }
};
