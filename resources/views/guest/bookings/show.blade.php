{{--
    UC08 bước 4-8 (phía khách): chi tiết một phiếu đặt phòng của chính khách.
    QĐ04: hiển thị đủ mã, thông tin khách, phòng, thời gian lưu trú, chi phí và trạng thái.
    Bước 8: tự kiểm tra thay đổi mới (partials/booking-live-update).
--}}
@extends('layouts.guest')

@section('title', 'Phiếu đặt phòng '.$booking->booking_code.' - Dolphins Luxury')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/pages/guest-bookings-index.css') }}">
@endpush

@section('content')
@php
    $status = \App\Enums\BookingStatus::tryFrom($booking->status);
    $statusColor = match ($booking->status) {
        'confirmed', 'completed' => 'text-emerald-400 bg-emerald-500/10 border-emerald-500/20',
        'cancelled' => 'text-red-400 bg-red-500/10 border-red-500/20',
        'checked_in', 'checked_out' => 'text-blue-400 bg-blue-500/10 border-blue-500/20',
        default => 'text-amber-400 bg-amber-500/10 border-amber-500/20',
    };
    $depositPercent = (float) $booking->total_price > 0
        ? rtrim(rtrim(number_format($booking->deposit_amount / $booking->total_price * 100, 2), '0'), '.')
        : '0';
@endphp

