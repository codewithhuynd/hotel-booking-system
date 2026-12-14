<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\StaffInvitationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Nhân viên mới bấm link trong mail mời -> tự đặt mật khẩu -> tài khoản được kích hoạt.
 * Chủ khách sạn không bao giờ biết mật khẩu của nhân viên.
 */
class StaffInvitationController extends Controller
{
    private const INVALID_LINK = 'Link mời không hợp lệ hoặc đã hết hạn. Vui lòng liên hệ chủ khách sạn để được gửi lại.';

    public function show(Request $request, string $token)
    {
        return view('auth.staff-invitation', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function accept(Request $request)
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);

        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            // Cùng quy tắc mật khẩu với đăng ký, đổi mật khẩu, quên mật khẩu.
            'password' => ['required', 'min:8', 'confirmed', 'regex:/^(?=.*[A-Za-z])(?=.*\d).+$/'],
        ], [
            'password.required' => 'Vui lòng nhập mật khẩu.',
            'password.min' => 'Mật khẩu phải có ít nhất 8 ký tự.',
            'password.confirmed' => 'Xác nhận mật khẩu không khớp.',
            'password.regex' => 'Mật khẩu phải chứa ít nhất 1 chữ cái và 1 số.',
        ]);

        // Link mời chỉ dành cho nhân viên chưa kích hoạt và chưa bị khoá.
        $user = User::where('email', $validated['email'])->first();

        if (! $user || ! $user->isPendingInvitation() || $user->isLocked()) {
            return back()->withErrors(['email' => self::INVALID_LINK]);
        }

        // Password::broker()->reset() tự kiểm tra token có đúng của email này và còn hạn không.
        $status = Password::broker(StaffInvitationService::BROKER)->reset(
            $validated,
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password, // Cast "hashed" trong model User tự mã hoá.
                    'remember_token' => Str::random(60),
                    // Bấm được link trong mail = chứng minh email là thật -> xác minh luôn.
                    'email_verified_at' => now(),
                ])->save();
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withErrors(['email' => self::INVALID_LINK]);
        }

        return redirect()->route('login')->with(
            'status',
            'Kích hoạt tài khoản thành công! Vui lòng đăng nhập bằng email và mật khẩu bạn vừa tạo.'
        );
    }
}
