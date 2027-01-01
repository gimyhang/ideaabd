@extends('seller.layout')
@section('title', 'লক্ষ্য ও প্রতিযোগিতা')
@php
    use App\Support\Bn; use App\Models\SellerGoal; use App\Models\SellerContest;
    $admin = auth()->user()->isAdmin();
    $of = $admin ? ['seller_id' => $seller->id] : [];
    $score = fn ($c, $v) => $c->metric === 'copies' ? Bn::num($v) . ' কপি' : Bn::tk($v);
@endphp
@section('page')
    <div class="s3d-stats">
        <div class="s3d-stat s3d-stat--green"><small>এ মাসে বিক্রি</small><b>{{ Bn::tk($sales) }}</b></div>
        <div class="s3d-stat"><small>মাসের লক্ষ্য</small><b>{{ $target > 0 ? Bn::tk($target) : 'ঠিক হয়নি' }}</b></div>
        <div class="s3d-stat s3d-stat--violet"><small>এভাবে চললে মাস শেষে</small><b>{{ $forecast === null ? 'আর কয়েক দিন পর' : Bn::tk($forecast) }}</b></div>
        <div class="s3d-stat s3d-stat--amber"><small>আমার অবস্থান</small><b>{{ $place ? Bn::num($place) . ' নম্বর' : '—' }}</b></div>
    </div>
    @if($team)<section class="s3d-card" style="--c: #b91c1c">@include('seller.partials.team-target')</section>@endif
    @if($needPerDay > 0)<p class="mb-0">লক্ষ্যে পৌঁছাতে প্রতিদিন গড়ে <b>{{ Bn::tk($needPerDay) }}</b> বিক্রি দরকার।</p>@endif

    <div class="sb-two">
        <section class="s3d-card" style="--c:#059669">
            <h3>আমার লক্ষ্য</h3>
            @forelse($goals as $g)
                <div class="mb-3">
                    <div class="d-flex justify-content-between gap-2"><b>{{ SellerGoal::KINDS[$g['goal']->kind] }}@if($g['goal']->title): {{ $g['goal']->title }}@endif</b>
                        <form method="POST" action="{{ route('subadmin.goals.destroy', $g['goal']) }}" onsubmit="return confirm('লক্ষ্যটি মুছবেন?')">@include('seller.partials.own') @method('DELETE')<button class="btn btn-sm btn-link text-danger p-0">মুছুন</button></form></div>
                    <div class="s3d-progress"><i style="width: {{ $g['percent'] }}%"></i></div>
                    <small>{{ $g['goal']->kind === 'book' ? Bn::num($g['done']) . ' / ' . Bn::num($g['goal']->target) . ' কপি · ' . Bn::date($g['goal']->to_on) . ' পর্যন্ত' : Bn::tk($g['done']) . ' / ' . Bn::tk($g['goal']->target) }} · {{ $g['percent'] >= 100 ? 'হয়ে গেছে!' : Bn::num($g['percent']) . '%' }}</small>
                </div>
            @empty<p class="sb-none mb-3">এখনো কোনো লক্ষ্য ঠিক করা হয়নি।</p>@endforelse
            <details @if($errors->any() || !$goals) open @endif><summary>নতুন লক্ষ্য</summary>
                <form method="POST" action="{{ route('subadmin.goals.store') }}" class="sb-form" id="goalForm">
                    @include('seller.partials.own')
                    <label>ধরন<select name="kind" class="form-select">@foreach(SellerGoal::KINDS as $k => $w)<option value="{{ $k }}" @selected(old('kind') === $k)>{{ $w }}</option>@endforeach</select></label>
                    <label><span data-unit>কত টাকা</span><input type="number" name="target" min="1" class="form-control" inputmode="numeric" value="{{ old('target') }}" required></label>
                    <label class="wide" data-book hidden>বই<span class="d-block"><input type="hidden" name="book_id" value="{{ old('book_id') }}"><input type="text" class="form-control" placeholder="বই খুঁজে বেছে নিন" data-book-pick="{{ route('subadmin.books.search') }}"></span></label>
                    <label data-book hidden>কবে পর্যন্ত<input type="date" name="to_on" min="{{ today()->toDateString() }}" class="form-control" value="{{ old('to_on') }}"></label>
                    <button class="s3d-btn s3d-btn--green s3d-btn--sm">ঠিক করুন</button>
                </form>
            </details>
        </section>

        <section class="s3d-card" style="--c:#d97706">
            <h3>এ মাসের র‍্যাংকিং</h3>
            @foreach($ranking as $i => $r)
                @if($i < 10 || $r['id'] === $seller->id)
                    <div class="sb-line"><span><span class="sb-medal sb-medal--{{ $i + 1 }}">{{ Bn::num($i + 1) }}</span> <span @class(['ms-2', 'fw-bold' => $r['id'] === $seller->id])>{{ $r['name'] }}</span></span>
                        @if($admin || $r['id'] === $seller->id)<b>{{ Bn::tk($r['sales']) }}</b>@endif</div>
                @endif
            @endforeach
            @unless($admin)<p class="small text-muted mt-2 mb-0">অন্য সেলারের টাকার অঙ্ক শুধু অফিস দেখে।</p>@endunless
        </section>
    </div>

    @foreach($contests as ['contest' => $c, 'table' => $table])
        <section class="s3d-card" style="--c:#7c3aed">
            <h3>{{ $c->title }}</h3>
            <p class="small mb-2">{{ SellerContest::METRICS[$c->metric] ?? '' }} · {{ Bn::date($c->from_on) }} – {{ Bn::date($c->to_on) }}@if($c->prize) · পুরস্কার: <b>{{ $c->prize }}</b>@endif
                <span class="badge {{ $c->to_on->isPast() && !$c->to_on->isToday() ? 'bg-secondary' : 'bg-success' }}">{{ $c->to_on->isPast() && !$c->to_on->isToday() ? 'শেষ' : ($c->from_on->isFuture() ? 'শুরু হবে' : 'চলছে') }}</span></p>
            @foreach($table as $i => $r)
                @if($i < 3 || $r['id'] === $seller->id)<div class="sb-line"><span><span class="sb-medal sb-medal--{{ $i + 1 }}">{{ Bn::num($i + 1) }}</span> <span @class(['ms-2', 'fw-bold' => $r['id'] === $seller->id])>{{ $r['name'] }}</span></span>@if($admin || $r['id'] === $seller->id)<b>{{ $score($c, $r['score']) }}</b>@endif</div>@endif
            @endforeach
        </section>
    @endforeach

    <section class="s3d-card" style="--c:#e11d48">
        <h3>ব্যাজ ও সনদ</h3>
        @forelse($badges as $b)
            <div class="sb-line"><span><b>{{ $b->title }}</b>@if($b->reason)<small class="d-block text-muted">{{ $b->reason }}</small>@endif</span><a class="s3d-btn s3d-btn--amber s3d-btn--sm" target="_blank" rel="noopener" href="{{ route('subadmin.goals.certificate', [$b] + $of) }}">সনদ</a></div>
        @empty<p class="sb-none">মাসের সেরা হলে বা প্রতিযোগিতায় জিতলে ব্যাজ এখানে জমবে।</p>@endforelse
    </section>
    <script>
    (function () {
        var form = document.getElementById('goalForm'), kind = form.elements.kind;
        function show() { var book = kind.value === 'book'; form.querySelectorAll('[data-book]').forEach(function (e) { e.hidden = !book; }); form.querySelector('[data-unit]').textContent = book ? 'কত কপি' : 'কত টাকা'; }
        kind.addEventListener('change', show); show();
    })();
    </script>
@endsection
