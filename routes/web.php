<?php

use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\StaffInvitationController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BookingLookupController;
use App\Http\Controllers\ContactMessageController;
use App\Http\Controllers\Guest\BookingController as GuestBookingController;
use App\Http\Controllers\Guest\PaymentController as GuestPaymentController;
use App\Http\Controllers\Guest\ProfileController;
use App\Http\Controllers\Guest\ReviewController as GuestReviewController;
use App\Http\Controllers\Guest\RoomController as GuestRoomController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Host\AboutSectionController;
use App\Http\Controllers\Host\BookingChargeController;
use App\Http\Controllers\Host\BookingController;
use App\Http\Controllers\Host\CheckInController;
use App\Http\Controllers\Host\ContactMessageController as HostContactMessageController;
use App\Http\Controllers\Host\DashboardController;
use App\Http\Controllers\Host\HostRegisterController;
use App\Http\Controllers\Host\HotelSettingController;
use App\Http\Controllers\Host\PaymentController;
use App\Http\Controllers\Host\PaymentMethodController;
use App\Http\Controllers\Host\PaymentRecordController;
use App\Http\Controllers\Host\RefundController;
use App\Http\Controllers\Host\ReviewController as HostReviewController;
use App\Http\Controllers\Host\RoomAssignmentController;
use App\Http\Controllers\Host\RoomController;
use App\Http\Controllers\Host\RoomImageController;
use App\Http\Controllers\Host\RoomStatusController;
use App\Http\Controllers\Host\ServiceController;
use App\Http\Controllers\Host\StayController;
use App\Http\Controllers\Host\UserController;
use App\Http\Controllers\Host\WalkInBookingController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProofFileController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');

Route::get('/rooms', [GuestRoomController::class, 'index'])->name('rooms.index');
Route::get('/rooms/{room}', [GuestRoomController::class, 'show'])->name('rooms.show');

// Tra cứu đặt phòng công khai: mã đặt phòng + SĐT, không cần tài khoản (khách đặt qua lễ tân).
// throttle:10,1 = tối đa 10 lần tra cứu / phút / IP, chống dò mã đặt phòng.
Route::get('/tra-cuu-dat-phong', [BookingLookupController::class, 'show'])->name('booking-lookup.show');
Route::post('/tra-cuu-dat-phong', [BookingLookupController::class, 'search'])
    ->middleware('throttle:10,1')
    ->name('booking-lookup.search');
Route::post('/contact-message', [ContactMessageController::class, 'store'])
    ->middleware('throttle:3,10')
    ->name('contact-messages.store');

Route::middleware('guest')->group(function () {
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    // Chặn script gửi dồn dập: tối đa 10 lần bấm Đăng ký mỗi phút cho mỗi IP (kể cả lần nhập sai).
    // Giới hạn số tài khoản tạo được nằm trong AuthController::register().
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');

    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    // Chống dò mật khẩu: sai 5 lần với cùng email + IP thì khoá 1 phút (xử lý trong AuthController::login).
    // Giới hạn rộng theo IP ở đây chỉ để chặn script thử hàng loạt email; đủ rộng cho cả lớp dùng chung wifi.
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:30,1');

    Route::get('/forgot-password', [ForgotPasswordController::class, 'createLinkRequest'])
        ->name('password.request');
    Route::post('/forgot-password', [ForgotPasswordController::class, 'sendResetLink'])
        ->name('password.email');
    Route::get('/reset-password/{token}', [ForgotPasswordController::class, 'createResetForm'])
        ->name('password.reset');
    Route::post('/reset-password', [ForgotPasswordController::class, 'resetPassword'])
        ->name('password.update');

    // Nhân viên mới bấm link trong mail mời để tự đặt mật khẩu.
    Route::get('/staff-invitation/{token}', [StaffInvitationController::class, 'show'])
        ->name('staff-invitation.show');
    Route::post('/staff-invitation', [StaffInvitationController::class, 'accept'])
        ->middleware('throttle:10,1')
        ->name('staff-invitation.accept');
});

// Link xác nhận đổi email (gửi tới email mới). "signed": link có chữ ký, sửa tay hoặc quá hạn là bị từ chối.
Route::get('/profile/email/confirm/{user}', [ProfileController::class, 'confirmEmailChange'])
    ->middleware('signed')
    ->name('profile.email.confirm');

Route::get('/profile/change-password/confirm/{token}', [ProfileController::class, 'confirmPasswordChange'])
    ->name('profile.change-password.confirm');

Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->middleware(['signed'])
    ->name('verification.verify');

