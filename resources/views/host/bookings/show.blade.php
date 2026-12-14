@extends('host.layouts.app')

@section('title', 'Chi tiết booking')

@section('content')

@php
    $checkIn = $booking->check_in_date ? \Carbon\Carbon::parse($booking->check_in_date) : null;
    $checkOut = $booking->check_out_date ? \Carbon\Carbon::parse($booking->check_out_date) : null;
    $nights = ($checkIn && $checkOut) ? $checkIn->diffInDays($checkOut) : null;
    $bookedAt = $booking->booked_at ? \Carbon\Carbon::parse($booking->booked_at) : null;

    // QĐ05 (UC08): nhãn trạng thái lấy chung từ enum để mọi trang hiển thị giống nhau.
    $statusLabels = \App\Enums\BookingStatus::options();
    $paymentStatusLabels = \App\Enums\PaymentStatus::options();

    $paymentMethodLabels = [
        'cash' => 'Tiền mặt',
        'banking' => 'Chuyển khoản',
        'momo' => 'MoMo',
        'vnpay' => 'VNPay',
    ];

    $roomStatusLabels = [
        'available' => 'Trống',
        'booked' => 'Đã đặt',
        'occupied' => 'Đang sử dụng',
        'cleaning' => 'Đang dọn',
        'maintenance' => 'Bảo trì',
    ];

    // UC11: số tiền cần hoàn đã được chốt lúc huỷ (QĐ07) và lưu vào booking_cancellations.
    $hasRefundableDeposit = (float) ($booking->cancellation?->refund_amount ?? 0) > 0;

    $hasRefundBankInfo =
        filled($booking->cancellation?->bank_name) &&
        filled($booking->cancellation?->bank_account_number) &&
        filled($booking->cancellation?->bank_account_name);

@endphp

