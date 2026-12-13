{{-- CSS trang chủ nằm trong public/css/pages/home.css (file tĩnh, trình duyệt cache được). --}}
<link rel="stylesheet" href="{{ asset('css/pages/home.css') }}">

{{-- Ảnh nền hero thay đổi theo cài đặt của host nên không viết cứng trong file CSS,
     mà truyền vào qua biến CSS --hero-image (home.css dùng var(--hero-image)). --}}
<style>
    :root {
        --hero-image: url('{{ $hotelSetting?->hero_image ? asset('storage/'.$hotelSetting->hero_image) : asset('images/hero.jpg') }}');
    }
</style>
