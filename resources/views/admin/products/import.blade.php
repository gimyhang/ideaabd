@extends('layouts.admin')
@php
    use App\Support\Bn;
    $new = collect($plan['rows'])->whereNull('id')->count();
    $changed = count($plan['rows']) - $new;
@endphp
@section('title', 'এক্সেল: দেখে নিন')
@section('heading', 'এক্সেল: দেখে নিন')
@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.products.index') }}">পণ্য</a></li><li class="breadcrumb-item active" aria-current="page">এক্সেল থেকে</li>
@endsection
@push('styles')<link rel="stylesheet" href="{{ asset('css/admin-products.css') }}?v={{ @filemtime(public_path('css/admin-products.css')) ?: 1 }}">@endpush
@section('content')
<div class="d-flex flex-column gap-3">
    <form method="POST" action="{{ route('admin.products.import') }}" class="adm-card p-3 pr-ask">
        @csrf<input type="hidden" name="key" value="{{ $key }}"><input type="hidden" name="back" value="{{ $back }}">
        <div><b>@bn($new)টি নতুন উঠবে, @bn($changed)টি বদলাবে।</b> @bn($plan['same'])টিতে কোনো বদল নেই। এখনো কিছু সেভ হয়নি।</div>
        <div class="d-flex gap-2 flex-wrap"><a href="{{ $back }}" class="btn btn-outline-secondary pr-btn">থাক, ফিরে যাই</a>@if($plan['rows'])<button class="btn btn-primary pr-btn">হ্যাঁ, তুলুন</button>@endif</div>
    </form>
    @if($plan['bad'])
        <section class="adm-card p-3"><h2 class="pr-h2 is-bad">@bn(count($plan['bad']))টি সারি বাদ যাবে</h2><ul class="mb-0 pr-scroll">@foreach($plan['bad'] as $b)<li>{{ $b }}</li>@endforeach</ul></section>
    @endif
    @if($plan['notes'])
        <section class="adm-card p-3"><h2 class="pr-h2">খেয়াল করুন</h2><ul class="mb-0 pr-scroll">@foreach($plan['notes'] as $b)<li>{{ $b }}</li>@endforeach</ul></section>
    @endif
    @if($plan['rows'])
        <div class="adm-card p-0 overflow-hidden"><div class="table-responsive">
            <table class="table align-middle mb-0 pr-table">
                <thead><tr><th class="ps-3">সারি</th><th>পণ্য</th><th class="pe-3">কী বদলাবে</th></tr></thead>
                <tbody>
                    @foreach(array_slice($plan['rows'], 0, 300) as $r)
                        <tr><td class="ps-3">@bn($r['line'])</td><td class="fw-bold">{{ $r['title'] }} @unless($r['id'])<span class="pr-pill pr-pill--success">নতুন</span>@endunless</td>
                            <td class="pe-3">@foreach($r['changes'] as $field => [$a, $b])<div class="pr-t-sub">{{ \App\Support\ProductLog::FIELDS[$field] ?? \App\Support\ProductSheet::COLUMNS[$field] ?? $field }}: @if($r['id'])<s>{{ \App\Support\ProductLog::say($field, $a) }}</s> → @endif<b>{{ \App\Support\ProductLog::say($field, $b) }}</b></div>@endforeach</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div></div>
        @if(count($plan['rows']) > 300)<p class="text-muted">প্রথম ৩০০টি দেখানো হলো। বাকিগুলোও উঠবে।</p>@endif
    @endif
</div>
@endsection
