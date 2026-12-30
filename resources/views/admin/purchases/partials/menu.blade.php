{{-- The pages of buying and stock: the same keys, in the same place, on each of them --}}
@php
    $pages = [
        ['admin.purchases.index', 'ক্রয় বিল', []],
        ['admin.purchases.ledger', 'খতিয়ান', []],
        ['admin.purchases.payments', 'পরিশোধ', []],
        ['admin.purchases.raw.index', 'কাঁচামাল', []],
        ['admin.purchases.items.stock', 'পণ্য স্টক', ['admin.purchases.stationery', 'admin.purchases.electronics', 'admin.purchases.appliance', 'admin.purchases.grocery']],
        ['admin.production.index', 'বই উৎপাদন', []],
        ['admin.purchases.monthly-report', 'মাসিক হিসাব', []],
    ];
@endphp
@once
    @push('styles')<link rel="stylesheet" href="{{ asset('css/purchase-menu.css') }}?v={{ @filemtime(public_path('css/purchase-menu.css')) ?: 1 }}">@endpush
@endonce
<nav class="pm no-print d-print-none" aria-label="ক্রয় ও মজুদের পাতা">
    @foreach($pages as [$to, $name, $also])
        @if(\App\Http\Middleware\RoleMiddleware::canOpen(auth()->user(), $to))
            @php $on = request()->routeIs($to, ...$also); @endphp
            <a href="{{ route($to) }}" class="btn {{ $on ? 'btn-primary active' : 'btn-light' }}" @if($on) aria-current="page" @endif>{{ $name }}</a>
        @endif
    @endforeach
</nav>
