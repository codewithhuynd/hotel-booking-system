<?php

namespace App\Http\Controllers\Host;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\RoomStatus;
use App\Exceptions\CancellationRejectedException;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Room;
use App\Models\RoomStatusLog;
use App\Services\BookingCancellationService;
use App\Services\BookingConfirmationMailer;
use App\Services\BookingExpiryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Host quản lý booking: xem danh sách, duyệt, check-in, check-out, huỷ và hoàn tiền cọc.
 *
 * Vòng đời một booking (xem thêm App\Enums\BookingStatus):
 *   pending → (host duyệt) awaiting_deposit → (host xác nhận cọc) confirmed
 *           → (check-in) checked_in → (check-out) checked_out → completed
 *   Bất kỳ lúc nào trước khi check-in đều có thể chuyển sang cancelled.
 */
class BookingController extends Controller
{
    /**
     * UC08 (phía lễ tân) bước 1-3: tra cứu danh sách phiếu theo mã, tên / SĐT / email khách,
     * phòng, trạng thái, ngày nhận phòng (QĐ03).
     */
    public function index(Request $request, BookingExpiryService $expiryService)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_keys(BookingStatus::options()))],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ], [
            'to.after_or_equal' => 'Ngày kết thúc phải bằng hoặc sau ngày bắt đầu.',
        ]);

        $keyword = trim((string) ($filters['q'] ?? ''));

        try {
            // Áp dụng quy tắc tự huỷ khi mở danh sách (phòng khi scheduler chưa chạy), tối đa 1 lần / 5 phút.
            $expiryService->runThrottled();

            // Nhập ĐÚNG một mã đặt phòng (QĐ01: mã là duy nhất) -> mở thẳng phiếu đó, khỏi phải bấm thêm.
            if ($this->looksLikeBookingCode($keyword)) {
                $exact = Booking::where('booking_code', strtoupper($keyword))->first();

                if ($exact) {
                    return redirect()->route('host.bookings.show', $exact);
                }
            }

            $bookings = Booking::with([
                'user',
                'room',
                'cancellation',
                'depositPayment',
                'finalPayment',
            ])
                ->when($keyword !== '', function ($query) use ($keyword) {
                    $like = '%'.$keyword.'%';

                    $query->where(function ($query) use ($like) {
                        $query->where('booking_code', 'like', $like)
                            ->orWhere('contact_name', 'like', $like)
                            ->orWhere('contact_phone', 'like', $like)
                            ->orWhere('contact_email', 'like', $like)
                            ->orWhereHas('user', fn ($user) => $user->where('full_name', 'like', $like)->orWhere('email', 'like', $like))
                            ->orWhereHas('room', fn ($room) => $room->where('room_name', 'like', $like)->orWhere('room_code', 'like', $like));
                    });
                })
                ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
                ->when($filters['from'] ?? null, fn ($query, string $from) => $query->whereDate('check_in_date', '>=', $from))
                ->when($filters['to'] ?? null, fn ($query, string $to) => $query->whereDate('check_in_date', '<=', $to))
                ->latest()
                ->paginate(15)
                ->withQueryString();

            // UC09 bước 2: số phiếu đang chờ xác nhận, hiện thành nút lọc nhanh.
            $pendingCount = Booking::where('status', BookingStatus::Pending->value)->count();

            // Hai việc hệ thống không tự xử lý thay được -> hiện thành cảnh báo đầu trang.
            $attention = array_values(array_filter([
                [
                    'title' => 'Khách ở quá hạn trả phòng',
                    'hint' => 'Làm thủ tục check-out (thu thêm phụ thu nếu có) để phòng được dọn cho khách kế tiếp.',
                    'route' => 'host.bookings.show',
                    'bookings' => Booking::overdueStay()->orderBy('check_out_date')->get(['id', 'booking_code']),
                ],
                [
                    'title' => 'Minh chứng cọc chưa được duyệt dù đã tới ngày nhận phòng',
                    'hint' => 'Kiểm tra tài khoản ngân hàng rồi duyệt hoặc hủy phiếu.',
                    'route' => 'host.bookings.show',
                    'bookings' => Booking::unreviewedDepositProof()->orderBy('check_in_date')->get(['id', 'booking_code']),
                ],
            ], fn (array $item) => $item['bookings']->isNotEmpty()));
        } catch (\Throwable $exception) {
            return $this->loadFailed($request, $exception);
        }

        // A3: thông báo rõ khi tra cứu không ra kết quả.
        $notFoundMessage = null;

        if ($bookings->isEmpty()) {
            $notFoundMessage = match (true) {
                $this->looksLikeBookingCode($keyword) => 'Không tìm thấy phiếu đặt phòng có mã "'.$keyword.'". Vui lòng kiểm tra lại mã.',
                collect($filters)->filter(fn ($value) => filled($value))->isNotEmpty() => 'Không tìm thấy phiếu đặt phòng nào khớp với tiêu chí tìm kiếm.',
                default => 'Chưa có phiếu đặt phòng nào trên hệ thống.',
            };
        }

        return view('host.bookings.index', [
            'bookings' => $bookings,
            'statusOptions' => BookingStatus::options(),
            'notFoundMessage' => $notFoundMessage,
            'pendingCount' => $pendingCount,
            'attention' => $attention,
        ]);
    }

    /** UC08 bước 4-6: chi tiết phiếu (QĐ04: khách, phòng, thời gian lưu trú, chi phí, trạng thái). */
    public function show(Request $request, Booking $booking)
    {
        try {
            $booking->load([
                'user',
                'createdBy',
                'confirmedBy',
                'room',
                'depositPayment',
                'finalPayment',
                'payments',
                'cancellation.cancelledBy',
                'charges.createdBy',
            ]);

            $liveVersion = $booking->liveVersion();

            // UC09 bước 5: kiểm tra sẵn để lễ tân thấy phiếu có xác nhận được không trước khi bấm.
            $confirmationProblems = $booking->hasStatus(BookingStatus::Pending) ? $booking->confirmationProblems() : [];
        } catch (\Throwable $exception) {
            return $this->loadFailed($request, $exception);
        }

        return view('host.bookings.show', compact('booking', 'liveVersion', 'confirmationProblems'));
    }

    /** UC08 bước 8: trang chi tiết hỏi định kỳ để biết phiếu có thay đổi mới (vd. khách vừa gửi minh chứng cọc). */
    public function status(Booking $booking)
    {
        return response()->json([
            'version' => $booking->liveVersion(),
            'status' => $booking->status,
            'status_label' => $booking->displayStatusLabel(),
        ]);
    }

    /** Chuỗi có dạng mã đặt phòng BK-XXXXXXXX (không phân biệt hoa thường)? */
    private function looksLikeBookingCode(string $keyword): bool
    {
        return (bool) preg_match('/^BK-[A-Z0-9]{4,}$/i', $keyword);
    }

    /** A6 (UC08): lỗi khi truy vấn -> trang báo lỗi có nút "Thử lại", chi tiết lỗi chỉ ghi log. */
    private function loadFailed(Request $request, \Throwable $exception)
    {
        Log::error('Không tải được thông tin đặt phòng (quản trị).', ['user_id' => Auth::id(), 'url' => $request->fullUrl(), 'exception' => $exception]);

        return response()->view('errors.booking-load-failed', [
            'retryUrl' => $request->fullUrl(),
            'backUrl' => route('host.bookings.index'),
        ], 503);
    }

    /**
     * UC09 - Xác nhận đặt phòng (lễ tân / chủ khách sạn).
     *
     * Bước 7: kiểm tra phiếu còn "Chờ xác nhận" (A1 / QĐ02), thông tin hợp lệ (A2),
     *         phòng không trùng lịch (A3 / QĐ03), không bảo trì (A4).
     * Bước 8-10: tạo khoản cọc với hạn chót (QĐ04, QĐ06), chuyển "Chờ đặt cọc" (QĐ05),
     *            lưu thời điểm + nhân viên xác nhận (QĐ07).
     * Bước 11: báo khách trong ứng dụng + email; email lỗi không làm hỏng việc xác nhận (A6).
     */
    public function confirm(Booking $booking)
    {
        // A1: kiểm tra nhanh trước khi mở transaction.
        if (! $booking->hasStatus(BookingStatus::Pending)) {
            return back()->with('error', $this->alreadyHandledMessage($booking));
        }

        try {
            $result = DB::transaction(function () use ($booking) {
                // Khoá dòng phiếu rồi đọc lại: 2 lễ tân cùng bấm xác nhận / một người bấm huỷ cùng lúc
                // thì người sau phải chờ người trước xong và sẽ thấy trạng thái mới (A1).
                $locked = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

                if (! $locked->hasStatus(BookingStatus::Pending)) {
                    return ['error' => $this->alreadyHandledMessage($locked)];
                }

                // Khoá luôn dòng phòng để không ai tạo phiếu trùng lịch chen vào lúc này (QĐ03).
                Room::query()->whereKey($locked->room_id)->lockForUpdate()->first();

                if ($problems = $locked->confirmationProblems()) {
                    return ['problems' => $problems];
                }

                $locked->update([
                    'status' => BookingStatus::AwaitingDeposit->value,   // QĐ05
                    'confirmed_at' => now(),                              // QĐ07
                    'confirmed_by_user_id' => Auth::id(),                 // QĐ07
                ]);

                // UC14: khách đặt online đã chọn đúng một phòng cụ thể và phòng vừa được kiểm tra hợp lệ ở trên
                // -> ghi nhận luôn là đã phân phòng, lễ tân không phải vào "Phân phòng" chọn lại cùng phòng đó.
                // Muốn đổi sang phòng khác thì vẫn dùng trang Phân phòng như bình thường.
                if (! $locked->assigned_at) {
                    $locked->update(['assigned_at' => now(), 'assigned_by_user_id' => Auth::id()]);

                    $locked->roomAssignments()->create([
                        'room_id' => $locked->room_id,
                        'note' => 'Tự phân phòng khách đã chọn khi xác nhận đặt phòng.',
                        'assigned_by_user_id' => Auth::id(),
                        'assigned_at' => $locked->assigned_at,
                    ]);
                }

                // QĐ04: số tiền cọc = tỷ lệ khách sạn cấu hình, đã tính và "chụp" lại lúc khách đặt
                // (đúng con số khách đã thấy khi đặt). QĐ06: hạn chót theo cấu hình (mặc định 24 giờ).
                // QĐ08: khoản cọc ở trạng thái "Chưa thanh toán" - xác nhận KHÔNG có nghĩa là đã trả tiền.
                $deposit = Payment::firstOrCreate(
                    [
                        'booking_id' => $locked->id,
                        'type' => PaymentType::Deposit->value,
                    ],
                    [
                        'transaction_code' => 'DEP-'.strtoupper(Str::random(10)),
                        'deposit_amount' => $locked->deposit_amount,
                        'payment_method' => 'banking',
                        'status' => PaymentStatus::Unpaid->value,
                        'deposit_deadline' => now()->addHours(config('hotel.deposit_deadline_hours', 24)),
                    ]
                );

                return ['booking' => $locked, 'deposit' => $deposit];
            });
        } catch (\Throwable $exception) {
            // A7: transaction lỗi thì CSDL huỷ mọi thay đổi -> phiếu giữ nguyên "Chờ xác nhận".
            Log::error('Xác nhận đặt phòng thất bại.', ['booking_id' => $booking->id, 'staff_id' => Auth::id(), 'exception' => $exception]);

            return back()->with('error', 'Xác nhận đặt phòng thất bại do lỗi hệ thống. Phiếu vẫn giữ trạng thái "Chờ xác nhận", vui lòng thử lại.');
        }

        if (isset($result['error'])) {
            return back()->with('error', $result['error']);
        }

        // A2 / A3 / A4: liệt kê các điểm cần kiểm tra, không xác nhận.
        if (isset($result['problems'])) {
            return back()->withErrors(['confirm' => $result['problems']])
                ->with('error', 'Không thể xác nhận phiếu '.$booking->booking_code.'. Vui lòng kiểm tra:');
        }

        /** @var Booking $confirmed */
        $confirmed = $result['booking'];
        $deposit = $result['deposit'];
        $deadline = $deposit->deposit_deadline?->format('H:i d/m/Y');

        notifyUser($confirmed->user, 'Đặt phòng đã được xác nhận', 'Khách sạn đã xác nhận booking #'.$confirmed->booking_code.'. Vui lòng đặt cọc '
            .number_format((float) $deposit->deposit_amount, 0, ',', '.').' VND trước '.$deadline.'.', 'success', [
                'booking_id' => $confirmed->id,
                'booking_code' => $confirmed->booking_code,
                'url' => route('guest.bookings.show', ['booking' => $confirmed->id]),
            ]);

        // Bước 11 + A6: gửi email; lỗi gửi mail không làm hỏng việc xác nhận đã lưu.
        $mailSent = app(BookingConfirmationMailer::class)->send($confirmed, $deposit);

        // Bước 10: báo kết quả cho lễ tân.
        return back()->with('success', 'Đã xác nhận phiếu '.$confirmed->booking_code.'. Trạng thái: Chờ đặt cọc. '
            .'Tiền cọc '.number_format((float) $deposit->deposit_amount, 0, ',', '.').' VND, hạn chót '.$deadline.'.'
            .($mailSent ? ' Đã gửi email thông báo cho khách.' : ' Lưu ý: chưa gửi được email cho khách, hãy liên hệ khách qua số '.$confirmed->contact_phone.'.'));
    }

    /** A1: thông báo khi phiếu không còn ở trạng thái "Chờ xác nhận". */
    private function alreadyHandledMessage(Booking $booking): string
    {
        return 'Phiếu '.$booking->booking_code.' đã được xử lý trước đó (trạng thái hiện tại: '
            .$booking->displayStatusLabel().'), không thể xác nhận.';
    }

    /**
     * Khách trả phòng. Chỉ cho trả phòng khi khách đã thanh toán ĐỦ (tiền phòng + dịch vụ phát sinh):
     * lễ tân thu nốt số còn lại ở trang ghi nhận thanh toán (UC10) trước, rồi mới check-out.
     * Trả phòng xong thì đặt phòng hoàn tất luôn và phòng chuyển sang "Đang dọn".
     *
     * Trả phòng SỚM: ngày trả phòng trên phiếu được cắt về hôm nay (ngày gốc giữ ở original_check_out_date)
     * để các đêm còn lại được mở bán lại. Tiền phòng không đổi: khách đã đặt và thanh toán cho cả kỳ ở.
     */
    public function checkOut(Booking $booking)
    {
        $result = DB::transaction(function () use ($booking) {
            // Khoá dòng phiếu: bấm 2 lần / 2 lễ tân cùng bấm thì người sau thấy phiếu đã hoàn tất.
            $booking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if (! $booking->hasStatus(BookingStatus::CheckedIn)) {
                return ['error' => 'Booking chưa check-in hoặc đã trả phòng.'];
            }

            // Số còn lại tính từ sổ thu tiền (cọc + mọi lần khách đã trả thêm trong lúc lưu trú).
            $remaining = $booking->remainingToPay();

            if ($remaining > 0) {
                return ['error' => 'Khách còn phải trả '.number_format($remaining, 0, ',', '.').' VND. Vui lòng thu tiền trước khi trả phòng.'];
            }

            // Ngày trả mới = hôm nay, nhưng không sớm hơn ngày nhận phòng + 1: CSDL ràng buộc trả phòng > nhận phòng
            // (check_dates), và khách trả ngay trong ngày nhận phòng thì đêm đầu vẫn được tính, không mở bán lại.
            $newCheckOut = today()->max($booking->check_in_date->copy()->addDay());
            $leavingEarly = $booking->check_out_date->gt($newCheckOut);

            $booking->update(array_merge([
                'status' => BookingStatus::Completed->value,
                'checked_out_at' => now(),
                'checked_out_by_user_id' => Auth::id(),
            ], $leavingEarly ? [
                'original_check_out_date' => $booking->check_out_date->toDateString(),
                'check_out_date' => $newCheckOut->toDateString(),
            ] : []));

            $booking->room?->changeStatus(RoomStatus::Cleaning, [
                'source' => RoomStatusLog::SOURCE_CHECK_OUT,
                'booking_id' => $booking->id,
                'note' => $leavingEarly ? 'Khách trả phòng sớm.' : null,
            ]);

            return ['booking' => $booking, 'early' => $leavingEarly];
        });

        if (isset($result['error'])) {
            return back()->with('error', $result['error']);
        }

        $booking = $result['booking'];

        notifyUser($booking->user, 'Đã checkout thành công', 'Khách sạn đã xác nhận bạn đã trả phòng cho booking #'.$booking->booking_code.'. Cảm ơn bạn đã lưu trú!', 'info', [
            'booking_id' => $booking->id,
            'booking_code' => $booking->booking_code,
            'url' => route('guest.bookings.show', ['booking' => $booking->id]),
        ]);

        return back()->with('success', 'Check-out thành công. Đặt phòng đã hoàn tất, phòng chuyển sang trạng thái dọn phòng.'
            .($result['early'] ? ' Khách trả phòng sớm: các đêm còn lại đã được mở cho khách khác đặt.' : ''))
            ->with('invoice_url', route('host.bookings.invoice', $booking));
    }

    /**
     * UC11 - Lễ tân / chủ khách sạn huỷ đặt phòng (QĐ03), kể cả từ chối yêu cầu đang chờ (UC09-A5).
     * Khách sạn chủ động huỷ nên khách được hoàn TOÀN BỘ số đã chuyển (QĐ07);
     * khách bổ sung tài khoản nhận tiền, nhân viên hoàn ở bước refund() (UC12).
     */
    public function cancel(Request $request, Booking $booking, BookingCancellationService $cancellations)
    {
        // A4 / A5 / QĐ04
        if ($blockReason = $booking->cancellationBlockReason()) {
            return back()->with('error', $blockReason);
        }

        $wasPending = $booking->hasStatus(BookingStatus::Pending);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'], // A6
        ], [
            'reason.required' => 'Vui lòng nhập lý do.',
            'reason.max' => 'Lý do không được vượt quá 1000 ký tự.',
        ]);

        try {
            $cancellation = $cancellations->cancel($booking, byHotel: true, userId: Auth::id(), reason: $validated['reason']);
        } catch (CancellationRejectedException $exception) {
            return back()->with('error', $exception->getMessage());
        } catch (\Throwable $exception) {
            // A8: transaction bị huỷ -> phiếu giữ nguyên trạng thái trước đó.
            Log::error('Nhân viên huỷ đặt phòng thất bại.', ['booking_id' => $booking->id, 'staff_id' => Auth::id(), 'exception' => $exception]);

            return back()->withInput()->with('error', 'Hủy đặt phòng thất bại do lỗi hệ thống. Đặt phòng vẫn giữ nguyên trạng thái, vui lòng thử lại.');
        }

        $refund = (float) $cancellation->refund_amount;
        $refundText = number_format($refund, 0, ',', '.').' VND';

        // UC09-A5: huỷ một phiếu còn "Chờ xác nhận" chính là TỪ CHỐI yêu cầu đặt phòng (lý do đã lưu).
        if ($wasPending) {
            notifyUser($booking->user, 'Yêu cầu đặt phòng bị từ chối', 'Khách sạn đã từ chối yêu cầu đặt phòng #'.$booking->booking_code.'. Lý do: '.$validated['reason'], 'warning', [
                'booking_id' => $booking->id,
                'booking_code' => $booking->booking_code,
                'url' => route('guest.bookings.show', ['booking' => $booking->id]),
            ]);

            return back()->with('success', 'Đã từ chối yêu cầu đặt phòng '.$booking->booking_code.' và lưu lý do.');
        }

        notifyUser($booking->user, 'Booking đã bị hủy', 'Khách sạn đã hủy booking #'.$booking->booking_code.'. Lý do: '.$validated['reason']
            .($refund > 0 ? '. Bạn sẽ được hoàn '.$refundText.', vui lòng cung cấp tài khoản nhận tiền.' : ''), 'warning', [
                'booking_id' => $booking->id,
                'booking_code' => $booking->booking_code,
                'url' => route('guest.bookings.index'),
            ]);

        // Bước 10
        return back()->with('success', 'Đã hủy đặt phòng '.$booking->booking_code.'.'
            .($refund > 0 ? ' Khách đã thanh toán '.$refundText.', cần hoàn lại toàn bộ (xử lý tại mục Hoàn tiền).' : ''));
    }
}
