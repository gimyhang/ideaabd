@extends('seller.layout')
@section('title', 'অনলাইন দোকান')
@php
    use App\Support\Bn;
    $admin = auth()->user()->isAdmin();
    $of = $admin ? ['seller_id' => $seller->id] : [];
    $page = $code ? route('seller.shop', $code) : null;
    $names = \Modules\Book\Models\Book::withoutGlobalScopes()->whereIn('id', $byBook->keys()->all() ?: [0])->pluck('title', 'id');
@endphp
@section('page')
    @if(!$code)<div class="alert alert-warning mb-0">এই সেলারের অ্যাকাউন্ট সক্রিয় নয়, তাই দোকানের লিংক এখন চলবে না।</div>@endif
    <div class="s3d-stats">
        <div class="s3d-stat"><small>৩০ দিনে লিংকে এসেছেন</small><b>{{ Bn::num($visits) }} জন</b></div>
        <div class="s3d-stat s3d-stat--green"><small>তাদের অর্ডার</small><b>{{ Bn::num($bought) }}টি</b></div>
        <div class="s3d-stat s3d-stat--violet"><small>প্রতি ১০০ জনে কিনেছেন</small><b>{{ $visits ? Bn::num(min(100, $bought / $visits * 100), 1) : '—' }}</b></div>
    </div>

    @if($code)
    <div class="sb-two">
        <section class="s3d-card" style="--c:#2563eb">
            <h3>দোকানের লিংক</h3>
            <div class="d-flex flex-wrap gap-2">
                <input class="form-control" readonly value="{{ $page }}" aria-label="দোকানের লিংক" onfocus="this.select()">
                <button type="button" class="s3d-btn s3d-btn--blue s3d-btn--sm" data-copy="{{ $page }}">কপি</button>
                <button type="button" class="s3d-btn s3d-btn--green s3d-btn--sm" data-share="{{ ($shop['title'] ?? '') ?: $seller->name . '-এর বইয়ের দোকান' }}" data-url="{{ $page }}">শেয়ার</button>
                <a class="s3d-btn s3d-btn--slate s3d-btn--sm" target="_blank" rel="noopener" href="{{ $page }}">দেখুন</a>
                <a class="s3d-btn s3d-btn--amber s3d-btn--sm" target="_blank" rel="noopener" href="{{ route('subadmin.shop.poster', $of) }}">QR পোস্টার</a>
            </div>
        </section>
        <section class="s3d-card" style="--c:#0891b2">
            <h3>একটি বইয়ের লিংক</h3>
            <div><input type="hidden"><input type="text" class="form-control" id="linkBook" placeholder="বই খুঁজুন" aria-label="বই" data-book-pick="{{ route('subadmin.books.search') }}"></div>
            <div id="linkOut" class="mt-3" hidden>
                <input class="form-control mb-2" readonly aria-label="বইয়ের লিংক">
                <textarea class="form-control mb-2" rows="3" aria-label="ফেসবুকের লেখা"></textarea>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="s3d-btn s3d-btn--blue s3d-btn--sm" data-copy="">লেখা ও লিংক কপি</button>
                    <button type="button" class="s3d-btn s3d-btn--green s3d-btn--sm" data-share="" data-url="">শেয়ার</button>
                    <a class="s3d-btn s3d-btn--slate s3d-btn--sm" data-card target="_blank" rel="noopener">পোস্টের ছবি</a>
                    <a class="s3d-btn s3d-btn--amber s3d-btn--sm" data-poster target="_blank" rel="noopener">QR পোস্টার</a>
                </div>
            </div>
            @if($byBook->isNotEmpty())<p class="small fw-bold mt-3 mb-1">বেশি দেখা বই (৩০ দিন)</p>@foreach($byBook as $id => $n)<div class="sb-line small"><span>{{ $names[$id] ?? '#' . $id }}</span><b>{{ Bn::num($n) }}</b></div>@endforeach @endif
        </section>
    </div>
    @endif

    <div class="sb-two">
        <section class="s3d-card" style="--c:#7c3aed">
            <h3>দোকান সাজান</h3>
            <form method="POST" action="{{ route('subadmin.shop.save') }}" class="sb-form">
                @include('seller.partials.own')
                <label class="wide">দোকানের নাম<input name="title" class="form-control" maxlength="100" value="{{ old('title', $shop['title'] ?? '') }}" placeholder="{{ $seller->name }}-এর বইয়ের দোকান"></label>
                <label class="wide">নিজের কথা<textarea name="about" class="form-control" rows="3" maxlength="600">{{ old('about', $shop['about'] ?? '') }}</textarea></label>
                <div class="wide">
                    <b class="small">সাজিয়ে রাখা বই</b> <small class="text-muted">(কিছু না বাছলে নতুন বইগুলো দেখাবে)</small>
                    <div id="shopBooks" class="my-2">@foreach($picked as $b)<label class="d-block fw-normal"><input type="checkbox" class="form-check-input" name="books[]" value="{{ $b->id }}" checked> {{ $b->title }}</label>@endforeach</div>
                    <div><input type="hidden"><input type="text" class="form-control form-control-sm" id="shopAdd" placeholder="বই যোগ করতে নাম লিখুন" aria-label="বই যোগ" data-book-pick="{{ route('subadmin.books.search') }}"></div>
                </div>
                <div class="form-check wide"><input type="checkbox" class="form-check-input" id="showPhone" name="show_phone" value="1" @checked(old('show_phone', $shop['show_phone'] ?? false))><label for="showPhone">আমার ফোন নম্বর সবাই দেখুক</label></div>
                <button class="s3d-btn s3d-btn--sm">সংরক্ষণ</button>
            </form>
        </section>

        <section class="s3d-card" style="--c:#059669">
            <h3>ক্রেতার হয়ে অর্ডার</h3>
            <form method="POST" action="{{ route('subadmin.shop.order') }}" class="sb-form">
                @include('seller.partials.own')
                <label>ক্রেতার নাম<input name="customer_name" class="form-control" maxlength="255" value="{{ old('customer_name') }}" required></label>
                <label>ফোন<input type="tel" name="customer_phone" class="form-control" value="{{ old('customer_phone') }}" required></label>
                <label class="wide">ডেলিভারির ঠিকানা<input name="customer_address" class="form-control" maxlength="1000" value="{{ old('customer_address') }}" required></label>
                <label>এলাকা<select name="district" class="form-select">@foreach(['dhaka' => 'ঢাকা শহর', 'dhaka_sub' => 'ঢাকার আশপাশ', 'outside' => 'ঢাকার বাইরে'] as $k => $w)<option value="{{ $k }}" @selected(old('district', 'outside') === $k)>{{ $w }}</option>@endforeach</select></label>
                <label>কুপন<input name="coupon_code" class="form-control" maxlength="50" value="{{ old('coupon_code') }}"></label>
                <div class="wide">@include('seller.partials.book-lines', ['id' => 'orderBooks'])</div>
                <button class="s3d-btn s3d-btn--green s3d-btn--sm">অর্ডার দিন</button>
                <small class="text-muted wide">টাকা ডেলিভারির সময় নেওয়া হবে। অফিস নিশ্চিত করলে বই পাঠানো হয়।</small>
            </form>
        </section>
    </div>

    <section class="s3d-card" style="--c:#4338ca" id="orders">
        <h3>আমার অনলাইন অর্ডার</h3>
        <div class="sb-pills mb-2">
            <a href="{{ route('subadmin.shop', $of) }}#orders" @class(['active' => !$status])>সব</a>
            @foreach(\App\Http\Controllers\Seller\ShopController::ORDER_STATUS as $k => $w)<a href="{{ route('subadmin.shop', $of + ['status' => $k]) }}#orders" @class(['active' => $status === $k])>{{ $w }}</a>@endforeach
        </div>
        @forelse($orders as $o)
            <div class="sb-line">
                <span>@if($admin)<a class="fw-bold" href="{{ route('admin.ecommerce-orders.show', $o->id) }}">{{ $o->order_number }}</a>@else<b>{{ $o->order_number }}</b>@endif · {{ $o->customer_name }} <small class="text-muted d-block">{{ Bn::date($o->created_at) }}</small></span>
                <span>{{ Bn::tk($o->total_amount) }}</span>
                <span class="small"><b>{{ \App\Http\Controllers\Seller\ShopController::ORDER_STATUS[$o->status] ?? $o->status }}</b>@if($o->tracking_code)<span class="d-block text-muted">{{ $o->courier_name }} · {{ $o->tracking_code }}</span>@endif</span>
            </div>
        @empty<p class="sb-none">এই তালিকায় কোনো অর্ডার নেই।</p>@endforelse
        <div class="mt-3">{{ $orders->fragment('orders')->links() }}</div>
    </section>

    <section class="s3d-card" style="--c:#e11d48">
        <h3>আমার কুপন</h3>
        <div class="sb-two">
            <form method="POST" action="{{ route('subadmin.shop.coupon') }}" class="sb-form">
                @include('seller.partials.own')
                <label>কোড<input name="code" class="form-control" maxlength="20" value="{{ old('code') }}" placeholder="BOI10" required></label>
                <label>ছাড় % (সর্বোচ্চ {{ Bn::num($maxCoupon, fmod($maxCoupon, 1) ? 1 : 0) }})<input type="number" name="percent" min="1" max="{{ $maxCoupon }}" step="0.5" class="form-control" value="{{ old('percent') }}" required></label>
                <label>কমপক্ষে কত টাকার কেনা<input type="number" name="min_order" min="0" class="form-control" value="{{ old('min_order') }}"></label>
                <label>কতবার চলবে<input type="number" name="usage_limit" min="1" max="10000" class="form-control" value="{{ old('usage_limit', 50) }}" required></label>
                <label>শেষ দিন<input type="date" name="ends_on" class="form-control" min="{{ today()->toDateString() }}" value="{{ old('ends_on') }}" required></label>
                <button class="s3d-btn s3d-btn--rose s3d-btn--sm">অনুমোদন চাই</button>
            </form>
            <div>
                @forelse($coupons as $c)<div class="sb-line small"><span><b>{{ $c->code }}</b> · {{ Bn::num($c->value, fmod((float) $c->value, 1) ? 1 : 0) }}%@if($c->ends_at) · {{ Bn::date($c->ends_at) }} পর্যন্ত@endif</span><span class="badge {{ $c->is_active ? 'bg-success' : 'bg-secondary' }}">{{ $c->is_active ? 'চালু' : 'চালু নয়' }}</span></div>
                @empty<p class="sb-none">এখনো কোনো কুপন নেই।</p>@endforelse
                @foreach($asks->where('status', '<>', 'done') as $ask)@include('seller.partials.request-row', ['ask' => $ask, 'admin' => $admin])@endforeach
            </div>
        </div>
    </section>
