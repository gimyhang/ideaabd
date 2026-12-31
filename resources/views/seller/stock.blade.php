@extends('seller.layout')
@section('title', 'স্টক')
@php
    use App\Support\Bn;
    $copies = $rows->sum(fn ($r) => max(0, $r['remaining']));
@endphp
@section('page')
    <div class="s3d-stats">
        <div class="s3d-stat"><small>হাতে মোট বই</small><b>{{ Bn::num($copies) }} কপি</b></div>
        <div class="s3d-stat s3d-stat--green"><small>মোট মূল্য (মুদ্রিত দামে)</small><b>{{ Bn::tk($rows->sum('worth')) }}</b></div>
        <div class="s3d-stat s3d-stat--violet"><small>বিক্রি হয়েছে</small><b>{{ Bn::num($rows->sum('sold')) }} কপি</b></div>
        <div class="s3d-stat s3d-stat--rose"><small>শেষের দিকে ({{ Bn::num($low) }} বা কম)</small><b>{{ Bn::num($rows->where('low', true)->count()) }}টি বই</b></div>
    </div>

    @if($incoming->isNotEmpty() && !$helper)
        <section class="s3d-card" style="--c:#d97706">
            <h3>অফিস থেকে আসছে</h3>
            @foreach($incoming as $e)
                <form method="POST" action="{{ route('subadmin.stock.receive', $e) }}" class="sb-line">
                    @include('seller.partials.own')
                    <span><b>{{ $e->title }}</b> · {{ Bn::num($e->quantity) }} কপি <small class="text-muted d-block">{{ Bn::date($e->entry_date) }}{{ $e->note ? ' · ' . $e->note : '' }}</small></span>
                    <label class="small">পেয়েছি <input type="number" name="got" value="{{ $e->quantity }}" min="0" max="{{ $e->quantity }}" class="form-control form-control-sm d-inline-block" style="width: 80px" inputmode="numeric" required></label>
                    <button class="s3d-btn s3d-btn--green s3d-btn--sm">বুঝে পেয়েছি</button>
                </form>
            @endforeach
        </section>
    @endif

    <section class="s3d-card" style="--c:#0f766e">
        <h3>আমার হাতের বই</h3>
        @if($rows->isEmpty())
            <p class="sb-none">অফিস এখনো আপনার নামে কোনো বই ইস্যু করেনি। নিচে চাহিদা পাঠাতে পারেন। <a href="{{ route('subadmin.books', auth()->user()->isAdmin() ? ['seller_id' => $seller->id] : []) }}" class="fw-bold">সব বইয়ের তালিকা দেখুন</a></p>
        @else
            <form method="POST" action="{{ route('subadmin.stock.count') }}" id="countForm">
                @include('seller.partials.own')
                <table class="sb-table sb-stack" data-no-wrap data-rsp="off">
                    <thead><tr><th>বই</th><th class="text-end">পেয়েছি</th><th class="text-end">বিক্রি</th><th class="text-end">ফেরত</th><th class="text-end">নষ্ট</th><th class="text-end">হাতে আছে</th><th class="text-end">মূল্য</th><th class="text-end">অফিসে</th><th data-count hidden>গুনে পেলাম</th></tr></thead>
                    <tbody>
                    @foreach($rows as $r)
                        <tr>
                            <td class="full fw-bold">{{ $r['title'] }}@if($r['low']) <span class="badge bg-danger">{{ $r['remaining'] <= 0 ? 'শেষ' : 'কম' }}</span>@endif</td>
                            <td class="text-end" data-label="পেয়েছি">{{ Bn::num($r['issue']) }}</td><td class="text-end" data-label="বিক্রি">{{ Bn::num($r['sold']) }}</td>
                            <td class="text-end" data-label="ফেরত">{{ Bn::num($r['return']) }}</td><td class="text-end" data-label="নষ্ট">{{ Bn::num($r['lost']) }}</td>
                            <td class="text-end fw-bold" data-label="হাতে আছে">{{ Bn::num($r['remaining']) }}</td><td class="text-end" data-label="মূল্য">{{ Bn::tk($r['worth']) }}</td><td class="text-end" data-label="অফিসে">{{ Bn::num($r['office']) }}</td>
                            <td data-count hidden data-label="গুনে পেলাম"><input type="number" name="counted[{{ $r['id'] }}]" min="0" class="form-control form-control-sm" style="width: 90px" inputmode="numeric" aria-label="{{ $r['title'] }} গুনে কত"></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                @unless($helper)
                    <div class="d-flex flex-wrap gap-2 align-items-center mt-3">
                        <button type="button" class="s3d-btn s3d-btn--slate s3d-btn--sm" id="countStart">মাস শেষের গোনা</button>
                        <button class="s3d-btn s3d-btn--green s3d-btn--sm" data-count hidden>গোনা জমা দিন</button>
                        <small class="text-muted" data-count hidden>হাতে নিয়ে গুনে লিখুন। খালি রাখলে সেই বই গোনা হয়নি ধরা হবে।</small>
                    </div>
                @endunless
            </form>
        @endif
    </section>

    @unless($helper)
        <div class="sb-two">
            <section class="s3d-card" style="--c:#2563eb">
                <h3>অফিসকে জানান</h3>
                <form method="POST" action="{{ route('subadmin.stock.ask') }}" class="sb-form" id="stockAsk">
                    @include('seller.partials.own')
                    <label class="wide">কী করতে চান
                        <select name="type" class="form-select">
                            @foreach(['stock_need' => 'বই লাগবে', 'stock_return' => 'অফিসে বই ফেরত দেব', 'stock_lost' => 'বই নষ্ট হয়েছে বা হারিয়েছে', 'stock_transfer' => 'আরেক সেলারকে বই দেব'] as $k => $w)<option value="{{ $k }}" @selected(old('type') === $k)>{{ $w }}</option>@endforeach
                        </select></label>
                    <div class="wide">@include('seller.partials.book-lines', ['id' => 'askBooks'])</div>
                    <label class="wide" data-for="stock_transfer">কোন সেলারকে
                        <select name="to" class="form-select"><option value="">বেছে নিন</option>@foreach($sellers as $id => $name)<option value="{{ $id }}" @selected((int) old('to') === $id)>{{ $name }}</option>@endforeach</select></label>
                    <label class="wide">নোট<input name="message" class="form-control" maxlength="500" value="{{ old('message') }}" placeholder="কবে লাগবে, কীভাবে নষ্ট হলো…"></label>
                    <button class="s3d-btn s3d-btn--blue s3d-btn--sm">পাঠান</button>
                </form>
            </section>
            <section class="s3d-card" style="--c:#7c3aed"><h3>আবেদনের অবস্থা</h3>@include('seller.partials.asks')</section>
        </div>
        <script>
        (function () {
            var form = document.getElementById('stockAsk'), type = form.elements.type;
            function show() { form.querySelectorAll('[data-for]').forEach(function (e) { e.hidden = e.dataset.for !== type.value; }); }
            type.addEventListener('change', show); show();
            var start = document.getElementById('countStart');
            if (start) start.addEventListener('click', function () { document.querySelectorAll('[data-count]').forEach(function (e) { e.hidden = false; }); start.hidden = true; });
        })();
        </script>
    @endunless
@endsection
