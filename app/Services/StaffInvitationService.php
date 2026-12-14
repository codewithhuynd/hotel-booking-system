<?php

namespace App\Services;

use App\Mail\StaffInvitationMail;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;

/**
 * Gửi link mời nhân viên tự đặt mật khẩu.
 *
 * Tận dụng cơ chế token của "Quên mật khẩu" (bảng password_reset_tokens) nhưng qua broker riêng
 * "staff_invitations" (config/auth.php) để link sống 72 giờ thay vì 60 phút.
 */
class StaffInvitationService
{
    public const BROKER = 'staff_invitations';

    /** Vừa gửi lời mời cho người này chưa tới 60 giây? (chống bấm "Gửi lại" liên tục) */
    public function recentlySent(User $user): bool
    {
        return Password::broker(self::BROKER)->getRepository()->recentlyCreatedToken($user);
    }

    /** Tạo token mới (token cũ mất hiệu lực) và gửi mail. Trả về false nếu gửi mail lỗi. */
    public function send(User $user): bool
    {
        $token = Password::broker(self::BROKER)->createToken($user);

        try {
            Mail::to($user->email)->send(new StaffInvitationMail($user, $token));

            return true;
        } catch (\Throwable $exception) {
            Log::warning('Không gửi được email mời nhân viên.', [
                'user_id' => $user->id,
                'exception' => $exception,
            ]);

            return false;
        }
    }
}