<div class="max-w-5xl mx-auto px-4 md:px-8 py-8">

    {{-- HEADER --}}
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-8">
        <div>
            <div class="flex items-center gap-2 mb-2">
                <span class="h-px w-6 bg-emerald-500"></span>
                <span class="text-xs uppercase tracking-[0.25em] text-emerald-400 font-semibold">Phiếu đặt phòng</span>
            </div>
            <h1 class="font-serif-luxury text-4xl md:text-5xl text-white font-semibold">{{ $booking->booking_code }}</h1>
        </div>
        <a href="{{ route('guest.bookings.index') }}"
           class="text-sm font-semibold px-4 py-2 rounded-xl border border-white/15 text-slate-200 hover:bg-white/5">
            <i class="fa-solid fa-arrow-left mr-1"></i> Danh sách đặt phòng
        </a>
    </div>

    @if(session('success'))
        <div class="mb-6 p-4 rounded-2xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-300 text-sm flex items-center gap-3">
            <i class="fa-solid fa-circle-check"></i><span class="font-medium">{{ session('success') }}</span>
        </div>
    @endif

    @if(session('error'))
        <div class="mb-6 p-4 rounded-2xl bg-red-500/10 border border-red-500/20 text-red-300 text-sm flex items-center gap-3">
            <i class="fa-solid fa-triangle-exclamation"></i><span class="font-medium">{{ session('error') }}</span>
        </div>
    @endif

    {{-- TRẠNG THÁI (bước 7) --}}
    <div class="luxury-card rounded-3xl p-6 mb-6 flex flex-col md:flex-row md:items-center gap-4">
        <span class="text-sm font-bold px-4 py-2 rounded-xl border self-start {{ $statusColor }}">
            {{ $booking->displayStatusLabel() }}
        </span>
        <p class="text-slate-300 text-sm">{{ $status?->guestHint() }}</p>
        <p class="md:ml-auto text-xs text-slate-500 whitespace-nowrap">
            Cập nhật lúc {{ $booking->updated_at?->format('H:i d/m/Y') }}
        </p>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">

        {{-- PHÒNG & LƯU TRÚ --}}
        <section class="luxury-card rounded-3xl p-6">
            <h2 class="text-sm uppercase tracking-wider text-white font-bold mb-5">Phòng &amp; thời gian lưu trú</h2>
            <dl class="grid grid-cols-2 gap-5 text-sm">
                <div class="col-span-2">
                    <dt class="text-xs uppercase tracking-wider text-slate-400 mb-1">Phòng</dt>
                    <dd class="text-white font-semibold text-base">
                        @if($booking->room)
                            <a href="{{ route('rooms.show', $booking->room) }}" class="hover:text-emerald-300">{{ $booking->room->room_name }}</a>
                            <span class="text-slate-400 font-normal">({{ $booking->room->room_code }})</span>
                        @else
                            Phòng không còn tồn tại
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wider text-slate-400 mb-1">Nhận phòng</dt>
                    <dd class="text-white font-semibold">{{ $booking->check_in_date?->format('d/m/Y') }}</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wider text-slate-400 mb-1">Trả phòng</dt>
                    <dd class="text-white font-semibold">{{ $booking->check_out_date?->format('d/m/Y') }}</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wider text-slate-400 mb-1">Số đêm</dt>
                    <dd class="text-white font-semibold">{{ $booking->nights() }} đêm</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wider text-slate-400 mb-1">Số khách</dt>
                    <dd class="text-white font-semibold">{{ $booking->guest_count }} người</dd>
                </div>
                <div class="col-span-2">
                    <dt class="text-xs uppercase tracking-wider text-slate-400 mb-1">Thời điểm đặt</dt>
                    <dd class="text-white font-semibold">
                        {{ $booking->booked_at?->format('H:i d/m/Y') }}
                        <span class="text-slate-400 font-normal">· {{ $booking->isWalkIn() ? 'Đặt qua lễ tân' : 'Đặt trên website' }}</span>
                    </dd>
                </div>
            </dl>
        </section>

        {{-- THÔNG TIN KHÁCH --}}
        <section class="luxury-card rounded-3xl p-6">
            <h2 class="text-sm uppercase tracking-wider text-white font-bold mb-5">Thông tin khách hàng</h2>
            <dl class="grid gap-5 text-sm">
                <div>
                    <dt class="text-xs uppercase tracking-wider text-slate-400 mb-1">Người liên hệ</dt>
                    <dd class="text-white font-semibold">{{ $booking->contact_name }}</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wider text-slate-400 mb-1">Số điện thoại</dt>
                    <dd class="text-white font-semibold">{{ $booking->contact_phone }}</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wider text-slate-400 mb-1">Email</dt>
                    <dd class="text-white font-semibold">{{ $booking->contact_email ?: '—' }}</dd>
                </div>
                @if($booking->note)
                    <div>
                        <dt class="text-xs uppercase tracking-wider text-slate-400 mb-1">Ghi chú</dt>
                        <dd class="text-slate-200">{{ $booking->note }}</dd>
                    </div>
                @endif
            </dl>
        </section>

        {{-- CHI PHÍ --}}
        <section class="luxury-card rounded-3xl p-6">
            <h2 class="text-sm uppercase tracking-wider text-white font-bold mb-5">Chi phí</h2>
            <div class="space-y-3 text-sm">
                <div class="flex justify-between">
                    <span class="text-slate-400">{{ number_format($booking->room_price) }} VND x {{ $booking->nights() }} đêm</span>
                    <strong class="text-white">{{ number_format($booking->total_price) }} VND</strong>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-400">Tiền đặt cọc ({{ $depositPercent }}%)</span>
                    <strong class="text-emerald-400">{{ number_format($booking->deposit_amount) }} VND</strong>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-400">Còn lại (thanh toán khi trả phòng)</span>
                    <strong class="text-white">{{ number_format($booking->remainingAmount()) }} VND</strong>
                </div>
                @if((float) $booking->extra_charges_total > 0)
                    <div class="flex justify-between">
                        <span class="text-slate-400">Dịch vụ phát sinh</span>
                        <strong class="text-white">{{ number_format((float) $booking->extra_charges_total) }} VND</strong>
                    </div>
                @endif
                <div class="flex justify-between items-end border-t border-white/10 pt-4">
                    <span class="font-semibold text-slate-200">Tổng cộng</span>
                    <span class="text-2xl font-black text-emerald-400">{{ number_format($booking->grandTotal()) }} VND</span>
                </div>
                @if(in_array($booking->status, ['checked_in', 'checked_out', 'completed'], true))
                    <a href="{{ route('guest.bookings.invoice', $booking) }}" target="_blank" class="inline-block text-emerald-300 hover:underline">
                        {{ $booking->status === 'checked_in' ? 'Xem hóa đơn tạm tính' : 'Xem / in hóa đơn' }}
                    </a>
                @endif
                {{-- UC10 - QĐ08: số khách đã trả và còn phải trả --}}
                <div class="flex justify-between">
                    <span class="text-slate-400">Bạn đã thanh toán</span>
                    <strong class="text-emerald-300">{{ number_format($booking->paidAmount()) }} VND</strong>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-400">Còn phải thanh toán</span>
                    <strong class="text-white">{{ number_format($booking->remainingToPay()) }} VND</strong>
                </div>
            </div>
        </section>

        {{-- THANH TOÁN --}}
        <section class="luxury-card rounded-3xl p-6">
            <h2 class="text-sm uppercase tracking-wider text-white font-bold mb-5">Thanh toán</h2>
            @forelse($booking->payments as $payment)
                <article class="mb-3 rounded-2xl border border-white/10 bg-slate-900/40 p-4 text-sm">
                    <div class="flex justify-between gap-3 mb-2">
                        <p class="font-semibold text-white">{{ $payment->displayTypeLabel() }}</p>
                        <span class="text-xs font-bold text-slate-300">{{ $payment->displayStatusLabel() }}</span>
                    </div>
                    <p class="text-slate-400">Số tiền: <span class="text-white">{{ number_format($payment->deposit_amount) }} VND</span></p>
                    <p class="text-slate-400">Phương thức: <span class="text-white">{{ $payment->displayMethodLabel() }}</span></p>
                    @if($payment->deposit_deadline && ! $payment->isPaid())
                        <p class="text-slate-400">Hạn chót: <span class="text-white">{{ $payment->deposit_deadline->format('H:i d/m/Y') }}</span></p>
                    @endif
                    @if($payment->proof_image)
                        <a href="{{ route('files.payment-proof', $payment) }}" target="_blank" class="mt-2 inline-block text-emerald-300 hover:underline">Xem minh chứng</a>
                    @endif
                    @if($payment->type === 'deposit')
                        <a href="{{ route('guest.payments.show', $payment) }}"
                           class="mt-3 inline-block rounded-xl bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-500">
                            Xem / cập nhật thanh toán
                        </a>
                    @endif
                </article>
            @empty
                <p class="text-sm text-slate-400">Chưa có giao dịch thanh toán. Khoản cọc sẽ xuất hiện sau khi khách sạn xác nhận đơn.</p>
            @endforelse
        </section>
    </div>

    {{-- THÔNG TIN HUỶ --}}
    @if($booking->cancellation)
        <section class="luxury-card rounded-3xl p-6 mt-6 text-sm">
            <h2 class="text-sm uppercase tracking-wider text-red-300 font-bold mb-3">Thông tin huỷ</h2>
            <p class="text-slate-300">Huỷ lúc {{ $booking->cancellation->cancelled_at?->format('H:i d/m/Y') }}
                bởi {{ match ($booking->cancellation->cancelled_by_type) { 'host' => 'khách sạn', 'system' => 'hệ thống (tự động)', default => 'bạn' } }}.</p>
            @if($booking->cancellation->reason)
                <p class="text-slate-300 mt-1">Lý do: {{ $booking->cancellation->reason }}</p>
            @endif
            @php $cancellation = $booking->cancellation; @endphp
            @if((float) $cancellation->refund_amount > 0 || (float) $cancellation->forfeited_amount > 0)
                {{-- UC12: khách theo dõi được số được hoàn / đã hoàn --}}
                <p class="text-slate-300 mt-2">
                    Hoàn tiền: <strong class="text-white">{{ $cancellation->refundStatusLabel() }}</strong>
                    · được hoàn {{ number_format((float) $cancellation->refund_amount, 0, ',', '.') }} VND
                    · đã hoàn {{ number_format($cancellation->refundedAmount(), 0, ',', '.') }} VND
                    @if((float) $cancellation->forfeited_amount > 0)
                        · khách sạn giữ lại {{ number_format((float) $cancellation->forfeited_amount, 0, ',', '.') }} VND theo chính sách
                    @endif
                </p>
            @endif
            @if($cancellation->awaitsGuestBankInfo() && $cancellation->refundedAmount() <= 0)
                {{-- Phiếu do khách sạn / hệ thống huỷ: khách bổ sung tài khoản để nhận lại tiền --}}
                <form method="POST" action="{{ route('guest.bookings.refund-bank', $booking) }}" class="mt-4 grid gap-3 sm:grid-cols-3">
                    @csrf
                    <p class="sm:col-span-3 text-amber-300">Vui lòng cung cấp tài khoản để khách sạn hoàn lại {{ number_format((float) $cancellation->refund_amount, 0, ',', '.') }} VND.</p>
                    @foreach(['bank_name' => 'Ngân hàng (vd. Vietcombank)', 'bank_account_number' => 'Số tài khoản', 'bank_account_name' => 'Tên chủ tài khoản'] as $field => $placeholder)
                        <div>
                            <input type="text" name="{{ $field }}" value="{{ old($field) }}" placeholder="{{ $placeholder }}" required
                                class="w-full rounded-xl bg-slate-900/60 border border-slate-600 px-3 py-2 text-white">
                            @error($field)<p class="mt-1 text-xs text-rose-300">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                    <button type="submit" class="sm:col-span-3 rounded-xl bg-emerald-500 px-4 py-2 font-semibold text-slate-950 hover:bg-emerald-400">Gửi thông tin nhận hoàn tiền</button>
                </form>
            @elseif($cancellation->bank_account_number && ! $cancellation->refund_completed && (float) $cancellation->refund_amount > 0)
                <p class="text-slate-400 mt-2">Tài khoản nhận hoàn tiền: {{ $cancellation->bank_name }} · ****{{ substr($cancellation->bank_account_number, -4) }}</p>
            @endif
            <a href="{{ route('guest.bookings.index') }}" class="mt-3 inline-block text-emerald-300 hover:underline">Xem tình trạng hoàn cọc trong danh sách đặt phòng</a>
        </section>
    @endif

    {{-- ĐÁNH GIÁ --}}
    @if($booking->canBeReviewed() && $booking->room)
        @php
            $review = $booking->review;
            $currentRating = (int) old('rating', $review?->rating ?? 0);
        @endphp

        <section id="review" class="luxury-card rounded-3xl p-6 mt-6">
            <h2 class="mb-1 text-xl font-semibold text-white">
                {{ $review ? 'Đánh giá của bạn' : 'Đánh giá kỳ nghỉ' }}
            </h2>
            <p class="mb-5 text-sm text-slate-400">
                Chia sẻ trải nghiệm của bạn tại phòng {{ $booking->room->room_name }}.
                @if($review?->is_hidden)
                    <span class="font-semibold text-amber-400">Đánh giá này đang bị khách sạn ẩn khỏi trang phòng.</span>
                @endif
            </p>

            <form method="POST" action="{{ route('guest.bookings.review', $booking) }}" class="space-y-4">
                @csrf

                <fieldset>
                    <legend class="mb-2 text-sm font-semibold text-slate-200">Số sao</legend>
                    <div class="flex flex-row-reverse justify-end gap-1" id="star-rating">
                        @for($star = 5; $star >= 1; $star--)
                            <input type="radio" id="rating-{{ $star }}" name="rating" value="{{ $star }}" class="peer sr-only" @checked($currentRating === $star) required>
                            <label for="rating-{{ $star }}" title="{{ $star }} sao"
                                class="cursor-pointer text-3xl text-slate-600 transition hover:text-amber-400 peer-hover:text-amber-400 peer-checked:text-amber-400">★</label>
                        @endfor
                    </div>
                    @error('rating') <p class="field-error">{{ $message }}</p> @enderror
                </fieldset>

                <div>
                    <label for="comment" class="mb-2 block text-sm font-semibold text-slate-200">Nhận xét (không bắt buộc)</label>
                    <textarea id="comment" name="comment" rows="4" maxlength="1000"
                        class="glass-input w-full rounded-2xl px-4 py-3 text-sm"
                        placeholder="Phòng sạch sẽ, nhân viên thân thiện...">{{ old('comment', $review?->comment) }}</textarea>
                    @error('comment') <p class="field-error">{{ $message }}</p> @enderror
                </div>

                <button type="submit" class="rounded-xl bg-emerald-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-emerald-500">
                    {{ $review ? 'Cập nhật đánh giá' : 'Gửi đánh giá' }}
                </button>
            </form>
        </section>
    @endif
</div>

@include('partials.booking-live-update', [
    'statusUrl' => route('guest.bookings.status', $booking),
    'liveVersion' => $liveVersion,
])
@endsection
