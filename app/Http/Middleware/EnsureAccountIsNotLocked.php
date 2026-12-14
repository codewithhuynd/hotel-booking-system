<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Người đang đăng nhập mà bị chủ khách sạn khoá tài khoản thì bị đăng xuất ngay ở lần tải trang tiếp theo
 * (không phải chờ phiên hết hạn). Gắn cho mọi trang web trong bootstrap/app.php.
 */
class EnsureAccountIsNotLocked
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isLocked()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                abort(401, 'Tài khoản đã bị khoá.');
            }

            return redirect()->route('login')
                ->with('error', 'Tài khoản của bạn đã bị khoá. Vui lòng liên hệ khách sạn để được hỗ trợ.');
        }

        return $next($request);
    }
}
