@extends('layouts.admin')

@section('title', 'কাউন্টার')
@section('heading', 'কাউন্টার')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/seller-3d.css') }}?v={{ @filemtime(public_path('css/seller-3d.css')) }}">
@endpush

@section('content')
<div class="s3d-card mx-auto text-center py-5 px-3" style="max-width: 560px" id="noStall">
    <h2 class="h5 fw-bold mb-2">আজ আপনাকে কোনো স্টলে বসানো নেই</h2>
    @if($next)
        <p class="mb-3">পরের দায়িত্ব: <b>{{ $next->stall?->name }}</b>, {{ \App\Support\Bn::date($next->from_on) }} থেকে {{ \App\Support\Bn::date($next->to_on) }}</p>
    @else
        <p class="mb-3">অ্যাডমিন স্টল ও তারিখ ঠিক করে দিলেই এখানে বিল করা যাবে। অ্যাডমিনকে খবর পাঠানো হয়েছে।</p>
    @endif
    <a href="{{ route('subadmin.dashboard') }}" class="s3d-btn s3d-btn--blue">ড্যাশবোর্ডে যান</a>
</div>
@endsection
