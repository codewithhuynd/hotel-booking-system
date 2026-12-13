<?php

namespace App\Http\Controllers\Host;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class HostRegisterController extends Controller
{
    public function create()
    {
        return view('host.register-host');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'regex:/^(?=.*[A-Za-z])(?=.*\d).+$/'],
        ], [
            'password.min' => 'Mật khẩu phải có ít nhất 8 ký tự.',
            'password.confirmed' => 'Xác nhận mật khẩu không khớp.',
            'password.regex' => 'Mật khẩu phải chứa ít nhất 1 chữ cái và 1 số.',
        ]);

        $user = User::create([
            'full_name' => $validated['full_name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => 'host',
        ]);

        $verificationEmailSent = true;

        try {
            $user->sendEmailVerificationNotification();
        } catch (\Throwable $exception) {
            $verificationEmailSent = false;
            Log::warning('Unable to send host verification email after registration.', [
                'user_id' => $user->id,
                'exception' => $exception,
            ]);
        }

        // Không gọi Auth::login($user): người đang thao tác là host hiện tại,
        // họ phải tiếp tục đăng nhập bằng tài khoản của mình. Host mới sẽ tự
        // đăng nhập sau khi xác minh email.
        $response = redirect()->route('host.users.index');

        return $verificationEmailSent
            ? $response->with('success', "Đã tạo tài khoản host {$user->email}. Email xác minh đã được gửi tới host mới.")
            : $response->with('error', "Đã tạo tài khoản host {$user->email} nhưng chưa gửi được email xác minh. Host mới có thể đăng nhập rồi bấm \"Gửi lại email xác minh\".");
    }
}
