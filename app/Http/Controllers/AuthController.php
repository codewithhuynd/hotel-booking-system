<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

/**
 * Đăng ký, đăng nhập và đăng xuất cho khách.
 * (Giới hạn số lần đăng nhập sai được cấu hình bằng middleware throttle trong routes/web.php.)
 */
class AuthController extends Controller
{
    public function showRegister()
    {
        return view('auth.register');
    }

    /**
     * Tạo tài khoản khách (role = guest), gửi mail xác minh rồi đăng nhập luôn.
     * Khách chưa xác minh email sẽ bị middleware "verified" chặn ở các trang cần xác minh.
     */
    public function register(Request $request)
    {
        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            // Cùng quy tắc với đổi mật khẩu: tối thiểu 8 ký tự, có chữ và số.
            'password' => ['required', 'min:8', 'confirmed', 'regex:/^(?=.*[A-Za-z])(?=.*\d).+$/'],
        ], [
            'full_name.required' => 'Vui lòng nhập họ và tên.',
            'email.required' => 'Vui lòng nhập email.',
            'email.email' => 'Email không đúng định dạng.',
            'email.unique' => 'Email này đã được đăng ký.',
            'password.required' => 'Vui lòng nhập mật khẩu.',
            'password.min' => 'Mật khẩu phải có ít nhất 8 ký tự.',
            'password.confirmed' => 'Xác nhận mật khẩu không khớp.',
            'password.regex' => 'Mật khẩu phải chứa ít nhất 1 chữ cái và 1 số.',
        ]);

        $user = User::create([
            'full_name' => $validated['full_name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => 'guest',
        ]);

        // Gửi mail lỗi (sai cấu hình mail...) thì vẫn giữ tài khoản, khách có thể bấm "Gửi lại" sau.
        $verificationEmailSent = true;

        try {
            $user->sendEmailVerificationNotification();
        } catch (\Throwable $exception) {
            $verificationEmailSent = false;
            Log::warning('Không gửi được email xác minh sau khi đăng ký.', [
                'user_id' => $user->id,
                'exception' => $exception,
            ]);
        }

        Auth::login($user);
        $request->session()->regenerate(); // Tạo session ID mới để chống tấn công session fixation.

        $response = redirect()->route('verification.notice');

        return $verificationEmailSent
            ? $response
            : $response->with('error', 'Tài khoản đã được tạo nhưng chưa gửi được email xác minh. Vui lòng kiểm tra SMTP và gửi lại.');
    }

    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (! Auth::attempt($credentials)) {
            // Không nói rõ sai email hay sai mật khẩu để kẻ xấu không dò được email nào đã đăng ký.
            return back()
                ->withErrors(['email' => 'Email hoặc mật khẩu không đúng.'])
                ->onlyInput('email');
        }

        $request->session()->regenerate(); // Chống session fixation.

        $user = Auth::user();

        if ($user instanceof User && ! $user->hasVerifiedEmail()) {
            return redirect()->route('verification.notice');
        }

        // intended(): quay lại trang khách định vào trước khi bị bắt đăng nhập.
        return redirect()->intended(route('home'));
    }

    public function logout(Request $request)
    {
        Auth::logout();

        // Huỷ toàn bộ dữ liệu session và tạo CSRF token mới.
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
