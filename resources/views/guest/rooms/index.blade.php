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

    <!-- SEARCH (form dùng chung với trang chủ) -->

    @include('partials.search-box', [
        'boxClass' => 'luxury-card rounded-[32px] p-6 md:p-8 mb-8',
        'headClass' => 'mb-8',
        'titleClass' => 'search-title',
    ])

    {{-- A1, A2, A3: tiêu chí tìm kiếm không hợp lệ --}}
    @if($errors->any())
        <div class="mb-8 rounded-2xl border border-red-500/30 bg-red-500/10 px-5 py-4 text-sm text-red-200">
            <p class="font-semibold mb-1"><i class="fa-solid fa-triangle-exclamation mr-1"></i> Tiêu chí tìm kiếm chưa hợp lệ</p>
            <ul class="list-disc pl-5 space-y-1">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- A6: lỗi hệ thống khi tìm --}}
    @if($searchFailed)
        <div class="mb-8 rounded-2xl border border-amber-500/30 bg-amber-500/10 px-5 py-4 text-sm text-amber-200">
            <i class="fa-solid fa-circle-exclamation mr-1"></i>
            Tìm kiếm thất bại do hệ thống đang gặp sự cố. Vui lòng bấm "Tìm kiếm" để thử lại sau ít phút.
        </div>
    @endif

    {{-- Bước 8: tóm tắt tiêu chí đang tìm --}}
    @if($checkIn && $checkOut && ! $searchFailed)
        <p class="mb-8 text-slate-300">
            <i class="fa-solid fa-calendar-check text-emerald-400 mr-1"></i>
            Có <strong class="text-white">{{ $rooms->total() }}</strong> phòng còn trống
            từ <strong class="text-white">{{ \Illuminate\Support\Carbon::parse($checkIn)->format('d/m/Y') }}</strong>
            đến <strong class="text-white">{{ \Illuminate\Support\Carbon::parse($checkOut)->format('d/m/Y') }}</strong>
            ({{ $nights }} đêm){{ request('guests') ? ', cho '.(int) request('guests').' khách' : '' }}.
        </p>
    @endif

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

                        {{-- Đã chọn ngày: mọi phòng trong danh sách đều trống cả khoảng ngày đó (QĐ05).
                             Chưa chọn ngày: hiện tình trạng lúc này bằng tiếng Việt. --}}
                        <span class="text-xs font-semibold px-3 py-1.5 rounded-full border border-emerald-500/20 text-emerald-400 bg-emerald-500/10">
                            {{ $checkIn ? 'Còn trống' : \App\Enums\RoomStatus::tryFrom($room->status)?->label() }}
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

                        @if($nights)
                            <div class="flex justify-between items-center text-xs">
                                <span class="text-slate-400">Tạm tính {{ $nights }} đêm</span>
                                <span class="text-white font-bold text-sm">{{ number_format($room->price * $nights) }} VND</span>
                            </div>
                        @endif

                    </div>

                </div>

            </div>

            <div class="px-2 pt-2">

                @php($searchParams = ['check_in' => $checkIn, 'check_out' => $checkOut, 'guests' => request('guests')])

                <a href="{{ route('rooms.show', ['room' => $room] + $searchParams) }}"
                    class="block w-full border border-slate-700 group-hover:border-emerald-500/40 bg-slate-950/40 hover:bg-emerald-600 text-slate-300 hover:text-white text-center font-semibold py-3.5 px-6 rounded-2xl transition-all duration-300 text-sm">

                    Xem Chi Tiết

                </a>

                {{-- Lễ tân / chủ khách sạn chỉ tra cứu phòng, không đặt bằng tài khoản nhân viên (trang đặt phòng chỉ dành cho khách). --}}
                @unless(auth()->user()?->isStaff())
                <a href="{{ route('guest.bookings.create', ['room' => $room] + $searchParams) }}"
                    class="block w-full mt-2 text-center font-semibold py-3 px-6 rounded-2xl bg-emerald-600 hover:bg-emerald-500 text-white">
                    Đặt phòng
                </a>
                @endunless

            </div>

        </div>

        @empty

        <div class="col-span-full py-16 text-center">

            <h3 class="font-serif-luxury text-2xl text-white font-semibold mb-2">

                Không tìm thấy phòng phù hợp

            </h3>

            @unless($searchFailed)
                <p class="text-slate-400">
                    Hãy thử đổi ngày nhận / trả phòng, giảm số lượng khách hoặc bỏ bớt bộ lọc.
                </p>
            @endunless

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
