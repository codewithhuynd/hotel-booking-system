<?php

namespace App\Http\Controllers\Host;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\EmailDomainAcceptsMail;
use App\Rules\NotDisposableEmail;
use App\Services\StaffInvitationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Chủ khách sạn mời nhân viên mới (lễ tân hoặc chủ khách sạn khác).
 *
 * Giống phần mềm khách sạn thật: chủ khách sạn chỉ nhập họ tên, email, vai trò.
 * Nhân viên nhận mail mời, bấm link và TỰ đặt mật khẩu (xem Auth\StaffInvitationController),
 * nên chủ khách sạn không bao giờ biết mật khẩu của nhân viên.
 */
class HostRegisterController extends Controller
{
    public function create()
    {
        return view('host.register-host');
    }

    public function store(Request $request, StaffInvitationService $invitations)
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);

        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            // Kiểm tra email kỹ như lúc khách đăng ký: gõ nhầm email thì nhân viên không nhận được lời mời.
            'email' => ['bail', 'required', 'email', 'max:255', new NotDisposableEmail, new EmailDomainAcceptsMail, 'unique:users,email'],
            // Không gửi vai trò thì mặc định tạo chủ khách sạn (giữ đúng hành vi trước khi có lễ tân).
            'role' => ['nullable', Rule::in(UserRole::staffValues())],
        ], [
            'full_name.required' => 'Vui lòng nhập họ và tên.',
            'email.required' => 'Vui lòng nhập email.',
            'email.email' => 'Email không đúng định dạng.',
            'email.unique' => 'Email này đã có tài khoản trong hệ thống.',
            'role.in' => 'Vai trò không hợp lệ.',
        ]);

        $user = User::create([
            'full_name' => $validated['full_name'],
            'email' => $validated['email'],
            // Cột password bắt buộc có giá trị: đặt một mật khẩu ngẫu nhiên không ai biết.
            // Nhân viên chỉ đăng nhập được sau khi tự đặt mật khẩu qua link mời.
            'password' => Hash::make(Str::random(64)),
            'role' => $validated['role'] ?? UserRole::Host->value,
        ]);

        $roleLabel = mb_strtolower($user->roleLabel());

        // Không gọi Auth::login($user): người đang thao tác vẫn là chủ khách sạn hiện tại.
        $response = redirect()->route('host.users.index');

        return $invitations->send($user)
            ? $response->with('success', "Đã mời {$roleLabel} {$user->email}. Nhân viên sẽ nhận email để tự đặt mật khẩu (link có hiệu lực 72 giờ).")
            : $response->with('error', "Đã tạo tài khoản {$roleLabel} {$user->email} nhưng chưa gửi được email mời. Hãy kiểm tra cấu hình mail rồi bấm \"Gửi lại lời mời\" trong danh sách người dùng.");
    }
}
