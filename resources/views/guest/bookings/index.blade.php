@extends('layouts.guest')

@section('title', 'Đơn đặt phòng của tôi - Dolphins Luxury')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/pages/guest-bookings-index.css') }}">
@endpush

@section('content')
<div class="max-w-5xl mx-auto px-4 md:px-8 py-8">

    <!-- HEADER -->

    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-10">

        <div>

            <div class="flex items-center gap-2 mb-2">

                <span class="h-px w-6 bg-emerald-500"></span>

                <span class="text-xs uppercase tracking-[0.25em] text-emerald-400 font-semibold">
                    Tài khoản thành viên
                </span>

            </div>

            <h1 class="font-serif-luxury text-4xl md:text-5xl text-white font-semibold">
                Đơn Đặt Phòng Của Tôi
            </h1>

        </div>

    </div>

    <!-- Alert Notifications -->

    @if(session('success'))
    <div class="mb-8 p-4 rounded-2xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-400 text-sm flex items-center gap-3">
        <i class="fa-solid fa-circle-check"></i>
        <span class="font-medium">{{ session('success') }}</span>
    </div>
    @endif

    @if(session('error'))
    <div class="mb-8 p-4 rounded-2xl bg-red-500/10 border border-red-500/20 text-red-400 text-sm flex items-center gap-3">
        <i class="fa-solid fa-triangle-exclamation"></i>
        <span class="font-medium">{{ session('error') }}</span>
    </div>
    @endif

    <!-- BOOKINGS -->

    <div class="space-y-8">

        @forelse($bookings as $booking)

        <div class="luxury-card rounded-3xl p-6 md:p-8">

            <!-- HEADER -->

            <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 pb-6 border-b border-white/10">

                <div>

                    <span class="text-[10px] uppercase tracking-[0.2em] text-emerald-400 font-bold block mb-1">
                        TÊN PHÒNG NGHỈ DƯỠNG
                    </span>

                    <h2 class="font-serif-luxury text-2xl md:text-3xl text-white font-semibold tracking-wide">
                        {{ $booking->room?->room_name ?? 'Phòng không còn tồn tại' }}
                    </h2>

                </div>

                <div class="flex flex-wrap items-center gap-3">

                    <span class="text-xs font-semibold tracking-wider bg-slate-900/60 text-slate-300 border border-slate-700 px-3.5 py-1.5 rounded-xl">
                        Mã: {{ $booking->booking_code }}
                    </span>

                    {{-- UC08 bước 4: chọn một phiếu để xem chi tiết --}}
                    <a href="{{ route('guest.bookings.show', $booking) }}"
                        class="text-xs font-bold px-3.5 py-1.5 rounded-xl border border-emerald-500/30 text-emerald-300 hover:bg-emerald-500/10">
                        <i class="fa-solid fa-eye mr-1"></i> Xem chi tiết
                    </a>

                    @php
                    $bStatus = $booking->status;
                    $bStatusColor = 'text-amber-400 bg-amber-500/10 border-amber-500/20';

                    if(in_array($bStatus, ['confirmed', 'completed'], true)) {
                    $bStatusColor = 'text-emerald-400 bg-emerald-500/10 border-emerald-500/20';
                    } elseif(in_array($bStatus, ['cancelled'], true)) {
                    $bStatusColor = 'text-red-400 bg-red-500/10 border-red-500/20';
                    } elseif(in_array($bStatus, ['checked_in', 'checked_out'], true)) {
                    $bStatusColor = 'text-blue-400 bg-blue-500/10 border-blue-500/20';
                    }
                    @endphp

                    <span class="text-xs font-bold px-3.5 py-1.5 rounded-xl border {{ $bStatusColor }}">
                        {{ $booking->displayStatusLabel() }}
                    </span>

                </div>

            </div>

            <!-- INFO -->

            <div class="grid grid-cols-2 md:grid-cols-4 gap-6 py-6 border-b border-white/10 text-sm">

                <div>
                    <span class="block text-xs uppercase tracking-wider text-slate-400 font-medium mb-1">
                        Ngày nhận phòng
                    </span>

                    <strong class="text-white font-semibold text-base">
                        {{ $booking->check_in_date?->format('d/m/Y') ?? $booking->check_in_date }}
                    </strong>
                </div>

                <div>
                    <span class="block text-xs uppercase tracking-wider text-slate-400 font-medium mb-1">
                        Ngày trả phòng
                    </span>

                    <strong class="text-white font-semibold text-base">
                        {{ $booking->check_out_date?->format('d/m/Y') ?? $booking->check_out_date }}
                    </strong>
                </div>

                <div>
                    <span class="block text-xs uppercase tracking-wider text-slate-400 font-medium mb-1">
                        Số lượng khách
                    </span>

                    <strong class="text-white font-semibold text-base">
                        {{ $booking->guest_count }} người
                    </strong>
                </div>

                <div>
                    <span class="block text-xs uppercase tracking-wider text-slate-400 font-medium mb-1 text-right">
                        Tổng chi phí
                    </span>

                    <p class="text-right text-xl md:text-2xl font-black text-emerald-400 tracking-tight">
                        {{ number_format($booking->total_price) }} VND
                    </p>
                </div>

            </div>

            <!-- STATUS MESSAGE -->

            <div class="py-4 text-xs md:text-sm text-slate-300 flex items-center gap-2 font-medium">

                <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>

                @if($booking->status === 'pending')
                <span>Chờ host xác nhận đơn đặt phòng của bạn.</span>

                @elseif($booking->status === 'awaiting_deposit')
                <span class="text-amber-400">Vui lòng tiến hành thanh toán tiền cọc để giữ chỗ.</span>

                @elseif($booking->status === 'confirmed')
                <span class="text-emerald-400">Đơn đặt phòng đã được xác nhận chính thức.</span>

                @elseif($booking->status === 'checked_in')
                <span class="text-blue-400">Chúc bạn có một kỳ nghỉ tuyệt vời tại Resort.</span>

                @elseif($booking->status === 'checked_out')
                <span class="text-purple-400">Đã hoàn tất thủ tục trả phòng nghỉ dưỡng.</span>

                @elseif($booking->status === 'completed')
                <span class="text-emerald-400">Đơn đặt phòng đã hoàn thành trọn vẹn.</span>

                @elseif($booking->status === 'cancelled')
                <span class="text-red-400">Đơn đặt phòng đã bị hủy bỏ.</span>
                @endif

            </div>

            <!-- DEPOSIT PAYMENT BLOCK -->

            @if($booking->depositPayment)

            <div class="mt-4 p-5 rounded-2xl bg-slate-900/40 border border-white/10">

                @php $deposit = $booking->depositPayment; @endphp

                <div class="flex flex-col sm:flex-row justify-between sm:items-center gap-3 mb-4">

                    <h3 class="text-sm uppercase tracking-wider text-white font-bold flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                        Khoản thanh toán đặt cọc
                    </h3>

                    @php
                    $dStatus = $deposit->status;
                    $dStatusClass = 'border-slate-700 text-slate-300 bg-slate-800';

                    if($dStatus === 'paid') $dStatusClass = 'border-emerald-500/20 text-emerald-400 bg-emerald-500/10';

                    if($dStatus === 'pending') $dStatusClass = 'border-amber-500/20 text-amber-400 bg-amber-500/10';

                    if($dStatus === 'expired') $dStatusClass = 'border-red-500/20 text-red-400 bg-red-500/10';
                    @endphp

                    <span class="text-[11px] uppercase font-bold tracking-wider px-3 py-1 rounded-lg border {{ $dStatusClass }}">
                        {{ $deposit->displayStatusLabel() }}
                    </span>

                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs text-slate-400 mb-4">

                    <p>
                        Số tiền cọc:
                        <strong class="text-white text-sm font-bold ml-1">
                            {{ number_format($deposit->deposit_amount) }} VND
                        </strong>
                    </p>

                    <p class="sm:text-right">
                        Hạn chót thanh toán:
                        <strong class="text-slate-200 ml-1 font-medium">
                            {{ $deposit->deposit_deadline?->format('d/m/Y H:i') ?? '—' }}
                        </strong>
                    </p>

                </div>

                @if($booking->status === 'awaiting_deposit' && $deposit->status === 'unpaid')

                <div class="pt-2">

                    <a href="{{ route('guest.payments.show', $deposit) }}"
                        class="inline-block btn-shimmer bg-gradient-to-r from-emerald-600 to-emerald-500 hover:from-emerald-500 hover:to-emerald-400 text-white font-semibold text-xs px-5 py-2.5 rounded-xl shadow-md transition-all duration-300">

                        Thanh toán cọc ngay

                    </a>

                </div>

                @elseif($deposit->status === 'pending')

                <p class="text-xs text-amber-400 font-semibold">
                    Đang chờ quản trị viên Resort xác nhận giao dịch thanh toán cọc.
                </p>

                @elseif($deposit->status === 'paid')

                <p class="text-xs text-emerald-400 font-semibold">
                    Bạn đã hoàn thành việc đóng tiền cọc an toàn.
                </p>

                @elseif($deposit->status === 'expired')

                <p class="text-xs text-red-400 font-semibold">
                    Liên kết thanh toán tiền đặt cọc đã hết thời hạn.
                </p>

                @endif

            </div>

            @endif

            <!-- FINAL PAYMENT BLOCK -->

            @if($booking->finalPayment)

            <div class="mt-4 p-5 rounded-2xl bg-slate-900/40 border border-white/10">

                @php $final = $booking->finalPayment; @endphp

                <div class="flex flex-col sm:flex-row justify-between sm:items-center gap-3 mb-4">

                    <h3 class="text-sm uppercase tracking-wider text-white font-bold flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-indigo-500"></span>
                        Khoản thanh toán còn lại
                    </h3>

                    @php
                    $fStatus = $final->status;
                    $fStatusClass = 'border-slate-700 text-slate-300 bg-slate-800';

                    if($fStatus === 'paid') $fStatusClass = 'border-emerald-500/20 text-emerald-400 bg-emerald-500/10';

                    if($fStatus === 'pending') $fStatusClass = 'border-amber-500/20 text-amber-400 bg-amber-500/10';

                    if($fStatus === 'expired') $fStatusClass = 'border-red-500/20 text-red-400 bg-red-500/10';
                    @endphp

                    <span class="text-[11px] uppercase font-bold tracking-wider px-3 py-1 rounded-lg border {{ $fStatusClass }}">
                        {{ $final->displayStatusLabel() }}
                    </span>

                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs text-slate-400 mb-4">

                    <p>
                        Số tiền còn lại:
                        <strong class="text-white text-sm font-bold ml-1">
                            {{ number_format($final->deposit_amount) }} VND
                        </strong>
                    </p>

                    <p class="sm:text-right">
                        Hạn chót thanh toán:
                        <strong class="text-slate-200 ml-1 font-medium">
                            {{ $final->deposit_deadline?->format('d/m/Y H:i') ?? '—' }}
                        </strong>
                    </p>

                </div>

                @if($booking->status === 'checked_out' && $final->status === 'unpaid')

                <div class="pt-2">

                    <a href="{{ route('guest.payments.show', $final) }}"
                        class="inline-block btn-shimmer bg-gradient-to-r from-emerald-600 to-emerald-500 hover:from-emerald-500 hover:to-emerald-400 text-white font-semibold text-xs px-5 py-2.5 rounded-xl shadow-md transition-all duration-300">

                        Thanh toán phần còn lại

                    </a>

                </div>

                @endif

            </div>

            @endif

            <!-- REVIEW BUTTON -->

            @if($booking->canBeReviewed() && $booking->room)

            <div class="mt-6 pt-5 border-t border-white/10 text-right">

                <a href="{{ route('guest.bookings.show', $booking) }}#review"
                    class="inline-flex items-center gap-1.5 border border-amber-400/30 bg-amber-400/10 hover:bg-amber-400 text-amber-300 hover:text-slate-900 font-bold text-xs px-5 py-2.5 rounded-xl transition-all duration-300 shadow-sm">

                    <i class="fa-solid fa-star"></i>

                    {{ $booking->review ? 'Xem / sửa đánh giá (' . $booking->review->rating . '★)' : 'Đánh giá kỳ nghỉ' }}

                </a>

            </div>

            @endif

            <!-- CANCEL BUTTON -->

            @if(!in_array($booking->status, ['checked_in', 'checked_out', 'completed', 'cancelled'], true))

            <div class="mt-6 pt-5 border-t border-white/10 text-right">

                <button type="button"
                    data-cancel-open="cancel-modal-{{ $booking->id }}"
                    class="inline-flex items-center gap-1.5 border border-red-500/20 bg-red-500/10 hover:bg-red-500 text-red-400 hover:text-white font-bold text-xs px-5 py-2.5 rounded-xl transition-all duration-300 shadow-sm">

                    <i class="fa-solid fa-trash"></i>

                    Hủy đơn đặt phòng này

                </button>

                <div id="cancel-modal-{{ $booking->id }}" data-cancel-modal
                    class="fixed inset-0 z-[99999] hidden bg-black/60 backdrop-blur-md">

                    <div class="absolute inset-0 flex items-center justify-center p-4">

                        <div
                            class="w-full max-w-2xl
