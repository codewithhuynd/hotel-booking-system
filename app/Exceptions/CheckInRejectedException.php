<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * UC15: không check-in được vì lý do nghiệp vụ (A3, A4, A7, A8, QĐ02-QĐ08).
 * Message là câu tiếng Việt hiển thị thẳng cho người dùng.
 */
class CheckInRejectedException extends RuntimeException {}
