<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * UC07 - Tiếp nhận đặt phòng trực tiếp (tại quầy / qua điện thoại).
 *
 * - user_id cho phép rỗng: A5, khách đặt qua lễ tân có thể CHƯA có tài khoản trên website.
 *   Khi đó thông tin khách nằm ở các cột contact_name / contact_phone / contact_email.
 * - source: kênh đặt phòng ("online" = khách tự đặt trên web, "walk_in" = lễ tân nhập).
 * - created_by_user_id: QĐ08, nhân viên đã tiếp nhận đơn, để tra cứu và đối soát.
 *   nullOnDelete: lỡ xoá tài khoản nhân viên thì đơn vẫn còn (chỉ mất tên người tiếp nhận).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->change();

            $table->string('source', 20)->default('online')->after('user_id');

            $table->foreignId('created_by_user_id')
                ->nullable()
                ->after('source')
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by_user_id');
            $table->dropColumn('source');
            // user_id vẫn để cho phép rỗng: đổi lại NOT NULL sẽ lỗi nếu đã có đơn tại quầy không gắn tài khoản.
        });
    }
};
