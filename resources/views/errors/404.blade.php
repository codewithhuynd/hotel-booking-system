{{-- Không tìm thấy trang / dữ liệu (vd. UC10-A1: mở link một đặt phòng không tồn tại). --}}
@extends('errors.layout')

@section('code', '404')
@section('title', 'Không tìm thấy thông tin')
@section('message', 'Trang hoặc dữ liệu bạn tìm (ví dụ một đặt phòng) không tồn tại hoặc đã bị xoá.')

@section('actions')
    <a href="javascript:history.back()" class="primary">Quay lại</a>
    <a href="{{ url('/') }}">Về trang chủ</a>
@endsection
