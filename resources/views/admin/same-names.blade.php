@extends('layouts.admin')
@php use App\Support\Bn; use App\Support\SameNames; @endphp

@section('title', 'একই নামের প্রকাশনী ও ক্যাটাগরি')
@section('heading', 'একই নামের প্রকাশনী ও ক্যাটাগরি')

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.publishers') }}">প্রকাশনী</a></li>
    <li class="breadcrumb-item active" aria-current="page">একই নাম</li>
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/seller-3d.css') }}?v={{ @filemtime(public_path('css/seller-3d.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/fair-stalls.css') }}?v={{ @filemtime(public_path('css/fair-stalls.css')) }}">
@endpush

@section('content')
<div class="fs">
    @foreach(['success' => 'success', 'error' => 'danger'] as $k => $tone)
        @if(session($k))<div class="alert alert-{{ $tone }} py-2"{{ $k === 'error' ? ' data-keep' : '' }}>{{ session($k) }}</div>@endif
    @endforeach
    @if($errors->any())<div class="alert alert-danger py-2" data-keep>{{ $errors->first() }}</div>@endif

    <div class="fs-two fs-two--even">
        @foreach(SameNames::KINDS as $kind => $label)
            <section class="s3d-card" style="--c: {{ $kind === 'publisher' ? '#1d4fc4' : '#6d32d6' }}" id="{{ $kind }}">
                <h3>{{ $label }}</h3>
                @forelse($groups[$kind] as $g)
                    <form method="POST" action="{{ route('admin.same-names.merge') }}" class="sn-group" onsubmit="return confirm('টিক দেওয়াগুলোর সব বই ও হিসাব “থাকবে” চিহ্নিতটিতে যাবে। মার্জ করবেন?')">
                        @csrf
                        <input type="hidden" name="kind" value="{{ $kind }}">
                        @unless($g->same)<em class="fs-now is-later">কাছাকাছি নাম, দেখে মার্জ করুন</em>@endunless
                        @foreach($g->rows as $i => $r)
                            <div class="sn-row">
                                <label><input type="checkbox" class="form-check-input" name="from[]" value="{{ $r->id }}" @checked($g->same || $i === 0)><span><b>{{ $r->name }}</b><small>@bn($r->books_count)টি বই · নম্বর @bn($r->id){{ $r->is_active ? '' : ' · বন্ধ' }}{{ $r->account ? ' · নিজের অ্যাকাউন্ট আছে' : '' }}{{ $r->rated ? ' · সেলারের আলাদা কমিশন আছে' : '' }}</small></span></label>
                                <label class="sn-keep"><input type="radio" class="form-check-input" name="to" value="{{ $r->id }}" @checked($i === 0)> থাকবে</label>
                            </div>
                        @endforeach
                        <button class="s3d-btn s3d-btn--green s3d-btn--sm">মার্জ করুন</button>
                    </form>
                @empty
                    <p class="text-muted">একই নামের কিছু নেই।</p>
                @endforelse
                <details class="sn-hand"><summary>নিজে বেছে মার্জ</summary>
                    <form method="POST" action="{{ route('admin.same-names.merge') }}" onsubmit="return confirm('প্রথমটির সব বই ও হিসাব দ্বিতীয়টিতে যাবে। মার্জ করবেন?')">
                        @csrf
                        <input type="hidden" name="kind" value="{{ $kind }}">
                        <div class="fs-pair">
                            @foreach(['from[]' => 'এটি যাবে', 'to' => 'এটিতে'] as $field => $words)
                                <label class="fs-f">{{ $words }}<select class="form-select" name="{{ $field }}" required><option value="">বাছুন</option>@foreach($all[$kind] as $id => $name)<option value="{{ $id }}">{{ $name }} ({{ Bn::num($id) }})</option>@endforeach</select></label>
                            @endforeach
                        </div>
                        <button class="s3d-btn s3d-btn--slate s3d-btn--sm">মার্জ করুন</button>
                    </form>
                </details>
            </section>
        @endforeach
    </div>

    @if($done->isNotEmpty())
        <section class="s3d-card" style="--c: #475569" id="done">
            <h3>যা মার্জ হয়েছে</h3>
            @foreach($done as $m)
                <div class="sb-line"><span><b>{{ $m->from_name }}</b> → {{ $all[$m->kind][$m->to_id] ?? '#' . $m->to_id }}<small class="d-block text-muted">{{ SameNames::KINDS[$m->kind] }} · {{ Bn::date($m->created_at) }} · @bn(count($m->moved['books.' . $m->kind . '_id'] ?? []))টি বই</small></span>
                    @if($m->undone_at)<small class="text-muted">ফেরানো হয়েছে</small>@else<form method="POST" action="{{ route('admin.same-names.undo', $m) }}" onsubmit="return confirm('আবার আলাদা করবেন?')">@csrf<button class="s3d-btn s3d-btn--slate s3d-btn--sm">আলাদা করুন</button></form>@endif</div>
            @endforeach
        </section>
    @endif
</div>
@endsection
