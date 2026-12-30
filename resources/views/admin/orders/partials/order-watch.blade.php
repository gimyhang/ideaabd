{{-- What keeps orders from coming. $warnings: OrderAlertService::warnings(), $attempts, $attemptsN: CheckoutLog, $gaps: ShopGaps::all() --}}
@foreach($warnings as $w)
    <div class="op-warn {{ $w['bad'] ? 'is-bad' : '' }}" role="{{ $w['bad'] ? 'alert' : 'note' }}">
        <span>{{ $w['text'] }}</span>
        @if($w['url'])<a href="{{ $w['url'] }}" class="btn btn-sm {{ $w['bad'] ? 'btn-danger' : 'btn-outline-secondary' }}">{{ $w['go'] }}</a>@endif
    </div>
@endforeach

@if($attemptsN)
    <details class="op-watch" id="attempts" open>
        <summary><strong>অর্ডার করতে গিয়ে আটকেছেন {{ \App\Support\Bn::num($attemptsN) }} জন</strong> <span>ফোন করে অর্ডারটি নিয়ে নিতে পারেন</span></summary>
        @foreach($attempts as $a)
            <div class="op-watch__row">
                <div>
                    <b>{{ $a->name ?: 'নাম লেখেননি' }}</b>
                    @if($a->phone)<a class="op-phone" href="tel:{{ $a->phone }}">{{ $a->phone }}</a>@endif
                    <small>{{ \App\Support\Bn::text($a->updated_at?->locale('bn')->diffForHumans()) }}@if($a->tries > 1) · {{ \App\Support\Bn::num($a->tries) }} বার চেষ্টা@endif</small>
                    <div class="op-sub">{{ collect($a->items)->map(fn ($i) => ($i['title'] ?? '') . ' ×' . \App\Support\Bn::num($i['qty'] ?? 1))->implode(', ') ?: 'পণ্যের নাম পাওয়া যায়নি' }}</div>
                    @if($a->address)<div class="op-sub">{{ $a->address }}</div>@endif
                    <div class="op-watch__why">{{ $a->reason }}</div>
                </div>
                <form method="POST" action="{{ route('admin.ecommerce-orders.attempt', $a) }}">@csrf<button class="btn btn-sm btn-outline-success">কথা হয়েছে</button></form>
            </div>
        @endforeach
    </details>
@endif

@if($gaps)
    <details class="op-watch">
        <summary><strong>যেগুলো ঠিক না করলে বিক্রি হবে না</strong> <span>{{ collect($gaps)->map(fn ($g) => $g['label'] . ' ' . \App\Support\Bn::num($g['count']) . 'টি')->implode(' · ') }}</span></summary>
        @foreach($gaps as $g)
            <div class="op-watch__gap"><b>{{ $g['label'] }} ({{ \App\Support\Bn::num($g['count']) }})</b>
                <div>@foreach($g['items'] as $i)<a href="{{ $i['url'] }}">{{ $i['title'] }}</a>@endforeach @if($g['count'] > count($g['items']))<span>আরও {{ \App\Support\Bn::num($g['count'] - count($g['items'])) }}টি</span>@endif</div></div>
        @endforeach
    </details>
@endif
