{{-- Phần thanh toán: thu tiền theo đặt phòng (UC10), từng khoản cọc / thanh toán cuối (duyệt minh chứng), hoàn tiền (UC12). --}}
<div class="tabs" style="display:flex;gap:6px;border-bottom:1px solid #e2e8f0;margin-bottom:18px;">
    @foreach ([
        'host.payments.bookings' => ['Thu tiền theo đặt phòng', 'fa-cash-register'],
        'host.payments.index' => ['Khoản cọc & minh chứng chuyển khoản', 'fa-file-invoice-dollar'],
        'host.refunds.index' => ['Hoàn tiền', 'fa-rotate-left'],
    ] as $routeName => [$label, $icon])
        @php $active = request()->routeIs($routeName) || ($routeName === 'host.refunds.index' && request()->routeIs('host.refunds.*')); @endphp
        <a href="{{ route($routeName) }}"
           style="padding:10px 14px;text-decoration:none;font-weight:600;margin-bottom:-1px;border-bottom:2px solid {{ $active ? '#4f46e5' : 'transparent' }};color:{{ $active ? '#4f46e5' : '#64748b' }};">
            <i class="fa-solid {{ $icon }}"></i> {{ $label }}
        </a>
    @endforeach
</div>
