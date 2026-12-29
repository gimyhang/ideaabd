@extends('layouts.admin')
@section('title', 'স্টকের ইতিহাস')
@section('heading', 'স্টকের ইতিহাস')
@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.products.' . $product->type) }}">{{ $product->type_label_bn }}</a></li>
    <li class="breadcrumb-item active" aria-current="page">স্টক</li>
@endsection
@push('styles')
<link rel="stylesheet" href="{{ asset('css/admin-products.css') }}?v={{ @filemtime(public_path('css/admin-products.css')) ?: 1 }}">
@endpush
@section('content')
@php
    $why = ['sale_out' => 'অর্ডারে বিক্রি', 'sale_return' => 'অর্ডার বাতিল বা ফেরত', 'purchase_in' => 'কেনা হয়েছে', 'purchase_void' => 'কেনা বাতিল', 'manual' => 'হাতে বদল', 'adjustment_in' => 'অর্ডার বাতিল বা ফেরত', 'adjustment_out' => 'সংশোধন'];
@endphp
<div class="d-flex flex-column gap-3">
    <section class="adm-card p-3 pr-stockhead">
        <img src="{{ $product->image_url }}" alt="" class="pr-thumb">
        <div class="flex-grow-1 min-w-0">
            <div class="fw-bold">{{ $product->title }}</div>
            <div class="pr-t-sub">{{ $product->sku }}</div>
        </div>
        <div><small class="pr-label">এখন আছে</small><div class="pr-kpi__value">@bn($product->stock)টি</div></div>
        @unless($product->trashed())
            <form method="POST" action="{{ route('admin.products.stock.move', $product->id) }}" class="d-flex flex-wrap gap-2 align-items-end">
                @csrf
                <div><label class="pr-label" for="mvN">কত বাড়বে (কমাতে −)</label><input id="mvN" type="number" name="change" class="form-control" style="width:130px" required></div>
                <div><label class="pr-label" for="mvW">কারণ</label><input id="mvW" type="text" name="note" maxlength="200" class="form-control" placeholder="যেমন: গুনে কম পাওয়া গেছে" required></div>
                <button class="btn btn-primary pr-btn">বসান</button>
            </form>
        @endunless
    </section>
    <section class="adm-card p-0 overflow-hidden">
        <div class="table-responsive">
            <table class="table align-middle mb-0 pr-table">
                <thead><tr><th class="ps-3">কখন</th><th>কী হয়েছে</th><th class="text-end">বদল</th><th class="text-end">তখন থাকল</th><th>সূত্র</th><th class="pe-3">কে</th></tr></thead>
                <tbody>
                    @forelse($logs as $l)
                        <tr>
                            <td class="ps-3 text-nowrap">@bnDate($l->created_at)</td>
                            <td>{{ $why[$l->type] ?? $l->type }}@if($l->note)<div class="pr-t-sub">{{ $l->note }}</div>@endif</td>
                            <td class="text-end fw-bold {{ $l->quantity_change < 0 ? 'text-danger' : 'text-success' }}">{{ $l->quantity_change < 0 ? '−' : '+' }}@bn(abs($l->quantity_change))</td>
                            <td class="text-end">@bn($l->stock_after)</td>
                            <td>@if($l->reference_type === 'Order' && $l->reference_id)<a href="{{ route('admin.ecommerce-orders', ['search' => \App\Models\Order::withTrashed()->whereKey($l->reference_id)->value('order_number')]) }}">অর্ডার</a>@else — @endif</td>
                            <td class="pe-3">{{ $l->user_name ?: 'নিজে থেকে' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">এখনো কোনো নড়াচড়া লেখা হয়নি। এই হিসাব শুরু হয়েছে নতুন হালনাগাদের পর থেকে।</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    {{ $logs->links() }}
</div>
@endsection
