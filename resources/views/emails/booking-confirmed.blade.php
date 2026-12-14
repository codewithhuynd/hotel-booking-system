<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đặt phòng đã được xác nhận</title>
</head>
<body style="margin:0; padding:0; background-color:#f5f7fb; font-family:Arial, Helvetica, sans-serif; color:#0f172a;">
    <table width="100%" cellpadding="0" cellspacing="0" style="background-color:#f5f7fb; padding:24px;">
        <tr>
            <td align="center">
                <table width="640" cellpadding="0" cellspacing="0" style="background:#ffffff; border-radius:16px; overflow:hidden; border:1px solid #e5e7eb;">
                    <tr style="background:#111827;">
                        <td style="padding:24px; color:#fff; font-size:20px; font-weight:700;">{{ $hotelName }}</td>
                    </tr>
                    <tr>
                        <td style="padding:24px;">
                            <p style="margin:0 0 8px; font-size:16px;">Xin chào <strong>{{ $guestName }}</strong>,</p>
                            <p style="margin:0 0 16px; line-height:1.6;">
                                Khách sạn đã <strong>xác nhận</strong> đặt phòng của bạn.
                                @if($depositPaid)
                                    Chúng tôi <strong>đã nhận tiền cọc</strong>, phòng đã được giữ cho bạn.
                                @else
                                    Để giữ phòng, vui lòng <strong>thanh toán tiền cọc trước hạn chót</strong> bên dưới.
                                @endif
                            </p>
                            <table width="100%" cellpadding="10" cellspacing="0" style="border-collapse:collapse; background:#f8fafc; border:1px solid #e2e8f0;">
                                <tr><td style="border-bottom:1px solid #e2e8f0; width:180px; color:#475569;">Mã đặt phòng</td><td style="border-bottom:1px solid #e2e8f0; font-weight:700;">{{ $bookingCode }}</td></tr>
                                <tr><td style="border-bottom:1px solid #e2e8f0; color:#475569;">Phòng</td><td style="border-bottom:1px solid #e2e8f0; font-weight:700;">{{ $roomName }}</td></tr>
                                <tr><td style="border-bottom:1px solid #e2e8f0; color:#475569;">Thời gian lưu trú</td><td style="border-bottom:1px solid #e2e8f0; font-weight:700;">{{ $checkIn }} - {{ $checkOut }} ({{ $guestCount }} khách)</td></tr>
                                <tr><td style="border-bottom:1px solid #e2e8f0; color:#475569;">Tổng tiền</td><td style="border-bottom:1px solid #e2e8f0; font-weight:700;">{{ $totalPrice }}</td></tr>
                                <tr><td style="border-bottom:1px solid #e2e8f0; color:#475569;">Tiền đặt cọc</td><td style="border-bottom:1px solid #e2e8f0; font-weight:700; color:#059669;">{{ $depositAmount }}{{ $depositPaid ? ' (đã nhận)' : '' }}</td></tr>
                                @if($depositPaid)
                                    <tr><td style="color:#475569;">Còn phải thanh toán</td><td style="font-weight:700;">{{ $remainingAmount }} (khi trả phòng)</td></tr>
                                @else
                                    <tr><td style="color:#475569;">Hạn chót đặt cọc</td><td style="font-weight:700; color:#dc2626;">{{ $deadline }}</td></tr>
                                @endif
                            </table>

                            <p style="margin:20px 0;">
                                @if($paymentUrl && ! $depositPaid)
                                    <a href="{{ $paymentUrl }}" style="display:inline-block; background:#059669; color:#fff; text-decoration:none; padding:12px 22px; border-radius:10px; font-weight:700; margin-right:8px;">Thanh toán tiền cọc</a>
                                @endif
                                <a href="{{ $lookupUrl }}" style="display:inline-block; background:#1e293b; color:#fff; text-decoration:none; padding:12px 22px; border-radius:10px; font-weight:700;">Tra cứu đặt phòng</a>
                            </p>

                            <p style="margin:0 0 8px; line-height:1.6; color:#475569; font-size:13px;">
                                Tra cứu bằng <strong>mã đặt phòng {{ $bookingCode }}</strong> và <strong>số điện thoại</strong> bạn đã cung cấp, không cần tài khoản.
                            </p>

                            @unless($depositPaid)
                                <p style="margin:0; line-height:1.6; color:#475569; font-size:13px;">
                                    @unless($paymentUrl)
                                        Bạn có thể đặt cọc tại quầy lễ tân hoặc chuyển khoản theo thông tin trên trang tra cứu (ghi mã đặt phòng trong nội dung chuyển khoản).
                                    @endunless
                                    Lưu ý: phòng <strong>chưa được giữ chắc chắn</strong> cho tới khi khách sạn nhận được tiền cọc.
                                    Quá hạn chót mà chưa đặt cọc, đặt phòng sẽ tự động bị huỷ.
                                </p>
                            @endunless
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
