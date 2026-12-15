{{--
    Layout chung cho các trang của khách (danh sách phòng, chi tiết phòng, đặt phòng,
    booking của tôi, hồ sơ, thông báo).

    Cách dùng trong một view:
        @extends('layouts.guest')
        @section('title', 'Tiêu đề trang')
        @push('styles') <link rel="stylesheet" href="..."> @endpush   ← CSS riêng của trang
        @section('content') ...nội dung... @endsection

    Tuỳ chọn:
        @push('tailwind-config') <script>tailwind.config = {...}</script> @endpush
--}}
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>@yield('title', 'Dolphins Hotel')</title>

    @include('partials.tailwind-brand')
    @stack('tailwind-config')


    <link rel="stylesheet" href="{{ asset('css/components/guest-navbar.css') }}">
    @stack('styles')
</head>

<body>
    @include('partials.guest-navbar')

    @yield('content')

    @include('partials.notification-modal')

    {{-- Script riêng của từng trang (@push('scripts')), đặt cuối body để HTML đã có sẵn khi script chạy. --}}
    @stack('scripts')
</body>

</html>
