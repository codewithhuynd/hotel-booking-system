<?php

namespace App\Providers;

use App\Models\HotelSetting;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\Mailer\Bridge\Brevo\Transport\BrevoTransportFactory;
use Symfony\Component\Mailer\Transport\Dsn;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Mailer 'brevo': gửi mail qua Brevo HTTP API (cổng 443) vì Railway chặn SMTP
        // ở gói Free/Hobby. Bật bằng MAIL_MAILER=brevo và BREVO_API_KEY.
        Mail::extend('brevo', function (array $config) {
            // Cho phép test thay HTTP client (MockHttpClient); mặc định Symfony tự tạo client.
            $client = app()->bound(HttpClientInterface::class) ? app(HttpClientInterface::class) : null;

            return (new BrevoTransportFactory(null, $client))->create(
                new Dsn('brevo+api', 'default', $config['key'] ?? config('services.brevo.key'))
            );
        });

        // Chia sẻ cấu hình khách sạn cho mọi view (navbar, footer...).
        // Dùng composer để chỉ truy vấn khi thực sự render view, không chạy ở lệnh artisan.
        View::composer('*', function ($view) {
            $view->with('hotelSetting', HotelSetting::current());
        });
    }
}
