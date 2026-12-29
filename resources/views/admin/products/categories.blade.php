@extends('layouts.admin')
@php $bn = \App\Models\Product::TYPE_LABELS_BN; @endphp
@section('title', $bn[$type] . ': ক্যাটাগরি')
@section('heading', $bn[$type] . ': ক্যাটাগরি')
@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.products.' . $type) }}">{{ $bn[$type] }}</a></li>
    <li class="breadcrumb-item active" aria-current="page">ক্যাটাগরি</li>
@endsection
@push('styles')<link rel="stylesheet" href="{{ asset('css/admin-products.css') }}?v={{ @filemtime(public_path('css/admin-products.css')) ?: 1 }}">@endpush
@section('actions')<a href="{{ route('admin.products.' . $type) }}" class="btn btn-outline-secondary pr-btn">পণ্যের তালিকা</a>@endsection
@section('content')
<div class="d-flex flex-column gap-3">
    <nav class="pr-chips" aria-label="পণ্যের ধরন">@foreach($bn as $k => $l)<a class="pr-chip {{ $type === $k ? 'is-active' : '' }}" href="{{ route('admin.products.categories', $k) }}">{{ $l }}</a>@endforeach</nav>
    <form method="POST" action="{{ route('admin.products.categories.store') }}" class="adm-card p-3 pr-catnew" enctype="multipart/form-data">
        @csrf<input type="hidden" name="type" value="{{ $type }}">
        <label>নতুন ক্যাটাগরির নাম<input type="text" name="name" class="form-control" maxlength="150" required></label>
        <label>কোনটির ভেতরে<select name="parent_id" class="form-select"><option value="">সবার উপরে</option>@foreach($top as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select></label>
        <label>ছবি (না দিলেও চলে)<span class="pr-file"><b>ছবি বাছুন</b> <em></em><input type="file" name="image_file" accept="image/jpeg,image/png,image/webp" onchange="this.previousElementSibling.textContent = this.files[0] ? this.files[0].name : ''"></span></label>
        <button class="btn btn-primary pr-btn">যোগ করুন</button>
    </form>
    <ul class="pr-cattree">
        @foreach($top as $c)
            @include('admin.products._category', ['c' => $c, 'sub' => false])
            @foreach($all->where('parent_id', $c->id) as $s)@include('admin.products._category', ['c' => $s, 'sub' => true])@endforeach
        @endforeach
    </ul>
    <p class="pf-hint">দোকানের পাতায় এই ক্রমেই দেখা যায়। যে ক্যাটাগরিতে পণ্য নেই, সেটি ক্রেতাকে দেখানো হয় না।</p>
</div>
@endsection
