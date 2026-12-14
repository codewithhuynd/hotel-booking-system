@extends('layouts.guest')

@section('title')
Đặt phòng - {{ $room->room_name }}
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/pages/guest-bookings-create.css') }}">
@endpush

@section('content')
<!-- MAIN -->

<div class="main-wrapper">

    <div class="booking-grid">

        <!-- LEFT -->

        <div>

            <div class="luxury-card sidebar-card">

                <div class="room-preview">

                    @php
                        $previewImg = $room->mainImage ?? $room->images->first();
                    @endphp

                    @if($previewImg)

                    <img src="{{ asset('storage/' . $previewImg->image_path) }}"
                        alt="{{ $room->room_name }}">

                    @endif

                    <div class="room-overlay"></div>

                    <div class="floating-price">

                        <p>Giá mỗi đêm</p>

                        <p>{{ number_format($room->price) }} VND</p>

                    </div>

                </div>

                <div class="p-7">

                    <div class="section-tag">
                        <span></span>
                        Resort bạn đã chọn
                    </div>

                    <h2 class="font-serif-luxury text-4xl text-slate-900 font-bold mb-3">
                        {{ $room->room_name }}
                    </h2>

                    <div class="flex flex-wrap gap-2 mb-6">

                        <div class="px-3 py-2 rounded-xl bg-slate-100 text-slate-700 text-xs font-bold">
                            Mã: {{ $room->room_code }}
                        </div>

                        <div class="px-3 py-2 rounded-xl bg-emerald-100 text-emerald-700 text-xs font-bold">
                            {{ $room->capacity }} khách
                        </div>

                    </div>

                    <div class="space-y-3">

                        <div class="meta-box">

                            <span class="text-slate-500 text-sm">
                                Trạng thái
                            </span>

                            <strong class="text-emerald-600">
                                {{ \App\Enums\RoomStatus::tryFrom($room->status)?->label() }}
                            </strong>

                        </div>

                        <div class="meta-box">

                            <span class="text-slate-500 text-sm">
                                Loại phòng
                            </span>

                            <strong class="text-slate-800">
                                Luxury Resort
                            </strong>

                        </div>

                    </div>

                    <div class="estimate-box">

                        <p class="text-xs uppercase tracking-[0.2em] text-slate-400 font-bold mb-3">
                            Ước tính chi phí
                        </p>

                        <div class="flex items-end justify-between gap-4">

                            <div>

                                <p id="estimator-nights"
                                    class="text-sm text-slate-500 font-medium">
                                    Chưa chọn ngày
                                </p>

                            </div>

                            <div class="estimate-total"
                                id="estimator-total">

                                0 VND

                            </div>

                        </div>

                        {{-- QĐ06: tiền cọc theo tỷ lệ khách sạn cấu hình --}}
                        <p class="mt-3 text-sm text-slate-500">
                            Tiền cọc ({{ rtrim(rtrim(number_format($depositPercent, 2), '0'), '.') }}%):
                            <strong id="estimator-deposit" class="text-slate-800">0 VND</strong>
                        </p>

                    </div>

                </div>

            </div>

        </div>

        <!-- RIGHT -->

        <div>

            <div class="luxury-card form-card">

                <div class="section-tag">
                    <span></span>
                    Đăng ký kỳ nghỉ dưỡng
                </div>

                <h1 class="font-serif-luxury form-title">
                    Booking Form
                </h1>

                {{-- A4, A5, A7: lỗi về phòng / hệ thống (không gắn với ô nhập nào) --}}
                @error('room')
                <div class="mb-6 rounded-3xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">
                    <i class="fa-solid fa-circle-xmark mr-2"></i>
                    {{ $message }}
                    <a href="{{ route('rooms.index', ['check_in' => old('check_in_date', $checkIn), 'check_out' => old('check_out_date', $checkOut)]) }}"
                       class="block mt-2 font-semibold underline">Tìm phòng khác còn trống</a>
                </div>
                @enderror

                @if($errors->any() && ! $errors->has('room'))

                <div class="mb-6 rounded-3xl border border-amber-200 bg-amber-50/80 p-4 text-sm text-amber-800">
                    <i class="fa-solid fa-circle-info mr-2"></i>
                    Vui lòng kiểm tra lại các thông tin bắt buộc bên dưới.
                </div>

                @endif

                <form method="POST"
                    action="{{ route('guest.bookings.store', $room) }}">

                    @csrf

                    <div class="grid md:grid-cols-2 gap-6">

                        <div class="input-group">

                            <label class="input-label">
                                Ngày nhận phòng
                            </label>

                            <input type="date"
                                id="check_in_date"
                                name="check_in_date"
                                min="{{ now()->toDateString() }}"
                                value="{{ old('check_in_date', $checkIn ?? '') }}"
                                class="glass-input @error('check_in_date') border-red-500 ring-1 ring-red-200 @enderror"
                                required>

                            @error('check_in_date')
                            <p class="mt-2 text-sm text-red-500 flex items-center gap-1">
                                <i class="fa-solid fa-circle-exclamation"></i>
                                {{ $message }}
                            </p>
                            @enderror

                        </div>

                        <div class="input-group">

                            <label class="input-label">
                                Ngày trả phòng
                            </label>

                            <input type="date"
                                id="check_out_date"
                                name="check_out_date"
                                value="{{ old('check_out_date', $checkOut ?? '') }}"
                                class="glass-input @error('check_out_date') border-red-500 ring-1 ring-red-200 @enderror"
                                required>

                            @error('check_out_date')
                            <p class="mt-2 text-sm text-red-500 flex items-center gap-1">
                                <i class="fa-solid fa-circle-exclamation"></i>
                                {{ $message }}
                            </p>
                            @enderror

                        </div>

                    </div>

                    <div class="grid md:grid-cols-2 gap-6">

                        <div class="input-group">

                            <label class="input-label">
                                Số lượng khách
                            </label>

                            <input type="number"
                                name="guest_count"
                                min="1"
                                max="{{ $room->capacity }}"
                                value="{{ old('guest_count', request('guests')) }}"
                                placeholder="Tối đa {{ $room->capacity }} khách"
                                class="glass-input @error('guest_count') border-red-500 ring-1 ring-red-200 @enderror"
                                required>

                            @error('guest_count')
                            <p class="mt-2 text-sm text-red-500 flex items-center gap-1">
                                <i class="fa-solid fa-circle-exclamation"></i>
                                {{ $message }}
                            </p>
                            @enderror

                        </div>

                        <div class="input-group">

                            <label class="input-label">
                                Người liên hệ
                            </label>

                            <input type="text"
                                name="contact_name"
                                value="{{ old('contact_name', Auth::user()->full_name) }}"
                                class="glass-input @error('contact_name') border-red-500 ring-1 ring-red-200 @enderror"
                                required>

                            @error('contact_name')
                            <p class="mt-2 text-sm text-red-500 flex items-center gap-1">
                                <i class="fa-solid fa-circle-exclamation"></i>
                                {{ $message }}
                            </p>
                            @enderror

                        </div>

                    </div>

                    <div class="grid md:grid-cols-2 gap-6">

                        <div class="input-group">

                            <label class="input-label">
                                Số điện thoại
                            </label>

                            <input type="text"
                                name="contact_phone"
                                value="{{ old('contact_phone', Auth::user()->phone) }}"
                                placeholder="Nhập số điện thoại"
                                class="glass-input @error('contact_phone') border-red-500 ring-1 ring-red-200 @enderror"
                                required>

                            @error('contact_phone')
                            <p class="mt-2 text-sm text-red-500 flex items-center gap-1">
                                <i class="fa-solid fa-circle-exclamation"></i>
                                {{ $message }}
                            </p>
                            @enderror

                        </div>

                        <div class="input-group">

                            <label class="input-label">
                                Email liên hệ
                            </label>

                            <input type="email"
                                name="contact_email"
                                value="{{ old('contact_email', Auth::user()->email) }}"
                                class="glass-input @error('contact_email') border-red-500 ring-1 ring-red-200 @enderror">

                            @error('contact_email')
                            <p class="mt-2 text-sm text-red-500 flex items-center gap-1">
                                <i class="fa-solid fa-circle-exclamation"></i>
                                {{ $message }}
                            </p>
                            @enderror

                        </div>

                    </div>

                    <div class="input-group">

                        <label class="input-label">
                            Ghi chú đặc biệt
                        </label>

                        <textarea name="note"
                            class="glass-input @error('note') border-red-500 ring-1 ring-red-200 @enderror"
                            placeholder="Yêu cầu đặc biệt, giờ check-in, giường phụ...">{{ old('note') }}</textarea>

                        @error('note')
                        <p class="mt-2 text-sm text-red-500 flex items-center gap-1">
                            <i class="fa-solid fa-circle-exclamation"></i>
                            {{ $message }}
                        </p>
                        @enderror

                    </div>

                    <div class="pt-4 border-t border-slate-200 flex flex-col sm:flex-row gap-4 justify-between">

                        <a href="{{ route('rooms.show', $room) }}"
                            class="h-[58px] px-8 rounded-2xl border border-slate-200 bg-white hover:bg-slate-50 flex items-center justify-center gap-2 font-semibold text-slate-700 transition">

                            <i class="fa-solid fa-arrow-left"></i>

                            Quay lại

                        </a>

                        {{-- Bước 4: chưa tạo đơn ngay, chuyển sang trang xem lại chi phí (bước 8). --}}
                        <button type="submit"
                            name="action"
                            value="review"
                            class="submit-btn btn-shimmer">

                            Tiếp tục: xem lại đặt phòng

                            <i class="fa-solid fa-arrow-right ml-2"></i>

                        </button>

                    </div>

                </form>

            </div>

        </div>

    </div>

