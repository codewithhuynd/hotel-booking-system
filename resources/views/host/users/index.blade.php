@extends('host.layouts.app')

@section('title', 'Quản lý người dùng')

@section('content')

<div style="max-width:1100px;margin:0 auto;padding:20px;font-family:system-ui;color:#1e293b;">

    <!-- HEADER -->
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:24px;flex-wrap:wrap;gap:12px;">

        <div>
            <p style="font-size:12px;color:#16a34a;font-weight:700;letter-spacing:1px;margin-bottom:6px;">
                Bảng quản trị
            </p>
            <h1 style="font-size:28px;font-weight:800;color:#0f172a;margin:0;">
                Quản lý người dùng
            </h1>
        </div>

        <div style="background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:12px 16px;min-width:180px;">
            <p style="font-size:12px;color:#64748b;margin:0;">Tổng người dùng</p>
            <h3 style="margin:4px 0 0;font-size:22px;font-weight:800;">
                {{ $users->total() }}
            </h3>
        </div>

    </div>

    <!-- SUCCESS -->
    @if(session('success'))
        <div style="padding:14px 16px;background:#f0fdf4;border-left:4px solid #16a34a;border-radius:8px;margin-bottom:18px;color:#166534;font-weight:600;">
            {{ session('success') }}
        </div>
    @endif

    @if(session('error'))
        <div style="padding:14px 16px;background:#fff7ed;border-left:4px solid #ea580c;border-radius:8px;margin-bottom:18px;color:#9a3412;font-weight:600;">
            {{ session('error') }}
        </div>
    @endif

    <!-- ERRORS -->
    @if($errors->any())
        <div style="padding:14px 16px;background:#fef2f2;border-left:4px solid #dc2626;border-radius:8px;margin-bottom:18px;color:#991b1b;font-weight:600;">
            {{ $errors->first() }}
        </div>
    @endif

    @include('host.partials.list-filter', [
        'action' => route('host.users.index'),
        'placeholder' => 'Họ tên, email, số điện thoại...',
        'selects' => [
            ['name' => 'role', 'label' => 'Vai trò', 'options' => \App\Enums\UserRole::options()],
        ],
    ])

    <!-- TABLE -->
    <div style="background:#fff;border:1px solid #e2e8f0;border-radius:12px;overflow-x:auto;">

        <table style="width:100%;border-collapse:collapse;min-width:1050px;">

            <thead>
                <tr style="background:#1e293b;color:#fff;">
                    <th style="padding:14px;text-align:left;font-size:12px;">ID</th>
                    <th style="padding:14px;text-align:left;font-size:12px;">Người dùng</th>
                    <th style="padding:14px;text-align:left;font-size:12px;">Email</th>
                    <th style="padding:14px;text-align:left;font-size:12px;">SĐT</th>
                    <th style="padding:14px;text-align:left;font-size:12px;">Vai trò</th>
                    <th style="padding:14px;text-align:left;font-size:12px;">Trạng thái</th>
                    <th style="padding:14px;text-align:right;font-size:12px;">Thao tác</th>
                </tr>
            </thead>

            <tbody>

                @forelse($users as $user)

                @php
                    $roleText = 'Khách hàng';
                    $roleBg = '#dcfce7';
                    $roleColor = '#166534';

                    if($user->isHost()){
                        $roleText = 'Quản trị';
                        $roleBg = '#dbeafe';
                        $roleColor = '#1d4ed8';
                    } elseif ($user->isReceptionist()) {
                        $roleText = 'Lễ tân';
                        $roleBg = '#fef3c7';
                        $roleColor = '#b45309';
                    }

                    // Trạng thái tài khoản: đã khoá > chờ nhân viên kích hoạt > đang hoạt động.
                    [$statusText, $statusBg, $statusColor] = match (true) {
                        $user->isLocked() => ['Đã khoá', '#fee2e2', '#b91c1c'],
                        $user->isPendingInvitation() => ['Chờ kích hoạt', '#e0e7ff', '#4338ca'],
                        default => ['Hoạt động', '#f0fdf4', '#15803d'],
                    };

                    $deleteBlockReason = $user->deletionBlockReason($user->bookings_count);
                    $isMe = auth()->id() === $user->id;
                    $btn = 'border:none;padding:8px 10px;border-radius:8px;font-size:12px;font-weight:700;margin-left:6px;cursor:pointer;';
                @endphp

                <tr style="border-bottom:1px solid #f1f5f9;">

                    <td style="padding:14px;color:#64748b;font-weight:600;">
                        #{{ $user->id }}
                    </td>

                    <td style="padding:14px;font-weight:700;color:#0f172a;">
                        {{ $user->full_name }}
                    </td>

                    <td style="padding:14px;color:#334155;">
                        {{ $user->email }}
                    </td>

                    <td style="padding:14px;color:#334155;">
                        {{ $user->phone ?? '---' }}
                    </td>

                    <td style="padding:14px;">
                        <span style="background:{{ $roleBg }};color:{{ $roleColor }};padding:6px 10px;border-radius:999px;font-size:12px;font-weight:700;">
                            {{ $roleText }}
                        </span>
                    </td>

                    <td style="padding:14px;">
                        <span style="background:{{ $statusBg }};color:{{ $statusColor }};padding:6px 10px;border-radius:999px;font-size:12px;font-weight:700;">
                            {{ $statusText }}
                        </span>
                    </td>

                    <td style="padding:14px;text-align:right;white-space:nowrap;">

                        <a href="{{ route('host.users.show', $user) }}"
                           style="text-decoration:none;background:#eff6ff;color:#2563eb;padding:8px 10px;border-radius:8px;font-size:12px;font-weight:700;">
                            Xem
                        </a>

                        <a href="{{ route('host.users.edit', $user) }}"
                           style="text-decoration:none;background:#fff7ed;color:#ea580c;padding:8px 10px;border-radius:8px;font-size:12px;font-weight:700;margin-left:6px;">
                            Sửa
                        </a>

                        {{-- Gửi lại lời mời: chỉ cho nhân viên chưa kích hoạt, chưa bị khoá. --}}
                        @if($user->isPendingInvitation() && ! $user->isLocked())
                            <form method="POST" action="{{ route('host.users.resend-invitation', $user) }}" style="display:inline;">
                                @csrf
                                <button style="{{ $btn }}background:#eef2ff;color:#4338ca;">Gửi lại lời mời</button>
                            </form>
                        @endif

                        {{-- Khoá / Mở khoá: không áp dụng cho chủ khách sạn và chính mình. --}}
                        @if($user->isLocked())
                            <form method="POST" action="{{ route('host.users.unlock', $user) }}" style="display:inline;">
                                @csrf
                                <button style="{{ $btn }}background:#f0fdf4;color:#15803d;">Mở khoá</button>
                            </form>
                        @elseif(! $user->isHost() && ! $isMe)
                            <form method="POST" action="{{ route('host.users.lock', $user) }}" style="display:inline;">
                                @csrf
                                <button onclick="return confirm('Khoá tài khoản {{ $user->email }}? Người này sẽ bị đăng xuất và không đăng nhập được nữa.')"
                                    style="{{ $btn }}background:#fef2f2;color:#b91c1c;">Khoá</button>
                            </form>
                        @endif

                        {{-- Xoá: chỉ cho tài khoản chưa có lịch sử (lý do xem User::deletionBlockReason). --}}
                        @if($deleteBlockReason || $isMe)
                            <span title="{{ $isMe ? 'Không thể xoá tài khoản của chính mình' : $deleteBlockReason }}"
                                style="display:inline-block;background:#f1f5f9;color:#94a3b8;padding:8px 10px;border-radius:8px;font-size:12px;font-weight:700;margin-left:6px;cursor:not-allowed;">
                                Xóa
                            </span>
                        @else
                            <form method="POST" action="{{ route('host.users.destroy', $user) }}" style="display:inline;">
                                @csrf @method('DELETE')

                                <button onclick="return confirm('Xóa vĩnh viễn tài khoản {{ $user->email }}?')"
                                    style="{{ $btn }}background:#f1f5f9;color:#475569;">
                                    Xóa
                                </button>
                            </form>
                        @endif

                    </td>

                </tr>

                @empty

                <tr>
                    <td colspan="7" style="text-align:center;padding:40px;color:#94a3b8;">Không tìm thấy người dùng nào.</td>
                </tr>

                @endforelse

            </tbody>

        </table>

    </div>

    {{ $users->links('host.partials.pagination') }}

</div>

@endsection