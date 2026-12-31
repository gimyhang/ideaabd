@extends('layouts.admin')
@php
    use App\Support\Bn;
    $rows = ['sales' => ['বিক্রি', 1], 'collected' => ['আদায়', 1], 'due' => ['ক্রেতার বাকি', 1], 'online' => ['অনলাইন বিক্রি', 1], 'pos' => ['কাউন্টারে বিক্রি', 1], 'discount' => ['ছাড়', 1], 'expense' => ['খরচ', 1], 'cash' => ['হাতে নগদ (আজ)', 1], 'bills' => ['বিল', 0], 'copies' => ['বিক্রীত কপি', 0], 'books' => ['কত রকম বই', 0], 'customers' => ['ক্রেতা', 0], 'present' => ['উপস্থিত দিন', 0]];
    $less = ['due', 'discount', 'expense', 'cash'];   // smaller is better
@endphp
@section('title', 'দুই সেলারের তুলনা')
@section('heading', 'দুই সেলারের তুলনা')
@section('breadcrumb')<li class="breadcrumb-item"><a href="{{ route('admin.seller-control.index') }}">সেলার নিয়ন্ত্রণ</a></li><li class="breadcrumb-item active" aria-current="page">তুলনা</li>@endsection
@section('content')
@include('admin.seller-control._top')
<div class="sb-page" data-no-brief>
    <form method="GET" class="d-flex flex-wrap gap-2 align-items-end">
        @foreach(['a' => 'প্রথম সেলার', 'b' => 'দ্বিতীয় সেলার'] as $k => $w)<label class="small fw-bold">{{ $w }}<select name="{{ $k }}" class="form-select"><option value="">বেছে নিন</option>@foreach($sellers as $s)<option value="{{ $s->id }}" @selected(($sides[$k]['seller']->id ?? null) === $s->id)>{{ $s->name }}</option>@endforeach</select></label>@endforeach
        <label class="small fw-bold">মাস<input type="month" name="month" class="form-control" value="{{ $month }}" max="{{ now()->format('Y-m') }}"></label>
        <button class="s3d-btn s3d-btn--blue s3d-btn--sm">তুলনা করুন</button>
    </form>
    @if(count($sides) < 2)<p class="sb-none">দুজন সেলার বেছে নিন।</p>
    @else
        <section class="s3d-card" style="--c:#4338ca">
            <table class="sb-table" data-no-wrap data-rsp="off"><thead><tr><th></th>@foreach($sides as $s)<th class="text-end">{{ $s['seller']->name }}</th>@endforeach</tr></thead>
                <tbody>@foreach($rows as $k => [$label, $money])@php [$x, $y] = [$sides['a']['figures'][$k], $sides['b']['figures'][$k]]; $best = $x == $y ? null : (($x > $y) !== in_array($k, $less, true) ? 'a' : 'b'); @endphp
                    <tr><td>{{ $label }}</td>@foreach($sides as $key => $s)<td @class(['text-end', 'fw-bold text-success' => $best === $key])>{{ $money ? Bn::tk($s['figures'][$k]) : Bn::num($s['figures'][$k]) }}</td>@endforeach</tr>@endforeach</tbody></table>
        </section>
        <div class="sb-two">@foreach($sides as $s)<section class="s3d-card" style="--c:#0e7490"><h3>{{ $s['seller']->name }}: বেশি বিক্রি হওয়া বই</h3>@forelse($s['top'] as $b)<div class="sb-line small"><span>{{ $b['title'] }}</span><b>{{ Bn::num($b['qty']) }} কপি</b></div>@empty<p class="sb-none">এ মাসে বিক্রি নেই।</p>@endforelse</section>@endforeach</div>
    @endif
</div>
@endsection
