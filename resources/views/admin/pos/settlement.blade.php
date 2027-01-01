@extends('layouts.admin')
@php use App\Support\Bn; $name = $team['name'] ?? $stall->name; $sum = fn ($k) => array_sum(array_column($people, $k)); $columns = array_filter($columns, fn ($label, $k) => in_array($k, ['bills', 'copies', 'sales', 'cash', 'commission', 'paid', 'due'], true) || array_filter(array_column($people, $k)), ARRAY_FILTER_USE_BOTH); $gap = round($drawers['counted'] - $drawers['expected'], 2); @endphp

@section('title', 'মেলার চূড়ান্ত হিসাব')
@section('heading', 'মেলার চূড়ান্ত হিসাব')

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.pos.stalls.index') }}">স্টল</a></li>
    <li class="breadcrumb-item"><a href="{{ route('admin.pos.stalls.show', $stall) }}">{{ $stall->name }}</a></li>
    <li class="breadcrumb-item active" aria-current="page">চূড়ান্ত হিসাব</li>
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/seller-3d.css') }}?v={{ @filemtime(public_path('css/seller-3d.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/fair-stalls.css') }}?v={{ @filemtime(public_path('css/fair-stalls.css')) }}">
@endpush

@section('actions')
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('admin.pos.stalls.settlement', [$stall, 'export' => 'csv']) }}" class="s3d-btn s3d-btn--green s3d-btn--sm" data-no-loading>এক্সেলে নামান</a>
        <button type="button" class="s3d-btn s3d-btn--slate s3d-btn--sm" onclick="window.print()">প্রিন্ট</button>
    </div>
@endsection

@section('content')
<div class="fs">
    <p class="fw-bold mb-3">{{ $name }}, {{ Bn::date($from) }} – {{ Bn::date($to) }}</p>
    <div class="fs-facts">
        <section class="s3d-card" style="--c: #b91c1c"><h3>টার্গেট</h3>
            @if($team)<p class="mb-0">{{ Bn::tk($team['target']) }}-এর মধ্যে <b>{{ Bn::tk($team['sales']) }}</b><br>{{ $team['reached'] ? Bn::date($team['reached']) . ' তারিখে পূরণ' : 'বাকি ' . Bn::tk($team['left']) }}</p>@else<p class="mb-0 text-muted">ঠিক করা নেই।</p>@endif</section>
        <section class="s3d-card" style="--c: #1d4fc4"><h3>ড্রয়ারের টাকা</h3>
            <p class="mb-0">@if($drawers['checked'])থাকার কথা {{ Bn::tk($drawers['expected']) }}, গোনা হয়েছে {{ Bn::tk($drawers['counted']) }}<br><b class="{{ $gap == 0 ? 'text-success' : 'text-danger' }}">{{ $gap == 0 ? 'মিলেছে' : Bn::tk(abs($gap)) . ($gap > 0 ? ' বেশি' : ' কম') }}</b>@else এখনো গোনা হয়নি @endif @if($drawers['open']) · {{ Bn::num($drawers['open']) }}টি খোলা @endif @if($drawers['uncounted']) · {{ Bn::num($drawers['uncounted']) }}টি গোনা বাকি @endif</p></section>
        <section class="s3d-card" style="--c: #047857"><h3>বই</h3>
            <p class="mb-0">স্টক থেকে বিক্রি <b>{{ Bn::num($books['sold']) }}</b> কপি<br>স্টলে আছে {{ Bn::num($books['here']) }} কপি@if($books['preorders']) · {{ Bn::num($books['preorders']) }}টি প্রি-অর্ডার দেওয়া বাকি @endif</p></section>
        @if($given->isNotEmpty())
            <section class="s3d-card" style="--c: #a84a08"><h3>অন্য প্রকাশনীর জমা বই</h3>
                <p class="mb-0">নিয়েছি {{ Bn::num($given->sum('sum.copies')) }}, বিক্রি {{ Bn::num($given->sum('sum.sold')) }}, ফেরত {{ Bn::num($given->sum('sum.returned')) }}, বাকি {{ Bn::num($given->sum('sum.left')) }} কপি<br>
                    তাঁদের পাওনা <b>{{ Bn::tk($given->sum('sum.owed') + $given->sum('sum.due')) }}</b> · <a href="{{ route('admin.pos.stalls.receipts', $stall) }}">চালান দেখুন</a></p></section>
        @endif
    </div>
    <section class="s3d-card" style="--c: #6d32d6">
        <h3>সেলারদের হিসাব</h3>
        <div class="fs-pay"><table class="fs-table">
            <thead><tr><th>সেলার</th>@foreach($columns as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
            <tbody>
                @forelse($people as $p)
                    <tr><td>@if($p['id'])<a href="{{ route('admin.registrations.pay', $p['id']) }}">{{ $p['name'] }}</a>@else{{ $p['name'] }}@endif</td>@foreach($columns as $k => $label)<td @class(['fw-bold' => in_array($k, ['sales', 'due'], true), 'text-danger' => in_array($k, ['unmatched', 'due'], true) && $p[$k] > 0])>{{ in_array($k, ['bills', 'copies'], true) ? Bn::num($p[$k]) : Bn::tk($p[$k]) }}</td>@endforeach</tr>
                @empty<tr><td colspan="{{ count($columns) + 1 }}">কোনো বিক্রি নেই।</td></tr>@endforelse
            </tbody>
            <tfoot><tr><th>মোট</th>@foreach($columns as $k => $label)<th>{{ in_array($k, ['bills', 'copies'], true) ? Bn::num($sum($k)) : Bn::tk($sum($k)) }}</th>@endforeach</tr></tfoot>
        </table></div>
        <p class="small text-muted mb-0 mt-2">বিক্রি মেলার দিনগুলোর। সম্মানী, কমিশন ও পরিশোধ {{ collect($months)->map(fn ($m) => Bn::text(\Illuminate\Support\Carbon::createFromFormat('!Y-m', $m)->locale('bn')->translatedFormat('F Y')))->implode(' ও ') ?: '—' }} মাসের পুরো হিসাব।</p>
    </section>
</div>
@endsection
