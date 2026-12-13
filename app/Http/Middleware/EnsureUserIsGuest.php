<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chỉ cho tài khoản khách (role = guest) đi tiếp, ví dụ các trang đặt phòng, thanh toán.
 * Đăng ký alias "guest.role" trong bootstrap/app.php.
 *
 * Lưu ý: không đặt alias là "guest" vì Laravel đã dùng "guest" cho "người CHƯA đăng nhập".
 */
class EnsureUserIsGuest
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || $user->role !== 'guest') {
            abort(403);
        }

        return $next($request);
    }
}
