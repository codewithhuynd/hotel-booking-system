{{--
    UC08 bước 8 - "Cập nhật và hiển thị thông tin mới nhất khi có thay đổi".

    Cứ 20 giây trang hỏi server phiên bản hiện tại của phiếu (Booking::liveVersion()).
    Nếu khác lúc mở trang (khách sạn vừa duyệt, khách vừa gửi minh chứng cọc...) thì hiện
    thanh thông báo kèm nút "Tải lại". Không tự tải lại để người dùng không mất dữ liệu đang nhập.
    Tab bị ẩn thì tạm dừng hỏi cho đỡ tốn tài nguyên.

    Tham số: $statusUrl (route ...bookings.status), $liveVersion (phiên bản lúc render trang).
--}}
<div id="booking-live-banner" role="status" aria-live="polite"
     style="display:none;position:fixed;left:50%;bottom:24px;transform:translateX(-50%);z-index:9999;
            background:#1C3557;color:#fff;padding:12px 16px;border-radius:12px;box-shadow:0 10px 30px rgba(0,0,0,.3);
            font:500 14px system-ui,-apple-system,Segoe UI,Roboto,sans-serif;align-items:center;gap:12px;max-width:92vw;">
    <span><i class="fa-solid fa-bell" aria-hidden="true"></i> Phiếu đặt phòng vừa được cập nhật<span id="booking-live-status"></span>.</span>
    <button type="button" onclick="location.reload()"
            style="background:#1C3557;color:#fff;border:none;border-radius:8px;padding:6px 14px;font-weight:700;cursor:pointer;">
        Tải lại
    </button>
</div>

<script>
    (function () {
        const statusUrl = @json($statusUrl);
        const initialVersion = @json($liveVersion);
        const banner = document.getElementById('booking-live-banner');
        const statusText = document.getElementById('booking-live-status');
        let timer = null;

        async function check() {
            if (document.hidden) return;

            try {
                const response = await fetch(statusUrl, { headers: { 'Accept': 'application/json' } });
                if (!response.ok) return; // Lỗi tạm thời: lần sau hỏi lại.

                const data = await response.json();
                if (data.version !== initialVersion) {
                    statusText.textContent = ' (trạng thái: ' + data.status_label + ')';
                    banner.style.display = 'flex';
                    clearInterval(timer); // Đã báo rồi, không cần hỏi tiếp.
                }
            } catch (e) {
                // Mất mạng tạm thời: bỏ qua, lần sau hỏi lại.
            }
        }

        timer = setInterval(check, 20000);
        document.addEventListener('visibilitychange', () => { if (!document.hidden) check(); });
    })();
</script>
