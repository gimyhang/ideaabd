@extends('layouts.admin')
@php
    use App\Support\Bn;
    $title = \App\Http\Controllers\Admin\ProductToolsController::ACTIONS[$action];
    $loss = collect($plan)->filter(fn ($r) => isset($r[1]['price']) || isset($r[1]['discount_price']))->filter(fn ($r) => $r[0]->cost_price && ($r[1]['discount_price'] ?? $r[1]['price'] ?? $r[0]->price) < $r[0]->cost_price)->count();
@endphp
@section('title', 'দেখে নিন: ' . $title)
@section('heading', 'দেখে নিন: ' . $title)
@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.products.' . $type) }}">{{ \App\Models\Product::TYPE_LABELS_BN[$type] }}</a></li>
    <li class="breadcrumb-item active" aria-current="page">একসঙ্গে বদল</li>
@endsection
@push('styles')<link rel="stylesheet" href="{{ asset('css/admin-products.css') }}?v={{ @filemtime(public_path('css/admin-products.css')) ?: 1 }}">@endpush
@section('content')
<div class="d-flex flex-column gap-3">
    <form method="POST" action="{{ route('admin.products.bulk') }}" class="adm-card p-3 pr-ask">
        @csrf
        <input type="hidden" name="action" value="{{ $action }}"><input type="hidden" name="value" value="{{ $value }}"><input type="hidden" name="until" value="{{ $until }}"><input type="hidden" name="back" value="{{ $back }}">
        @foreach($plan as [$p])<input type="hidden" name="ids[]" value="{{ $p->id }}">@endforeach
        <div>
            <b>@bn(count($plan))টি পণ্যে বদল হবে।</b> এখনো কিছু সেভ হয়নি।
            @if($until)<div>ছাড় চলবে @bnDate($until) পর্যন্ত। তারপর নিজে থেকেই আগের দাম দেখাবে।</div>@endif
            @if($action === 'offer' && ! $until)<div>শেষ তারিখ দেননি। নিজে না তোলা পর্যন্ত ছাড় চলবে।</div>@endif
            @if($loss && auth()->user()->hasPermission('purchases.manage'))<div class="is-bad">@bn($loss)টি পণ্যের দাম কেনা দামের নিচে নামবে।</div>@endif
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ $back }}" class="btn btn-outline-secondary pr-btn">থাক, ফিরে যাই</a>
            @if($plan)<button class="btn {{ $action === 'delete' ? 'btn-danger' : 'btn-primary' }} pr-btn">হ্যাঁ, করুন</button>@endif
        </div>
    </form>
    @if($skipped)
        <details class="adm-card p-3"><summary><b>@bn(count($skipped))টি বাদ যাবে</b></summary><ul class="mb-0 mt-2">@foreach($skipped as $s)<li>{{ $s }}</li>@endforeach</ul></details>
    @endif
    <div class="adm-card p-0 overflow-hidden"><div class="table-responsive">
        <table class="table align-middle mb-0 pr-table">
            <thead><tr><th class="ps-3">পণ্য</th><th class="text-end">এখন</th><th class="text-end pe-3">হবে</th></tr></thead>
            <tbody>
                @foreach($plan as [$p, $set])
                    @php
                        $was = Bn::tk($p->final_price); $will = $was;
                        if ($action === 'stock') { $was = Bn::num($p->stock) . 'টি'; $will = Bn::num($value) . 'টি'; }
                        elseif ($action === 'delete') { $will = 'ট্র্যাশে'; }
                        elseif ($action === 'expiry') { $was = $p->expires_on ? Bn::date($p->expires_on) : 'নেই'; $will = $value ? Bn::date($value) : 'নেই'; }
                        else { $new = $set['price'] ?? (float) $p->price; $off = array_key_exists('discount_price', $set) ? $set['discount_price'] : $p->discount_price; $will = Bn::tk($off ?: $new); }
                    @endphp
                    <tr><td class="ps-3"><span class="fw-bold">{{ $p->title }}</span><div class="pr-t-sub">{{ implode(' · ', array_filter([$p->pack_label, $p->sku])) }}</div></td><td class="text-end">{{ $was }}</td><td class="text-end pe-3 fw-bold">{{ $will }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div></div>
</div>
@endsection
