<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * UC12: không ghi nhận được lần hoàn tiền vì lý do nghiệp vụ (A2-A4, A6, QĐ11, QĐ12).
 * Message là câu tiếng Việt hiển thị thẳng cho người dùng; $field cho biết lỗi gắn với ô nào trên form.
 */
class RefundRejectedException extends RuntimeException
{
    public function __construct(string $message, public readonly string $field = 'refund')
    {
        parent::__construct($message);
    }
}
