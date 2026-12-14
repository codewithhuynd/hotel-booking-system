<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * UC14: không phân được phòng vì lý do nghiệp vụ (A3, A5, A6, A7, QĐ03-QĐ06).
 * Message là câu tiếng Việt hiển thị thẳng cho người dùng.
 */
class RoomAssignmentRejectedException extends RuntimeException {}
