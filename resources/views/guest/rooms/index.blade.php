@extends('layouts.guest')

@section('title', 'Danh Sách Phòng Nghỉ')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/pages/guest-rooms-index.css') }}">
@endpush

@section('content')
<!-- CONTENT -->

<div class="max-w-7xl mx-auto px-4 md:px-8">

    <!-- HEADER -->

    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-10">

        <div>

            <div class="flex items-center gap-2 mb-2">

                <span class="h-px w-6 bg-emerald-500"></span>

                <span class="text-xs uppercase tracking-[0.25em] text-emerald-400 font-semibold">
                    Tuyệt tác không gian
                </span>

            </div>

            <h1 class="font-serif-luxury text-4xl md:text-5xl text-white font-semibold">
                Danh Sách Phòng Nghỉ
            </h1>

        </div>

    </div>

    <!-- SEARCH -->

    <div class="search-box luxury-card rounded-[32px] p-6 md:p-8 mb-12">

        <div class="search-head mb-8">

            <div>

                <span class="search-subtitle">
                    Tìm kiếm nhanh
                </span>

                <h2 class="search-title">
                    Tìm phòng phù hợp
                </h2>

            </div>

        </div>

        <form method="GET" action="{{ route('rooms.index') }}">

            <div class="search-grid">

                <div class="field">
                    <label>Ngày nhận phòng</label>
                    <input type="date" name="check_in" value="{{ request('check_in') }}">
                </div>

                <div class="field">
                    <label>Ngày trả phòng</label>
                    <input type="date" name="check_out" value="{{ request('check_out') }}">
                </div>

                <!-- Keyword -->

                <div class="field">

                    <label>
                        <i class="fa-solid fa-bed"></i>
                        Tên phòng
                    </label>

                    <input
                        type="text"
                        name="keyword"
                        placeholder="Ví dụ: Deluxe Room..."
                        value="{{ request('keyword') }}">

                </div>

                <!-- Price -->

                <div class="field">

                    <label>
                        <i class="fa-solid fa-money-bill-wave"></i>
                        Giá phòng
                    </label>

                    <select name="price">

                        <option value="">
                            Tất cả mức giá
                        </option>

                        <option
                            value="low"
                            {{ request('price') == 'low' ? 'selected' : '' }}>
                            Dưới 500k
                        </option>

                        <option
                            value="medium"
                            {{ request('price') == 'medium' ? 'selected' : '' }}>
                            500k - 1 triệu
                        </option>

                        <option
                            value="high"
                            {{ request('price') == 'high' ? 'selected' : '' }}>
                            Trên 1 triệu
                        </option>

                    </select>

                </div>

                <!-- Capacity -->

                <div class="field">

                    <label>
                        <i class="fa-solid fa-user-group"></i>
                        Sức chứa
                    </label>

                    <select name="capacity">

                        <option value="">
                            Tất cả sức chứa
                        </option>

                        <option
                            value="1"
                            {{ request('capacity') == '1' ? 'selected' : '' }}>
                            1 người
                        </option>

                        <option
                            value="2"
                            {{ request('capacity') == '2' ? 'selected' : '' }}>
                            2 người
                        </option>

                        <option
                            value="4"
                            {{ request('capacity') == '4' ? 'selected' : '' }}>
                            4+ người
                        </option>

                    </select>

                </div>

                <!-- Status -->

                <div class="field">

                    <label>
                        <i class="fa-solid fa-circle-check"></i>
                        Trạng thái
                    </label>

                    <select name="status">

                        <option value="">
                            Tất cả
                        </option>

                        <option
                            value="available"
                            {{ request('status') == 'available' ? 'selected' : '' }}>
                            Còn trống
                        </option>

                    </select>

                </div>

                <!-- Sort Price -->

                <div class="field">

                    <label>
                        <i class="fa-solid fa-arrow-up-wide-short"></i>
                        Sắp xếp giá
                    </label>

                    <select name="sort_price">

                        <option value="">
                            Mặc định
                        </option>

                        <option
                            value="asc"
                            {{ request('sort_price') == 'asc' ? 'selected' : '' }}>
                            Giá thấp → cao
                        </option>

                        <option
                            value="desc"
                            {{ request('sort_price') == 'desc' ? 'selected' : '' }}>
                            Giá cao → thấp
                        </option>

                    </select>

                </div>

                <!-- Sort Time -->

                <div class="field">

                    <label>
                        <i class="fa-solid fa-clock"></i>
                        Sắp xếp
                    </label>

                    <select name="sort_time">

                        <option
                            value="latest"
                            {{ request('sort_time') == 'latest' ? 'selected' : '' }}>
                            Mới nhất
                        </option>

                        <option
                            value="oldest"
                            {{ request('sort_time') == 'oldest' ? 'selected' : '' }}>
                            Cũ nhất
                        </option>

                    </select>

                </div>

                <!-- Button -->

                <div class="field search-btn-wrap">

                    <label>&nbsp;</label>

                    <button
                        type="submit"
                        class="search-btn">

                        <i class="fa-solid fa-magnifying-glass"></i>
                        Tìm kiếm

                    </button>

                </div>

            </div>

        </form>

    </div>

    <!-- ROOM LIST -->

    @php
    $roomImages = $rooms->mapWithKeys(function ($room) {
    return [
    $room->id => $room->images->pluck('image_path')->values()
    ];
    });
    @endphp

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-8">

        @forelse($rooms as $room)

        <div class="luxury-card rounded-3xl overflow-hidden p-5 flex flex-col justify-between group">

            <div>

                <div class="room-slider">

                    @php
                    $mainImage = $room->mainImage ?? $room->images->first();
                    @endphp

                    @if($mainImage)

                    <img
                        src="{{ asset('storage/'.$mainImage->image_path) }}"
                        class="room-image slide-{{ $room->id }}"
                        alt="{{ $room->room_name }}">

                    @endif

                </div>

                <div class="px-2">

                    <div class="flex items-center justify-between mb-3">

                        <span class="text-xs uppercase font-semibold tracking-wider text-slate-400 bg-slate-900/60 px-3 py-1.5 rounded-lg border border-slate-800/40">
                            Mã: {{ $room->room_code }}
                        </span>

                        <span class="text-xs font-semibold px-3 py-1.5 rounded-full border border-emerald-500/20 text-emerald-400 bg-emerald-500/10">
                            {{ ucfirst($room->status) }}
                        </span>

                    </div>

                    <h3 class="font-serif-luxury text-2xl text-white font-medium mb-3 group-hover:text-emerald-400 transition-colors duration-300">

                        {{ $room->room_name }}

                    </h3>

                    <div class="space-y-2 border-t border-slate-800/60 pt-4 mb-5">

                        <div class="flex justify-between items-center text-xs">

                            <span class="text-slate-400">
                                Giá phòng
                            </span>

                            <span class="text-emerald-400 font-bold text-sm">

                                {{ number_format($room->price) }} VND

                            </span>

                        </div>

                        <div class="flex justify-between items-center text-xs">

                            <span class="text-slate-400">
                                Sức chứa
                            </span>

                            <span class="text-slate-200 font-medium">

                                {{ $room->capacity }} khách

                            </span>

                        </div>

                    </div>

                </div>

            </div>

            <div class="px-2 pt-2">

                <a href="{{ route('rooms.show', ['room' => $room, 'check_in' => request('check_in'), 'check_out' => request('check_out')]) }}"
                    class="block w-full border border-slate-700 group-hover:border-emerald-500/40 bg-slate-950/40 hover:bg-emerald-600 text-slate-300 hover:text-white text-center font-semibold py-3.5 px-6 rounded-2xl transition-all duration-300 text-sm">

                    Xem Chi Tiết

                </a>

                <a href="{{ route('guest.bookings.create', ['room' => $room, 'check_in' => request('check_in'), 'check_out' => request('check_out')]) }}"
                    class="block w-full mt-2 text-center font-semibold py-3 px-6 rounded-2xl bg-emerald-600 hover:bg-emerald-500 text-white">
                    Đặt phòng
                </a>

            </div>

        </div>

        @empty

        <div class="col-span-full py-16 text-center">

            <h3 class="font-serif-luxury text-2xl text-white font-semibold mb-2">

                Không tìm thấy phòng phù hợp

            </h3>

        </div>

        @endforelse

    </div>

    <!-- PAGINATION -->

    @if($rooms->hasPages())

    <div class="mt-16 flex justify-center">

        {{ $rooms->links() }}

    </div>

    @endif

</div>

<!-- SCRIPT -->

<script>
    const roomImages = @json($roomImages);

    const sliders = {};

    function changeSlide(roomId, direction) {

        const images = roomImages[roomId];

        if (!images || images.length === 0) return;

        if (!sliders[roomId]) sliders[roomId] = 0;

        sliders[roomId] += direction;

        if (sliders[roomId] >= images.length) sliders[roomId] = 0;

        if (sliders[roomId] < 0) sliders[roomId] = images.length - 1;

        const img = document.querySelector('.slide-' + roomId);

        if (img) {

            img.src = '/storage/' + images[sliders[roomId]];

        }
    }
</script>
@endsection
