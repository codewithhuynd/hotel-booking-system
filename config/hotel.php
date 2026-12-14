<?php

/*
|--------------------------------------------------------------------------
| Quy tắc nghiệp vụ của khách sạn
|--------------------------------------------------------------------------
| Có thể ghi đè bằng biến môi trường tương ứng trong .env / Railway Variables.
*/

return [

    // Số giờ khách có để đặt cọc sau khi host xác nhận booking.
    'deposit_deadline_hours' => (int) env('HOTEL_DEPOSIT_DEADLINE_HOURS', 24),

    // Đơn đặt qua lễ tân (UC07): lễ tân được chọn hạn đặt cọc dài hơn, ví dụ khách gọi điện đặt phòng
    // cho ngày còn xa. Giá trị đầu tiên là mặc định. Hạn không được kéo quá ngày nhận phòng.
    'walk_in_deposit_deadline_options' => [24, 48, 72, 168],

    // UC12 - QĐ12: khoản hoàn tiền LỚN HƠN mức này (VND) thì lễ tân phải chuyển chủ khách sạn duyệt.
    'refund_approval_threshold' => (int) env('HOTEL_REFUND_APPROVAL_THRESHOLD', 5000000),

    // Số giờ khách có để thanh toán phần còn lại sau khi check-out.
    'final_deadline_hours' => (int) env('HOTEL_FINAL_DEADLINE_HOURS', 24),

    // Chống giữ phòng ảo: một tài khoản khách chỉ được có tối đa chừng này yêu cầu "Chờ xác nhận" cùng lúc,
    // và mỗi lần đặt online tối đa chừng này đêm (ở dài hơn thì liên hệ lễ tân).
    'max_pending_bookings_per_guest' => (int) env('HOTEL_MAX_PENDING_BOOKINGS_PER_GUEST', 3),
    'max_nights_online' => (int) env('HOTEL_MAX_NIGHTS_ONLINE', 30),

    // Booking 'pending' mà host không xác nhận sau số giờ này sẽ tự huỷ.
    'pending_expire_hours' => (int) env('HOTEL_PENDING_EXPIRE_HOURS', 48),

    // Khách huỷ trước ngày nhận phòng ít nhất số ngày này thì được hoàn cọc;
    // huỷ muộn hơn thì khách sạn giữ lại tiền cọc.
    'free_cancellation_days' => (int) env('HOTEL_FREE_CANCELLATION_DAYS', 3),

    // Khi đăng ký: tra DNS xem tên miền email có máy chủ nhận thư không (cần Internet).
    // Test tự động tắt mục này (xem phpunit.xml) để chạy được cả khi không có mạng.
    'check_email_dns' => (bool) env('HOTEL_CHECK_EMAIL_DNS', true),

    // Tên miền email dùng một lần (email tạm, tự huỷ sau vài phút) bị từ chối khi đăng ký.
    // Muốn chặn thêm tên miền nào thì thêm vào cuối danh sách (viết thường).
    'disposable_email_domains' => [
        '10minutemail.com', '10minutemail.net', '1secmail.com', '1secmail.net', '1secmail.org',
        'burnermail.io', 'dispostable.com', 'emailfake.com', 'emailondeck.com', 'fakeinbox.com',
        'getnada.com', 'guerrillamail.com', 'guerrillamail.net', 'guerrillamail.org', 'guerrillamailblock.com',
        'inboxkitten.com', 'mailcatch.com', 'maildrop.cc', 'mailinator.com', 'mailnesia.com',
        'mintemail.com', 'moakt.com', 'mohmal.com', 'mytemp.email', 'sharklasers.com',
        'spamgourmet.com', 'temp-mail.org', 'temp-mail.io', 'tempail.com', 'tempmail.com',
        'tempmail.net', 'tempmailo.com', 'tempr.email', 'throwawaymail.com', 'trashmail.com',
        'yopmail.com', 'yopmail.net',
    ],

];
