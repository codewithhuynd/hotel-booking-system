<?php

namespace Tests\Feature\Host;

use App\Mail\StaffInvitationMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Host tạo thêm tài khoản host mới.
 */
class HostRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_host_invites_new_host_by_email_and_stays_logged_in(): void
    {
        Mail::fake();

        /** @var User $host */
        $host = User::factory()->create([
            'email' => 'host-admin@example.com',
            'role' => 'host',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($host);

        // Không còn ô mật khẩu: nhân viên tự đặt qua link mời.
        $response = $this->post(route('host.register-host.store'), [
            'full_name' => 'Host Test',
            'email' => 'new-host@example.com',
        ]);

        // Host đang thao tác vẫn đăng nhập bằng tài khoản của mình.
        $response->assertRedirect(route('host.users.index'));
        $this->assertAuthenticatedAs($host);

        $newHost = User::where('email', 'new-host@example.com')->firstOrFail();

        $this->assertSame('host', $newHost->role);
        $this->assertNull($newHost->email_verified_at);
        $this->assertTrue($newHost->isPendingInvitation());

        Mail::assertSent(StaffInvitationMail::class, fn ($mail) => $mail->hasTo('new-host@example.com'));
    }
}