max-h-[90vh]
overflow-y-auto
rounded-[32px]
border border-white/30
bg-gradient-to-br from-slate-100 to-white
shadow-[0_25px_80px_rgba(0,0,0,0.45)]
animate-modal custom-scroll">

                            <!-- HEADER -->
                            <div
                                class="flex items-center justify-between
            px-7 py-5
            border-b border-slate-200
            bg-white">

                                <div>

                                    <p class="text-[11px] uppercase tracking-[0.35em] text-rose-500 font-bold">
                                        Xác nhận hủy
                                    </p>

                                    <h3 class="text-2xl font-bold text-slate-800 mt-1">
                                        Hủy đơn đặt phòng
                                    </h3>

                                </div>

                                <button
                                    type="button"
                                    data-cancel-close="cancel-modal-{{ $booking->id }}"
                                    class="h-11 w-11 rounded-full
                bg-slate-100 hover:bg-rose-500
                text-slate-500 hover:text-white
                transition-all duration-300
                flex items-center justify-center">

                                    <i class="fa-solid fa-xmark text-lg"></i>

                                </button>

                            </div>

                            <!-- BODY -->
                            <div class="px-7 py-6 text-sm text-slate-700 bg-white">

                                <p class="mb-5 leading-7">
                                    Bạn có chắc chắn muốn hủy đơn đặt phòng
                                    <strong class="text-slate-900">
                                        {{ $booking->booking_code }}
                                    </strong>
                                    không?
                                </p>

                                <form action="{{ route('guest.bookings.cancel', $booking) }}"
                                    method="POST"
                                    class="space-y-5">

                                    @csrf

                                    <div>

                                        <label for="reason-{{ $booking->id }}" class="block mb-2 text-xs uppercase tracking-[0.2em] text-slate-500 font-bold">
                                            Lý do hủy
                                        </label>

                                        <textarea
                                            id="reason-{{ $booking->id }}"
                                            name="reason"
                                            rows="4"
                                            required
                                            class="w-full rounded-2xl
                        border border-slate-300
                        bg-slate-50
                        p-4
                        text-sm text-slate-800
                        placeholder:text-slate-400
                        focus:border-rose-400
                        focus:ring-4
                        focus:ring-rose-200
                        outline-none transition-all @error('reason') border-rose-400 ring-4 ring-rose-100 @enderror"
                                            placeholder="Vui lòng nhập lý do hủy phòng...">{{ old('reason') }}</textarea>
                                        @error('reason')
                                            <p class="field-error">{{ $message }}</p>
                                        @enderror

                                    </div>

                                    @php
                                    // UC11 bước 4: số tiền hoàn / mất tính theo chính sách (QĐ07).
                                    $settlement = $booking->cancellationSettlement(false);
                                    $needsRefund = $settlement['refund'] > 0;
                                    @endphp

                                    @include('partials.cancellation-settlement', ['booking' => $booking, 'settlement' => $settlement, 'byHotel' => false])

                                    @if($needsRefund)

                                    <div
                                        class="rounded-2xl
                    border border-amber-300
                    bg-amber-50
                    p-4 text-sm text-amber-800">

                                        Vui lòng nhập thông tin tài khoản để nhận lại {{ number_format($settlement['refund'], 0, ',', '.') }} VND.

                                    </div>

                                    <div class="grid gap-5 md:grid-cols-2">

                                        <div class="md:col-span-2">

                                            <label for="bank_name-{{ $booking->id }}" class="block mb-2 text-xs uppercase tracking-[0.2em] text-slate-500 font-bold">
                                                Ngân hàng nhận refund
                                            </label>

                                            <input
                                                id="bank_name-{{ $booking->id }}"
                                                type="text"
                                                name="bank_name"
                                                value="{{ old('bank_name') }}"
                                                placeholder="Ví dụ: Vietcombank"
                                                required
                                                class="w-full rounded-2xl border border-slate-300
                            bg-slate-50 p-4 text-slate-800
                            focus:border-rose-400
                            focus:ring-4 focus:ring-rose-200
                            outline-none transition-all @error('bank_name') border-rose-400 ring-4 ring-rose-100 @enderror">
                                            @error('bank_name')
                                                <p class="field-error">{{ $message }}</p>
                                            @enderror

                                        </div>

                                        <div>

                                            <label for="bank_account_number-{{ $booking->id }}" class="block mb-2 text-xs uppercase tracking-[0.2em] text-slate-500 font-bold">
                                                Số tài khoản
                                            </label>

                                            <input
                                                id="bank_account_number-{{ $booking->id }}"
                                                type="text"
                                                name="bank_account_number"
                                                value="{{ old('bank_account_number') }}"
                                                placeholder="Nhập số tài khoản"
                                                required
                                                class="w-full rounded-2xl border border-slate-300
                            bg-slate-50 p-4 text-slate-800
                            focus:border-rose-400
                            focus:ring-4 focus:ring-rose-200
                            outline-none transition-all @error('bank_account_number') border-rose-400 ring-4 ring-rose-100 @enderror">
                                            @error('bank_account_number')
                                                <p class="field-error">{{ $message }}</p>
                                            @enderror

                                        </div>

                                        <div>

                                            <label for="bank_account_name-{{ $booking->id }}" class="block mb-2 text-xs uppercase tracking-[0.2em] text-slate-500 font-bold">
                                                Chủ tài khoản
                                            </label>

                                            <input
                                                id="bank_account_name-{{ $booking->id }}"
                                                type="text"
                                                name="bank_account_name"
                                                value="{{ old('bank_account_name') }}"
                                                placeholder="Ví dụ: NGUYEN VAN A"
                                                required
                                                class="w-full rounded-2xl border border-slate-300
                            bg-slate-50 p-4 text-slate-800
                            focus:border-rose-400
                            focus:ring-4 focus:ring-rose-200
                            outline-none transition-all @error('bank_account_name') border-rose-400 ring-4 ring-rose-100 @enderror">
                                            @error('bank_account_name')
                                                <p class="field-error">{{ $message }}</p>
                                            @enderror

                                        </div>

                                    </div>

                                    @endif

                                    <!-- ACTION -->
                                    <div class="flex justify-end gap-3 pt-2">

                                        <button
                                            type="button"
                                            data-cancel-close="cancel-modal-{{ $booking->id }}"
                                            class="px-5 py-3 rounded-2xl
                        bg-slate-200 hover:bg-slate-300
                        text-slate-700 font-bold
                        transition-all">

                                            Đóng

                                        </button>

                                        <button
                                            type="submit"
                                            class="px-5 py-3 rounded-2xl
                        bg-gradient-to-r from-rose-500 to-red-500
                        hover:from-rose-400 hover:to-red-400
                        text-white font-bold
                        shadow-lg shadow-rose-500/30
                        transition-all duration-300
                        hover:-translate-y-1">

                                            Xác nhận hủy

                                        </button>

                                    </div>

                                </form>

                            </div>

                        </div>

                    </div>

                </div>

            </div>

            @endif

        </div>

        @empty

        <div class="luxury-card rounded-3xl p-12 text-center border border-white/10 max-w-xl mx-auto">

            <div class="inline-flex items-center justify-center w-16 h-16 rounded-full bg-slate-900 border border-white/10 text-slate-400 mb-4">

                <i class="fa-solid fa-calendar-xmark text-2xl"></i>

            </div>

            {{-- A2 (UC08): khách chưa có phiếu đặt phòng nào --}}
            <h3 class="font-serif-luxury text-2xl text-white font-bold mb-2">
                Bạn chưa có lịch sử đặt phòng
            </h3>

            <p class="text-slate-400 text-sm max-w-xs mx-auto mb-6">
                Các phiếu đặt phòng của bạn sẽ hiển thị tại đây sau khi bạn đặt phòng.
            </p>

            <a href="{{ route('rooms.index') }}"
                class="inline-block btn-shimmer bg-gradient-to-r from-emerald-600 to-emerald-500 hover:from-emerald-500 hover:to-emerald-400 text-white font-semibold text-xs px-6 py-3 rounded-xl shadow-md transition-all duration-300">

                Khám phá danh sách phòng nghỉ

            </a>

        </div>

        @endforelse

    </div>

</div>
@endsection