Route::middleware('auth')->group(function () {
    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])
        ->name('verification.notice');

    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])
        ->middleware(['throttle:6,1'])
        ->name('verification.send');

    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead'])->name('notifications.mark-read');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.mark-all-read');
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('notifications.unread-count');

    // Ảnh minh chứng riêng tư: chỉ host và khách của booking được xem.
    Route::get('/files/payments/{payment}/proof', [ProofFileController::class, 'paymentProof'])
        ->name('files.payment-proof');

    Route::get('/files/cancellations/{cancellation}/refund-proof', [ProofFileController::class, 'refundProof'])
        ->name('files.refund-proof');

    Route::middleware('verified')->group(function () {
        // Hồ sơ cá nhân dùng chung cho cả guest và host.
        Route::get('/profile', [ProfileController::class, 'edit'])
            ->name('profile.edit');

        Route::post('/profile', [ProfileController::class, 'update'])
            ->name('profile.update');

        Route::post('/profile/email/cancel', [ProfileController::class, 'cancelEmailChange'])
            ->name('profile.email.cancel');

        Route::post('/profile/change-password', [ProfileController::class, 'changePassword'])
            ->name('profile.change-password');

        Route::middleware('role:guest')->group(function () {
            // Ảnh đại diện của khách
            Route::post('/profile/avatar', [ProfileController::class, 'updateAvatar'])->name('profile.avatar.update');
            Route::delete('/profile/avatar', [ProfileController::class, 'destroyAvatar'])->name('profile.avatar.destroy');

            Route::get('/my-bookings', [GuestBookingController::class, 'index'])
                ->name('guest.bookings.index');

            Route::get('/bookings/{booking}', [GuestBookingController::class, 'show'])
                ->name('guest.bookings.show');

            // UC08 bước 8: trang chi tiết hỏi định kỳ để biết phiếu có thay đổi mới không.
            Route::get('/bookings/{booking}/status', [GuestBookingController::class, 'status'])
                ->name('guest.bookings.status');

            Route::get('/rooms/{room}/book', [GuestBookingController::class, 'create'])
                ->name('guest.bookings.create');

            // throttle: chặn script gửi dồn dập yêu cầu đặt phòng (giới hạn số đơn chờ nằm trong StoreBookingRequest).
            Route::post('/rooms/{room}/book', [GuestBookingController::class, 'store'])
                ->middleware('throttle:20,1')
                ->name('guest.bookings.store');

            Route::get('/my-bookings/{booking}/cancel', [GuestBookingController::class, 'showCancelForm'])
                ->name('guest.bookings.cancel-form');

            Route::post('/my-bookings/{booking}/cancel', [GuestBookingController::class, 'cancel'])
                ->name('guest.bookings.cancel');

            Route::post('/my-bookings/{booking}/refund-bank', [GuestBookingController::class, 'submitRefundBank'])
                ->name('guest.bookings.refund-bank');

            Route::get('/bookings/{booking}/invoice', [InvoiceController::class, 'guest'])
                ->name('guest.bookings.invoice');

            Route::post('/my-bookings/{booking}/review', [GuestReviewController::class, 'store'])
                ->name('guest.bookings.review');

            Route::get('/payments/{payment}', [GuestPaymentController::class, 'show'])
                ->name('guest.payments.show');

            Route::post('/payments/{payment}/upload-proof', [GuestPaymentController::class, 'uploadProof'])
                ->name('guest.payments.upload-proof');

        });

        /*
         * KHU VỰC QUẢN TRỊ /host — chia quyền theo vai trò (App\Enums\UserRole):
         *   - Nhóm 1 "role:host,receptionist": lễ tân và chủ khách sạn đều dùng được.
         *   - Nhóm 2 "role:host": chỉ chủ khách sạn.
         * Chủ khách sạn có mặt trong cả hai nhóm nên kế thừa toàn bộ quyền của lễ tân.
         */
        Route::prefix('host')->name('host.')->group(function () {

            // ===== Nhóm 1: LỄ TÂN + CHỦ KHÁCH SẠN =====
            Route::middleware('role:host,receptionist')->group(function () {
                // Vào /host: chủ khách sạn tới trang thống kê, lễ tân tới danh sách đặt phòng.
                Route::get('/', fn () => redirect()->route(auth()->user()->homeRouteName()));

                // UC07 - Tiếp nhận đặt phòng trực tiếp (tại quầy / qua điện thoại).
                // Khai báo TRƯỚC resource để "/bookings/create" không bị hiểu là "/bookings/{booking}".
                Route::get('/bookings/create', [WalkInBookingController::class, 'create'])
                    ->name('bookings.create');

                Route::post('/bookings', [WalkInBookingController::class, 'store'])
                    ->name('bookings.store');

                // Đặt phòng: duyệt, check-in, check-out, huỷ
                Route::resource('bookings', BookingController::class)->only(['index', 'show']);

                Route::get('/bookings/{booking}/status', [BookingController::class, 'status'])
                    ->name('bookings.status');

                Route::post('/bookings/{booking}/confirm', [BookingController::class, 'confirm'])
                    ->name('bookings.confirm');

                Route::post('/bookings/{booking}/check-out', [BookingController::class, 'checkOut'])
                    ->name('bookings.check-out');

                // Dịch vụ phát sinh trong lúc lưu trú + hoá đơn (in từ trình duyệt).
                Route::post('/bookings/{booking}/charges', [BookingChargeController::class, 'store'])
                    ->name('bookings.charges.store');

                Route::delete('/bookings/{booking}/charges/{charge}', [BookingChargeController::class, 'destroy'])
                    ->name('bookings.charges.destroy');

                Route::get('/bookings/{booking}/invoice', [InvoiceController::class, 'staff'])
                    ->name('bookings.invoice');

                Route::post('/bookings/{booking}/cancel', [BookingController::class, 'cancel'])
                    ->name('bookings.cancel');

                // UC10 - Quản lý thanh toán theo đặt phòng: tra cứu, ghi nhận tiền khách trả.
                // Khai báo TRƯỚC resource để "/payments/bookings" không bị hiểu là "/payments/{payment}".
                Route::get('/payments/bookings', [PaymentRecordController::class, 'index'])
                    ->name('payments.bookings');

                Route::get('/payments/bookings/{booking}', [PaymentRecordController::class, 'show'])
                    ->name('payments.record');

                Route::post('/payments/bookings/{booking}', [PaymentRecordController::class, 'store'])
                    ->name('payments.record.store');

                // UC12 - Xử lý hoàn tiền cho đặt phòng đã huỷ.
                Route::get('/refunds', [RefundController::class, 'index'])->name('refunds.index');

                Route::get('/refunds/{booking}', [RefundController::class, 'show'])->name('refunds.show');

                Route::post('/refunds/{booking}', [RefundController::class, 'store'])->name('refunds.store');

                Route::post('/refunds/{booking}/request-approval', [RefundController::class, 'requestApproval'])
                    ->name('refunds.request-approval');

                // Thanh toán: xem và xác nhận
                Route::resource('payments', PaymentController::class)->only(['index', 'show']);

                Route::post('/payments/{payment}/confirm', [PaymentController::class, 'confirm'])
                    ->name('payments.confirm');

                // UC15 - Check-in (A2: đặt phòng không tồn tại -> quay về danh sách kèm thông báo).
                Route::get('/check-in', [CheckInController::class, 'index'])->name('check-in.index');

                Route::get('/check-in/{booking}', [CheckInController::class, 'show'])
                    ->name('check-in.show')
                    ->missing(fn () => redirect()->route('host.check-in.index')->with('error', 'Không tìm thấy thông tin đặt phòng.'));

                Route::post('/check-in/{booking}', [CheckInController::class, 'store'])
                    ->name('check-in.store')
                    ->missing(fn () => redirect()->route('host.check-in.index')->with('error', 'Không tìm thấy thông tin đặt phòng.'));

                // UC16 - Quản lý thông tin lưu trú (E2: không có dữ liệu -> quay về danh sách kèm thông báo).
                Route::get('/stays', [StayController::class, 'index'])->name('stays.index');

                Route::get('/stays/{booking}', [StayController::class, 'show'])
                    ->name('stays.show')
                    ->missing(fn () => redirect()->route('host.stays.index')->with('error', 'Không tìm thấy thông tin lưu trú.'));

                Route::get('/stays/{booking}/edit', [StayController::class, 'edit'])
                    ->name('stays.edit')
                    ->missing(fn () => redirect()->route('host.stays.index')->with('error', 'Không tìm thấy thông tin lưu trú.'));

                Route::put('/stays/{booking}', [StayController::class, 'update'])
                    ->name('stays.update')
                    ->missing(fn () => redirect()->route('host.stays.index')->with('error', 'Không tìm thấy thông tin lưu trú.'));

                // UC14 - Phân phòng (A2: đặt phòng không tồn tại -> quay về danh sách kèm thông báo).
                Route::get('/room-assignments', [RoomAssignmentController::class, 'index'])->name('room-assignments.index');

                Route::get('/room-assignments/{booking}', [RoomAssignmentController::class, 'show'])
                    ->name('room-assignments.show')
                    ->missing(fn () => redirect()->route('host.room-assignments.index')->with('error', 'Đặt phòng không tồn tại.'));

                Route::post('/room-assignments/{booking}', [RoomAssignmentController::class, 'store'])
                    ->name('room-assignments.store')
                    ->missing(fn () => redirect()->route('host.room-assignments.index')->with('error', 'Đặt phòng không tồn tại.'));

                // UC13 - Quản lý trạng thái phòng (A2: phòng không tồn tại -> quay về danh sách kèm thông báo).
                Route::get('/room-status', [RoomStatusController::class, 'index'])->name('room-status.index');

                Route::get('/room-status/{room}', [RoomStatusController::class, 'show'])
                    ->name('room-status.show')
                    ->missing(fn () => redirect()->route('host.room-status.index')->with('error', 'Phòng không tồn tại hoặc đã bị xóa.'));

                Route::post('/room-status/{room}', [RoomStatusController::class, 'update'])
                    ->name('room-status.update')
                    ->missing(fn () => redirect()->route('host.room-status.index')->with('error', 'Phòng không tồn tại hoặc đã bị xóa.'));

                // Phòng: lễ tân chỉ xem danh sách và "mở lại phòng" sau khi dọn xong
                Route::get('/rooms', [RoomController::class, 'index'])->name('rooms.index');

                Route::post('/rooms/{room}/available', [RoomController::class, 'markAvailable'])
                    ->name('rooms.available');

                // Tin nhắn liên hệ: xem và trả lời
                Route::resource('contact-messages', HostContactMessageController::class)
                    ->only(['index', 'show']);

                Route::post('/contact-messages/{contactMessage}/reply', [HostContactMessageController::class, 'reply'])
                    ->name('contact-messages.reply');

                Route::post('/contact-messages/{contactMessage}/send-reply', [HostContactMessageController::class, 'sendReply'])
                    ->name('contact-messages.send-reply');
            });

            // ===== Nhóm 2: CHỈ CHỦ KHÁCH SẠN =====
            Route::middleware('role:host')->group(function () {
                Route::get('/dashboard', DashboardController::class)->name('dashboard');

                // Tạo tài khoản nhân viên (chủ khách sạn hoặc lễ tân)
                Route::get('/register-host', [HostRegisterController::class, 'create'])
                    ->name('register-host.create');

                Route::post('/register-host', [HostRegisterController::class, 'store'])
                    ->name('register-host.store');

                // Thêm / sửa / xoá phòng và ảnh phòng
                Route::resource('rooms', RoomController::class)->except(['index', 'show']);

                Route::post('/rooms/{room}/images', [RoomImageController::class, 'store'])
                    ->name('rooms.images.store');

                Route::delete('/room-images/{roomImage}', [RoomImageController::class, 'destroy'])
                    ->name('rooms.images.destroy');

                Route::post('/room-images/{roomImage}/main', [RoomImageController::class, 'setMain'])
                    ->name('rooms.images.main');

                // UC12 - QĐ12: chủ khách sạn duyệt khoản hoàn vượt hạn mức của lễ tân
                Route::post('/refunds/{booking}/approve', [RefundController::class, 'approve'])
                    ->name('refunds.approve');

                Route::resource('contact-messages', HostContactMessageController::class)
                    ->only(['destroy']);

                // Cài đặt khách sạn, giới thiệu, dịch vụ
                Route::get('/hotel-settings', [HotelSettingController::class, 'index'])
                    ->name('hotel-settings.index');

                Route::get('/hotel-settings/edit', [HotelSettingController::class, 'edit'])
                    ->name('hotel-settings.edit');

                Route::put('/hotel-settings', [HotelSettingController::class, 'update'])
                    ->name('hotel-settings.update');

                Route::resource('about-sections', AboutSectionController::class)->except(['show']);
                Route::resource('services', ServiceController::class)->except(['show']);

                // Kiểm duyệt đánh giá
                Route::get('/reviews', [HostReviewController::class, 'index'])
                    ->name('reviews.index');

                Route::post('/reviews/{review}/toggle', [HostReviewController::class, 'toggle'])
                    ->name('reviews.toggle');

                // Người dùng và phương thức thanh toán
                Route::resource('users', UserController::class)
                    ->only(['index', 'show', 'edit', 'update', 'destroy']);

                // Khoá / mở khoá tài khoản (thay cho xoá) và gửi lại lời mời nhân viên.
                Route::post('/users/{user}/lock', [UserController::class, 'lock'])->name('users.lock');
                Route::post('/users/{user}/unlock', [UserController::class, 'unlock'])->name('users.unlock');
                Route::post('/users/{user}/resend-invitation', [UserController::class, 'resendInvitation'])
                    ->name('users.resend-invitation');

                Route::resource('payment-methods', PaymentMethodController::class)->except(['show']);
            });
        });

        // Link cũ dạng /admin/... (còn lưu trong các thông báo trước đây)
        // được chuyển hướng sang trang quản trị /host/... tương ứng.
        Route::middleware('role:host,receptionist')->prefix('admin')->group(function () {
            Route::get('/bookings/{booking}', fn (string $booking) => redirect()->route('host.bookings.show', $booking));
            Route::get('/payments/{payment}', fn (string $payment) => redirect()->route('host.payments.show', $payment));
        });
    });
});
