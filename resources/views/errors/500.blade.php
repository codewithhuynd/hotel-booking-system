{{-- Lỗi hệ thống bất ngờ. Chi tiết lỗi chỉ ghi trong storage/logs, không hiện cho người dùng. --}}
@extends('errors.layout')

@section('code', '500')
@section('title', 'Hệ thống đang gặp sự cố')
@section('message', 'Đã có lỗi xảy ra phía máy chủ. Vui lòng thử lại sau ít phút.')

@section('actions')
    {{-- UC08-A6: cho phép người dùng thử lại ngay. --}}
    <a href="javascript:location.reload()" class="primary">Thử lại</a>
    <a href="{{ url('/') }}">Về trang chủ</a>
@endsection
