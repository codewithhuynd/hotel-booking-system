<?php

namespace App\Rules;

use Closure;
use Egulias\EmailValidator\EmailValidator;
use Egulias\EmailValidator\Validation\DNSCheckValidation;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Tên miền của email phải nhận được thư (có bản ghi MX, hoặc ít nhất bản ghi A trên DNS).
 *
 * Bắt được: gõ sai tên miền (abc@gmailll.com), tên miền bịa (abc@khongtontai.vn).
 * KHÔNG bắt được: hộp thư bịa trên tên miền thật (bia-dat@gmail.com)
 * -> trường hợp đó vẫn phải nhờ bước xác minh email (QĐ03).
 *
 * Tắt được bằng HOTEL_CHECK_EMAIL_DNS=false (khi demo không có mạng, khi chạy test).
 */
class EmailDomainAcceptsMail implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! config('hotel.check_email_dns') || ! is_string($value)) {
            return;
        }

        // Dùng chung thư viện với luật "email:dns" của Laravel, chỉ khác là có thông báo lỗi riêng.
        if (! (new EmailValidator)->isValid($value, new DNSCheckValidation)) {
            $fail('Tên miền email không tồn tại hoặc không nhận thư. Vui lòng kiểm tra lại phần sau dấu @.');
        }
    }
}
