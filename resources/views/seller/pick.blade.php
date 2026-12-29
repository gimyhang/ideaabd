{{-- The administrator opened a page of one seller without saying whose --}}
@extends('layouts.app')
@section('title', 'সেলার বেছে নিন')
@section('content')
<div class="container py-4" style="max-width: 900px">
    @include('seller.partials.header', ['profile' => null])
    <section class="s3d-card">
        <h1 class="h5 fw-bold">কোন সেলারের পাতা দেখবেন?</h1>
        @forelse($sellers as $s)
            <div class="sb-line">
                <span><b>{{ $s->name }}</b>@if($s->phone)<small class="text-muted"> · {{ $s->phone }}</small>@endif
                    @if(!$s->is_active || $s->reg_status !== \App\Models\User::STATUS_APPROVED)<span class="badge bg-warning text-dark">সক্রিয় নয়</span>@endif</span>
                <a class="s3d-btn s3d-btn--blue s3d-btn--sm" href="{{ request()->fullUrlWithQuery(['seller_id' => $s->id]) }}">খুলুন</a>
            </div>
        @empty
            <p class="sb-none">এখনো কোনো সেলার নেই। আগে <a href="{{ route('admin.registrations.sellers') }}">সেলার তালিকা</a> থেকে একজনকে অনুমোদন দিন।</p>
        @endforelse
    </section>
</div>
@endsection
