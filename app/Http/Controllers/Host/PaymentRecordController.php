<?php

namespace App\Http\Controllers\Host;

use App\Enums\BookingStatus;
use App\Exceptions\PaymentRejectedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\RecordPaymentRequest;
use App\Models\Booking;
use App\Models\PaymentTransaction;
use App\Services\PaymentRecordingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * UC10 - Quản lý thanh toán: lễ tân tra cứu đặt phòng và ghi nhận tiền khách trả
 * (tiền mặt tại quầy hoặc chuyển khoản), kể cả trả một phần.
 */
class PaymentRecordController extends Controller
{
    /** Biểu thức SQL: tổng tiền đã trả (giao dịch thành công) của booking hiện tại. */
    private const PAID_SUM_SQL = "(select coalesce(sum(amount), 0) from payment_transactions where payment_transactions.booking_id = bookings.id and payment_transactions.status = 'success')";

    /** Bước 1-3: danh sách đặt phòng kèm trạng thái thanh toán, tìm theo mã / tên / SĐT. */
    public function index(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'in:owing,paid'],
        ]);

        $keyword = trim((string) ($filters['q'] ?? ''));

        // Nhập đúng một mã đặt phòng -> mở thẳng trang thu tiền của phiếu đó (QĐ09: khách không có
        // tài khoản chỉ cần đọc mã đặt phòng lễ tân đã đưa).
        if (preg_match('/^BK-[A-Z0-9]{4,}$/i', $keyword)) {
            if ($exact = Booking::where('booking_code', strtoupper($keyword))->first()) {
                return redirect()->route('host.payments.record', $exact);
            }
        }

        $bookings = Booking::query()
            ->with(['user', 'room'])
            ->select('bookings.*')
            ->selectRaw(self::PAID_SUM_SQL.' as paid_sum')
            ->where('status', '!=', BookingStatus::Pending->value) // chưa xác nhận thì chưa thu tiền
            ->when($keyword !== '', function (Builder $query) use ($keyword) {
                $like = '%'.$keyword.'%';

                $query->where(fn (Builder $query) => $query->where('booking_code', 'like', $like)
                    ->orWhere('contact_name', 'like', $like)
                    ->orWhere('contact_phone', 'like', $like)
                    ->orWhere('contact_email', 'like', $like)
                    ->orWhereHas('user', fn ($user) => $user->where('full_name', 'like', $like)->orWhere('email', 'like', $like)));
            })
            ->when(($filters['state'] ?? null) === 'owing', fn (Builder $query) => $query
                ->where('status', '!=', BookingStatus::Cancelled->value)
                ->whereRaw('(bookings.total_price + bookings.extra_charges_total) > '.self::PAID_SUM_SQL))
            ->when(($filters['state'] ?? null) === 'paid', fn (Builder $query) => $query
                ->whereRaw('(bookings.total_price + bookings.extra_charges_total) <= '.self::PAID_SUM_SQL))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        // A1: không tìm thấy đặt phòng.
        $notFoundMessage = null;

        if ($bookings->isEmpty()) {
            $notFoundMessage = preg_match('/^BK-/i', $keyword)
                ? 'Không tìm thấy thông tin đặt phòng có mã "'.$keyword.'".'
                : 'Không tìm thấy đặt phòng nào phù hợp.';
        }

        return view('host.payments.bookings', compact('bookings', 'notFoundMessage'));
    }

    /** Bước 4: thông tin đặt phòng, tổng tiền / đã trả / còn lại, form ghi nhận và lịch sử giao dịch. */
    public function show(Booking $booking)
    {
        $booking->load(['user', 'room', 'transactions' => fn ($query) => $query->with('recordedBy')->latest('recorded_at')->latest('id')]);

        return view('host.payments.record', [
            'booking' => $booking,
            'paid' => $booking->paidAmount(),
            'remaining' => $booking->remainingToPay(),
            'blockReason' => $booking->paymentBlockReason(),
            // Mỗi lần mở form có một khoá riêng (QĐ07); giữ khoá cũ khi quay lại sửa.
            'idempotencyKey' => old('idempotency_key', (string) Str::uuid()),
        ]);
    }

    /**
     * Một địa chỉ, 3 nút (input "action"):
     *   - "review"  : bước 7, kiểm tra rồi hiện trang xác nhận. CHƯA ghi gì.
     *   - "edit"    : quay lại form, giữ dữ liệu đã nhập.
     *   - "confirm" : bước 8-11, lễ tân xác nhận đã nhận tiền -> ghi giao dịch.
     * A5: lễ tân bấm "Huỷ" (chỉ là link quay lại) -> không có giao dịch nào được ghi.
     */
    public function store(Request $request, Booking $booking, PaymentRecordingService $recorder)
    {
        $backToForm = redirect()->route('host.payments.record', $booking);

        if ($request->input('action') === 'edit') {
            return $backToForm->withInput();
        }

        // QĐ07: form đã được ghi nhận rồi (bấm 2 lần, F5) -> báo lại kết quả, không ghi thêm.
        $alreadyRecorded = PaymentTransaction::where('idempotency_key', (string) $request->input('idempotency_key'))
            ->where('booking_id', $booking->id)
            ->first();

        if ($alreadyRecorded) {
            return $backToForm->with('success', 'Giao dịch '.$alreadyRecorded->transaction_code.' đã được ghi nhận trước đó, hệ thống không ghi trùng.')
                ->with('highlight', $alreadyRecorded->id);
        }

        // Bước 7: kiểm tra số tiền và thông tin giao dịch (A2, A3, QĐ05, QĐ07...).
        $validated = app(RecordPaymentRequest::class)->validated();

        if ($request->input('action') !== 'confirm') {
            return view('host.payments.record-review', [
                'booking' => $booking->load(['user', 'room']),
                'data' => $validated,
                'paid' => $booking->paidAmount(),
                'remaining' => $booking->remainingToPay(),
            ]);
        }

        // Bước 9-10: ghi giao dịch.
        try {
            $transaction = $recorder->record($booking, $validated, Auth::id());
        } catch (PaymentRejectedException $exception) {
            return $backToForm->withInput()->withErrors(['booking' => $exception->getMessage()]);
        } catch (\Throwable $exception) {
            // A6: transaction CSDL bị huỷ -> số đã trả / còn lại / trạng thái giữ nguyên như trước.
            Log::error('Ghi nhận thanh toán thất bại.', ['booking_id' => $booking->id, 'staff_id' => Auth::id(), 'exception' => $exception]);

            return $backToForm->withInput()
                ->withErrors(['booking' => 'Không thể ghi nhận thanh toán do lỗi hệ thống. Dữ liệu chưa thay đổi, vui lòng thử lại.']);
        }

        $booking->refresh();
        $remaining = $booking->remainingToPay();

        // Bước 11: thông báo kết quả + làm nổi bật giao dịch vừa ghi trong lịch sử.
        notifyUser($booking->user, 'Khách sạn đã ghi nhận thanh toán', 'Đã ghi nhận '.number_format((float) $transaction->amount, 0, ',', '.')
            .' VND cho booking #'.$booking->booking_code.'. Còn lại: '.number_format($remaining, 0, ',', '.').' VND.', 'success', [
                'booking_id' => $booking->id,
                'booking_code' => $booking->booking_code,
                'url' => route('guest.bookings.show', $booking),
            ]);

        return $backToForm
            ->with('success', 'Đã ghi nhận giao dịch '.$transaction->transaction_code.': '
                .number_format((float) $transaction->amount, 0, ',', '.').' VND ('.$transaction->methodLabel().'). '
                .($remaining > 0
                    ? 'Khách còn phải trả '.number_format($remaining, 0, ',', '.').' VND.'
                    : 'Khách đã thanh toán đủ.'))
            ->with('highlight', $transaction->id);
    }
}
