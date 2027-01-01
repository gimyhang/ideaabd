@extends('layouts.admin')
@php use App\Support\Bn; $sum = $receipt->sum; $clean = ! $sum['sold'] && ! $sum['returned'] && $receipt->bills->isEmpty(); @endphp

@section('title', $receipt->giver_name . ': জমা বই')
@section('heading', $receipt->giver_name)

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.pos.stalls.show', $stall) }}">{{ $stall->name }}</a></li>
    <li class="breadcrumb-item"><a href="{{ route('admin.pos.stalls.receipts', $stall) }}">জমা বই</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $receipt->receipt_no }}</li>
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/seller-3d.css') }}?v={{ @filemtime(public_path('css/seller-3d.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/fair-stalls.css') }}?v={{ @filemtime(public_path('css/fair-stalls.css')) }}">
@endpush

@section('actions')
    <button type="button" class="s3d-btn s3d-btn--slate s3d-btn--sm" onclick="window.print()">প্রিন্ট</button>
@endsection

@section('content')
<div class="fs">
    @foreach(['success' => 'success', 'error' => 'danger'] as $k => $tone)
        @if(session($k))<div class="alert alert-{{ $tone }} py-2 fr-noprint"{{ $k === 'error' ? ' data-keep' : '' }}>{{ session($k) }}</div>@endif
    @endforeach
    @if($errors->any())<div class="alert alert-danger py-2 fr-noprint" data-keep>{{ $errors->first() }}</div>@endif

    <p class="mb-3">চালান <b>{{ $receipt->receipt_no }}</b> · {{ Bn::date($receipt->received_on) }} · আমাদের কমিশন <b>{{ Bn::text((string) $receipt->commission) }}%</b>@if($receipt->giver_phone) · {{ Bn::text($receipt->giver_phone) }}@endif @if($receipt->note)<br>{{ $receipt->note }}@endif</p>

    <form method="POST" action="{{ route('admin.pos.stalls.receipts.return', $receipt) }}" class="s3d-card" style="--c: #047857" id="receiptBooks">
        @csrf
        <h3>বই</h3>
        <div class="fr-scroll"><table class="fs-table fr-stack">
            <thead><tr><th>বই</th><th class="fs-n">দাম</th><th class="fs-n">তাঁর পাওনা, কপিতে</th><th class="fs-n">নিয়েছি</th><th class="fs-n">বিক্রি</th><th class="fs-n">ফেরত</th><th class="fs-n">বাকি</th>@if($sum['left'])<th class="fs-n fs-fair fr-noprint">এখন ফেরত</th>@endif</tr></thead>
            <tbody>
                @foreach($receipt->items as $i)
                    <tr><td><b>{{ $i->title }}</b></td><td class="fs-n" data-label="দাম">{{ Bn::tk($i->price) }}</td><td class="fs-n" data-label="তাঁর পাওনা, কপিতে">{{ Bn::tk($i->net) }}</td><td class="fs-n" data-label="নিয়েছি">@bn($i->quantity)</td><td class="fs-n" data-label="বিক্রি">@bn($i->sold)</td><td class="fs-n" data-label="ফেরত">@bn($i->returned)</td><td class="fs-n" data-label="বাকি">@bn($i->left)</td>
                        @if($sum['left'])<td class="fs-n fs-fair fr-noprint" data-label="এখন ফেরত">@if($i->left)<input type="hidden" name="seen[{{ $i->id }}]" value="{{ $i->left }}"><input class="form-control fr-back" name="back[{{ $i->id }}]" inputmode="numeric" maxlength="6" autocomplete="off" data-left="{{ Bn::num($i->left) }}" aria-label="{{ $i->title }}: ফেরত">@else — @endif</td>@endif</tr>
                @endforeach
            </tbody>
            <tfoot><tr><th>মোট</th><th></th><th></th><th class="fs-n">@bn($sum['copies'])</th><th class="fs-n">@bn($sum['sold'])</th><th class="fs-n">@bn($sum['returned'])</th><th class="fs-n">@bn($sum['left'])</th>@if($sum['left'])<th class="fr-noprint"></th>@endif</tr></tfoot>
        </table></div>
        @if($sum['left'])
            <div class="d-flex flex-wrap gap-2 mt-3 fr-noprint">
                <button class="s3d-btn s3d-btn--green" onclick="return confirm('লেখা কপিগুলো স্টল ও স্টক থেকে বাদ যাবে। ফেরত দিয়েছেন?')">ফেরত দিলাম</button>
                <button type="button" class="s3d-btn s3d-btn--slate" onclick="this.form.querySelectorAll('[data-left]').forEach(i => { i.value = i.dataset.left; })">বাকি সব বসান</button>
            </div>
        @endif
    </form>

    <section class="s3d-card" style="--c: #a84a08" id="receiptMoney">
        <h3>বিক্রি হওয়া কপির টাকা</h3>
        @foreach($receipt->bills->sortByDesc('id') as $b)
            <div class="sb-line"><span><a href="{{ route('admin.purchases.show', $b) }}"><b>বিল {{ $b->purchase_no }}</b></a><small class="d-block text-muted">{{ Bn::date($b->purchase_date) }} · {{ Bn::tk($b->grand_total) }}</small></span><b class="{{ $b->due_amount > 0 ? 'text-danger' : 'text-success' }}">{{ $b->due_amount > 0 ? 'বাকি ' . Bn::tk($b->due_amount) : 'পরিশোধ হয়েছে' }}</b></div>
        @endforeach
        @if($sum['unbilled'])
            <form method="POST" action="{{ route('admin.pos.stalls.receipts.bill', $receipt) }}" class="sb-line">@csrf
                <span><b>বিল বাকি: @bn($sum['unbilled']) কপি, {{ Bn::tk($sum['owed']) }}</b></span><button class="s3d-btn s3d-btn--blue s3d-btn--sm fr-noprint">বিল করুন</button></form>
        @elseif($receipt->bills->isEmpty())
            <p class="text-muted mb-0">এখনো কোনো কপি বিক্রি হয়নি।</p>
        @endif
    </section>

    @if($clean)
        <form method="POST" action="{{ route('admin.pos.stalls.receipts.destroy', $receipt) }}" class="fr-noprint" onsubmit="return confirm('চালানটি মুছবেন? কপিগুলো স্টল ও স্টক থেকে বাদ যাবে।')">@csrf @method('DELETE')<button class="s3d-btn s3d-btn--rose s3d-btn--sm">ভুল চালান মুছুন</button></form>
    @endif
</div>
@endsection
