<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

/**
 * Từ chối email dùng một lần (mailinator, yopmail, 10minutemail...).
 * Loại email này nhận được thư xác minh nên vượt qua được QĐ03, rồi bị bỏ đi -> hay dùng để tạo tài khoản phá.
 * Danh sách tên miền nằm trong config/hotel.php (disposable_email_domains).
 */
class NotDisposableEmail implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! str_contains($value, '@')) {
            return; // Sai định dạng thì luật "email" đã báo lỗi rồi.
        }

        $domain = Str::lower(Str::afterLast($value, '@'));

        foreach (config('hotel.disposable_email_domains', []) as $blocked) {
            // Chặn cả tên miền con, ví dụ abc@mail.yopmail.com.
            if ($domain === $blocked || Str::endsWith($domain, '.'.$blocked)) {
                $fail('Hệ thống không nhận email dùng một lần (email tạm). Vui lòng dùng email bạn dùng thường xuyên.');

                return;
            }
        }
    }
}
