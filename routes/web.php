<?php

use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ContactMessageController;
use App\Http\Controllers\Guest\BookingController as GuestBookingController;
use App\Http\Controllers\Guest\PaymentController as GuestPaymentController;
use App\Http\Controllers\Guest\ProfileController;
use App\Http\Controllers\Guest\ReviewController as GuestReviewController;
use App\Http\Controllers\Guest\RoomController as GuestRoomController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Host\AboutSectionController;
use App\Http\Controllers\Host\BookingController;
use App\Http\Controllers\Host\ContactMessageController as HostContactMessageController;
use App\Http\Controllers\Host\DashboardController;
use App\Http\Controllers\Host\HostRegisterController;
use App\Http\Controllers\Host\HotelSettingController;
use App\Http\Controllers\Host\PaymentController;
use App\Http\Controllers\Host\PaymentMethodController;
use App\Http\Controllers\Host\ReviewController as HostReviewController;
use App\Http\Controllers\Host\RoomController;
use App\Http\Controllers\Host\RoomImageController;
use App\Http\Controllers\Host\ServiceController;
use App\Http\Controllers\Host\UserController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProofFileController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');

Route::get('/rooms', [GuestRoomController::class, 'index'])->name('rooms.index');
Route::get('/rooms/{room}', [GuestRoomController::class, 'show'])->name('rooms.show');
Route::post('/contact-message', [ContactMessageController::class, 'store'])
    ->middleware('throttle:3,10')
    ->name('contact-messages.store');

Route::middleware('guest')->group(function () {
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register']);

    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');

    Route::get('/forgot-password', [ForgotPasswordController::class, 'createLinkRequest'])
        ->name('password.request');
    Route::post('/forgot-password', [ForgotPasswordController::class, 'sendResetLink'])
        ->name('password.email');
    Route::get('/reset-password/{token}', [ForgotPasswordController::class, 'createResetForm'])
        ->name('password.reset');
    Route::post('/reset-password', [ForgotPasswordController::class, 'resetPassword'])
        ->name('password.update');
});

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

        Route::post('/profile/change-password', [ProfileController::class, 'changePassword'])
            ->name('profile.change-password');

        Route::middleware('guest.role')->group(function () {
            Route::get('/my-bookings', [GuestBookingController::class, 'index'])
                ->name('guest.bookings.index');

            Route::get('/bookings/{booking}', [GuestBookingController::class, 'show'])
                ->name('guest.bookings.show');

            Route::get('/rooms/{room}/book', [GuestBookingController::class, 'create'])
                ->name('guest.bookings.create');

            Route::post('/rooms/{room}/book', [GuestBookingController::class, 'store'])
                ->name('guest.bookings.store');

            Route::get('/my-bookings/{booking}/cancel', [GuestBookingController::class, 'showCancelForm'])
                ->name('guest.bookings.cancel-form');

            Route::post('/my-bookings/{booking}/cancel', [GuestBookingController::class, 'cancel'])
                ->name('guest.bookings.cancel');

            Route::post('/my-bookings/{booking}/refund-bank', [GuestBookingController::class, 'submitRefundBank'])
                ->name('guest.bookings.refund-bank');

            Route::post('/my-bookings/{booking}/review', [GuestReviewController::class, 'store'])
                ->name('guest.bookings.review');

            Route::get('/payments/{payment}', [GuestPaymentController::class, 'show'])
                ->name('guest.payments.show');

            Route::post('/payments/{payment}/upload-proof', [GuestPaymentController::class, 'uploadProof'])
                ->name('guest.payments.upload-proof');

        });

        Route::middleware('host')
            ->prefix('host')
            ->name('host.')
            ->group(function () {
                Route::redirect('/', '/host/dashboard');

                Route::get('/dashboard', DashboardController::class)->name('dashboard');

                Route::get('/register-host', [HostRegisterController::class, 'create'])
                    ->name('register-host.create');

                Route::post('/register-host', [HostRegisterController::class, 'store'])
                    ->name('register-host.store');

                Route::resource('rooms', RoomController::class)->except(['show']);

                Route::post('/rooms/{room}/available', [RoomController::class, 'markAvailable'])
                    ->name('rooms.available');

                Route::post('/rooms/{room}/images', [RoomImageController::class, 'store'])
                    ->name('rooms.images.store');

                Route::delete('/room-images/{roomImage}', [RoomImageController::class, 'destroy'])
                    ->name('rooms.images.destroy');

                Route::post('/room-images/{roomImage}/main', [RoomImageController::class, 'setMain'])
                    ->name('rooms.images.main');

                Route::resource('bookings', BookingController::class)->only(['index', 'show']);

                Route::post('/bookings/{booking}/confirm', [BookingController::class, 'confirm'])
                    ->name('bookings.confirm');

                Route::post('/bookings/{booking}/check-in', [BookingController::class, 'checkIn'])
                    ->name('bookings.check-in');

                Route::post('/bookings/{booking}/check-out', [BookingController::class, 'checkOut'])
                    ->name('bookings.check-out');

                Route::post('/bookings/{booking}/cancel', [BookingController::class, 'cancel'])
                    ->name('bookings.cancel');

                Route::resource('payments', PaymentController::class)->only(['index', 'show']);

                Route::post('/payments/{payment}/confirm', [PaymentController::class, 'confirm'])
                    ->name('payments.confirm');

                Route::post('/booking-cancellations/{cancellation}/refund', [BookingController::class, 'refund'])
                    ->name('booking-cancellations.refund');

                Route::get('/hotel-settings', [HotelSettingController::class, 'index'])
                    ->name('hotel-settings.index');

                Route::get('/hotel-settings/edit', [HotelSettingController::class, 'edit'])
                    ->name('hotel-settings.edit');

                Route::put('/hotel-settings', [HotelSettingController::class, 'update'])
                    ->name('hotel-settings.update');

                Route::resource('about-sections', AboutSectionController::class)->except(['show']);
                Route::resource('services', ServiceController::class)->except(['show']);

                Route::resource('contact-messages', HostContactMessageController::class)
                    ->only(['index', 'show', 'destroy']);

                Route::post(
                    '/contact-messages/{contactMessage}/reply',
                    [HostContactMessageController::class, 'reply']
                )->name('contact-messages.reply');

                Route::post(
                    '/contact-messages/{contactMessage}/send-reply',
                    [HostContactMessageController::class, 'sendReply']
                )->name('contact-messages.send-reply');

                Route::get('/reviews', [HostReviewController::class, 'index'])
                    ->name('reviews.index');

                Route::post('/reviews/{review}/toggle', [HostReviewController::class, 'toggle'])
                    ->name('reviews.toggle');

                Route::resource('users', UserController::class)
                    ->only(['index', 'show', 'edit', 'update', 'destroy']);
                Route::resource(
                    'payment-methods',
                    PaymentMethodController::class
                )->except(['show']);
            });

        // Link cũ dạng /admin/... (còn lưu trong các thông báo trước đây)
        // được chuyển hướng sang trang quản trị /host/... tương ứng.
        Route::middleware('host')->prefix('admin')->group(function () {
            Route::get('/bookings/{booking}', fn (string $booking) => redirect()->route('host.bookings.show', $booking));
            Route::get('/payments/{payment}', fn (string $payment) => redirect()->route('host.payments.show', $payment));
        });
    });
});
