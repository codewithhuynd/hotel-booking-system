<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * UC11 - QĐ07: lúc huỷ, tính theo chính sách huỷ và LƯU LẠI:
 *   - refund_amount    : số tiền khách sạn phải hoàn cho khách (xử lý ở UC12 - Hoàn tiền, QĐ08);
 *   - forfeited_amount : số tiền khách sạn được giữ lại (vd. khách huỷ muộn thì mất cọc).
 * Lưu tại thời điểm huỷ để sau này đổi chính sách cũng không làm sai các phiếu đã huỷ.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_cancellations', function (Blueprint $table) {
            $table->decimal('refund_amount', 12, 2)->default(0)->after('reason');
            $table->decimal('forfeited_amount', 12, 2)->default(0)->after('refund_amount');
        });

        // Phiếu đã huỷ trước đây mà CHƯA hoàn tiền xong: số phải hoàn = các khoản khách đã chuyển
        // (đã xác nhận hoặc đã gửi minh chứng) - giống cách tính cũ.
        $pending = DB::table('booking_cancellations')->where('refund_completed', false)->get(['id', 'booking_id']);

        foreach ($pending as $cancellation) {
            $amount = DB::table('payments')
                ->where('booking_id', $cancellation->booking_id)
                ->whereIn('status', ['pending', 'paid'])
                ->sum('deposit_amount');

            DB::table('booking_cancellations')->where('id', $cancellation->id)->update(['refund_amount' => $amount]);
        }
    }

    public function down(): void
    {
        Schema::table('booking_cancellations', function (Blueprint $table) {
            $table->dropColumn(['refund_amount', 'forfeited_amount']);
        });
    }
};
