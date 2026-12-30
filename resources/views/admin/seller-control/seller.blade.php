@extends('layouts.admin')
@php use App\Support\Bn; use App\Support\SellerRules; $off = (array) ($own['off'] ?? []); @endphp
@section('title', $seller->name . ' — সীমা ও অনুমতি')
@section('heading', $seller->name)
@section('breadcrumb')<li class="breadcrumb-item"><a href="{{ route('admin.seller-control.index') }}">সেলার নিয়ন্ত্রণ</a></li><li class="breadcrumb-item active" aria-current="page">{{ $seller->name }}</li>@endsection
@section('content')
@include('admin.seller-control._top')
<div class="sb-page" data-no-brief>
    <div class="d-flex flex-wrap gap-2">@foreach(['subadmin.dashboard' => 'ড্যাশবোর্ড', 'subadmin.money' => 'টাকা', 'subadmin.stock' => 'স্টক', 'subadmin.reports' => 'রিপোর্ট', 'subadmin.field' => 'মাঠের কাজ', 'subadmin.office' => 'কথা ও ডিভাইস'] as $r => $w)<a class="s3d-btn s3d-btn--slate s3d-btn--sm" href="{{ route($r, ['seller_id' => $seller->id]) }}">{{ $w }}</a>@endforeach</div>

    <form method="POST" action="{{ route('admin.seller-control.save', $seller) }}" class="sb-two">@csrf
        <section class="s3d-card" style="--c:#4338ca"><h3>সীমা</h3><p class="small text-muted">খালি রাখলে সবার নিয়ম চলবে।</p><div class="sb-form">@include('admin.seller-control._limits', ['common' => false, 'rules' => $common])</div></section>
        <section class="s3d-card" style="--c:#047857"><h3>কী কী করতে পারবেন</h3>
            @foreach(SellerRules::ABILITIES as $k => $w)<div class="form-check mb-1"><input type="checkbox" class="form-check-input" id="may{{ $k }}" name="may[]" value="{{ $k }}" @checked(!in_array($k, $off, true))><label for="may{{ $k }}">{{ $w }}</label></div>@endforeach
            <button class="s3d-btn s3d-btn--green mt-3">সংরক্ষণ</button>
        </section>
    </form>

    <div class="sb-two">
        <section class="s3d-card" style="--c:#a14f06"><h3>ব্যাজ</h3>
            @foreach($badges as $b)<div class="sb-line small"><span><b>{{ $b->title }}</b> · {{ $b->reason }}</span><span class="d-flex gap-2"><a target="_blank" rel="noopener" href="{{ route('subadmin.goals.certificate', $b) }}">সনদ</a><form method="POST" action="{{ route('admin.seller-control.badge-delete', $b) }}" onsubmit="return confirm('সরাবেন?')">@csrf @method('DELETE')<button class="btn btn-sm btn-link text-danger p-0">সরান</button></form></span></div>@endforeach
            <form method="POST" action="{{ route('admin.seller-control.badge', $seller) }}" class="sb-form mt-2">@csrf<label>নাম<input name="title" class="form-control" maxlength="191" required></label><label>কেন<input name="reason" class="form-control" maxlength="255"></label><button class="s3d-btn s3d-btn--amber s3d-btn--sm">ব্যাজ দিন</button></form>
        </section>
        <section class="s3d-card" style="--c:#be123c"><h3>চূড়ান্ত হিসাব ও ছাড়পত্র</h3>
            @foreach(['হাতে নগদ' => Bn::tk($final['cash']), 'হাতে বই' => Bn::num($final['copies']) . ' কপি', 'বেতন-কমিশনের বাকি' => Bn::tk($final['payable']), 'ক্রেতাদের বাকি' => Bn::tk($final['customers_due']), 'অপেক্ষমাণ আবেদন' => Bn::num($final['pending']) . 'টি'] as $k => $v)<div class="sb-line small"><span>{{ $k }}</span><b>{{ $v }}</b></div>@endforeach
            @if($final['titles'])<details class="small my-2"><summary>কোন কোন বই</summary>{{ implode(', ', $final['titles']) }}</details>@endif
            <details class="mt-2" @if($errors->has('left_on')) open @endif><summary>ছাড়পত্র তৈরি করুন</summary>
                <form method="POST" action="{{ route('admin.seller-control.clear', $seller) }}" class="sb-form" onsubmit="return confirm('ছাড়পত্র তৈরি হবে। ঠিক আছে?')">@csrf
                    <label>শেষ দিন<input type="date" name="left_on" class="form-control" max="{{ today()->toDateString() }}" value="{{ old('left_on', today()->toDateString()) }}" required></label><label>নোট<input name="note" class="form-control" maxlength="500" value="{{ old('note') }}"></label>
                    <div class="form-check wide"><input type="checkbox" class="form-check-input" id="duesSeen" name="dues_seen" value="1"><label for="duesSeen">ক্রেতাদের বাকি অফিস বুঝে নিয়েছে</label></div>
                    <div class="form-check wide"><input type="checkbox" class="form-check-input" id="closeIt" name="close" value="1"><label for="closeIt">সেলারের অ্যাকাউন্ট ও সহকারীদের প্রবেশ বন্ধ করুন</label></div>
                    <button class="s3d-btn s3d-btn--rose s3d-btn--sm">ছাড়পত্র দিন</button>
                </form></details>
            @foreach($clearances as $c)<div class="sb-line small"><span>{{ $c->number }} · {{ Bn::date($c->left_on) }}</span><a target="_blank" rel="noopener" href="{{ route('admin.seller-control.clearance', $c) }}">প্রিন্ট</a></div>@endforeach
        </section>
    </div>
</div>
@endsection
