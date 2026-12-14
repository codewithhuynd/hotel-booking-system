<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chỉ cho người dùng có một trong các vai trò được liệt kê đi tiếp, ngược lại trả về 403.
 * Đăng ký alias "role" trong bootstrap/app.php.
 *
 * Cách dùng trong routes/web.php (các vai trò cách nhau bằng dấu phẩy):
 *   ->middleware('role:guest')                // chỉ khách hàng
 *   ->middleware('role:host,receptionist')    // chủ khách sạn hoặc lễ tân
 *   ->middleware('role:host')                 // chỉ chủ khách sạn
 *
 * Giá trị vai trò xem trong App\Enums\UserRole.
 */
class EnsureUserHasRole
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user || ! in_array($user->role, $roles, true)) {
            abort(403, 'Bạn không đủ quyền truy cập chức năng này. Nếu cần, vui lòng liên hệ chủ khách sạn.');
        }

        return $next($request);
    }
}
