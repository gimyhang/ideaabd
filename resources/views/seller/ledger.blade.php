@extends('layouts.app')

@section('title', 'আমার আয়-ব্যয়')

@section('content')
<div class="container py-4">
    @include('seller.partials.header')
    @foreach(['success' => 'success', 'error' => 'danger'] as $key => $tone)
        @if(session($key))<div class="alert alert-{{ $tone }}" role="status">{{ session($key) }}</div>@endif
    @endforeach
    @include('partials.seller-ledger', ['admin' => false])
</div>
@endsection
