{{--
    Khung chung cho các trang lỗi (403, 419, 429, 500).
    Dùng CSS viết sẵn, không phụ thuộc CDN hay CSDL, để vẫn hiển thị được kể cả khi hệ thống đang lỗi.
--}}
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('code') | Grand Elite Hotel</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center;
               background: #111318; color: #e5e7eb; font-family: "Segoe UI", Roboto, Arial, sans-serif; padding: 24px; }
        .card { max-width: 520px; width: 100%; text-align: center; background: #16181f;
                border: 1px solid #2a2d36; border-radius: 16px; padding: 40px 32px; }
        .brand { color: #c5a880; letter-spacing: .25em; font-size: 13px; font-weight: 600; }
        .code { font-size: 64px; font-weight: 300; color: #c5a880; margin: 16px 0 4px; }
        h1 { font-size: 22px; font-weight: 600; margin: 0 0 12px; color: #fff; }
        p { color: #9ca3af; line-height: 1.6; margin: 0 0 28px; }
        .actions { display: flex; gap: 12px; justify-content: center; flex-wrap: wrap; }
        a { text-decoration: none; padding: 10px 20px; border-radius: 6px; font-size: 14px; font-weight: 600; }
        .primary { background: #c5a880; color: #111318; }
        .secondary { border: 1px solid #3a3d46; color: #e5e7eb; }
    </style>
</head>
<body>
    <div class="card">
        <div class="brand">THE GRAND ELITE</div>
        <div class="code">@yield('code')</div>
        <h1>@yield('title')</h1>
        <p>@yield('message')</p>
        <div class="actions">
            @yield('actions')
            <a href="{{ url('/') }}" class="secondary">Về trang chủ</a>
        </div>
    </div>
</body>
</html>
