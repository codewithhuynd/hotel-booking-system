@extends('host.layouts.app')

@section('title', 'Quản lý đặt phòng')

@section('content')

<style>
    .bookings-container{
        font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif;
        max-width: 1100px;
        margin: 0 auto;
        padding: 20px;
        color: #1e293b;
    }

    .page-header{
        display:flex;
        justify-content:space-between;
        align-items:center;
        margin-bottom:20px;
    }

    .page-header h1{
        font-size:1.75rem;
        font-weight:700;
        margin:0;
        color:#0f172a;
    }

    .alert-success{
        padding:12px 16px;
        background:#f0fdf4;
        border-left:4px solid #16a34a;
        color:#166534;
        border-radius:8px;
        margin-bottom:16px;
        font-size:14px;
        font-weight:500;
    }

    .table-wrapper{
        background:white;
        border-radius:12px;
        border:1px solid #e2e8f0;
        overflow-x:auto;
        box-shadow:0 1px 3px rgba(0,0,0,0.05);
    }

    table{
        width:100%;
        border-collapse:collapse;
        min-width:1100px;
    }

    thead th{
        background:#1e293b;
        color:white;
        padding:14px 16px;
        font-size:13px;
        text-transform:uppercase;
        letter-spacing:0.05em;
        text-align:left;
    }

    tbody td{
        padding:16px;
        border-bottom:1px solid #f1f5f9;
        color:#334155;
        vertical-align:middle;
    }

    tbody tr:hover td{
        background:#f8fafc;
    }

    .status{
        display:inline-flex;
        align-items:center;
        gap:6px;
        padding:6px 10px;
        border-radius:999px;
        font-size:12px;
        font-weight:700;
        white-space:nowrap;
    }

    .actions{
        display:flex;
        justify-content:flex-end;
        white-space:nowrap;
    }

    .btn-view{
        display:inline-flex;
        align-items:center;
        gap:6px;
        padding:8px 12px;
        border-radius:8px;
        background:#eff6ff;
        color:#2563eb;
        text-decoration:none;
        font-size:13px;
        font-weight:700;
        white-space:nowrap;
    }

</style>

