@extends('layouts.app')

@section('title', 'বেতন ও কমিশন')

@section('content')
<div class="container py-4">
    @include('seller.partials.header')
    @include('partials.seller-pay', ['admin' => false])
</div>
@endsection
