@php
    $tabs = [
        'admin.inventory.index'     => 'স্টক',
        'admin.inventory.locations' => 'লোকেশন',
        'admin.inventory.transfers' => 'ট্রান্সফার',
        'admin.inventory.wastages'  => 'নষ্ট',
        'admin.inventory.alerts'    => 'সতর্কতা',
        'admin.inventory.logs'      => 'আনা-নেওয়ার খাতা',
    ];
@endphp
<nav class="iv-tabs d-print-none" aria-label="ইনভেন্টরি">
    @foreach ($tabs as $route => $label)
        <a href="{{ route($route) }}" class="iv-tab {{ request()->routeIs($route) || request()->routeIs($route . '.*') ? 'is-active' : '' }}">{{ $label }}</a>
    @endforeach
</nav>
