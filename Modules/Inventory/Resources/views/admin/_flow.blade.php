{{-- Fair-stall setup in three steps. $flow = ['location' => bool, 'stock' => bool, 'pos' => bool] (InventoryAdminController::stallFlow). --}}
@php
    $steps = [
        ['key' => 'location', 'title' => 'স্টলের লোকেশন', 'text' => 'ধরন: স্টল / শোরুম', 'href' => route('admin.inventory.locations'), 'cta' => 'লোকেশন'],
        ['key' => 'stock',    'title' => 'গুদাম থেকে বই পাঠান', 'text' => 'চালান বানিয়ে গ্রহণ', 'href' => route('admin.inventory.transfers'), 'cta' => 'ট্রান্সফার'],
        ['key' => 'pos',      'title' => 'POS-এ স্টল বাছুন', 'text' => 'রেজিস্টার খোলার সময়', 'href' => Route::has('admin.pos.index') ? route('admin.pos.index') : null, 'cta' => 'POS'],
    ];
    $next = collect($steps)->first(fn ($s) => empty($flow[$s['key']]))['key'] ?? null;
@endphp
<section class="iv-flow d-print-none" aria-label="মেলার স্টল চালুর ধাপ">
    <div class="iv-flow-head">
        <strong>মেলার স্টল চালু করুন</strong>
        <span>{{ $next ? 'তিন ধাপ' : 'চালু আছে' }}</span>
    </div>
    <ol class="iv-flow-steps">
        @foreach ($steps as $i => $s)
            @php $done = !empty($flow[$s['key']]); @endphp
            <li class="iv-step {{ $done ? 'is-done' : '' }} {{ $next === $s['key'] ? 'is-next' : '' }}">
                <span class="iv-step-no" aria-hidden="true">@if ($done)<i class="fa-solid fa-check"></i>@else{{ \App\Support\Bn::digits($i + 1) }}@endif</span>
                <span class="iv-step-body">
                    <b>{{ $s['title'] }}</b>
                    <small>{{ $s['text'] }}</small>
                </span>
                @if ($next === $s['key'] && $s['href'] && request()->url() !== $s['href'])
                    <a class="iv-step-go" href="{{ $s['href'] }}">{{ $s['cta'] }} <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                @endif
                <span class="visually-hidden">{{ $done ? 'সম্পন্ন' : 'বাকি' }}</span>
            </li>
        @endforeach
    </ol>
</section>
