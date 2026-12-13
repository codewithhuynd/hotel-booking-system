<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chỉ cho tài khoản quản trị (role = host) vào khu vực /host. Alias "host" trong bootstrap/app.php.
 */
class EnsureUserIsHost
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || $user->role !== 'host') {
            abort(403);
        }

        return $next($request);
    }
}