<div class="bookings-container">

    <!-- HEADER -->
    <div class="page-header">
        <h1>Quản lý đặt phòng</h1>
        <div style="display:flex;gap:10px;flex-wrap:wrap;">
        {{-- UC09 bước 2: lọc nhanh các phiếu đang chờ xác nhận --}}
        <a href="{{ route('host.bookings.index', ['status' => 'pending']) }}" class="btn-view" style="background:#fef3c7;color:#92400e;padding:10px 16px;">
            <i class="fa-solid fa-hourglass-half"></i> Chờ xác nhận ({{ $pendingCount }})
        </a>
        {{-- UC07: lễ tân tạo đơn cho khách đến quầy / gọi điện --}}
        <a href="{{ route('host.bookings.create') }}" class="btn-view" style="background:#4f46e5;color:#fff;padding:10px 16px;">
            <i class="fa-solid fa-plus"></i> Tiếp nhận đặt phòng
        </a>
        </div>
    </div>

    {{-- Việc cần xử lý gấp: hệ thống KHÔNG tự xử lý được 2 trường hợp này nên phải nhắc nhân viên. --}}
    @foreach($attention as $item)
        <div style="padding:12px 16px;background:#fff7ed;border-left:4px solid #ea580c;border-radius:8px;margin-bottom:12px;color:#9a3412;">
            <strong>{{ $item['title'] }}:</strong>
            @foreach($item['bookings'] as $attentionBooking)
                <a href="{{ route($item['route'], $attentionBooking) }}" style="color:#9a3412;font-weight:700;">{{ $attentionBooking->booking_code }}</a>@if(!$loop->last), @endif
            @endforeach
            <div style="font-size:.85rem;margin-top:2px;">{{ $item['hint'] }}</div>
        </div>
    @endforeach

    @if(session('success'))
        <div class="alert-success">
            {{ session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div style="padding:14px 16px;background:#fef2f2;border-left:4px solid #dc2626;border-radius:8px;margin-bottom:18px;color:#991b1b;font-weight:600;">
            {{ $errors->first() }}
        </div>
    @endif

    @include('host.partials.list-filter', [
        'action' => route('host.bookings.index'),
        'placeholder' => 'Mã đặt phòng (BK-...), tên khách, email, SĐT, tên phòng...',
        'selects' => [
            ['name' => 'status', 'label' => 'Trạng thái', 'options' => $statusOptions],
        ],
        'dates' => [
            ['name' => 'from', 'label' => 'Nhận phòng từ'],
            ['name' => 'to', 'label' => 'Nhận phòng đến'],
        ],
    ])

    <!-- TABLE -->
    <div class="table-wrapper">
        <table>

            <thead>
                <tr>
                    <th>ID</th>
                    <th>Mã đặt phòng</th>
                    <th>Khách hàng</th>
                    <th>Phòng</th>
                    <th>Ngày nhận phòng</th>
                    <th>Ngày trả phòng</th>
                    <th>Tổng tiền</th>
                    <th>Trạng thái</th>
                    <th style="text-align:right;">Thao tác</th>
                </tr>
            </thead>

            <tbody>

                @forelse($bookings as $booking)

                @php
                    // QĐ05 (UC08): nhãn lấy từ App\Enums\BookingStatus -> giống hệt mọi trang khác, đủ 7 trạng thái.
                    [$bg, $color] = match ($booking->status) {
                        'pending' => ['#fef3c7', '#92400e'],
                        'awaiting_deposit' => ['#ffedd5', '#9a3412'],
                        'confirmed' => ['#dcfce7', '#166534'],
                        'checked_in' => ['#e0e7ff', '#3730a3'],
                        'checked_out' => ['#f3e8ff', '#6b21a8'],
                        'completed' => ['#dbeafe', '#1d4ed8'],
                        'cancelled' => ['#fee2e2', '#b91c1c'],
                        default => ['#f1f5f9', '#475569'],
                    };
                    $statusText = $booking->displayStatusLabel();
                @endphp

                <tr>

                    <td>#{{ $booking->id }}</td>

                    <td style="font-weight:700;">
                        {{ $booking->booking_code }}
                    </td>

                    <td>
                        {{-- A5 (UC07): đơn tại quầy có thể không gắn tài khoản -> dùng tên liên hệ --}}
                        {{ $booking->customerName() }}
                        @if($booking->isWalkIn())
                            <div style="font-size:11px;font-weight:700;color:#7c3aed;margin-top:2px;">
                                <i class="fa-solid fa-bell-concierge"></i> Tại quầy
                            </div>
                        @endif
                    </td>

                    <td>
                        {{ $booking->room?->room_name ?? '—' }}
                    </td>

                    <td style="white-space:nowrap;">
                        {{ $booking->check_in_date?->format('d/m/Y') }}
                    </td>

                    <td style="white-space:nowrap;">
                        {{ $booking->check_out_date?->format('d/m/Y') }}
                    </td>

                    <td style="white-space:nowrap;font-weight:600;">
                        {{ number_format($booking->total_price) }} VND
                    </td>

                    <td>
                        <span class="status"
                              style="background:{{ $bg }};color:{{ $color }};">
                            {{ $statusText }}
                        </span>
                    </td>

                    <td>
                        <div class="actions">

                            <a href="{{ route('host.bookings.show', $booking) }}"
                               class="btn-view">
                                👁 Xem chi tiết
                            </a>

                        </div>
                    </td>

                </tr>

                @empty

                <tr>
                    <td colspan="9" style="text-align:center;padding:40px;color:#64748b;">
                        {{-- A3 (UC08): tra cứu không ra kết quả --}}
                        <i class="fa-solid fa-magnifying-glass" style="font-size:22px;color:#94a3b8;display:block;margin-bottom:8px;"></i>
                        {{ $notFoundMessage ?? 'Không tìm thấy phiếu đặt phòng nào.' }}
                    </td>
                </tr>

                @endforelse

            </tbody>

        </table>
    </div>

    {{ $bookings->links('host.partials.pagination') }}

</div>

@endsection