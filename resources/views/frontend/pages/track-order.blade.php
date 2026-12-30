@extends('layouts.app')

@section('title', 'অর্ডার ট্র্যাকিং — আইডিয়া প্রকাশন')
@section('meta_description', 'অর্ডার নম্বর ও মোবাইল নম্বর দিয়ে আপনার অর্ডারের বর্তমান অবস্থা দেখুন।')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/cart-page.css') }}?v={{ @filemtime(public_path('css/cart-page.css')) }}">
<style>
    .to-pay { border-top: 1px solid var(--bs-border-color); padding-top: .9rem; }
    .to-pay__head { cursor: pointer; font-weight: 600; font-size: .95rem; color: var(--bs-body-color); list-style: none; display: flex; align-items: center; gap: .5rem; }
    .to-pay__head::-webkit-details-marker { display: none; }
    .to-pay__head::after { content: ""; margin-left: auto; width: .55rem; height: .55rem; border: solid #64748b; border-width: 0 2px 2px 0; transform: rotate(45deg); transition: transform .15s; flex: none; }
    .to-pay[open] > .to-pay__head::after { transform: rotate(-135deg); }
    .to-pay__form { margin-top: .9rem; }
    .to-pay__label { display: block; font-size: .8rem; font-weight: 600; color: var(--bs-secondary-color); margin-bottom: .3rem; }
    .to-pay__wallets { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: .5rem; margin-bottom: .9rem; }
    .to-pay__wallet { position: relative; display: grid; gap: .1rem; padding: .6rem .75rem; border: 1.5px solid var(--bs-border-color); border-radius: .75rem; cursor: pointer; transition: border-color .15s, background .15s; }
    .to-pay__wallet input { position: absolute; opacity: 0; pointer-events: none; }
    .to-pay__wallet:has(input:checked) { border-color: var(--w); background: color-mix(in srgb, var(--w) 7%, var(--bs-body-bg)); }
    .to-pay__wallet:has(input:focus-visible) { outline: 2px solid var(--w); outline-offset: 2px; }
    .to-pay__wname { font-weight: 700; color: var(--w); font-size: .9rem; }
    .to-pay__wnum { font-size: .95rem; color: var(--bs-body-color); }
    .to-pay__wnote { font-size: .84rem; color: var(--bs-secondary-color); }
    .to-pay__hint { font-size: .86rem; color: var(--bs-secondary-color); margin: .75rem 0 0; }
</style>
@endpush

@section('content')
@php
    $steps = ['pending' => 'অর্ডার গৃহীত', 'confirmed' => 'নিশ্চিত', 'processing' => 'প্রস্তুত হচ্ছে', 'shipped' => 'পাঠানো হয়েছে', 'delivered' => 'পৌঁছেছে'];
    $keys = array_keys($steps);
    $current = isset($order) ? array_search($order->status, $keys, true) : false;
@endphp
<div class="container ct py-4 py-md-5" style="max-width: 720px;">
    <h1 class="h4 fw-bold mb-1">অর্ডার ট্র্যাকিং</h1>
    <p class="text-muted small mb-4">অর্ডারের সময় পাওয়া এসএমএসে অর্ডার নম্বর আছে। ওই নম্বর ও অর্ডারে দেওয়া মোবাইল নম্বর লিখুন।</p>

    @if($errors->any())
        <div class="alert alert-danger small py-2 px-3" role="alert">@foreach($errors->all() as $m)<div>{{ $m }}</div>@endforeach</div>
    @endif

    <form method="POST" action="{{ route('order.track.lookup') }}" class="card border-0 shadow-sm rounded-4 p-3 p-md-4 mb-4">
        @csrf
        <label class="form-label small fw-bold mb-1" for="trackOrderNo">অর্ডার নম্বর</label>
        <input id="trackOrderNo" type="text" name="order_number" class="form-control form-control-lg rounded-3 mb-3 font-monospace" placeholder="যেমন IDP-2026-0001" value="{{ old('order_number', $query['order_number'] ?? '') }}" autocomplete="off" required>
        <label class="form-label small fw-bold mb-1" for="trackPhone">মোবাইল নম্বর</label>
        <input id="trackPhone" type="tel" name="phone" class="form-control form-control-lg rounded-3 mb-3 font-monospace" inputmode="numeric" autocomplete="tel" placeholder="01XXXXXXXXX" value="{{ old('phone', $query['phone'] ?? '') }}" required>
        <button class="btn btn-primary btn-lg rounded-pill fw-bold">অর্ডার দেখুন</button>
    </form>

    @isset($order)
        <div class="card border-0 shadow-sm rounded-4 p-3 p-md-4">
            <div class="d-flex justify-content-between flex-wrap gap-2 mb-3">
                <div>
                    <div class="small text-muted">অর্ডার নম্বর</div>
                    <div class="fw-bold font-monospace">{{ $order->order_number }}</div>
                </div>
                <div class="text-md-end">
                    <div class="small text-muted">মোট বিল</div>
                    <div class="fw-bold text-primary">৳@bn(number_format($order->total_amount))</div>
                </div>
            </div>

            @if(in_array($order->status, \App\Support\OrderEffects::DEAD, true))
                <div class="alert alert-secondary mb-3">{{ $order->status === 'returned' ? 'এই অর্ডারের পণ্য ফেরত এসেছে।' : 'এই অর্ডারটি বাতিল করা হয়েছে।' }}</div>
            @else
                <ol class="list-unstyled d-grid gap-2 mb-3">
                    @foreach($steps as $key => $label)
                        @php $idx = array_search($key, $keys, true); $done = $current !== false && $idx <= $current; @endphp
                        <li class="d-flex align-items-center gap-2 {{ $done ? 'fw-semibold text-success' : 'text-muted' }}">
                            <span class="rounded-circle d-inline-block" style="width:12px;height:12px;background:{{ $done ? '#16a34a' : '#cbd5e1' }}"></span>{{ $label }}
                        </li>
                    @endforeach
                </ol>
            @endif

            @if($order->tracking_code)
                <div class="small mb-1">কুরিয়ার: <strong>{{ $order->courier_name ?: '—' }}</strong> · ট্র্যাকিং কোড: <strong class="font-monospace">{{ $order->tracking_code }}</strong></div>
            @endif
            @php
                $payState = \App\Support\OrderPayment::state($order);
            @endphp
            <p class="small text-body-secondary mb-2">অর্ডার করেছেন: {{ \App\Support\Bn::num($order->created_at->format('d/m/Y')) }} · শেষ খবর: {{ \App\Support\Bn::num($order->updated_at->format('d/m/Y')) }}</p>
            @include('partials.order-money')

            @if(!empty($paymentReported))
                <div class="alert alert-success small mt-3 mb-0" role="status">{{ $paymentReported }}</div>
            @endif

            @if(($canReport ?? false) && !empty($wallets))
                @php
                    $payErrors ??= null;
                    $payOld ??= [];
                    $picked = $payOld['method'] ?? (array_key_exists($order->payment_method, $wallets) ? $order->payment_method : array_key_first($wallets));
                    $isVerify = $payState === 'verify' && empty($paymentReported);
                @endphp
                <details class="to-pay mt-3" @if($payErrors || (!$isVerify && $order->payment_method !== 'cod')) open @endif>
                    <summary class="to-pay__head">
                        @if($isVerify)
                            আপনার TrxID <span class="font-monospace">{{ $order->transaction_id }}</span> যাচাই হচ্ছে। ভুল দিলে আবার জানান
                        @else
                            টাকা পাঠিয়েছেন? TrxID জানান
                        @endif
                    </summary>

                    <form method="POST" action="{{ route('order.track.payment') }}" class="to-pay__form" novalidate>
                        @csrf
                        <input type="hidden" name="order_number" value="{{ $query['order_number'] ?? $order->order_number }}">
                        <input type="hidden" name="phone" value="{{ $query['phone'] ?? '' }}">

                        @if($payErrors && $payErrors->any())
                            <div class="alert alert-danger small py-2 px-3 mb-3" role="alert">@foreach($payErrors->all() as $m)<div>{{ $m }}</div>@endforeach</div>
                        @endif

                        <div class="to-pay__label">যে মাধ্যমে পাঠিয়েছেন</div>
                        <div class="to-pay__wallets" role="radiogroup" aria-label="যে মাধ্যমে পাঠিয়েছেন">
                            @foreach($wallets as $key => $w)
                                <label class="to-pay__wallet" style="--w: {{ $w['color'] }}">
                                    <input type="radio" name="method" value="{{ $key }}" @checked($picked === $key)>
                                    <span class="to-pay__wname">{{ $w['label'] }}</span>
                                    <span class="to-pay__wnum font-monospace">{{ $w['number'] }}</span>
                                    <span class="to-pay__wnote">{{ $w['note'] }} · {{ $w['how'] }}</span>
                                </label>
                            @endforeach
                        </div>

                        <div class="row g-2">
                            <div class="col-sm-6">
                                <label class="to-pay__label" for="payTrx">ট্রানজেকশন আইডি (TrxID)</label>
                                <input id="payTrx" name="transaction_id" class="form-control rounded-3 font-monospace text-uppercase" maxlength="40" autocomplete="off" spellcheck="false" placeholder="যেমন 9JK4ABC12D" value="{{ $payOld['transaction_id'] ?? '' }}" required>
                            </div>
                            <div class="col-sm-6">
                                <label class="to-pay__label" for="payFrom">যে নম্বর থেকে পাঠিয়েছেন</label>
                                <input id="payFrom" name="payment_phone" type="tel" inputmode="numeric" class="form-control rounded-3 font-monospace" maxlength="25" placeholder="01XXXXXXXXX" value="{{ $payOld['payment_phone'] ?? '' }}" required>
                            </div>
                            <div class="col-sm-6">
                                <label class="to-pay__label" for="payAmt">কত টাকা পাঠিয়েছেন</label>
                                <input id="payAmt" name="amount" type="text" inputmode="decimal" maxlength="12" class="form-control rounded-3" value="{{ $payOld['amount'] ?? (float) $order->amountDue() }}">
                            </div>
                            <div class="col-sm-6 d-flex align-items-end">
                                <button class="btn btn-primary rounded-pill fw-bold w-100">পেমেন্ট জানান</button>
                            </div>
                        </div>
                        <p class="to-pay__hint">বিকাশ/নগদের ফিরতি মেসেজে TrxID থাকে। আমরা মিলিয়ে দেখার পর অর্ডারে পরিশোধিত দেখাবে।</p>
                    </form>
                </details>
            @endif

            @if($lines ?? [])
                <h2 class="ct-label mt-4">যা অর্ডার করেছেন</h2>
                <ul class="list-unstyled mb-0">
                    @foreach($lines as $l)
                        <li class="d-flex justify-content-between gap-3 py-2 border-top"><span>{{ $l['title'] }} × @bn($l['qty'])@if(! empty($l['arrives']))<br><small class="text-body-secondary">আসবে: {{ $l['arrives'] }}</small>@endif</span>@if($l['price'] !== null)<span class="text-nowrap">৳@bn(number_format($l['price'] * $l['qty']))</span>@endif</li>
                    @endforeach
                </ul>
            @endif

            @if($order->canBeCancelledByBuyer())
                <details class="op-more mt-3">
                    <summary>অর্ডারটি বাতিল করতে চাই</summary>
                    <form method="POST" action="{{ route('order.cancel', $order->order_number) }}" class="mt-2">
                        @csrf
                        <input type="hidden" name="phone" value="{{ $query['phone'] ?? '' }}">
                        <label class="ct-label" for="toReason">কারণ (না লিখলেও চলবে)</label>
                        <input id="toReason" name="reason" class="form-control mb-2" maxlength="300">
                        <button class="btn btn-danger">অর্ডার বাতিল করুন</button>
                    </form>
                </details>
            @endif
            <p class="ct-fine mt-3 mb-0">কিছু জানতে চাইলে ফোন করুন: <a href="tel:{{ \App\Support\SiteSetting::helplinePhone() }}">{{ \App\Support\SiteSetting::helplinePhone() }}</a></p>

            @if($needsVerification ?? false)
                <div class="alert alert-warning small mt-3 mb-0" role="alert">
                    আপনার অ্যাকাউন্টের মোবাইল/ইমেইল এখনও যাচাই হয়নি। অর্ডার বাতিল বা পরিবর্তন করতে হলে আগে <a href="{{ route('my-account') }}" class="fw-bold">যাচাই করুন</a>।
                </div>
            @endif
        </div>
    @endisset
</div>
@endsection
