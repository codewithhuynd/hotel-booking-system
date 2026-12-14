<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\User;
use App\Rules\EmailDomainAcceptsMail;
use App\Rules\NotDisposableEmail;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Đăng ký, đăng nhập và đăng xuất cho khách.
 * (Giới hạn số lần đăng nhập sai được cấu hình bằng middleware throttle trong routes/web.php.)
 */
class AuthController extends Controller
{
    /** Lớp chống phá 1: mỗi IP chỉ tạo được tối đa 3 tài khoản trong 10 phút. */
    private const MAX_ACCOUNTS_PER_IP = 3;

    private const ACCOUNT_LIMIT_SECONDS = 10 * 60;

    /** Sai mật khẩu quá số lần này (cùng email + IP) thì khoá đăng nhập tạm thời. */
    private const MAX_LOGIN_ATTEMPTS = 5;

    private const LOGIN_LOCK_SECONDS = 60;

    public function showRegister()
    {
        return view('auth.register');
    }

    /**
     * UC01 - Đăng ký tài khoản: tạo tài khoản khách (role = guest), gửi mail xác minh rồi đăng nhập luôn.
     * Khách chưa xác minh email sẽ bị middleware "verified" chặn ở các trang cần xác minh (QĐ03).
     */
    public function register(Request $request)
    {
        // Lớp chống phá 2 - ô bẫy bot (honeypot): ô "website" bị ẩn nên người thật không thấy và để trống.
        // Bot tự động thường điền hết mọi ô, nên ô này có giá trị thì chắc chắn là bot -> không tạo tài khoản.
        if (filled($request->input('website'))) {
            Log::notice('Chặn đăng ký nghi là bot (điền ô bẫy).', ['ip' => $request->ip()]);

            return back()->withErrors(['register' => 'Đăng ký thất bại, vui lòng thử lại sau.']);
        }

        // Lớp chống phá 1 - giới hạn tần suất: chỉ đếm những lần TẠO ĐƯỢC tài khoản,
        // nên khách thật gõ sai vài lần vẫn không bị khoá oan.
        $limiterKey = 'register:'.$request->ip();

        if (RateLimiter::tooManyAttempts($limiterKey, self::MAX_ACCOUNTS_PER_IP)) {
            $minutes = (int) ceil(RateLimiter::availableIn($limiterKey) / 60);

            return back()
                ->withInput($request->except('password', 'password_confirmation'))
                ->withErrors(['register' => "Bạn đã tạo quá nhiều tài khoản. Vui lòng thử lại sau {$minutes} phút."]);
        }

        // QĐ01: mỗi email chỉ một tài khoản. Chuẩn hoá (bỏ khoảng trắng, chữ thường) trước khi kiểm tra trùng
        // để "An@Gmail.com" và "an@gmail.com" không thành 2 tài khoản khác nhau.
        $request->merge([
            'email' => mb_strtolower(trim((string) $request->input('email'))),
            'phone' => preg_replace('/[\s.\-]/', '', (string) $request->input('phone')), // Cho phép gõ "0901 234 567".
        ]);

        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            // bail: gặp lỗi đầu tiên thì dừng, không tra DNS cho email đã sai định dạng.
            // Thứ tự: định dạng -> email dùng một lần -> tên miền có nhận thư (tra DNS, chậm nhất) -> trùng (QĐ01).
            'email' => ['bail', 'required', 'email', 'max:255', new NotDisposableEmail, new EmailDomainAcceptsMail, 'unique:users,email'],
            // Cùng định dạng số điện thoại với trang hồ sơ: 0xxxxxxxxx hoặc +84xxxxxxxxx.
            'phone' => ['required', 'string', 'max:20', 'regex:/^(0|\+84)[0-9]{9,10}$/'],
            // QĐ02 (cùng quy tắc với đổi mật khẩu): tối thiểu 8 ký tự, có chữ và số.
            'password' => ['required', 'min:8', 'confirmed', 'regex:/^(?=.*[A-Za-z])(?=.*\d).+$/'],
        ], [
            'full_name.required' => 'Vui lòng nhập họ và tên.',
            'email.required' => 'Vui lòng nhập email.',
            'email.email' => 'Email không đúng định dạng.',
            'email.unique' => 'Email này đã được đăng ký.',
            'phone.required' => 'Vui lòng nhập số điện thoại.',
            'phone.regex' => 'Số điện thoại không đúng định dạng. Ví dụ: 0901234567 hoặc +84901234567.',
            'password.required' => 'Vui lòng nhập mật khẩu.',
            'password.min' => 'Mật khẩu phải có ít nhất 8 ký tự.',
            'password.confirmed' => 'Xác nhận mật khẩu không khớp.',
            'password.regex' => 'Mật khẩu phải chứa ít nhất 1 chữ cái và 1 số.',
        ]);

        // A5: lỗi khi lưu (mất kết nối DB, 2 người bấm đăng ký cùng email cùng lúc...) thì báo thất bại,
        // không đăng nhập và không để lại tài khoản dở dang (INSERT lỗi thì không có dòng nào được ghi).
        try {
            $user = User::create([
                'full_name' => $validated['full_name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'],
                'password' => Hash::make($validated['password']), // Không bao giờ lưu mật khẩu dạng chữ thường.
                'role' => UserRole::Guest->value,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Validate đã qua nhưng có người vừa đăng ký cùng email ngay trước đó (QĐ01).
            return back()
                ->withInput($request->except('password', 'password_confirmation'))
                ->withErrors(['email' => 'Email này đã được đăng ký.']);
        } catch (\Throwable $exception) {
            Log::error('Không tạo được tài khoản khi đăng ký.', ['exception' => $exception]);

            return back()
                ->withInput($request->except('password', 'password_confirmation'))
                ->withErrors(['register' => 'Đăng ký thất bại, vui lòng thử lại sau.']);
        }

        RateLimiter::hit($limiterKey, self::ACCOUNT_LIMIT_SECONDS);

        // A4: gửi mail lỗi (sai cấu hình SMTP...) thì vẫn giữ tài khoản, khách bấm "Gửi lại" ở trang xác minh.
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

        // Đăng nhập luôn nhưng email CHƯA xác minh (QĐ03): middleware "verified" sẽ chặn đặt phòng
        // cho tới khi khách bấm link trong mail.
        Auth::login($user);
        $request->session()->regenerate(); // Tạo session ID mới để chống tấn công session fixation.

        $response = redirect()->route('verification.notice');

        return $verificationEmailSent
            ? $response->with('success', 'Đăng ký thành công! Chúng tôi đã gửi email xác minh tới '.$user->email.'. Vui lòng mở email và bấm vào liên kết để kích hoạt tài khoản.')
            : $response->with('error', 'Tài khoản đã được tạo nhưng chưa gửi được email xác minh. Vui lòng kiểm tra SMTP và gửi lại.');
    }

    public function showLogin()
    {
        return view('auth.login');
    }

    /**
     * UC02 - Đăng nhập cho cả 3 vai trò: khách, lễ tân, chủ khách sạn.
     * Lỗi CSDL khi đăng nhập (A5) được xử lý chung trong bootstrap/app.php.
     */
    public function login(Request $request)
    {
        // Email được lưu dạng chữ thường lúc đăng ký (QĐ01) nên chuẩn hoá giống vậy trước khi so khớp.
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);

        // Bước 5 + A1: kiểm tra đã nhập đủ và đúng định dạng.
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => 'Vui lòng nhập email.',
            'email.email' => 'Email không đúng định dạng.',
            'password.required' => 'Vui lòng nhập mật khẩu.',
        ]);

        // Chống dò mật khẩu: đếm số lần sai theo cặp email + IP.
        // - Kẻ xấu dò 1 tài khoản: bị khoá sau 5 lần sai.
        // - Cả lớp dùng chung wifi (chung IP): mỗi người một email nên không khoá lẫn nhau.
        $limiterKey = 'login:'.$credentials['email'].'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($limiterKey, self::MAX_LOGIN_ATTEMPTS)) {
            return back()
                ->withErrors(['email' => 'Bạn đã nhập sai quá nhiều lần. Vui lòng thử lại sau '.RateLimiter::availableIn($limiterKey).' giây.'])
                ->onlyInput('email');
        }

        // Bước 6 + QĐ03: Auth::attempt tự so mật khẩu nhập vào với mật khẩu đã mã hoá (Hash::check),
        // không bao giờ so sánh mật khẩu dạng chữ thường.
        if (! Auth::attempt($credentials)) {
            RateLimiter::hit($limiterKey, self::LOGIN_LOCK_SECONDS);

            // A2: không nói rõ sai email hay sai mật khẩu để kẻ xấu không dò được email nào đã đăng ký.
            return back()
                ->withErrors(['email' => 'Email hoặc mật khẩu không đúng. Vui lòng nhập lại.'])
                ->onlyInput('email');
        }

        RateLimiter::clear($limiterKey); // Đăng nhập đúng thì xoá số lần sai trước đó.

        /** @var User $user */
        $user = Auth::user();

        // Tài khoản bị chủ khách sạn khoá: đúng mật khẩu cũng không cho vào.
        if ($user->isLocked()) {
            Auth::logout();

            return back()
                ->withErrors(['email' => 'Tài khoản của bạn đã bị khoá. Vui lòng liên hệ khách sạn để được hỗ trợ.'])
                ->onlyInput('email');
        }

        $request->session()->regenerate(); // Bước 8: tạo phiên mới, chống session fixation.

        // A3 + QĐ04: chưa xác minh email thì vẫn đăng nhập được nhưng bị đưa tới trang xác minh,
        // các chức năng cần xác minh (đặt phòng, khu vực quản lý...) bị middleware "verified" chặn.
        if (! $user->hasVerifiedEmail()) {
            return redirect()->route('verification.notice')
                ->with('error', 'Tài khoản của bạn chưa xác minh email. Vui lòng xác minh để sử dụng đầy đủ chức năng (đặt phòng, quản lý...).');
        }

        // Bước 7 + 8: chuyển tới trang phù hợp với vai trò.
        // Nếu trước đó người dùng đang định vào một trang cần đăng nhập thì quay lại trang đó,
        // NHƯNG chỉ khi vai trò của họ được phép mở trang ấy (host bấm "Đặt phòng" -> không đưa vào trang 403).
        $intendedUrl = $request->session()->pull('url.intended');

        if (is_string($intendedUrl) && $this->roleCanOpen($user, $intendedUrl)) {
            return redirect()->to($intendedUrl);
        }

        return redirect()->route($user->homeRouteName());
    }

    /**
     * Vai trò của người dùng có được mở URL này không?
     * Tìm route khớp với URL rồi đọc middleware "role:..." của route đó (xem routes/web.php).
     */
    private function roleCanOpen(User $user, string $url): bool
    {
        try {
            $route = app('router')->getRoutes()->match(Request::create($url));
        } catch (\Throwable) {
            return false; // URL không còn tồn tại -> về trang chính cho chắc.
        }

        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'role:')) {
                $allowedRoles = explode(',', substr($middleware, strlen('role:')));

                if (! in_array($user->role, $allowedRoles, true)) {
                    return false;
                }
            }
        }

        return true;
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
