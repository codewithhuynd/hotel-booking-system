{{-- UC02-A4 / QĐ02: tài khoản không có quyền truy cập chức năng được yêu cầu. --}}
@extends('errors.layout')

@section('code', '403')
@section('title', 'Bạn không đủ quyền truy cập')
{{-- Nếu code gọi abort(403, 'lý do') thì hiện lý do cụ thể đó (vd. UC08-A4: xem phiếu của người khác). --}}
@section('message', filled($exception?->getMessage()) && $exception->getMessage() !== 'This action is unauthorized.'
    ? $exception->getMessage()
    : 'Tài khoản của bạn không có quyền sử dụng chức năng này. Nếu cần, vui lòng liên hệ chủ khách sạn.')

@section('actions')
    @auth
        {{-- Đưa người dùng về đúng trang chính của vai trò mình. --}}
        <a href="{{ route(auth()->user()->homeRouteName()) }}" class="primary">Về trang của tôi</a>
    @else
        <a href="{{ route('login') }}" class="primary">Đăng nhập</a>
    @endauth
@endsection
