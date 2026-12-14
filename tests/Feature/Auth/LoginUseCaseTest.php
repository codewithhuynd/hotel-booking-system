<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Kiểm thử UC02 - Đăng nhập.
 * Mỗi test ghi rõ nó kiểm tra bước nào của luồng chính, luồng thay thế (A1-A5) hay quy định (QĐ01-QĐ04).
 */
class LoginUseCaseTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, bool $verified = true): User
    {
        $factory = $verified ? User::factory() : User::factory()->unverified();

        return $factory->create([
            'email' => "{$role}@example.com",
            'password' => Hash::make('matkhau123'),
            'role' => $role,
        ]);
    }

    private function login(string $email, string $password = 'matkhau123')
    {
        return $this->from(route('login'))->post(route('login'), [
            'email' => $email,
            'password' => $password,
        ]);
    }

    // ---------- Luồng chính: bước 1-2 ----------

    public function test_login_page_shows_email_and_password_form(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('name="email"', false)
            ->assertSee('name="password"', false)
            ->assertSee(route('password.request'), false);
    }

    public function test_already_logged_in_user_cannot_open_login_page(): void
    {
        $this->actingAs($this->makeUser('guest'))
            ->get(route('login'))
            ->assertRedirect(route('home'));
    }

    // ---------- Luồng chính: bước 7-8, chuyển trang theo vai trò ----------

    public function test_each_role_is_redirected_to_its_own_home_page(): void
    {
        $expected = [
            'guest' => route('home'),
            'receptionist' => route('host.bookings.index'),
            'host' => route('host.dashboard'),
        ];

        foreach ($expected as $role => $url) {
            $user = $this->makeUser($role);

            $this->login($user->email)->assertRedirect($url);
            $this->assertAuthenticatedAs($user);

            // Trang đích phải mở được (không bị 403 do sai quyền).
            $this->get($url)->assertOk();

            $this->post(route('logout'));
        }
    }

    public function test_login_regenerates_session_id(): void
    {
        $user = $this->makeUser('guest');
        $this->get(route('login'));
        $oldSessionId = session()->getId();

        $this->login($user->email);

        $this->assertNotSame($oldSessionId, session()->getId());
    }

    public function test_email_is_matched_regardless_of_case_and_spaces(): void
    {
        $user = $this->makeUser('guest');

        $this->login('  GUEST@Example.com ')->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
    }

    // ---------- A1: bỏ trống email hoặc mật khẩu ----------

    public function test_a1_empty_email_or_password_is_rejected(): void
    {
        $this->from(route('login'))
            ->post(route('login'), ['email' => '', 'password' => ''])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors([
                'email' => 'Vui lòng nhập email.',
                'password' => 'Vui lòng nhập mật khẩu.',
            ]);

        $this->assertGuest();
    }

    // ---------- A2: sai email hoặc mật khẩu ----------

    public function test_a2_wrong_password_or_unknown_email_shows_same_message_and_keeps_email(): void
    {
        $this->makeUser('guest');
        $message = 'Email hoặc mật khẩu không đúng. Vui lòng nhập lại.';

        $this->login('guest@example.com', 'sai-mat-khau1')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => $message])
            ->assertSessionHasInput('email', 'guest@example.com')
            ->assertSessionMissing('_old_input.password');

        // Email không tồn tại cũng báo y hệt, kẻ xấu không đoán được email nào đã đăng ký.
        $this->login('khong-ton-tai@example.com')
            ->assertSessionHasErrors(['email' => $message]);

        $this->assertGuest();
    }

    // ---------- A3 + QĐ04: chưa xác minh email ----------

    public function test_a3_unverified_user_is_sent_to_verification_page_with_notice(): void
    {
        $user = $this->makeUser('guest', verified: false);

        $this->login($user->email)
            ->assertRedirect(route('verification.notice'))
            ->assertSessionHas('error');

        $this->assertAuthenticatedAs($user);

        $this->get(route('verification.notice'))
            ->assertOk()
            ->assertSee('chưa xác minh email');

        // Chức năng bị giới hạn: chưa đặt phòng / xem đơn được.
        $this->get(route('guest.bookings.index'))->assertRedirect(route('verification.notice'));
    }

    // ---------- A4 + QĐ02: không đủ quyền ----------

    public function test_a4_guest_opening_staff_page_gets_vietnamese_forbidden_page(): void
    {
        $this->actingAs($this->makeUser('guest'))
            ->get(route('host.bookings.index'))
            ->assertForbidden()
            ->assertSee('Bạn không đủ quyền truy cập')
            ->assertSee('Về trang của tôi');
    }

    public function test_a4_receptionist_opening_host_only_page_is_forbidden(): void
    {
        $this->actingAs($this->makeUser('receptionist'))
            ->get(route('host.dashboard'))
            ->assertForbidden()
            ->assertSee('Bạn không đủ quyền truy cập');
    }

    public function test_a4_staff_cannot_use_guest_only_pages(): void
    {
        $this->actingAs($this->makeUser('host'))
            ->get(route('guest.bookings.index'))
            ->assertForbidden();
    }

    // ---------- A5: lỗi hệ thống khi đăng nhập ----------

    public function test_a5_database_error_shows_login_failed_message_instead_of_500(): void
    {
        Schema::drop('users'); // Giả lập CSDL gặp sự cố.

        $this->login('guest@example.com')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors([
                'system' => 'Đăng nhập thất bại do hệ thống đang gặp sự cố. Vui lòng thử lại sau.',
            ])
            ->assertSessionHasInput('email', 'guest@example.com');

        $this->assertGuest();
    }

    // ---------- Chống dò mật khẩu: khoá theo email + IP ----------

    public function test_five_wrong_passwords_lock_that_email_for_one_minute(): void
    {
        $user = $this->makeUser('guest');

        for ($i = 0; $i < 5; $i++) {
            $this->login($user->email, 'sai-mat-khau1');
        }

        // Lần thứ 6, dù nhập ĐÚNG mật khẩu, vẫn bị khoá và báo ngay trên form.
        $this->login($user->email)
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertStringContainsString('Bạn đã nhập sai quá nhiều lần', session('errors')->first('email'));
        $this->assertGuest();

        // Sau 1 phút thì đăng nhập lại được.
        $this->travel(61)->seconds();
        $this->login($user->email)->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_lock_of_one_email_does_not_block_others_on_same_ip(): void
    {
        $victim = $this->makeUser('guest');
        $classmate = $this->makeUser('receptionist');

        for ($i = 0; $i < 6; $i++) {
            $this->login($victim->email, 'sai-mat-khau1');
        }

        // Cùng IP (cùng wifi phòng lab) nhưng email khác -> vẫn đăng nhập bình thường.
        $this->login($classmate->email)->assertRedirect(route('host.bookings.index'));
        $this->assertAuthenticatedAs($classmate);
    }

    public function test_successful_login_resets_wrong_attempt_counter(): void
    {
        $user = $this->makeUser('guest');

        for ($i = 0; $i < 4; $i++) {
            $this->login($user->email, 'sai-mat-khau1');
        }
        $this->login($user->email)->assertRedirect(route('home'));
        $this->post(route('logout'));

        // Bộ đếm đã về 0: sai thêm 4 lần nữa vẫn chưa bị khoá.
        for ($i = 0; $i < 4; $i++) {
            $this->login($user->email, 'sai-mat-khau1');
        }
        $this->login($user->email)->assertRedirect(route('home'));
    }

    public function test_script_flooding_many_emails_from_one_ip_gets_vietnamese_429_page(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->login("dò{$i}@example.com", 'sai-mat-khau1');
        }

        $this->login('do-tiep@example.com', 'sai-mat-khau1')
            ->assertStatus(429)
            ->assertSee('Bạn thao tác quá nhiều lần');
    }

    // ---------- Quay lại trang định vào, nhưng chỉ khi đúng quyền ----------

    public function test_staff_is_not_sent_back_to_a_guest_only_page_after_login(): void
    {
        $host = $this->makeUser('host');

        $this->get(route('guest.bookings.index'))->assertRedirect(route('login'));

        $this->login($host->email)->assertRedirect(route('host.dashboard')); // Không phải trang 403.
    }

    public function test_user_is_sent_back_to_the_page_they_wanted_when_allowed(): void
    {
        $receptionist = $this->makeUser('receptionist');

        $this->get(route('host.payments.index'))->assertRedirect(route('login'));

        $this->login($receptionist->email)->assertRedirect(route('host.payments.index'));
    }

    // ---------- Đổi mật khẩu thì các phiên đăng nhập cũ bị đăng xuất ----------

    public function test_other_sessions_are_logged_out_after_password_changes(): void
    {
        $user = $this->makeUser('guest');

        // "Máy phòng lab": đang đăng nhập.
        $this->login($user->email);
        $this->get(route('profile.edit'))->assertOk();

        // Ở nơi khác, mật khẩu được đổi (đổi mật khẩu / quên mật khẩu đều ghi lại cột password).
        $user->forceFill(['password' => Hash::make('matkhaumoi456')])->save();

        // Trên máy thật mỗi lần tải trang đều đọc lại user từ CSDL; trong test phải tự xoá user đang nhớ.
        $this->app['auth']->forgetGuards();

        // Máy phòng lab tải trang tiếp theo -> bị đăng xuất.
        $this->get(route('profile.edit'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_session_stays_logged_in_when_password_is_unchanged(): void
    {
        $user = $this->makeUser('guest');

        $this->login($user->email);
        $user->update(['full_name' => 'Tên Mới']); // Sửa thông tin khác, không phải mật khẩu.
        $this->app['auth']->forgetGuards();

        $this->get(route('profile.edit'))->assertOk();
        $this->assertAuthenticatedAs($user);
    }

    // ---------- QĐ03: mật khẩu được kiểm tra qua cơ chế mã hoá ----------

    public function test_qd03_password_is_stored_hashed_and_hash_itself_cannot_be_used_to_login(): void
    {
        $user = $this->makeUser('guest');

        $this->assertNotSame('matkhau123', $user->password);
        $this->assertTrue(Hash::check('matkhau123', $user->password));

        // Lấy được chuỗi mã hoá trong CSDL cũng không dùng nó để đăng nhập được.
        $this->login($user->email, $user->password)->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    // ---------- Thông báo từ trang khác chuyển về trang đăng nhập ----------

    public function test_login_page_shows_flash_messages(): void
    {
        $this->withSession(['status' => 'Mật khẩu đã được đặt lại. Vui lòng đăng nhập bằng mật khẩu mới.'])
            ->get(route('login'))
            ->assertSee('Mật khẩu đã được đặt lại');
    }
}
