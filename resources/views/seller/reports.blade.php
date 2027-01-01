@extends('seller.layout')
@section('title', 'রিপোর্ট')
@php
    use App\Support\Bn; use App\Http\Controllers\Seller\ReportController as R;
    $of = auth()->user()->isAdmin() ? ['seller_id' => $seller->id] : [];
    $keep = $of + ['r' => $tab, 'from' => $from, 'to' => $to];
    $counts = ['কপি', 'বিল', 'কতবার'];
    $dated = !in_array($tab, ['age', 'year'], true);
    $ranges = ['আজ' => [today(), today()], '৭ দিন' => [today()->subDays(6), today()], 'এ মাস' => [today()->startOfMonth(), today()], 'গত মাস' => [today()->subMonthNoOverflow()->startOfMonth(), today()->subMonthNoOverflow()->endOfMonth()], 'এ বছর' => [today()->startOfYear(), today()]];
@endphp
@section('page')
    <div class="sb-pills" role="group" aria-label="রিপোর্ট">@foreach(R::TABS as $k => $w)<a href="{{ route('subadmin.reports', ['r' => $k] + $keep) }}" @class(['active' => $tab === $k])>{{ $w }}</a>@endforeach</div>
    @if($dated)
        <div class="d-flex flex-wrap gap-2 align-items-center">
            @php $now = collect($ranges)->search(fn ($p) => $from === $p[0]->toDateString() && $to === $p[1]->toDateString()); @endphp
            <div class="sb-pills">@foreach($ranges as $w => [$a, $b])<a href="{{ route('subadmin.reports', ['from' => $a->toDateString(), 'to' => $b->toDateString()] + $keep) }}" @class(['active' => $now === $w])>{{ $w }}</a>@endforeach</div>
            <form method="GET" action="{{ route('subadmin.reports') }}" class="d-flex flex-wrap gap-2 sp-range">
                @foreach($of + ['r' => $tab] as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
                <input type="date" name="from" value="{{ $from }}" class="form-control form-control-sm w-auto" aria-label="কবে থেকে"><input type="date" name="to" value="{{ $to }}" class="form-control form-control-sm w-auto" aria-label="কবে পর্যন্ত">
                <button class="s3d-btn s3d-btn--blue s3d-btn--sm">দেখুন</button>
            </form>
        </div>
        <div class="s3d-stats">
            <div class="s3d-stat"><small>{{ Bn::num($sums['bills']) }}টি বিলে বিক্রি</small><b>{{ Bn::tk($sums['sales']) }}</b></div>
            <div class="s3d-stat s3d-stat--green"><small>আদায়</small><b>{{ Bn::tk($sums['collected']) }}</b></div>
            <div class="s3d-stat s3d-stat--rose"><small>বাকি</small><b>{{ Bn::tk($sums['due']) }}</b></div>
            <div class="s3d-stat s3d-stat--violet"><small>ছাড় দিয়েছি</small><b>{{ Bn::tk($sums['discount']) }}</b></div>
            <div class="s3d-stat s3d-stat--amber"><small>খরচ</small><b>{{ Bn::tk($sums['expense']) }}</b></div>
        </div>
    @endif
    <section class="s3d-card" style="--c:#4338ca">
        <div class="d-flex justify-content-between flex-wrap gap-2 mb-2"><h3 class="mb-0">{{ R::TABS[$tab] }} রিপোর্ট</h3><a class="small" data-no-loading href="{{ route('subadmin.reports', $keep + ['export' => 'csv']) }}">CSV নামান</a></div>
        @if(!$rows)<p class="sb-none">এই সময়ে কোনো হিসাব নেই।</p>
        @else
            <table class="sb-table sb-stack" data-no-wrap data-rsp="off">
                <thead><tr>@foreach($head as $i => $h)<th @class(['text-end' => $i > 0])>{{ $h }}</th>@endforeach</tr></thead>
                <tbody>@foreach($rows as $row)<tr>@foreach(array_values($row) as $i => $v)<td @class(['text-end' => $i > 0, 'full fw-bold' => $i === 0, 'text-danger' => $i > 0 && $v < 0]) @if($i) data-label="{{ $head[$i] }}" @endif>{{ $i === 0 ? $v : (in_array($head[$i], $counts, true) ? Bn::num($v) : Bn::tk($v)) }}</td>@endforeach</tr>@endforeach</tbody>
            </table>
        @endif
    </section>
    <div class="sb-two">
        <section class="s3d-card" style="--c:#059669">
            <h3>মাসের রিপোর্ট কাগজে বা PDF-এ</h3>
            <form method="GET" action="{{ route('subadmin.reports.month') }}" target="_blank" rel="noopener" class="d-flex flex-wrap gap-2">
                @foreach($of as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
                <input type="month" name="month" class="form-control w-auto" value="{{ now()->format('Y-m') }}" max="{{ now()->format('Y-m') }}" aria-label="মাস">
                <button class="s3d-btn s3d-btn--green s3d-btn--sm">খুলুন</button>
            </form>
            <small class="text-muted">প্রিন্টের জানালায় “Save as PDF” বেছে নিলে ফাইল হবে।</small>
        </section>
        <section class="s3d-card" style="--c:#0891b2">
            <h3>ইমেইলে রিপোর্ট</h3>
            <form method="POST" action="{{ route('subadmin.reports.mail') }}" class="d-flex flex-wrap gap-2">
                @include('seller.partials.own')
                <select name="mail_report" class="form-select w-auto" aria-label="কখন যাবে">@foreach(R::MAILS as $k => $w)<option value="{{ $k }}" @selected($mail === $k)>{{ $w }}</option>@endforeach</select>
                <button class="s3d-btn s3d-btn--sm">সংরক্ষণ</button>
            </form>
        </section>
    </div>
@endsection