@endsection
@push('scripts')
<script>
(function () {
    var add = document.getElementById('shopAdd'), list = document.getElementById('shopBooks');
    add.addEventListener('book:pick', function (e) {
        if (!list.querySelector('[value="' + e.detail.id + '"]')) {
            var row = document.createElement('label'), tick = Object.assign(document.createElement('input'), { type: 'checkbox', name: 'books[]', value: e.detail.id, checked: true, className: 'form-check-input' });
            row.className = 'd-block fw-normal';
            row.append(tick, ' ' + e.detail.title);
            list.append(row);
        }
        add.value = '';
    });
    var pick = document.getElementById('linkBook'), out = document.getElementById('linkOut');
    if (pick) pick.addEventListener('book:pick', function (e) {
        var b = e.detail, link = @json($code ? route('seller.link', $code) : '') + '?book=' + b.id;
        var text = '“' + b.title + '”' + (b.author_name ? ', ' + b.author_name : '') + '\nদাম ৳' + b.selling_price + '। ঘরে বসে অর্ডার করুন:';
        out.hidden = false;
        out.querySelector('input').value = link;
        var words = out.querySelector('textarea');
        words.value = text;
        var set = function () {
            out.querySelector('[data-copy]').dataset.copy = words.value + '\n' + link;
            out.querySelector('[data-share]').dataset.share = words.value;
            out.querySelector('[data-share]').dataset.url = link;
        };
        words.oninput = set; set();
        var card = out.querySelector('[data-card]');
        card.hidden = !b.slug;
        if (b.slug) card.href = @json(url('/books')) + '/' + encodeURIComponent(b.slug) + '/share-card.jpg';
        out.querySelector('[data-poster]').href = @json(route('subadmin.shop.poster', $of)) + @json($of ? '&' : '?') + 'book=' + b.id;
    });
})();
</script>
@endpush
