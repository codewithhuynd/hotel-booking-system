<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Phòng không đặt được trong khoảng ngày yêu cầu (đang bảo trì hoặc đã có đơn trùng lịch).
 * Message là câu tiếng Việt hiển thị thẳng cho người dùng, xem Room::unavailableReason().
 */
class RoomUnavailableException extends RuntimeException {}
