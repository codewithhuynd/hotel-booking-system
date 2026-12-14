<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * UC10: không ghi nhận được thanh toán vì lý do nghiệp vụ (đã trả đủ, booking đã huỷ, số tiền vượt mức...).
 * Message là câu tiếng Việt hiển thị thẳng cho lễ tân.
 */
class PaymentRejectedException extends RuntimeException {}