<style>
    /* Tổng thể & Typography */
    .booking-detail {
        font-family: system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif;
        max-width: 1000px;
        margin: 0 auto;
        padding: 20px;
        color: #1e293b;
        background-color: #f8fafc;
    }
    .booking-detail h1 {
        font-size: 1.75rem;
        font-weight: 700;
        margin-top: 0.5rem;
        margin-bottom: 0.25rem;
        color: #0f172a;
    }
    .booking-detail .back-link {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        color: #64748b;
        text-decoration: none;
        font-size: 0.9rem;
        font-weight: 500;
        transition: color 0.2s;
    }
    .booking-detail .back-link:hover {
        color: #2563eb;
    }

    /* Khối thông báo (Alerts) */
    .booking-detail .alert-success,
    .booking-detail .alert-error,
    .booking-detail .alert-warning {
        padding: 1rem;
        border-radius: 8px;
        margin-bottom: 1.5rem;
        font-size: 0.95rem;
        font-weight: 500;
        border-left: 4px solid transparent;
    }
    .booking-detail .alert-success {
        color: #15803d;
        background: #f0fdf4;
        border-left-color: #16a34a;
    }
    .booking-detail .alert-error {
        color: #b91c1c;
        background: #fef2f2;
        border-left-color: #dc2626;
    }
    .booking-detail .alert-warning {
        color: #b45309;
        background: #fffbeb;
        border-left-color: #d97706;
    }

    /* Cấu trúc các Thẻ (Cards) */
    .booking-detail .card {
        background: white;
        padding: 1.5rem;
        border-radius: 12px;
        margin-bottom: 1.5rem;
        border: 1px solid #e2e8f0;
        box-shadow: 0 1px 3px rgba(0, 0, 0, 0.02);
    }
    .booking-detail .card h2 {
        font-size: 1.15rem;
        font-weight: 600;
        margin-top: 0;
        margin-bottom: 1.25rem;
        padding-bottom: 0.75rem;
        border-bottom: 1px solid #f1f5f9;
        color: #334155;
    }

    /* Hệ thống lưới thông tin (Grid) */
    .booking-detail .grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
        gap: 1.25rem;
    }
    .booking-detail .field label {
        display: block;
        font-size: 0.75rem;
        font-weight: 600;
        color: #94a3b8;
        margin-bottom: 0.35rem;
        text-transform: uppercase;
        letter-spacing: 0.05em;
    }
    .booking-detail .field .value {
        font-size: 0.95rem;
        font-weight: 500;
        color: #1e293b;
        word-break: break-word;
    }
    .booking-detail .field .value.muted {
        color: #cbd5e1;
        font-style: normal;
    }

    /* Nhãn trạng thái (Badges) */
    .booking-detail .status-badge {
        display: inline-flex;
        align-items: center;
        padding: 0.25rem 0.75rem;
        border-radius: 6px;
        font-size: 0.8rem;
        font-weight: 600;
        background: #f1f5f9;
        color: #475569;
    }
    .booking-detail .status-badge.pending { background: #fef3c7; color: #d97706; }
    .booking-detail .status-badge.awaiting_deposit { background: #ffedd5; color: #ea580c; }
    .booking-detail .status-badge.confirmed { background: #dbeafe; color: #2563eb; }
    .booking-detail .status-badge.checked_in { background: #d1fae5; color: #059669; }
    .booking-detail .status-badge.checked_out { background: #f1f5f9; color: #475569; }
    .booking-detail .status-badge.completed { background: #dcfce7; color: #16a34a; }
    .booking-detail .status-badge.cancelled { background: #fee2e2; color: #dc2626; }

    /* Nội dung phụ & Hộp ghi chú */
    .booking-detail .note-box {
        background: #f8fafc;
        padding: 1rem;
        border-radius: 8px;
        border-left: 4px solid #cbd5e1;
        color: #475569;
        font-size: 0.95rem;
        white-space: pre-wrap;
    }
    .booking-detail .proof-link {
        color: #2563eb;
        text-decoration: none;
        font-weight: 500;
    }
    .booking-detail .proof-link:hover {
        text-decoration: underline;
    }

    /* Khu vực Thao tác (Form & Buttons) */
    .booking-detail .actions {
        display: flex;
        flex-direction: column;
        gap: 1rem;
    }
    .booking-detail .actions form {
        margin: 0;
        width: 100%;
    }
    .booking-detail .actions button,
    .booking-detail .btn-refund {
        padding: 10px 20px;
        border: none;
        border-radius: 8px;
        color: white;
        cursor: pointer;
        font-size: 0.9rem;
        font-weight: 600;
        transition: background-color 0.15s ease, transform 0.1s ease;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }
    .booking-detail .actions button:active,
    .booking-detail .btn-refund:active {
        transform: scale(0.98);
    }
    .booking-detail .btn-confirm { background: #16a34a; }
    .booking-detail .btn-confirm:hover { background: #15803d; }
    .booking-detail .btn-checkin { background: #2563eb; }
    .booking-detail .btn-checkin:hover { background: #1d4ed8; }
    .booking-detail .btn-checkout { background: #7c3aed; }
    .booking-detail .btn-checkout:hover { background: #6d28d9; }
    .booking-detail .btn-cancel { background: #dc2626; width: auto; }
    .booking-detail .btn-cancel:hover { background: #b91c1c; }
    .booking-detail .btn-refund { background: #16a34a; margin-top: 1rem; }
    .booking-detail .btn-refund:hover { background: #15803d; }

    /* Inputs tinh chỉnh */
    .booking-detail input[type="text"],
    .booking-detail input[type="file"],
    .booking-detail textarea {
        font-family: inherit;
        border: 1px solid #cbd5e1 !important;
        border-radius: 6px !important;
        padding: 10px 12px !important;
        background-color: #fff;
        color: #1e293b;
        font-size: 0.95rem;
        transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }
    .booking-detail input[type="text"]:focus,
    .booking-detail textarea:focus {
        outline: none;
        border-color: #2563eb !important;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
    }
</style>

<div class="booking-detail">

    <a href="{{ route('host.bookings.index') }}" class="back-link">← Danh sách booking</a>

    <h1>Chi tiết booking</h1>
    <p style="color:#64748b; margin-top: 0; margin-bottom:1.5rem; font-size: 0.95rem;">
        Mã: <strong style="color: #0f172a;">{{ $booking->booking_code ?? '—' }}</strong>
        <span style="color: #cbd5e1; margin: 0 6px;">·</span> ID: #{{ $booking->id }}
    </p>

    @if(session('success'))
        <div class="alert-success">
            {{ session('success') }}
            @if(session('invoice_url'))
                <a href="{{ session('invoice_url') }}" target="_blank" style="margin-left:6px;font-weight:700;">In hóa đơn</a>
            @endif
        </div>
    @endif

    @if($booking->isOverdueStay())
        <div class="alert-warning">
            Khách đã quá ngày trả phòng ({{ $booking->check_out_date->format('d/m/Y') }}) mà chưa làm thủ tục check-out.
            Thêm phụ thu (nếu có) ở mục Dịch vụ phát sinh rồi làm thủ tục trả phòng để phòng được dọn cho khách kế tiếp.
        </div>
    @endif

    @if(session('error') || $errors->any())
        <div class="alert-error">
            {{ session('error') }}
            {{-- UC09 A2/A3/A4: các điểm cần kiểm tra khi không xác nhận được --}}
            @if($errors->has('confirm') || $errors->has('reason'))
                <ul style="margin:6px 0 0; padding-left:18px;">
                    @foreach(array_merge($errors->get('confirm'), $errors->get('reason')) as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif

    {{-- UC09 bước 5: lễ tân thấy ngay phiếu có xác nhận được không --}}
    @if($booking->status === 'pending')
        <div class="card" style="border-left:4px solid {{ $confirmationProblems ? '#dc2626' : '#16a34a' }};">
            <h2>Kiểm tra trước khi xác nhận</h2>
            @if($confirmationProblems)
                <p style="margin:0 0 8px;color:#991b1b;font-weight:600;">Phiếu chưa thể xác nhận:</p>
                <ul style="margin:0;padding-left:18px;color:#991b1b;">
                    @foreach($confirmationProblems as $problem)
                        <li>{{ $problem }}</li>
                    @endforeach
                </ul>
                <p style="margin:10px 0 0;color:#64748b;font-size:14px;">Bạn có thể từ chối yêu cầu ở mục Thao tác bên dưới (cần nhập lý do).</p>
            @else
                <ul style="margin:0;padding-left:18px;color:#166534;line-height:1.8;">
                    <li>Ngày nhận phòng hợp lệ (chưa qua).</li>
                    <li>Số khách ({{ $booking->guest_count }}) không vượt sức chứa phòng (tối đa {{ $booking->room?->capacity }}).</li>
                    <li>Phòng không bảo trì và không trùng lịch với phiếu khác.</li>
                </ul>
                <p style="margin:10px 0 0;color:#475569;font-size:14px;">
                    Sau khi xác nhận: phiếu chuyển sang <strong>Chờ đặt cọc</strong>, khách cần đặt cọc
                    <strong>{{ number_format($booking->deposit_amount, 0, ',', '.') }} VND</strong>
                    trong <strong>{{ config('hotel.deposit_deadline_hours', 24) }} giờ</strong>.
                    Xác nhận <strong>không</strong> có nghĩa là khách đã thanh toán.
                </p>
            @endif
        </div>
    @endif

    <div class="card">
        <h2>Tổng quan</h2>
        <div class="grid">
            <div class="field">
                <label>Mã booking</label>
                <div class="value">{{ $booking->booking_code ?? '—' }}</div>
            </div>
            <div class="field">
                <label>Trạng thái</label>
                <div class="value">
                    <span class="status-badge {{ $booking->status }}">
                        {{ $statusLabels[$booking->status] ?? strtoupper($booking->status) }}
                    </span>
                </div>
            </div>
            <div class="field">
                <label>Thời điểm đặt</label>
                <div class="value">
                    @if($bookedAt)
                        {{ $bookedAt->format('d/m/Y H:i') }}
                    @else
                        <span class="muted">—</span>
                    @endif
                </div>
            </div>
            {{-- QĐ07 (UC09): thời điểm và nhân viên xác nhận --}}
            <div class="field">
                <label>Xác nhận lúc</label>
                <div class="value">{{ $booking->confirmed_at?->format('d/m/Y H:i') ?? '—' }}</div>
            </div>
            <div class="field">
                <label>Người xác nhận</label>
                <div class="value">{{ $booking->confirmedBy?->full_name ?? '—' }}</div>
            </div>
            @if($booking->depositPayment?->deposit_deadline && ! $booking->depositPayment->isPaid())
                <div class="field">
                    <label>Hạn chót đặt cọc</label>
                    <div class="value" style="color:#dc2626;font-weight:600;">{{ $booking->depositPayment->deposit_deadline->format('d/m/Y H:i') }}</div>
                </div>
            @endif
            {{-- QĐ08 (UC07): kênh đặt và nhân viên tiếp nhận, phục vụ tra cứu / đối soát --}}
            <div class="field">
                <label>Kênh đặt</label>
                <div class="value">{{ $booking->isWalkIn() ? 'Tại quầy / điện thoại' : 'Website' }}</div>
            </div>
            {{-- UC15 --}}
            @if($booking->checked_in_at)
                <div class="field">
                    <label>Check-in</label>
                    <div class="value">
                        {{ $booking->checked_in_at->format('d/m/Y H:i') }}
                        <span style="color:#64748b;font-weight:400;">({{ $booking->checkedInBy?->full_name ?? '—' }})</span>
                        @foreach($booking->stayGuests as $stayGuest)
                            <div style="color:#64748b;font-weight:400;">{{ $stayGuest->full_name }} · {{ $stayGuest->documentTypeLabel() }} {{ $stayGuest->maskedDocumentNumber() }}</div>
                        @endforeach
                        {{-- UC16 --}}
                        <a href="{{ route('host.stays.show', $booking) }}" style="color:#4f46e5;font-weight:400;">Xem / cập nhật thông tin lưu trú</a>
                    </div>
                </div>
            @endif

            {{-- UC14 --}}
            <div class="field">
                <label>Phân phòng</label>
                <div class="value">
                    {{ $booking->assignmentStatusLabel() }}
                    @if($booking->assigned_at)
                        <span style="color:#64748b;font-weight:400;">({{ $booking->assigned_at->format('d/m/Y H:i') }} · {{ $booking->assignedBy?->full_name ?? '—' }})</span>
                    @endif
                    @if(! $booking->assignmentBlockReason())
                        · <a href="{{ route('host.room-assignments.show', $booking) }}" style="color:#4f46e5;">{{ $booking->assigned_at ? 'Đổi phòng' : 'Phân phòng' }}</a>
                    @endif
                </div>
            </div>
            @if($booking->isWalkIn())
                <div class="field">
                    <label>Nhân viên tiếp nhận</label>
                    <div class="value">
                        {{ $booking->createdBy?->full_name ?? '—' }}
                        @if($booking->createdBy)
                            <span style="color:#64748b;font-weight:400;">({{ $booking->createdBy->roleLabel() }})</span>
                        @endif
                    </div>
                </div>
            @endif
            <div class="field">
                <label>Tạo lúc</label>
                <div class="value">{{ $booking->created_at?->format('d/m/Y H:i') ?? '—' }}</div>
            </div>
            <div class="field">
                <label>Cập nhật lúc</label>
                <div class="value">{{ $booking->updated_at?->format('d/m/Y H:i') ?? '—' }}</div>
            </div>
            @if($booking->deleted_at)
                <div class="field">
                    <label>Đã xóa mềm</label>
                    <div class="value">{{ $booking->deleted_at?->format('d/m/Y H:i') }}</div>
                </div>
            @endif
        </div>
    </div>

    <div class="card">
        <h2>Khách & liên hệ</h2>
        <div class="grid">
            <div class="field">
                <label>Tài khoản (user)</label>
                <div class="value">{{ $booking->user?->full_name ?? 'Chưa có tài khoản' }}</div>
            </div>
            <div class="field">
                <label>Email tài khoản</label>
                <div class="value">{{ $booking->user?->email ?? '—' }}</div>
            </div>
            <div class="field">
                <label>SĐT tài khoản</label>
                <div class="value">{{ $booking->user?->phone ?? '—' }}</div>
            </div>
            <div class="field">
                <label>Tên liên hệ</label>
                <div class="value">{{ $booking->contact_name ?? '—' }}</div>
            </div>
            <div class="field">
                <label>SĐT liên hệ</label>
                <div class="value">{{ $booking->contact_phone ?? '—' }}</div>
            </div>
            <div class="field">
                <label>Email liên hệ</label>
                <div class="value">{{ $booking->contact_email ?? '—' }}</div>
            </div>
            <div class="field">
                <label>Số khách</label>
                <div class="value">{{ $booking->guest_count ?? '—' }}</div>
            </div>
        </div>
    </div>

    <div class="card">
        <h2>Phòng</h2>
        <div class="grid">
            <div class="field">
                <label>Mã phòng</label>
                <div class="value">{{ $booking->room?->room_code ?? '—' }}</div>
            </div>
            <div class="field">
                <label>Tên phòng</label>
                <div class="value">{{ $booking->room?->room_name ?? '—' }}</div>
            </div>
            <div class="field">
                <label>Sức chứa</label>
                <div class="value">{{ $booking->room?->capacity ?? '—' }} khách</div>
            </div>
            <div class="field">
                <label>Giá phòng hiện tại <span style="font-weight:400;color:#94a3b8;">(phiếu này tính theo giá lúc đặt, xem mục Giá booking)</span></label>
                <div class="value">
                    @if($booking->room?->price !== null)
                        {{ number_format($booking->room->price, 0, ',', '.') }} VND/đêm
                    @else
                        —
                    @endif
                </div>
            </div>
            <div class="field">
                <label>Trạng thái phòng</label>
                <div class="value">
                    {{ $roomStatusLabels[$booking->room?->status] ?? ($booking->room?->status ?? '—') }}
                </div>
            </div>
            @if($booking->room?->description)
                <div class="field" style="grid-column: 1 / -1;">
                    <label>Mô tả phòng</label>
                    <div class="value" style="color:#475569; font-size:0.9rem;">{{ $booking->room->description }}</div>
                </div>
            @endif
        </div>
    </div>

    <div class="card">
        <h2>Lịch lưu trú</h2>
        <div class="grid">
            <div class="field">
                <label>Nhận phòng</label>
                <div class="value">{{ $checkIn?->format('d/m/Y') ?? '—' }}</div>
            </div>
            <div class="field">
                <label>Trả phòng</label>
                <div class="value">{{ $checkOut?->format('d/m/Y') ?? '—' }}</div>
            </div>
            <div class="field">
                <label>Số đêm</label>
                <div class="value">{{ $nights !== null ? $nights . ' đêm' : '—' }}</div>
            </div>
        </div>
    </div>

    <div class="card">
        <h2>Giá booking</h2>
        <div class="grid">
            <div class="field">
                <label>Giá tại thời điểm đặt</label>
                <div class="value">{{ number_format($booking->room_price, 0, ',', '.') }} VND/đêm</div>
            </div>
            <div class="field">
                <label>Tiền phòng</label>
                <div class="value" style="color:#2563eb; font-weight:600;">{{ number_format($booking->total_price, 0, ',', '.') }} VND</div>
            </div>
            <div class="field">
                <label>Dịch vụ phát sinh</label>
                <div class="value">{{ number_format((float) $booking->extra_charges_total, 0, ',', '.') }} VND</div>
            </div>
            <div class="field">
                <label>Tổng phải trả</label>
                <div class="value" style="color:#1d4ed8; font-weight:700;">{{ number_format($booking->grandTotal(), 0, ',', '.') }} VND</div>
            </div>
            <div class="field">
                <label>Tiền cọc</label>
                <div class="value" style="color:#16a34a; font-weight:600;">{{ number_format($booking->deposit_amount, 0, ',', '.') }} VND</div>
            </div>
            <div class="field">
                <label>Số đêm</label>
                <div class="value">
                    {{ $booking->nights() }} đêm
                    @if($booking->leftEarly())
                        <div style="color:#b45309;font-weight:400;font-size:.85rem;">Trả phòng sớm ngày {{ $booking->check_out_date->format('d/m/Y') }} (đặt đến {{ $booking->original_check_out_date->format('d/m/Y') }}), ở thực tế {{ $booking->stayedNights() }} đêm</div>
                    @endif
                </div>
            </div>
            {{-- UC10 - QĐ08: số đã trả / còn lại tính từ sổ thu tiền --}}
            <div class="field">
                <label>Đã thanh toán</label>
                <div class="value" style="color:#16a34a; font-weight:600;">{{ number_format($booking->paidAmount(), 0, ',', '.') }} VND</div>
            </div>
            <div class="field">
                <label>Còn phải trả</label>
                <div class="value" style="color:#dc2626; font-weight:600;">
                    {{ number_format($booking->remainingToPay(), 0, ',', '.') }} VND
                    · <a href="{{ route('host.payments.record', $booking) }}" style="color:#4f46e5;">Thu tiền / lịch sử</a>
                </div>
            </div>
        </div>
    </div>

    {{-- Dịch vụ phát sinh trong lúc lưu trú + hoá đơn --}}
    @if(in_array($booking->status, ['checked_in', 'checked_out', 'completed'], true))
        <div class="card" id="charges">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
                <h2 style="margin:0;">Dịch vụ phát sinh</h2>
                <a href="{{ route('host.bookings.invoice', $booking) }}" target="_blank" class="btn-checkin" style="display:inline-block;text-decoration:none;padding:8px 14px;">
                    {{ $booking->status === 'checked_in' ? 'Xem hóa đơn tạm tính' : 'Xem / in hóa đơn' }}
                </a>
            </div>

            @if($booking->charges->isEmpty())
                <p style="color:#64748b;">Chưa có dịch vụ phát sinh.</p>
            @else
                <div style="overflow-x:auto;">
                    <table style="width:100%;border-collapse:collapse;margin-top:12px;font-size:.9rem;">
                        <thead>
                            <tr style="text-align:left;color:#64748b;border-bottom:1px solid #e2e8f0;">
                                <th style="padding:8px;">Dịch vụ</th><th style="padding:8px;text-align:right;">SL</th>
                                <th style="padding:8px;text-align:right;">Đơn giá</th><th style="padding:8px;text-align:right;">Thành tiền</th>
                                <th style="padding:8px;">Người nhập</th><th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($booking->charges as $charge)
                                <tr style="border-bottom:1px solid #f1f5f9;">
                                    <td style="padding:8px;">{{ $charge->description }}@if($charge->note)<div style="color:#94a3b8;font-size:.8rem;">{{ $charge->note }}</div>@endif</td>
                                    <td style="padding:8px;text-align:right;">{{ $charge->quantity }}</td>
                                    <td style="padding:8px;text-align:right;">{{ number_format((float) $charge->unit_price, 0, ',', '.') }}</td>
                                    <td style="padding:8px;text-align:right;font-weight:600;">{{ number_format((float) $charge->amount, 0, ',', '.') }}</td>
                                    <td style="padding:8px;color:#64748b;">{{ $charge->createdBy?->full_name ?? '—' }}<div style="font-size:.8rem;">{{ $charge->created_at?->format('d/m H:i') }}</div></td>
                                    <td style="padding:8px;text-align:right;">
                                        @if($booking->status === 'checked_in')
                                            <form method="POST" action="{{ route('host.bookings.charges.destroy', [$booking, $charge]) }}" onsubmit="return confirm('Xóa dịch vụ này?')">
                                                @csrf @method('DELETE')
                                                <button type="submit" style="border:0;background:none;color:#dc2626;cursor:pointer;">Xóa</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if($booking->status === 'checked_in')
                @if($errors->charge->any())
                    <div class="alert-error" style="margin-top:12px;">@foreach($errors->charge->all() as $message)<div>{{ $message }}</div>@endforeach</div>
                @endif
                <form method="POST" action="{{ route('host.bookings.charges.store', $booking) }}" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:10px;margin-top:14px;align-items:end;">
                    @csrf
                    <div style="grid-column:span 2;min-width:0;">
                        <label style="font-size:.8rem;color:#64748b;">Tên dịch vụ</label>
                        <input type="text" name="description" list="charge-suggestions" value="{{ old('description') }}" required maxlength="150" style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:8px;">
                        <datalist id="charge-suggestions">
                            @foreach(\App\Models\BookingCharge::SUGGESTIONS as $suggestion)<option value="{{ $suggestion }}">@endforeach
                        </datalist>
                    </div>
                    <div>
                        <label style="font-size:.8rem;color:#64748b;">Số lượng</label>
                        <input type="number" name="quantity" min="1" max="1000" value="{{ old('quantity', 1) }}" required style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:8px;">
                    </div>
                    <div>
                        <label style="font-size:.8rem;color:#64748b;">Đơn giá (VND)</label>
                        <input type="text" inputmode="numeric" name="unit_price" value="{{ old('unit_price') }}" required placeholder="vd. 150000" style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:8px;">
                    </div>
                    <div style="grid-column:span 2;min-width:0;">
                        <label style="font-size:.8rem;color:#64748b;">Ghi chú (tùy chọn)</label>
                        <input type="text" name="note" value="{{ old('note') }}" maxlength="255" style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:8px;">
                    </div>
                    <button type="submit" class="btn-checkin" style="padding:9px 14px;">Thêm dịch vụ</button>
                </form>
            @endif
        </div>
    @endif

    <div class="card">
        <h2>Thanh toán</h2>

        @if($booking->payments->count())
            @foreach($booking->payments as $payment)
                <div style="border:1px solid #e2e8f0; border-radius:8px; padding:16px; margin-bottom:16px; background-color:#f8fafc;">
                    <h3 style="margin-top:0; margin-bottom:12px; font-size:0.85rem; letter-spacing:0.05em; color:#64748b;">
                        {{ strtoupper($payment->type) }} PAYMENT
                    </h3>

                    <div class="grid">
                        <div class="field">
                            <label>ID payment</label>
                            <div class="value">#{{ $payment->id }}</div>
                        </div>
                        <div class="field">
                            <label>Mã giao dịch</label>
                            <div class="value">{{ $payment->transaction_code ?? '—' }}</div>
                        </div>
                        <div class="field">
                            <label>Số tiền</label>
                            <div class="value">{{ number_format($payment->deposit_amount, 0, ',', '.') }} VND</div>
                        </div>
                        <div class="field">
                            <label>Phương thức</label>
                            <div class="value">{{ $paymentMethodLabels[$payment->payment_method] ?? $payment->payment_method }}</div>
                        </div>
                        <div class="field">
                            <label>Trạng thái</label>
                            <div class="value">{{ $paymentStatusLabels[$payment->status] ?? $payment->status }}</div>
                        </div>
                        <div class="field">
                            <label>Hạn thanh toán</label>
                            <div class="value">
                                {{ $payment->deposit_deadline ? \Carbon\Carbon::parse($payment->deposit_deadline)->format('d/m/Y H:i') : '—' }}
                            </div>
                        </div>
                        <div class="field">
                            <label>Đã thanh toán lúc</label>
                            <div class="value">
                                {{ $payment->paid_at ? \Carbon\Carbon::parse($payment->paid_at)->format('d/m/Y H:i') : '—' }}
                            </div>
                        </div>
                        <div class="field">
                            <label>Proof image</label>
                            <div class="value">
                                @if($payment->proof_image)
                                    <a href="{{ route('files.payment-proof', $payment) }}" target="_blank" class="proof-link">Xem ảnh</a>
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        @else
            <p class="value muted">Chưa có bản ghi thanh toán.</p>
        @endif
    </div>

    <div class="card">
        <h2>Ghi chú</h2>
        @if(filled($booking->note))
            <div class="note-box">{{ $booking->note }}</div>
        @else
            <p class="value muted">Không có ghi chú.</p>
        @endif
    </div>

    @if($booking->status === 'cancelled' || $booking->cancellation)
        <div class="card">
            <h2>Thông tin hủy</h2>

            @if($booking->cancellation)
                <div class="grid" style="margin-bottom:12px;">
                    <div class="field">
                        <label>Người hủy</label>
                        <div class="value">
                            {{ $booking->cancellation->cancelledBy?->full_name ?? '—' }}
                            ({{ $booking->cancellation->cancelledByTypeLabel() }})
                        </div>
                    </div>

                    <div class="field">
                        <label>Thời điểm hủy</label>
                        <div class="value">
                            {{ $booking->cancellation->cancelled_at?->format('d/m/Y H:i') ?? '—' }}
                        </div>
                    </div>

                    <div class="field" style="grid-column: 1 / -1;">
                        <label>Lý do</label>
                        <div class="value">{{ $booking->cancellation->reason ?? '—' }}</div>
                    </div>

                    <div class="field">
                        <label>Số tiền cần hoàn</label>
                        <div class="value">{{ number_format((float) $booking->cancellation->refund_amount, 0, ',', '.') }} VND</div>
                    </div>

                    <div class="field">
                        <label>Không hoàn (theo chính sách)</label>
                        <div class="value">{{ number_format((float) $booking->cancellation->forfeited_amount, 0, ',', '.') }} VND</div>
                    </div>

                    @if($booking->cancellation->awaitsGuestBankInfo())
                        <div class="field" style="grid-column: 1 / -1;">
                            <label>Trạng thái refund</label>
                            <div class="value">
                                <span style="color:#b45309; font-weight:500;">Chờ khách cung cấp tài khoản nhận hoàn tiền</span>
                            </div>
                        </div>
                    @endif

                    @if($hasRefundBankInfo)
                        <div class="field">
                            <label>Ngân hàng refund</label>
                            <div class="value">{{ $booking->cancellation->bank_name ?? '—' }}</div>
                        </div>

                        <div class="field">
                            <label>Số tài khoản</label>
                            <div class="value">{{ $booking->cancellation->bank_account_number ?? '—' }}</div>
                        </div>

                        <div class="field">
                            <label>Chủ tài khoản</label>
                            <div class="value">{{ $booking->cancellation->bank_account_name ?? '—' }}</div>
                        </div>

                        <div class="field">
                            <label>Guest gửi bank info lúc</label>
                            <div class="value">
                                {{ $booking->cancellation->refund_info_submitted_at?->format('d/m/Y H:i') ?? '—' }}
                            </div>
                        </div>

                        <div class="field">
                            <label>Refund status</label>
                            <div class="value">
                                <span class="status-badge {{ $booking->cancellation->refund_completed ? 'completed' : 'pending' }}">
                                    {{ $booking->cancellation->refund_completed ? 'Đã hoàn tiền' : 'Chờ hoàn tiền' }}
                                </span>
                            </div>
                        </div>

                        <div class="field">
                            <label>Mã giao dịch hoàn tiền</label>
                            <div class="value">{{ $booking->cancellation->refund_transaction_code ?? '—' }}</div>
                        </div>

                        <div class="field">
                            <label>Ảnh giao dịch hoàn tiền</label>
                            <div class="value">
                                @if($booking->cancellation->refund_proof_image)
                                    <a
                                        href="{{ route('files.refund-proof', $booking->cancellation) }}"
                                        target="_blank"
                                        class="proof-link"
                                    >
                                        Xem ảnh
                                    </a>
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </div>
                        </div>
                    @endif
                </div>
            @else
                <p class="value muted">Chưa có bản ghi hủy.</p>
            @endif
        </div>
    @endif

    {{-- UC12: hoàn tiền xử lý ở trang riêng (lễ tân và chủ khách sạn). --}}
    @if($booking->status === 'cancelled' && $booking->cancellation && ((float) $booking->cancellation->refund_amount > 0 || (float) $booking->cancellation->forfeited_amount > 0))
        <div class="card">
            <h2>Hoàn tiền</h2>
            <p style="margin:0 0 12px;">
                Được hoàn: <strong>{{ number_format((float) $booking->cancellation->refund_amount, 0, ',', '.') }} VND</strong>
                · Đã hoàn: <strong>{{ number_format($booking->cancellation->refundedAmount(), 0, ',', '.') }} VND</strong>
                · Trạng thái: <strong>{{ $booking->cancellation->refundStatusLabel() }}</strong>
            </p>
            <a href="{{ route('host.refunds.show', $booking) }}" class="btn-refund" style="display:inline-block;text-decoration:none;margin-top:0;">
                {{ $booking->cancellation->refund_completed || (float) $booking->cancellation->refund_amount <= 0 ? 'Xem chi tiết hoàn tiền' : 'Xử lý hoàn tiền' }}
            </a>
        </div>
    @endif

    <div class="card">
        <h2>Thao tác</h2>
        <div class="actions">
            @if($booking->status === 'pending')
                <form method="POST" action="{{ route('host.bookings.confirm', $booking) }}">
                    @csrf
                    <button type="submit" class="btn-confirm"
                        @disabled($confirmationProblems)
                        @if($confirmationProblems) style="opacity:.5;cursor:not-allowed;" title="Phiếu chưa đạt điều kiện xác nhận" @endif
                        onclick="return confirm('Xác nhận phiếu {{ $booking->booking_code }}? Phiếu sẽ chuyển sang Chờ đặt cọc.')">
                        Xác nhận đặt phòng
                    </button>
                </form>
            @endif

            @if(in_array($booking->status, ['confirmed', 'awaiting_deposit'], true))
                {{-- UC15: check-in làm trên trang riêng (kiểm tra giấy tờ, hồ sơ khách lưu trú) --}}
                <a href="{{ route('host.check-in.show', $booking) }}" class="btn-checkin" style="display:inline-block;text-decoration:none;">Check-in</a>
            @endif

            @if($booking->status === 'checked_in')
                @php $checkoutDebt = $booking->remainingToPay(); @endphp

                @if($checkoutDebt > 0)
                    {{-- Còn nợ: khoá check-out, thu tiền trước (UC10) --}}
                    <div class="alert-warning" style="width:100%;margin-bottom:0;">
                        Khách còn phải trả <strong>{{ number_format($checkoutDebt, 0, ',', '.') }} VND</strong>. Vui lòng thu tiền trước khi trả phòng.
                        <a href="{{ route('host.payments.record', $booking) }}" class="btn-checkin" style="display:inline-block;margin-left:8px;padding:6px 12px;text-decoration:none;">Thu tiền</a>
                    </div>
                @endif

                <form method="POST" action="{{ route('host.bookings.check-out', $booking) }}">
                    @csrf
                    <button type="submit" class="btn-checkout"
                        @disabled($checkoutDebt > 0)
                        @if($checkoutDebt > 0) style="opacity:.5;cursor:not-allowed;" title="Khách chưa thanh toán đủ" @endif>
                        Check-out
                    </button>
                </form>
            @endif

            @if(!in_array($booking->status, ['checked_out', 'cancelled', 'completed'], true))
                <form method="POST" action="{{ route('host.bookings.cancel', $booking) }}">
                    @csrf

                    @if($booking->status !== 'pending')
                        @include('partials.cancellation-settlement', [
                            'booking' => $booking,
                            'settlement' => $booking->cancellationSettlement(true),
                            'byHotel' => true,
                        ])
                    @endif

                    <div style="width:100%; margin-bottom:12px;">
                        <textarea
                            name="reason"
                            required
                            placeholder="{{ $booking->status === 'pending' ? 'Nhập lý do từ chối yêu cầu...' : 'Nhập lý do hủy booking...' }}"
                            style="
                                width:100%;
                                min-height:100px;
                                box-sizing: border-box;
                                resize: vertical;
                            "
                        >{{ old('reason') }}</textarea>
                    </div>

                    <button
                        type="submit"
                        class="btn-cancel"
                        onclick="return confirm('{{ $booking->status === 'pending' ? 'Từ chối yêu cầu đặt phòng này?' : 'Xác nhận hủy booking này?' }}')"
                    >
                        {{-- UC09-A5: với phiếu chờ xác nhận, huỷ = từ chối yêu cầu --}}
                        {{ $booking->status === 'pending' ? 'Từ chối yêu cầu' : 'Hủy booking' }}
                    </button>
                </form>
            @endif
        </div>
    </div>

</div>

@include('partials.booking-live-update', [
    'statusUrl' => route('host.bookings.status', $booking),
    'liveVersion' => $liveVersion,
])
@endsection