@extends('layouts.admin')

{{-- Who ordered before the goods came: what they paid, what is due, when it was promised, and whether it has gone out. --}}
@php
    use App\Support\Bn;
    use App\Support\PreOrders;
    $url = fn (array $with) => route('admin.accounting.pre-orders.index', array_filter($with + ['tab' => $tab, 'q' => $search, 'book' => $book], fn ($v) => $v !== '' && $v !== null));
    $org = \App\Support\SiteSetting::name();
@endphp

@section('title', 'প্রি-অর্ডার')
@section('heading', 'প্রি-অর্ডার')
@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.accounting.index') }}">লেনদেন</a></li>
    <li class="breadcrumb-item active" aria-current="page">প্রি-অর্ডার</li>
@endsection

@push('styles')
@include('admin.accounting._modern')
<link rel="stylesheet" href="{{ asset('css/pre-orders.css') }}?v={{ @filemtime(public_path('css/pre-orders.css')) ?: 1 }}">
@endpush

@section('content')
<div class="po" id="po" data-pay-url="{{ route('admin.accounting.quick-pay-universal') }}">
@if (!$ready)
    <div class="alert alert-warning">প্রি-অর্ডারের তালিকা চালু করতে একবার ডেটাবেজ আপডেট দিন।</div>
@else
    <dl class="po-sums">
        <div class="is-blue"><dt>অগ্রিম নেওয়া, বই দেওয়া বাকি</dt><dd>{{ Bn::tk($money['held']) }}</dd><small>{{ Bn::num($money['open']) }} জনের ডেলিভারি বাকি</small></div>
        <div class="is-amber"><dt>ডেলিভারির সময় পাওয়া যাবে</dt><dd>{{ Bn::tk($money['collect']) }}</dd><small>বই দেওয়ার পর আদায়</small></div>
        <div class="is-red"><dt>বই দেওয়া হয়েছে, টাকা বাকি</dt><dd>{{ Bn::tk($money['owed']) }}</dd><small>এখনই চাওয়া যায়</small></div>
        <div class="is-slate"><dt>দেরি হয়েছে</dt><dd>{{ Bn::num($money['late']) }} জন</dd><small>@if ($money['refund'] > 0)বাতিল, টাকা ফেরত বাকি {{ Bn::tk($money['refund']) }}@else কথা দেওয়া তারিখ পেরিয়েছে @endif</small></div>
    </dl>

    @if ($suggest->isNotEmpty())
        <details class="po-box is-ask" @if ($rows->total() === 0 && $search === '') open @endif>
            <summary><strong>{{ Bn::num($suggest->count()) }}টি বিক্রি প্রি-অর্ডার মনে হচ্ছে</strong><span>দেখে টিক দিন, তাহলে তালিকায় আসবে</span></summary>
            <form method="POST" action="{{ route('admin.accounting.pre-orders.mark') }}" data-pick>
                @csrf
                <div class="po-pick-bar">
                    <label class="po-check"><input type="checkbox" class="form-check-input" data-pick-all> সব বাছুন</label>
                    <label class="po-day">দেওয়ার তারিখ <input type="date" class="form-control form-control-sm" name="expected_on"></label>
                    <button class="btn btn-success btn-sm" name="answer" value="yes">হ্যাঁ, প্রি-অর্ডার</button>
                    <button class="btn btn-secondary btn-sm" name="answer" value="no">না, সাধারণ বিক্রি</button>
                </div>
                <ul class="po-picks">
                    @foreach ($suggest as $s)
                        <li><label><input type="checkbox" class="form-check-input" name="keys[]" value="{{ $s->key }}">
                            <span><strong>{{ $s->name ?: 'নাম নেই' }}</strong> <a href="{{ $s->url }}">{{ $s->no }}</a> · {{ Bn::date($s->date) }}<br>
                                <small>{{ $s->why }}@if ($s->day) · বইয়ের তারিখ {{ Bn::date($s->day) }}@endif</small></span>
                            <span class="po-num">{{ Bn::tk($s->total) }}<br><small>পাওয়া {{ Bn::tk($s->paid) }}</small></span></label></li>
                    @endforeach
                </ul>
            </form>
        </details>
    @endif

    @if ($twins->isNotEmpty())
        <details class="po-box is-warn">
            <summary><strong>{{ Bn::num($twins->count()) }}টি বিক্রি হিসাবে দুবার ধরা মনে হচ্ছে</strong><span>মিলিয়ে বাড়তিটি বাতিল করুন</span></summary>
            <ul class="po-twins">
                @foreach ($twins as $t)
                    <li><span><strong>{{ $t['name'] ?: 'নাম নেই' }}</strong><br><small>{{ $t['why'] }}</small></span>
                        <span class="po-links">@foreach ($t['papers'] as $p)<a href="{{ $p['url'] }}">{{ $p['kind'] }} {{ $p['no'] }} <small>{{ Bn::date($p['date']) }} · পাওয়া {{ Bn::tk($p['paid']) }}</small></a>@endforeach</span>
                        <span class="po-num">{{ Bn::tk($t['amount']) }}<br><small>বেশি দেখাচ্ছে</small></span></li>
                @endforeach
            </ul>
            <p class="po-note">সাইট নিজে কিছু মোছে না। একই গ্রাহক সত্যিই দুবার কিনে থাকলে কিছু করতে হবে না।</p>
        </details>
    @endif

    <div class="po-box">
        <form method="GET" action="{{ route('admin.accounting.pre-orders.index') }}" class="po-find" role="search">
            <label class="visually-hidden" for="poQ">নাম, মোবাইল, নম্বর বা বই</label>
            <input type="search" class="form-control" id="poQ" name="q" value="{{ $search }}" placeholder="নাম, মোবাইল, নম্বর বা বই লিখুন" maxlength="100">
            <select class="form-select" name="book" aria-label="বই বাছুন">
                <option value="">সব বই</option>
                @foreach ($books as $b)<option value="{{ $b->key }}" @selected($book === $b->key)>{{ \Illuminate\Support\Str::limit($b->title, 50) }} ({{ Bn::num($b->copies) }} কপি)</option>@endforeach
            </select>
            <button class="btn btn-primary">খুঁজুন</button>
            @if ($search !== '' || $book !== '')<a class="btn btn-secondary" href="{{ route('admin.accounting.pre-orders.index', ['tab' => $tab]) }}">মুছুন</a>@endif
            <a class="btn btn-success" href="{{ route('admin.accounting.pre-orders.export', request()->query()) }}">এক্সেলে নিন</a>
        </form>
        <nav class="po-tabs" aria-label="অবস্থা">
            @foreach (PreOrders::TABS as $key => $word)
                <a href="{{ $url(['tab' => $key]) }}" class="{{ $tab === $key ? 'is-on' : '' }}" @if ($tab === $key) aria-current="page" @endif>{{ $word }} <b>{{ Bn::num($counts[$key]) }}</b></a>
            @endforeach
        </nav>

        @forelse ($rows as $r)
            @php
                $wa = \App\Support\PhoneNormalizer::toLocal($r->phone);
                $title = $r->lines[0]['title'] ?? '';
                $say = "প্রিয় {$r->name}, {$org} থেকে বলছি। আপনার প্রি-অর্ডার {$r->no}" . ($title ? " ({$title})" : '')
                    . ($r->state === 'late' ? ' পাঠাতে দেরি হচ্ছে, এজন্য দুঃখিত।' : ' নিয়ে জানাচ্ছি।') . ($r->due > 0 ? ' বাকি আছে ' . Bn::tk($r->due) . '।' : ' পুরো টাকা পাওয়া হয়েছে।');
            @endphp
            <article class="po-row is-{{ $r->state }}">
                <div class="po-who"><strong>{{ $r->name ?: 'নাম নেই' }}</strong>
                    @if ($r->phone)<a href="tel:{{ $r->phone }}">{{ Bn::digits($r->phone) }}</a>@endif
                    <small><a href="{{ $r->url }}">{{ $r->no }}</a> · {{ PreOrders::SOURCE_WORDS[$r->source] }}@if ($r->seller) ({{ $r->seller }})@endif · {{ Bn::date($r->date) }}</small></div>
                <div class="po-what">
                    @foreach (array_slice($r->lines, 0, 3) as $l)<span>{{ $l['title'] }} × {{ Bn::num($l['qty']) }}</span>@endforeach
                    @if (count($r->lines) > 3)<small>আরও {{ Bn::num(count($r->lines) - 3) }}টি</small>@endif
                </div>
                <div class="po-when"><span class="po-state">{{ PreOrders::STATES[$r->state] }}@if ($r->late_days) · {{ Bn::num($r->late_days) }} দিন @endif</span>
                    <small>@if ($r->delivered)দেওয়া হয়েছে {{ Bn::date($r->delivered) }}@elseif ($r->expected){{ $r->late_days ? 'কথা ছিল' : 'দেওয়ার কথা' }} {{ Bn::date($r->expected) }}@endif</small></div>
                <dl class="po-cash"><div><dt>মোট</dt><dd>{{ Bn::tk($r->total) }}</dd></div><div><dt>পাওয়া</dt><dd class="is-in">{{ Bn::tk($r->paid) }}</dd></div><div><dt>বাকি</dt><dd class="{{ $r->due > 0 ? 'is-due' : '' }}">{{ Bn::tk($r->due) }}</dd></div></dl>
                <div class="po-do">
                    @if ($r->due > 0)<button type="button" class="btn btn-success btn-sm" data-pay="{{ $r->source }}" data-id="{{ $r->id }}" data-due="{{ $r->due }}" data-who="{{ $r->name }} · {{ $r->no }}">টাকা নিন</button>@endif
                    @if (in_array($r->state, ['late', 'noday', 'waiting', 'sent'], true))
                        <button type="button" class="btn btn-primary btn-sm" data-deliver="{{ route('admin.accounting.pre-orders.deliver', $r->key) }}" data-who="{{ $r->name }} · {{ $r->no }}" data-left="{{ $r->due > 0 ? Bn::tk($r->due) : '' }}">ডেলিভারি দিলাম</button>
                        <button type="button" class="btn btn-warning btn-sm" data-day="{{ $r->key }}" data-now="{{ $r->expected }}" data-who="{{ $r->name }} · {{ $r->no }}">তারিখ</button>
                    @elseif ($r->state === 'delivered')
                        <form method="POST" action="{{ route('admin.accounting.pre-orders.deliver', $r->key) }}" data-confirm="ডেলিভারি হয়নি হিসেবে ফেরাবেন?">@csrf<input type="hidden" name="undo" value="1"><button class="btn btn-secondary btn-sm">ফেরান</button></form>
                    @endif
                    <a class="btn btn-info btn-sm" target="_blank" rel="noopener" href="{{ route('admin.accounting.paper', ['source' => $r->source, 'id' => $r->id]) }}">বিল ছাপুন</a>
                    @if (strlen((string) $wa) === 11)<a class="btn btn-secondary btn-sm" target="_blank" rel="noopener noreferrer" href="https://wa.me/88{{ $wa }}?text={{ rawurlencode($say) }}">জানান</a>@endif
                </div>
            </article>
        @empty
            <p class="po-none">{{ $search !== '' || $book !== '' ? 'এই খোঁজে কেউ নেই।' : 'এই ভাগে কেউ নেই।' }}</p>
        @endforelse
        {{ $rows->links('pagination::bootstrap-5') }}
    </div>

    @if ($books->isNotEmpty())
        <section class="po-box" aria-labelledby="poBooks">
            <h2 id="poBooks">কোন বই কত কপি লাগবে</h2>
            <div class="table-responsive"><table class="table align-middle mb-0">
                <thead><tr><th>বই</th><th class="text-end">অপেক্ষায়</th><th class="text-end">কপি</th><th class="text-end">স্টকে আছে</th><th></th></tr></thead>
                <tbody>@foreach ($books as $b)
                    <tr><td>{{ $b->title }}</td><td class="text-end">{{ Bn::num($b->people) }} জন</td><td class="text-end">{{ Bn::num($b->copies) }}</td><td class="text-end">{{ $b->stock === null ? '—' : Bn::num($b->stock) }}</td>
                        <td class="text-end"><a class="btn btn-secondary btn-sm" href="{{ route('admin.accounting.pre-orders.index', ['book' => $b->key]) }}">কারা</a></td></tr>
                @endforeach</tbody></table></div>
        </section>
    @endif

    <dialog class="po-dialog" id="poPay" aria-labelledby="poPayH">
        <form data-pay-form>
            <h2 id="poPayH">টাকা নিন</h2><p data-who></p>
            <input type="hidden" name="target_type"><input type="hidden" name="target_id">
            <label>কত টাকা <input class="form-control" name="amount" type="number" step="0.01" min="0.01" required></label>
            <label>কবে <input class="form-control" name="payment_date" type="date" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" required></label>
            <label>কীভাবে <select class="form-select" name="payment_method"><option value="cash">নগদ টাকা</option>@foreach ($methods as $k => $w)@if ($k !== 'cod')<option value="{{ $k }}">{{ $k === 'nagad' ? 'নগদ (মোবাইল)' : $w }}</option>@endif @endforeach</select></label>
            <label>লেনদেন নম্বর <input class="form-control" name="transaction_ref" maxlength="100"></label>
            <p class="po-error" role="alert" hidden></p>
            <div class="po-dialog-do"><button type="button" class="btn btn-secondary" data-close>না</button><button class="btn btn-success">জমা করুন</button></div>
        </form>
    </dialog>
    <dialog class="po-dialog" id="poDeliver" aria-labelledby="poDeliverH">
        <form method="POST">@csrf
            <h2 id="poDeliverH">ডেলিভারি দেওয়া হয়েছে?</h2><p data-who></p><p class="po-error" data-left hidden></p>
            <label>কবে <input class="form-control" name="delivered_on" type="date" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" required></label>
            <div class="po-dialog-do"><button type="button" class="btn btn-secondary" data-close>না</button><button class="btn btn-primary">হ্যাঁ, লিখুন</button></div>
        </form>
    </dialog>
    <dialog class="po-dialog" id="poDay" aria-labelledby="poDayH">
        <form method="POST" action="{{ route('admin.accounting.pre-orders.mark') }}">@csrf
            <h2 id="poDayH">কবে দেওয়া হবে</h2><p data-who></p>
            <input type="hidden" name="keys[]"><input type="hidden" name="answer" value="yes">
            <label>নতুন তারিখ <input class="form-control" name="expected_on" type="date" required></label>
            <div class="po-dialog-do"><button type="button" class="btn btn-secondary" data-close>না</button><button class="btn btn-primary">রাখুন</button></div>
        </form>
        <form method="POST" action="{{ route('admin.accounting.pre-orders.mark') }}">@csrf<input type="hidden" name="keys[]"><input type="hidden" name="answer" value="no"><button class="btn btn-link btn-sm">এটি প্রি-অর্ডার নয়</button></form>
    </dialog>
@endif
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/pre-orders.js') }}?v={{ @filemtime(public_path('js/pre-orders.js')) ?: 1 }}" defer></script>
@endpush
