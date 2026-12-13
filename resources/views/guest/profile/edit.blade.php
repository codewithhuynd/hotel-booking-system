@extends('layouts.guest')

@section('title', 'Hồ Sơ Cá Nhân | Dolphins Hotel')

@push('tailwind-config')
    <script>
        tailwind.config = {
            theme: {
                extend: {

                    fontFamily: {
                        serif: ['"Playfair Display"', 'serif'],
                        sans: ['"Plus Jakarta Sans"', 'sans-serif'],
                    },

                    colors: {

                        brand: {

                            dark: '#020617',
                            darkSoft: '#0f172a',

                            blue: '#2563eb',
                            blueLight: '#60a5fa',

                            green: '#16a34a',

                            text: '#e2e8f0',
                            muted: '#94a3b8',
                        }
                    }
                }
            }
        }
    </script>
@endpush

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/pages/guest-profile-edit.css') }}">
@endpush

@section('content')
<!-- CONTENT -->

<div class="max-w-6xl mx-auto px-4 md:px-8">

    <!-- HERO -->

    <div class="glass-card rounded-[34px] p-8 md:p-10 mb-10 relative overflow-hidden">

        <div class="absolute top-0 right-0 w-72 h-72 bg-blue-500/10 blur-3xl rounded-full"></div>

        <div class="relative z-10 flex flex-col md:flex-row md:items-center gap-8">

            <div class="w-24 h-24 rounded-full bg-gradient-to-br from-blue-200 to-white flex items-center justify-center border border-white/20 shadow-xl">

                <span class="font-serif text-4xl text-slate-900 font-semibold uppercase">
                    {{ substr($user->full_name ?? 'G', 0, 1) }}
                </span>

            </div>

            <div>

                <div class="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-white/5 border border-white/10 mb-4 text-sm text-blue-300 font-semibold">

                    <i class="fa-solid fa-crown"></i>

                    Hội Viên Đặc Quyền

                </div>

                <h1 class="font-serif text-4xl md:text-5xl font-semibold mb-3">

                    Xin chào,
                    {{ $user->full_name }}

                </h1>

                <p class="text-slate-300 leading-8 max-w-2xl">

                    Quản lý thông tin tài khoản,
                    bảo mật và trải nghiệm cá nhân của bạn
                    tại Dolphins Hotel.

                </p>

            </div>

        </div>

    </div>

    <!-- SUCCESS -->

    @if(session('success'))

        <div class="mb-8 rounded-2xl border border-emerald-500/20 bg-emerald-500/10 px-5 py-4 text-emerald-300 flex items-center gap-3">

            <i class="fa-solid fa-circle-check"></i>

            <span>{{ session('success') }}</span>

        </div>

    @endif

    @if(session('error'))

        <div class="mb-8 rounded-2xl border border-rose-500/20 bg-rose-500/10 px-5 py-4 text-rose-200 flex items-center gap-3">

            <i class="fa-solid fa-circle-xmark"></i>

            <span>{{ session('error') }}</span>

        </div>

    @endif

    <!-- ERRORS -->

    @if($errors->any())

        <div class="mb-8 rounded-2xl border border-red-500/20 bg-red-500/10 px-5 py-5">

            <div class="flex items-center gap-2 text-red-300 font-semibold mb-3">

                <i class="fa-solid fa-triangle-exclamation"></i>

                <span>Thông tin chưa hợp lệ</span>

            </div>

            <ul class="list-disc pl-5 text-sm text-red-200 space-y-1">

                @foreach($errors->all() as $error)

                    <li>{{ $error }}</li>

                @endforeach

            </ul>

        </div>

    @endif

    <!-- FORM GRID -->

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">

        <!-- PROFILE -->

        <div class="glass-card rounded-[30px] p-8">

            <div class="flex items-center gap-3 mb-8">

                <div class="w-12 h-12 rounded-2xl bg-blue-500/20 flex items-center justify-center text-blue-400">

                    <i class="fa-solid fa-user text-lg"></i>

                </div>

                <div>

                    <h2 class="font-serif text-2xl">
                        Thông Tin Cá Nhân
                    </h2>

                    <p class="text-slate-400 text-sm mt-1">
                        Cập nhật hồ sơ của bạn
                    </p>

                </div>

            </div>

            <form method="POST"
                action="{{ route('profile.update') }}"
                class="space-y-5">

                @csrf

                <div>

                    <label class="block text-sm text-slate-300 mb-2">
                        Họ và tên
                    </label>

                    <input
                        type="text"
                        name="full_name"
                        value="{{ old('full_name', $user->full_name) }}"
                        class="glass-input"
                        placeholder="Nhập họ tên"
                        required
                        minlength="2"
                        maxlength="100">
                </div>

                <div>

                    <label class="block text-sm text-slate-300 mb-2">
                        Số điện thoại
                    </label>

                    <input
                        type="text"
                        name="phone"
                        value="{{ old('phone', $user->phone) }}"
                        class="glass-input"
                        placeholder="Nhập số điện thoại"
                        pattern="^(0|\+84)[0-9]{9,10}$"
                        maxlength="20">
                </div>

                <div>

                    <label class="block text-sm text-slate-300 mb-2">
                        Ngày sinh
                    </label>

                    <input
                        type="date"
                        name="birthday"
                        value="{{ old('birthday', optional($user->birthday)->format('Y-m-d')) }}"
                        class="glass-input"
                        max="{{ now()->format('Y-m-d') }}">
                </div>

                <button type="submit"
                    class="btn-primary btn-blue">

                    Cập Nhật Thông Tin

                </button>

            </form>

        </div>

        <!-- PASSWORD -->

        <div class="glass-card rounded-[30px] p-8">

            <div class="flex items-center gap-3 mb-8">

                <div class="w-12 h-12 rounded-2xl bg-white/10 flex items-center justify-center text-white">

                    <i class="fa-solid fa-lock text-lg"></i>

                </div>

                <div>

                    <h2 class="font-serif text-2xl">
                        Đổi Mật Khẩu
                    </h2>

                    <p class="text-slate-400 text-sm mt-1">
                        Bảo vệ tài khoản của bạn bằng xác nhận email
                    </p>

                </div>

            </div>

            <form method="POST"
                action="{{ route('profile.change-password') }}"
                class="space-y-5">

                @csrf

                <div>

                    <label class="block text-sm text-slate-300 mb-2">
                        Mật khẩu hiện tại
                    </label>

                    <input
                        type="password"
                        name="current_password"
                        class="glass-input"
                        placeholder="••••••••"
                        required>
                </div>

                <div>

                    <label class="block text-sm text-slate-300 mb-2">
                        Mật khẩu mới
                    </label>

                    <input
                        type="password"
                        name="new_password"
                        class="glass-input"
                        placeholder="••••••••"
                        required
                        minlength="8">
                </div>

                <div>

                    <label class="block text-sm text-slate-300 mb-2">
                        Xác nhận mật khẩu
                    </label>

                    <input
                        type="password"
                        name="new_password_confirmation"
                        class="glass-input"
                        placeholder="••••••••"
                        required>
                </div>

                <p class="text-xs text-slate-400 leading-6">
                    Sau khi gửi yêu cầu, hệ thống sẽ tạo link xác nhận có hiệu lực 15 phút và gửi về email của bạn.
                </p>

                <button type="submit"
                    class="btn-primary btn-dark">

                    Đổi Mật Khẩu

                </button>

            </form>

        </div>

    </div>

</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        @if($errors->any())
            const messages = @json($errors->all());
            const text = 'Thông tin chưa hợp lệ:\n' + messages
                .map((message, index) => (index + 1) + '. ' + message)
                .join('\n');

            window.alert(text);
        @endif
    });
</script>
@endsection