</div>

<script>

    document.addEventListener('DOMContentLoaded', function () {

        const checkInInput = document.getElementById('check_in_date');
        const checkOutInput = document.getElementById('check_out_date');

        const estimatorNights = document.getElementById('estimator-nights');
        const estimatorTotal = document.getElementById('estimator-total');
        const estimatorDeposit = document.getElementById('estimator-deposit');
        const depositPercent = {{ $depositPercent }};

        const roomPrice = {{ $room->price }};

        function formatCurrency(number) {
            return new Intl.NumberFormat('vi-VN').format(number) + ' VND';
        }

        function calculateEstimate() {

            const checkIn = new Date(checkInInput.value);
            const checkOut = new Date(checkOutInput.value);

            if (
                checkInInput.value &&
                checkOutInput.value &&
                checkOut > checkIn
            ) {

                const diffTime = Math.abs(checkOut - checkIn);

                const nights = Math.ceil(
                    diffTime / (1000 * 60 * 60 * 24)
                );

                const total = nights * roomPrice;

                estimatorNights.innerHTML =
                    `<span class="text-emerald-600 font-bold">${nights} đêm</span> nghỉ dưỡng`;

                estimatorTotal.innerText =
                    formatCurrency(total);

                estimatorDeposit.innerText =
                    formatCurrency(Math.round(total * depositPercent / 100));

            } else {

                estimatorNights.innerText =
                    'Chưa chọn ngày';

                estimatorTotal.innerText =
                    '0 VND';

                estimatorDeposit.innerText = '0 VND';
            }
        }

        checkInInput.addEventListener('change', calculateEstimate);
        checkOutInput.addEventListener('change', calculateEstimate);

        calculateEstimate(); // Ngày đã điền sẵn (từ trang tìm phòng) thì tính luôn.

    });

</script>
@endsection
