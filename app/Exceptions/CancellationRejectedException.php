<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * UC11: không huỷ được vì lý do nghiệp vụ (đã huỷ rồi, đang lưu trú, đã hoàn tất...).
 * Message là câu tiếng Việt hiển thị thẳng cho người dùng.
 */
class CancellationRejectedException extends RuntimeException {}
