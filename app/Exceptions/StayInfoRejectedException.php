<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * UC16: không cập nhật được thông tin lưu trú vì lý do nghiệp vụ (E3, QĐ02).
 * Message là câu tiếng Việt hiển thị thẳng cho người dùng.
 */
class StayInfoRejectedException extends RuntimeException {}
