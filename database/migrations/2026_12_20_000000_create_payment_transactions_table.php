<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * UC10 - Quản lý thanh toán.
 *
 * Bảng "payments" (có sẵn) = các KHOẢN PHẢI TRẢ của booking (cọc, phần còn lại).
 * Bảng mới "payment_transactions" = từng LẦN khách thực sự trả tiền (sổ thu tiền).
 *   -> Khách trả nhiều lần, trả một phần (A7) đều ghi được; tổng đã trả = cộng các giao dịch.
 *
 * QĐ06: lưu số tiền, phương thức, thời gian, trạng thái và lễ tân ghi nhận.
 * QĐ07: chống ghi trùng bằng
 *   - idempotency_key: mỗi lần mở form có một khoá riêng; bấm gửi 2 lần chỉ ghi 1 giao dịch;
 *   - (method, reference_code): một mã giao dịch ngân hàng chỉ ghi nhận được một lần.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_code', 20)->unique();          // Mã giao dịch nội bộ TT-XXXXXXXX
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete(); // QĐ01
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete(); // khoản phải trả liên quan (nếu có)
            $table->decimal('amount', 12, 2);
            $table->string('method', 20);                               // cash | banking (QĐ02)
            $table->string('reference_code', 100)->nullable();          // mã giao dịch ngân hàng (chuyển khoản)
            $table->string('status', 20)->default('success');           // success | refunded
            $table->text('note')->nullable();
            $table->string('idempotency_key', 64)->nullable()->unique();
            $table->foreignId('recorded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('recorded_at');
            $table->timestamps();

            $table->unique(['method', 'reference_code']);
        });

        // Chép các khoản ĐÃ thanh toán / ĐÃ hoàn trước đây sang sổ giao dịch, để tổng đã trả của booking cũ vẫn đúng.
        $paidPayments = DB::table('payments')->whereIn('status', ['paid', 'refunded'])->get();

        foreach ($paidPayments as $payment) {
            DB::table('payment_transactions')->insert([
                'transaction_code' => 'TT-'.strtoupper(Str::random(8)),
                'booking_id' => $payment->booking_id,
                'payment_id' => $payment->id,
                'amount' => $payment->deposit_amount,
                'method' => $payment->payment_method === 'cash' ? 'cash' : 'banking',
                'status' => $payment->status === 'refunded' ? 'refunded' : 'success',
                'note' => 'Chuyển từ dữ liệu thanh toán cũ.',
                'recorded_at' => $payment->paid_at ?? $payment->updated_at ?? now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_transactions');
    }
};
