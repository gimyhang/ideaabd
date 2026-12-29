@extends('layouts.admin')

@section('title', 'পণ্য')
@section('heading', 'পণ্য')
@section('breadcrumb')
    <li class="breadcrumb-item active" aria-current="page">পণ্য</li>
@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('css/admin-products.css') }}?v={{ @filemtime(public_path('css/admin-products.css')) ?: 1 }}">
@endpush

@section('content')
@php
    $tone = ['electronics' => 'info', 'stationery' => 'success', 'appliance' => 'warning', 'grocery' => 'fresh'];
    $blurb = ['electronics' => 'গ্যাজেট ও যন্ত্র', 'stationery' => 'অফিস ও স্কুল', 'appliance' => 'ঘর ও রান্নাঘর', 'grocery' => 'রোজকার বাজার, অর্গানিক, সিজনাল, বিদেশি'];
@endphp
<div class="d-flex flex-column gap-3">

    <div class="hub-grid">
        @foreach($stats as $t => $st)
            <div class="hub-card hub-card--{{ $tone[$t] ?? 'info' }}">
                <div>
                    <div class="hub-card__name">{{ \App\Models\Product::TYPE_LABELS_BN[$t] ?? $st['label'] }}</div>
                    <div class="text-muted small fw-semibold">{{ $blurb[$t] ?? '' }}</div>
                </div>
                <div class="hub-card__num">@bn($st['total'])</div>
                <div class="hub-card__stats">
                    <span><b>@bn($st['active'])</b> দোকানে</span>
                    <span><b>@bn($st['low'])</b> স্টক কম</span>
                    <span><b>@bn($st['categories'])</b> ক্যাটাগরি</span>
                </div>
                <div class="d-flex gap-2 hub-card__go">
                    <a href="{{ route('admin.products.' . $t) }}" class="btn btn-primary pr-btn flex-fill">দেখুন</a>
                    <a href="{{ route('admin.products.create', ['type' => $t]) }}" class="btn btn-outline-primary pr-btn flex-fill">নতুন</a>
                </div>
            </div>
        @endforeach
    </div>

    <div class="adm-card p-0 overflow-hidden">
        <div class="px-3 py-3 fw-bold border-bottom">সম্প্রতি তোলা</div>
        @if($recent->isEmpty())
            <div class="pr-empty"><div class="pr-empty__title">এখনো কোনো পণ্য নেই</div><p class="text-muted mb-0">উপর থেকে একটি ধরন খুলে প্রথম পণ্যটি তুলুন।</p></div>
        @else
            <div class="table-responsive">
                <table class="table align-middle mb-0 pr-table">
                    <thead>
                        <tr><th class="ps-3">পণ্য</th><th>ধরন</th><th>ক্যাটাগরি</th><th class="text-end">দাম</th><th class="text-center">স্টক</th><th class="text-end pe-3">কাজ</th></tr>
                    </thead>
                    <tbody>
                        @foreach($recent as $prod)
                            <tr>
                                <td class="ps-3">
                                    <div class="d-flex align-items-center gap-2">
                                        <img src="{{ $prod->image_url }}" alt="" width="46" height="46" loading="lazy" class="pr-thumb"
                                             onerror="this.onerror=null;this.src='https://placehold.co/100x100/f1f5f9/64748b?text=%20';">
                                        <div class="min-w-0">
                                            <a href="{{ route('admin.products.edit', $prod->id) }}" class="pr-t-title">{{ $prod->title }}</a>
                                            <div class="pr-t-sub">{{ $prod->brand }}@if($prod->brand && $prod->sku) · @endif{{ $prod->sku }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td><span class="pr-pill pr-pill--{{ $tone[$prod->type] ?? 'info' }}">{{ $prod->type_label_bn }}</span></td>
                                <td class="text-muted">{{ $prod->category?->name ?? '—' }}</td>
                                <td class="text-end"><strong>৳@bn($prod->final_price)</strong></td>
                                <td class="text-center">
                                    <span class="pr-pill pr-pill--{{ $prod->stock <= 0 ? 'danger' : ($prod->isLow() ? 'warning' : 'success') }}">{{ $prod->stock <= 0 ? 'শেষ' : \App\Support\Bn::num($prod->stock) }}</span>
                                </td>
                                <td class="text-end pe-3"><a href="{{ route('admin.products.edit', $prod->id) }}" class="btn btn-primary pr-act">সম্পাদনা</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
