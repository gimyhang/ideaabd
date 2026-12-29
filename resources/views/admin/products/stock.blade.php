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
    $why = ['sale_out' => 'অর্ডারে বিক্রি', 'sale_return' => 'অর্ডার বাতিল বা ফেরত', 'purchase_in' => 'কেনা হয়েছে', 'purchase_void' => 'কেনা বাতিল', 'manual' => 'হাতে বদল', 'write_off' => 'নষ্ট বা হারানো', 'adjustment_in' => 'অর্ডার বাতিল বা ফেরত', 'adjustment_out' => 'সংশোধন'];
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
            <a class="btn btn-outline-secondary pr-act" href="{{ route('admin.products.edit', $product->id) }}">সম্পাদনায় ফিরুন</a>
        @endunless
    </section>
    @unless($product->trashed())
    <div class="pr-two">
        <form method="POST" action="{{ route('admin.products.batch', $product->id) }}" class="adm-card p-3">
            @csrf
            <h2 class="pr-h2">নতুন চালান তুলুন</h2>
            <div class="pf-grid">
                <div class="pf-field"><label for="bQ">কতটি এসেছে</label><input id="bQ" type="text" inputmode="numeric" name="quantity" value="{{ old('quantity') }}" class="form-control" required></div>
                <div class="pf-field"><label for="bE">মেয়াদ শেষ</label>@include('admin.products._day', ['name' => 'expires_on', 'id' => 'bE', 'value' => old('expires_on')])</div>
                <div class="pf-field"><label for="bC">চালান নম্বর</label><input id="bC" type="text" name="code" value="{{ old('code') }}" maxlength="60" class="form-control"></div>
                @if($seeCost)<div class="pf-field"><label for="bP">প্রতিটির কেনা দাম</label><input id="bP" type="text" inputmode="decimal" name="cost_price" value="{{ old('cost_price') }}" class="form-control"></div>@endif
            </div>
            <p class="pf-hint mt-2">এটি শুধু স্টক বাড়ায়। খরচের হিসাবে তুলতে হলে ক্রয়ের মেমো করুন, তখন স্টক নিজেই বাড়বে।</p>
            <button class="btn btn-primary pr-btn">স্টকে তুলুন</button>
        </form>
        <form method="POST" action="{{ route('admin.products.stock.move', $product->id) }}" class="adm-card p-3">
            @csrf
            <h2 class="pr-h2">গুনে ঠিক করুন বা বাদ দিন</h2>
            <div class="pf-grid">
                <div class="pf-field"><label for="mvY">কেন</label><select id="mvY" name="why" class="form-select">@foreach(\App\Http\Controllers\Admin\ProductToolsController::WHY as $k => $l)<option value="{{ $k }}" @selected(old('why') === $k)>{{ $l }}</option>@endforeach</select></div>
                <div class="pf-field"><label for="mvN">কতটি (কমাতে −)</label><input id="mvN" type="text" name="change" value="{{ old('change') }}" class="form-control" required></div>
                <div class="pf-field"><label for="mvW">কিছু লিখে রাখতে চাইলে</label><input id="mvW" type="text" name="note" value="{{ old('note') }}" maxlength="200" class="form-control"></div>
            </div>
            <p class="pf-hint mt-2">নষ্ট, হারানো বা মেয়াদ শেষ বাছলে স্টক সব সময় কমবে।@if($lost > 0) এ পর্যন্ত বাদ গেছে @bn($lost)টি{{ $seeCost && $product->cost_price ? ', কেনা দামে ' . \App\Support\Bn::tk($lost * $product->cost_price) : '' }}।@endif</p>
            <button class="btn btn-primary pr-btn">বসান</button>
        </form>
    </div>
    @endunless
    @if($batches->isNotEmpty())
        <section class="adm-card p-0 overflow-hidden"><div class="table-responsive"><table class="table align-middle mb-0 pr-table">
            <thead><tr><th class="ps-3">চালান</th><th>কবে এসেছে</th><th>মেয়াদ</th><th class="text-end">এসেছিল</th><th class="text-end pe-3">বাকি</th></tr></thead>
            <tbody>@foreach($batches as $b)<tr><td class="ps-3">{{ $b->code ?: '—' }}</td><td>@bnDate($b->created_at)</td><td class="{{ $b->left_qty && $b->expires_on && $b->expires_on < now()->toDateString() ? 'is-bad' : '' }}">{{ $b->expires_on ? \App\Support\Bn::date($b->expires_on) : 'নেই' }}</td><td class="text-end">@bn($b->quantity)</td><td class="text-end pe-3 fw-bold">@bn($b->left_qty)</td></tr>@endforeach</tbody>
        </table></div></section>
    @endif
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
@push('scripts')<script src="{{ asset('js/admin-product-form.js') }}?v={{ @filemtime(public_path('js/admin-product-form.js')) ?: 1 }}"></script>@endpush
