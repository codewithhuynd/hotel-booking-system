{{--
    Ảnh đại diện tròn. Chưa có ảnh thì hiện chữ cái đầu của tên.
    Dùng: @include('partials.user-avatar', ['user' => $user, 'size' => 40])
    Viết style trực tiếp để dùng được ở cả trang dùng Tailwind lẫn trang dùng CSS thường.
--}}
@php($size = $size ?? 40)
@if($user->avatarUrl())
    <img src="{{ $user->avatarUrl() }}" alt="Ảnh đại diện của {{ $user->full_name }}"
         style="width:{{ $size }}px;height:{{ $size }}px;border-radius:9999px;object-fit:cover;flex-shrink:0;border:1px solid rgba(255,255,255,.2);">
@else
    <span aria-hidden="true"
          style="width:{{ $size }}px;height:{{ $size }}px;border-radius:9999px;flex-shrink:0;display:inline-flex;align-items:center;justify-content:center;background:linear-gradient(135deg,#bfdbfe,#fff);color:#0f172a;font-weight:700;font-size:{{ round($size * 0.42) }}px;line-height:1;">
        {{ $user->initial() }}
    </span>
@endif
