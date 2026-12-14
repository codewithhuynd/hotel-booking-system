<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * UC13: không đổi được trạng thái phòng vì lý do nghiệp vụ (A3, A4, A5, QĐ07).
 * Message là câu tiếng Việt hiển thị thẳng cho người dùng.
 */
class RoomStatusRejectedException extends RuntimeException {}
