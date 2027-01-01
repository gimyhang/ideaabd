@extends('seller.layout')
@section('title', 'আমার টাকা')
@php
    use App\Support\Bn; use App\Models\SellerEntry; use App\Models\SellerPayout;
    $of = auth()->user()->isAdmin() ? ['seller_id' => $seller->id] : [];
    $name = fn ($m) => Bn::digits(\Illuminate\Support\Carbon::createFromFormat('!Y-m', $m)->locale('bn')->translatedFormat('F Y'));
    $account = (array) ($rules['account'] ?? []);
    $limit = $rules['cash_limit'];
    $costs = $rules['expense_limit'];
@endphp
@section('page')
    <div class="s3d-stats">
        <div class="s3d-stat s3d-stat--green"><small>এখন পর্যন্ত পাওনা</small><b>{{ Bn::tk($now['due_now'] ?? 0) }}</b></div>
        <div @class(['s3d-stat', 's3d-stat--rose' => is_numeric($limit) && $cash > $limit])><small>হাতে নগদ{{ is_numeric($limit) ? ' (সীমা ' . Bn::tk($limit) . ')' : '' }}</small><b>{{ Bn::tk($cash) }}</b></div>
        <div class="s3d-stat s3d-stat--amber"><small>এ মাসের খরচ{{ is_numeric($costs) ? ' (সীমা ' . Bn::tk($costs) . ')' : '' }}</small><b>{{ Bn::tk($spent) }}</b></div>
        <div class="s3d-stat s3d-stat--violet"><small>পরের টাকা দেওয়ার দিন</small><b>{{ $payday ? Bn::date($payday) : 'ঠিক হয়নি' }}</b></div>
    </div>

    <div class="sb-two">
        <section class="s3d-card" style="--c:#4338ca">
            <h3>আমার কমিশন</h3>
            @if(!$plan || !$plan->hasCommission())
                <p class="sb-none">এ মাসে কমিশনের হার ঠিক করা নেই।</p>
            @else
                <p class="mb-2">এ মাসে এখন <b>{{ Bn::num($now['percent'], fmod($now['percent'], 1) ? 2 : 0) }}%</b> · কমিশন <b>{{ Bn::tk($now['commission']) }}</b>@if($now['expected'] > 0) · টাকা যাচাই হলে আরও {{ Bn::tk($now['expected']) }}@endif</p>
                @if($team)@include('seller.partials.team-target')@endif
                @if($now['held'] > 0)<p class="mb-2">টার্গেট পূরণ হলে জমা হবে <b>{{ Bn::tk($now['held']) }}</b></p>@endif
                @if($now['target'] > 0)<div class="s3d-progress"><i style="width: {{ $now['progress'] }}%"></i></div><p class="small text-muted">{{ $team ? 'আপনার নিজের লক্ষ্য' : 'লক্ষ্য' }} {{ Bn::tk($now['target']) }}, হয়েছে {{ Bn::tk($now['target_base']) }}</p>@endif
                @if($tiers->isNotEmpty())
                    <p class="small fw-bold mb-1">যত বেশি বিক্রি, তত বেশি হার</p>
                    @foreach($tiers as [$from, $rate])<div class="sb-line small"><span>{{ Bn::tk($from) }} থেকে</span><b @class(['text-success' => $now['base'] >= $from])>{{ Bn::num($rate, fmod($rate, 1) ? 2 : 0) }}%</b></div>@endforeach
                @endif
                @foreach([[$bookRates, $bookNames, 'এই বইগুলোর আলাদা হার'], [$categoryRates, $categoryNames, 'এই বিষয়গুলোর আলাদা হার']] as [$rates, $names, $label])
                    @if($rates)<p class="small fw-bold mt-3 mb-1">{{ $label }}</p>@foreach($rates as $id => $rate)<div class="sb-line small"><span>{{ $names[$id] ?? '#' . $id }}</span><b>{{ Bn::num($rate, fmod($rate, 1) ? 2 : 0) }}%</b></div>@endforeach @endif
                @endforeach
            @endif
        </section>

        <section class="s3d-card" style="--c:#059669">
            <h3>দিন শেষে ক্যাশ মেলানো</h3>
            <p class="small mb-2">খাতা অনুযায়ী হাতে থাকার কথা <b>{{ Bn::tk($cash) }}</b>। কোন নোট কয়টি আছে লিখুন।</p>
            <form method="POST" action="{{ route('subadmin.money.close-day') }}" id="dayForm" data-expected="{{ $cash }}">
                @include('seller.partials.own')
                <div class="d-grid gap-2" style="grid-template-columns: repeat(auto-fit, minmax(84px, 1fr))">
                    @foreach(\App\Http\Controllers\Seller\MoneyController::NOTES as $n)<label class="small fw-bold">৳{{ Bn::num($n) }}<input type="number" name="notes[{{ $n }}]" data-note="{{ $n }}" min="0" class="form-control form-control-sm" inputmode="numeric" value="{{ old('notes.' . $n) }}"></label>@endforeach
                </div>
                <p class="fw-bold my-2" id="dayTotal" role="status"></p>
                <input name="note" class="form-control form-control-sm mb-2" maxlength="255" placeholder="না মিললে কেন, লিখুন" aria-label="নোট" value="{{ old('note') }}">
                <button class="s3d-btn s3d-btn--green s3d-btn--sm">আজকের ক্যাশ লিখুন</button>
            </form>
            @if($closes->isNotEmpty())
                <details class="mt-3"><summary>আগের দিনগুলো</summary>
                    @foreach($closes as $c)<div class="sb-line small"><span>{{ Bn::date($c->day) }}@if($c->note)<small class="d-block text-muted">{{ $c->note }}</small>@endif</span><span>গুনে {{ Bn::tk($c->counted) }}</span><b @class(['text-success' => abs($c->counted - $c->expected) < 0.01, 'text-danger' => $c->counted < $c->expected])>{{ abs($c->counted - $c->expected) < 0.01 ? 'মিলেছে' : Bn::tk($c->counted - $c->expected) }}</b></div>@endforeach
                </details>
            @endif
        </section>

        <section class="s3d-card" style="--c:#d97706">
            <h3>অগ্রিম চাই</h3>
            <form method="POST" action="{{ route('subadmin.money.advance') }}" class="sb-form">
                @include('seller.partials.own')
                <label>কত টাকা<input type="number" name="amount" min="1" step="0.01" class="form-control" inputmode="decimal" value="{{ old('amount') }}" required></label>
                <label>কীভাবে নেবেন<select name="method" class="form-select">@foreach(SellerEntry::METHODS as $k => $w)<option value="{{ $k }}">{{ $w }}</option>@endforeach</select></label>
                <label class="wide">কেন লাগবে<input name="message" class="form-control" maxlength="500" value="{{ old('message') }}" required></label>
                <button class="s3d-btn s3d-btn--amber s3d-btn--sm">আবেদন পাঠান</button>
            </form>
        </section>

        <section class="s3d-card" style="--c:#0891b2">
            <h3>যে অ্যাকাউন্টে টাকা পাব</h3>
            @if($account)<p class="mb-3"><b>{{ SellerPayout::METHODS[$account['method'] ?? ''] ?? '' }}</b> · {{ $account['number'] ?? '' }} · {{ $account['name'] ?? '' }} <span class="badge bg-success">যাচাই করা</span></p>
            @else<p class="sb-none mb-3">এখনো কোনো যাচাই করা অ্যাকাউন্ট নেই।</p>@endif
            <form method="POST" action="{{ route('subadmin.money.account') }}" class="sb-form">
                @include('seller.partials.own')
                <label>মাধ্যম<select name="method" class="form-select">@foreach(array_diff_key(SellerPayout::METHODS, ['cash' => 1]) as $k => $w)<option value="{{ $k }}" @selected(old('method') === $k)>{{ $w }}</option>@endforeach</select></label>
                <label>নম্বর<input name="number" class="form-control" maxlength="40" value="{{ old('number') }}" required></label>
                <label>কার নামে<input name="name" class="form-control" maxlength="120" value="{{ old('name') }}" required></label>
                <label>ব্যাংক ও শাখা<input name="bank" class="form-control" maxlength="120" value="{{ old('bank') }}" placeholder="ব্যাংক হলে"></label>
                <button class="s3d-btn s3d-btn--sm">যাচাইয়ে পাঠান</button>
            </form>
        </section>
    </div>

    @if($asks->isNotEmpty())<section class="s3d-card" style="--c:#7c3aed"><h3>আবেদনের অবস্থা</h3>@include('seller.partials.asks')</section>@endif

    <section class="s3d-card" style="--c:#475569">
        <h3>মাসের হিসাব ও পে-স্লিপ</h3>
        @if(!$history)
            <p class="sb-none">অফিস বেতন বা কমিশন ঠিক করলে এখানে প্রতি মাসের হিসাব আসবে।</p>
        @else
            <table class="sb-table sb-stack" data-no-wrap data-rsp="off">
                <thead><tr><th>মাস</th><th class="text-end">বেতন</th><th class="text-end">কমিশন</th><th class="text-end">বোনাস</th><th class="text-end">পেয়েছি</th><th class="text-end">বাকি</th><th></th></tr></thead>
                <tbody>@foreach($history as $m => $h)
                    <tr><td class="full fw-bold">{{ $name($m) }}</td><td class="text-end" data-label="বেতন">{{ Bn::tk($h['salary']) }}</td><td class="text-end" data-label="কমিশন">{{ Bn::tk($h['commission']) }}</td>
                        <td class="text-end" data-label="বোনাস">{{ $h['bonus'] > 0 ? Bn::tk($h['bonus']) : '—' }}</td><td class="text-end" data-label="পেয়েছি">{{ Bn::tk($h['paid']) }}</td><td class="text-end" data-label="বাকি">{{ Bn::tk($h['due']) }}</td>
                        <td class="full"><a target="_blank" rel="noopener" href="{{ route('subadmin.money.slip', $of + ['month' => $m]) }}">পে-স্লিপ</a></td></tr>
                @endforeach</tbody>
            </table>
            <p class="mt-3 mb-0 d-flex flex-wrap align-items-center gap-2">আয়ের সনদ: @foreach($years as $y)<a class="s3d-btn s3d-btn--slate s3d-btn--sm" target="_blank" rel="noopener" href="{{ route('subadmin.money.certificate', $of + ['year' => $y]) }}">{{ Bn::digits($y) }}</a> @endforeach</p>
        @endif
    </section>
    <script>
    (function () {
        var form = document.getElementById('dayForm'), out = document.getElementById('dayTotal'), want = Number(form.dataset.expected);
        var show = function (n) { return '৳' + n.toLocaleString('bn-BD', { maximumFractionDigits: 2 }); };
        form.addEventListener('input', function () {
            var sum = 0, any = false;
            form.querySelectorAll('[data-note]').forEach(function (i) { if (i.value !== '') { any = true; sum += Number(i.value) * Number(i.dataset.note); } });
            var gap = Math.round((sum - want) * 100) / 100;
            out.textContent = !any ? '' : 'মোট ' + show(sum) + (gap === 0 ? ', মিলেছে' : ', ' + (gap > 0 ? 'বেশি ' : 'কম ') + show(Math.abs(gap)));
        });
    })();
    </script>
@endsection
