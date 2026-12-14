<?php

use App\Http\Middleware\EnsureAccountIsNotLocked;
use App\Http\Middleware\EnsureUserHasRole;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Env;

/*
 * Không dùng putenv() khi đọc file .env.
 * Laragon chạy PHP bằng mod_php đa luồng (Thread Safety) trên Windows: putenv() ghi vào biến môi trường
 * DÙNG CHUNG cho mọi luồng, nên khi 2 request chạy cùng lúc, một request có thể "mất" giá trị trong .env
 * và rơi về giá trị mặc định (ví dụ SESSION_DRIVER=database -> lỗi thiếu bảng sessions).
 * Tắt putenv() thì mỗi request chỉ đọc .env vào $_ENV/$_SERVER của riêng nó, không còn giẫm chân nhau.
 */
Env::disablePutenv();

return Application::configure(
    basePath: dirname(__DIR__)
)

    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )

    ->withMiddleware(function (Middleware $middleware): void {

        // Railway (và các nền tảng PaaS) đặt app sau reverse proxy: tin header X-Forwarded-*
        // để Laravel lấy đúng IP thật (cho rate limit) và scheme https (cho URL, form).
        $middleware->trustProxies(at: '*');

        // Đăng xuất mọi phiên cũ khi mật khẩu bị đổi: mỗi phiên lưu "dấu vân tay" của mật khẩu lúc đăng nhập,
        // mật khẩu trong CSDL đổi thì dấu không khớp -> phiên đó bị đăng xuất ở lần tải trang tiếp theo.
        // Chạy được với mọi kiểu lưu phiên (file, database...).
        // Tài khoản bị khoá thì đăng xuất ngay ở lần tải trang tiếp theo.
        $middleware->web(append: [AuthenticateSession::class, EnsureAccountIsNotLocked::class]);

        // Kiểm tra vai trò: ->middleware('role:host') hoặc ->middleware('role:host,receptionist').
        $middleware->alias([
            'role' => EnsureUserHasRole::class,
        ]);
    })

    ->withExceptions(function (Exceptions $exceptions): void {

        // UC02-A5 / UC01-A5: CSDL gặp sự cố (MySQL tắt, mất kết nối...) khi bấm Đăng nhập hoặc Đăng ký
        // -> quay lại form kèm thông báo dễ hiểu thay vì trang lỗi 500. Lỗi vẫn được ghi vào log như bình thường.
        // Xử lý ở đây (không phải trong controller) để bắt được cả lỗi xảy ra trong middleware, ví dụ throttle
        // dùng cache lưu trong CSDL.
        $exceptions->render(function (QueryException $exception, Request $request) {
            if (! $request->isMethod('post') || ! $request->is('login', 'register')) {
                return null; // Trang khác: để Laravel xử lý như cũ.
            }

            $message = $request->is('login')
                ? 'Đăng nhập thất bại do hệ thống đang gặp sự cố. Vui lòng thử lại sau.'
                : 'Đăng ký thất bại, vui lòng thử lại sau.';

            return back()
                ->withInput($request->except('password', 'password_confirmation'))
                ->withErrors(['system' => $message]);
        });
    })

    ->create();
