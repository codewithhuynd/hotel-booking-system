<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * UC15 - Check-in (Nhận phòng).
 *
 * stay_guests = hồ sơ khách lưu trú lễ tân ghi lại sau khi xem giấy tờ bản gốc (QĐ05).
 * QĐ06 (bảo vệ dữ liệu cá nhân): KHÔNG lưu ảnh giấy tờ; số CCCD / hộ chiếu được MÃ HOÁ trong CSDL
 * (cast "encrypted" ở model) và chỉ hiện dạng che bớt trên giao diện.
 *
 * bookings.checked_in_at / checked_in_by_user_id: thời gian check-in và lễ tân thực hiện (QĐ10).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stay_guests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->string('full_name');
            $table->date('date_of_birth');
            $table->string('document_type', 20);          // cccd | passport
            $table->text('document_number');               // mã hoá
            $table->string('document_last4', 4);           // 4 số cuối để đối chiếu nhanh, không lộ toàn bộ số
            $table->string('nationality', 100);
            $table->string('phone', 20)->nullable();
            $table->string('email')->nullable();
            $table->boolean('is_primary')->default(true);  // người đứng tên nhận phòng
            $table->foreignId('recorded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->timestamp('checked_in_at')->nullable();
            $table->foreignId('checked_in_by_user_id')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('checked_in_by_user_id');
            $table->dropColumn('checked_in_at');
        });

        Schema::dropIfExists('stay_guests');
    }
};
