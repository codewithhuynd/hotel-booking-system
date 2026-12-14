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

    <script src="https://cdn.tailwindcss.com"></script>
    @stack('tailwind-config')

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet"
        href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;600;700&family=Playfair+Display:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@300;400;500;600;700&display=swap">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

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
