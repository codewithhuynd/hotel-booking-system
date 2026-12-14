<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        /*
        |--------------------------------------------------------------------------
        | HOST (chủ khách sạn — có thể tạo thêm host khác sau khi đăng nhập)
        |--------------------------------------------------------------------------
        */

        $host = User::create([
            'full_name' => 'Hotel Host',
            'email' => 'host@gmail.com',
            'password' => Hash::make('12345678'),
            'phone' => '0123456789',
            'birthday' => '1990-01-01',
            'role' => 'host',
        ]);

        /*
        |--------------------------------------------------------------------------
        | LỄ TÂN (receptionist) — duyệt booking, check-in/out, xác nhận thanh toán
        |--------------------------------------------------------------------------
        */

        $receptionist = User::create([
            'full_name' => 'Le Tan Khach San',
            'email' => 'letan@gmail.com',
            'password' => Hash::make('12345678'),
            'phone' => '0911111111',
            'birthday' => '2000-01-01',
            'role' => 'receptionist',
        ]);

        // Tài khoản nhân viên do hệ thống cấp: đánh dấu đã xác minh email để đăng nhập dùng thử được ngay (khu vực /host yêu cầu email đã xác minh).
        // Không truyền email_verified_at vào create() vì cột này không nằm trong $fillable nên sẽ bị bỏ qua.
        $host->markEmailAsVerified();
        $receptionist->markEmailAsVerified();

        /*
        |--------------------------------------------------------------------------
        | GUEST 1
        |--------------------------------------------------------------------------
        */

        User::create([
            'full_name' => 'Nguyen Van A',
            'email' => 'guest1@gmail.com',
            'password' => Hash::make('12345678'),
            'phone' => '0988888888',
            'birthday' => '2004-05-10',
            'role' => 'guest',
        ]);

        /*
        |--------------------------------------------------------------------------
        | GUEST 2
        |--------------------------------------------------------------------------
        */

        User::create([
            'full_name' => 'Tran Thi B',
            'email' => 'guest2@gmail.com',
            'password' => Hash::make('12345678'),
            'phone' => '0977777777',
            'birthday' => '2003-08-20',
            'role' => 'guest',
        ]);
    }
}
