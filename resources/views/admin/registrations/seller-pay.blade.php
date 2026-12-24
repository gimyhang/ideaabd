@extends('layouts.admin')

@section('title', $seller->name . ' — বেতন ও কমিশন')
@section('heading', 'বেতন ও কমিশন')

@section('content')
    <p class="d-flex flex-wrap gap-2 align-items-center">
        <a class="s3d-btn s3d-btn--slate" href="{{ route('admin.registrations.show', $seller) }}">← {{ $seller->name }}</a>
    </p>
    @include('partials.seller-pay', ['admin' => true])
@endsection
