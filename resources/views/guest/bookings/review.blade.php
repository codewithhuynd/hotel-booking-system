{{--
    UC06 bước 8: khách xem lại thông tin và chi phí trước khi gửi yêu cầu đặt phòng.
    Chưa có đơn nào được tạo ở trang này (A6). Bấm "Xác nhận" mới tạo đơn (bước 9-10).
--}}
@extends('layouts.guest')

@section('title')
Xem lại đặt phòng - {{ $room->room_name }}
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/pages/guest-bookings-create.css') }}">
@endpush

@section('content')
@php
    $checkIn = \Illuminate\Support\Carbon::parse($data['check_in_date']);
    $checkOut = \Illuminate\Support\Carbon::parse($data['check_out_date']);
    $percent = rtrim(rtrim(number_format($quote->depositPercent, 2), '0'), '.');
@endphp

<div class="main-wrapper">
    <div class="luxury-card form-card max-w-3xl mx-auto">

        <div class="section-tag">
            <span></span>
            Bước cuối: kiểm tra thông tin
        </div>

        <h1 class="font-serif-luxury form-title">Xem lại đặt phòng</h1>

        <p class="text-slate-500 mb-8">
            Vui lòng kiểm tra kỹ. Đơn đặt phòng <strong>chỉ được tạo khi bạn bấm "Xác nhận đặt phòng"</strong>.
        </p>

        {{-- Thông tin lưu trú --}}
        <div class="grid sm:grid-cols-2 gap-4 mb-8 text-sm">
            <div class="meta-box"><span class="text-slate-500">Phòng</span><strong class="text-slate-900">{{ $room->room_name }} ({{ $room->room_code }})</strong></div>
            <div class="meta-box"><span class="text-slate-500">Số khách</span><strong class="text-slate-900">{{ $data['guest_count'] }} / tối đa {{ $room->capacity }}</strong></div>
            <div class="meta-box"><span class="text-slate-500">Nhận phòng</span><strong class="text-slate-900">{{ $checkIn->format('d/m/Y') }}</strong></div>
            <div class="meta-box"><span class="text-slate-500">Trả phòng</span><strong class="text-slate-900">{{ $checkOut->format('d/m/Y') }}</strong></div>
            <div class="meta-box"><span class="text-slate-500">Người liên hệ</span><strong class="text-slate-900">{{ $data['contact_name'] }}</strong></div>
            <div class="meta-box"><span class="text-slate-500">Số điện thoại</span><strong class="text-slate-900">{{ $data['contact_phone'] }}</strong></div>
            @if($data['contact_email'])
                <div class="meta-box sm:col-span-2"><span class="text-slate-500">Email liên hệ</span><strong class="text-slate-900">{{ $data['contact_email'] }}</strong></div>
            @endif
            @if(! empty($data['note']))
                <div class="meta-box sm:col-span-2"><span class="text-slate-500">Ghi chú</span><strong class="text-slate-900 text-right">{{ $data['note'] }}</strong></div>
            @endif
        </div>

        {{-- Bước 7: chi phí dự kiến --}}
        <div class="estimate-box mb-8">
            <p class="text-xs uppercase tracking-[0.2em] text-slate-400 font-bold mb-4">Chi phí dự kiến</p>

            <div class="space-y-2 text-sm">
                <div class="flex justify-between">
                    <span class="text-slate-500">{{ number_format($quote->roomPrice) }} VND x {{ $quote->nights }} đêm</span>
                    <strong class="text-slate-900">{{ number_format($quote->totalPrice) }} VND</strong>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500">Tiền đặt cọc ({{ $percent }}%)</span>
                    <strong class="text-emerald-700">{{ number_format($quote->depositAmount) }} VND</strong>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500">Còn lại (thanh toán sau khi trả phòng)</span>
                    <strong class="text-slate-900">{{ number_format($quote->remainingAmount()) }} VND</strong>
                </div>
            </div>

            <div class="flex justify-between items-end border-t border-slate-200 mt-4 pt-4">
                <span class="font-semibold text-slate-700">Tổng cộng</span>
                <span class="estimate-total">{{ number_format($quote->totalPrice) }} VND</span>
            </div>
        </div>

        {{-- QĐ08, QĐ09 --}}
        <div class="mb-8 rounded-2xl border border-sky-200 bg-sky-50 p-4 text-sm text-sky-800 leading-6">
            <i class="fa-solid fa-circle-info mr-1"></i>
            Sau khi xác nhận, đơn ở trạng thái <strong>Chờ xác nhận</strong>. <strong>Bạn chưa phải thanh toán ngay</strong>:
            khi khách sạn xác nhận đơn, bạn sẽ được thông báo để chuyển tiền cọc.
        </div>

        {{-- Gửi lại toàn bộ dữ liệu đã kiểm tra; máy chủ sẽ kiểm tra lại lần nữa khi bấm Xác nhận. --}}
        <form method="POST" action="{{ route('guest.bookings.store', $room) }}">
            @csrf
            @foreach(['check_in_date', 'check_out_date', 'guest_count', 'contact_name', 'contact_phone', 'contact_email', 'note'] as $field)
                <input type="hidden" name="{{ $field }}" value="{{ $data[$field] ?? '' }}">
            @endforeach

            <div class="pt-4 border-t border-slate-200 flex flex-col sm:flex-row gap-4 justify-between">
                <button type="submit" name="action" value="edit"
                        class="h-[58px] px-8 rounded-2xl border border-slate-200 bg-white hover:bg-slate-50 flex items-center justify-center gap-2 font-semibold text-slate-700 transition">
                    <i class="fa-solid fa-pen"></i>
                    Sửa thông tin
                </button>

                <button type="submit" name="action" value="confirm" class="submit-btn btn-shimmer">
                    <i class="fa-solid fa-check mr-2"></i>
                    Xác nhận đặt phòng
                </button>
            </div>
        </form>

    </div>
</div>
@endsection
