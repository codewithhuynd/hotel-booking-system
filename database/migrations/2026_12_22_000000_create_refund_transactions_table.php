<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * UC12 - Xử lý hoàn tiền.
 *
 * Bảng "refund_transactions" = từng LẦN lễ tân trả tiền lại cho khách (sổ chi hoàn tiền).
 *   - QĐ09: mỗi lần hoàn liên kết với MỘT giao dịch thu tiền ban đầu (payment_transaction_id).
 *   - QĐ10: lưu số tiền, phương thức, thời gian, trạng thái, lý do / ghi chú, nhân viên thực hiện.
 *   - QĐ11: chống hoàn trùng bằng idempotency_key (bấm gửi 2 lần) và (method, reference_code)
 *     (một lệnh chuyển khoản chỉ ghi được một lần); tổng hoàn của một giao dịch thu
 *     không vượt số tiền của giao dịch đó (kiểm tra trong RefundService).
 *
 * Thêm vào booking_cancellations các cột phê duyệt (QĐ12): khoản hoàn vượt hạn mức của
 * lễ tân thì phải được chủ khách sạn duyệt trước.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refund_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('refund_code', 20)->unique();                // Mã hoàn tiền nội bộ HT-XXXXXXXX
            $table->foreignId('booking_cancellation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_transaction_id')->constrained()->cascadeOnDelete(); // QĐ09
            $table->decimal('amount', 12, 2);
            $table->string('method', 20);                                // cash | banking (QĐ07)
            $table->string('reference_code', 100)->nullable();           // mã lệnh chuyển khoản hoàn tiền
            $table->string('bank_name')->nullable();                     // tài khoản nhận tiền tại thời điểm hoàn
            $table->string('bank_account_number', 50)->nullable();
            $table->string('bank_account_name')->nullable();
            $table->string('status', 20)->default('completed');
            $table->text('note')->nullable();
            $table->string('idempotency_key', 64)->nullable()->unique();
            $table->foreignId('refunded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('refunded_at');
            $table->timestamps();

            $table->unique(['method', 'reference_code']);
        });

        Schema::table('booking_cancellations', function (Blueprint $table) {
            $table->timestamp('refund_approval_requested_at')->nullable();
            $table->foreignId('refund_approval_requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('refund_approved_at')->nullable();
            $table->foreignId('refund_approved_by')->nullable()->constrained('users')->nullOnDelete();
        });

        // Dữ liệu cũ: các giao dịch thu đã bị đánh dấu "đã hoàn" -> ghi lại thành lần hoàn tiền tương ứng.
        $refunded = DB::table('payment_transactions as t')
            ->join('booking_cancellations as c', 'c.booking_id', '=', 't.booking_id')
            ->where('t.status', 'refunded')
            ->select('t.id', 't.booking_id', 't.amount', 'c.id as cancellation_id', 'c.refund_transaction_code',
                'c.bank_name', 'c.bank_account_number', 'c.bank_account_name', 'c.refund_completed_at')
            ->get();

        foreach ($refunded as $row) {
            DB::table('refund_transactions')->insert([
                'refund_code' => 'HT-'.strtoupper(Str::random(8)),
                'booking_cancellation_id' => $row->cancellation_id,
                'booking_id' => $row->booking_id,
                'payment_transaction_id' => $row->id,
                'amount' => $row->amount,
                'method' => 'banking',
                'bank_name' => $row->bank_name,
                'bank_account_number' => $row->bank_account_number,
                'bank_account_name' => $row->bank_account_name,
                'status' => 'completed',
                'note' => 'Chuyển từ dữ liệu hoàn tiền cũ'.($row->refund_transaction_code ? ' (mã: '.$row->refund_transaction_code.')' : '').'.',
                'refunded_at' => $row->refund_completed_at ?? now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('booking_cancellations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('refund_approval_requested_by');
            $table->dropConstrainedForeignId('refund_approved_by');
            $table->dropColumn(['refund_approval_requested_at', 'refund_approved_at']);
        });

        Schema::dropIfExists('refund_transactions');
    }
};
