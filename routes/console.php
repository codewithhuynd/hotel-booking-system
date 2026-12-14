<?php

use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('payments:expire-deposits')->everyFiveMinutes();
Schedule::command('bookings:expire')->hourly();
// Xoá tài khoản khách đăng ký quá 24 giờ mà chưa xác minh email (điều kiện nằm trong User::prunable()).
Schedule::command('model:prune', ['--model' => [User::class]])->hourly();
