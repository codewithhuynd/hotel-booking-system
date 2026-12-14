{{--
    Tra cứu đặt phòng công khai (mã đặt phòng + SĐT), không cần tài khoản.
    Xem App\Http\Controllers\BookingLookupController về các biện pháp bảo mật.
--}}
@extends('layouts.guest')

@section('title', 'Tra cứu đặt phòng - Dolphins Luxury')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/pages/guest-bookings-index.css') }}">
@endpush

@section('content')
<div class="max-w-4xl mx-auto px-4 md:px-8 py-8">

    <div class="mb-8">
        <div class="flex items-center gap-2 mb-2">
            <span class="h-px w-6 bg-emerald-500"></span>
            <span class="text-xs uppercase tracking-[0.25em] text-emerald-400 font-semibold">Không cần tài khoản</span>
        </div>
        <h1 class="font-serif-luxury text-4xl md:text-5xl text-white font-semibold">Tra cứu đặt phòng</h1>
        <p class="text-slate-400 text-sm mt-2">Nhập mã đặt phòng (lễ tân đã gửi cho bạn) và số điện thoại bạn đã dùng khi đặt phòng.</p>
    </div>

    {{-- FORM TRA CỨU --}}
    <form method="POST" action="{{ route('booking-lookup.search') }}" class="luxury-card rounded-3xl p-6 mb-8">
        @csrf
        <div class="grid md:grid-cols-[1fr_1fr_auto] gap-4 items-end">
            <div>
                <label for="booking_code" class="block text-xs uppercase tracking-wider text-slate-400 mb-2">Mã đặt phòng</label>
                <input type="text" id="booking_code" name="booking_code" maxlength="30" autocomplete="off"
                       value="{{ old('booking_code', $prefillCode) }}" placeholder="BK-XXXXXXXX"
                       class="glass-input w-full rounded-xl px-4 py-3 text-sm uppercase">
            </div>
            <div>
                <label for="phone" class="block text-xs uppercase tracking-wider text-slate-400 mb-2">Số điện thoại</label>
                <input type="tel" id="phone" name="phone" maxlength="20" autocomplete="tel"
                       value="{{ old('phone') }}" placeholder="0901234567"
                       class="glass-input w-full rounded-xl px-4 py-3 text-sm">
            </div>
            <button type="submit" class="rounded-xl bg-emerald-600 px-6 py-3 text-sm font-semibold text-white hover:bg-emerald-500">
                <i class="fa-solid fa-magnifying-glass mr-1"></i> Tra cứu
            </button>
        </div>
        @if ($errors->any())
            <p class="field-error mt-3">{{ $errors->first() }}</p>
        @endif
    </form>

    @if ($booking)
        @php
            $status = \App\Enums\BookingStatus::tryFrom($booking->status);
            $paid = $booking->paidAmount();
            $remaining = $booking->remainingToPay();
            $deposit = $booking->depositPayment;
            $needsDeposit = $booking->status === 'awaiting_deposit' && $deposit && ! $deposit->isPaid();
        @endphp

        {{-- TRẠNG THÁI --}}
        <div class="luxury-card rounded-3xl p-6 mb-6">
            <div class="flex flex-col md:flex-row md:items-center gap-3 mb-3">
                <h2 class="font-serif-luxury text-3xl text-white font-semibold">{{ $booking->booking_code }}</h2>
                <span class="md:ml-auto text-sm font-bold px-4 py-2 rounded-xl border border-emerald-500/30 text-emerald-300 self-start">
                    {{ $booking->displayStatusLabel() }}
                </span>
            </div>
            <p class="text-slate-300 text-sm">{{ $status?->guestHint() }}</p>
        </div>

        <div class="grid gap-6 md:grid-cols-2">
            {{-- LƯU TRÚ --}}
            <section class="luxury-card rounded-3xl p-6 text-sm">
                <h3 class="text-sm uppercase tracking-wider text-white font-bold mb-4">Thông tin lưu trú</h3>
                <dl class="space-y-3">
                    <div class="flex justify-between gap-4"><dt class="text-slate-400">Khách</dt><dd class="text-white font-semibold">{{ $booking->contact_name }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-400">Phòng</dt><dd class="text-white font-semibold">{{ $booking->room?->room_name ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-400">Nhận phòng</dt><dd class="text-white font-semibold">{{ $booking->check_in_date->format('d/m/Y') }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-400">Trả phòng</dt><dd class="text-white font-semibold">{{ $booking->check_out_date->format('d/m/Y') }} ({{ $booking->nights() }} đêm)</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-400">Số khách</dt><dd class="text-white font-semibold">{{ $booking->guest_count }}</dd></div>
                </dl>
            </section>

            {{-- THANH TOÁN --}}
            <section class="luxury-card rounded-3xl p-6 text-sm">
                <h3 class="text-sm uppercase tracking-wider text-white font-bold mb-4">Thanh toán</h3>
                <dl class="space-y-3">
                    <div class="flex justify-between gap-4"><dt class="text-slate-400">Tổng tiền</dt><dd class="text-white font-semibold">{{ number_format($booking->grandTotal()) }} VND</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-400">Tiền đặt cọc</dt><dd class="text-white font-semibold">{{ number_format($booking->deposit_amount) }} VND</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-400">Đã thanh toán</dt><dd class="text-emerald-300 font-semibold">{{ number_format($paid) }} VND</dd></div>
                    <div class="flex justify-between gap-4 border-t border-white/10 pt-3"><dt class="text-slate-200 font-semibold">Còn phải thanh toán</dt><dd class="text-xl font-black text-emerald-400">{{ number_format($remaining) }} VND</dd></div>
                    @if ($needsDeposit)
                        <div class="flex justify-between gap-4"><dt class="text-slate-400">Hạn chót đặt cọc</dt><dd class="text-red-300 font-semibold">{{ $deposit->deposit_deadline?->format('H:i d/m/Y') }}</dd></div>
                    @endif
                </dl>
            </section>
        </div>

        {{-- HƯỚNG DẪN ĐẶT CỌC --}}
        @if ($needsDeposit)
            <section class="luxury-card rounded-3xl p-6 mt-6 text-sm">
                <h3 class="text-sm uppercase tracking-wider text-amber-300 font-bold mb-3">Cách đặt cọc</h3>
                <p class="text-slate-300 mb-4">
                    Vui lòng đặt cọc <strong class="text-white">{{ number_format(max($booking->deposit_amount - $paid, 0)) }} VND</strong>
                    trước hạn chót, quá hạn đặt phòng sẽ tự huỷ. Bạn có thể trả tại quầy lễ tân hoặc chuyển khoản:
                </p>
                @forelse ($bankMethods as $method)
                    <div class="rounded-2xl border border-white/10 bg-slate-900/40 p-4 mb-3">
                        <p class="text-white font-semibold">{{ $method->bank_name ?? $method->name }}</p>
                        <p class="text-slate-400">Số tài khoản: <span class="text-white font-semibold">{{ $method->account_number }}</span></p>
                        <p class="text-slate-400">Chủ tài khoản: <span class="text-white">{{ $method->account_name }}</span></p>
                    </div>
                @empty
                    <p class="text-slate-400 mb-3">Vui lòng liên hệ lễ tân để nhận thông tin chuyển khoản.</p>
                @endforelse
                <p class="text-slate-300">Nội dung chuyển khoản: <strong class="text-emerald-300">{{ $booking->booking_code }}</strong>.
                    Sau khi chuyển, hãy gọi cho lễ tân để được xác nhận.</p>
            </section>
        @endif

        @if ($booking->user_id)
            <p class="text-slate-400 text-sm mt-6">
                Đặt phòng này gắn với một tài khoản. <a href="{{ route('login') }}" class="text-emerald-300 hover:underline">Đăng nhập</a> để xem chi tiết và thanh toán online.
            </p>
        @endif

        <p class="text-slate-500 text-xs mt-6">Vì lý do bảo mật, kết quả chỉ hiển thị một lần. Tải lại trang sẽ cần tra cứu lại.</p>
    @endif
</div>
@endsection
