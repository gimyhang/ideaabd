{{-- Every page of one seller: menu, messages, then the page. $seller: whose page it is --}}
@extends('layouts.app')

@section('content')
<div class="container-fluid py-4 px-md-4 mx-auto" style="max-width: 1280px">
    @include('seller.partials.header', ['profile' => $seller])
    @include('seller.partials.flash')
    <div class="sb-page">@yield('page')</div>
</div>
@endsection

@push('scripts')<script src="{{ asset('js/seller-tools.js') }}?v={{ @filemtime(public_path('js/seller-tools.js')) ?: 1 }}"></script>@endpush
