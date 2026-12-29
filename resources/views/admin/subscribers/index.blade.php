@extends('layouts.admin')
@section('title', 'ই-মেইল গ্রাহক')
@section('heading', 'ই-মেইল গ্রাহক')
@section('breadcrumb')<li class="breadcrumb-item active" aria-current="page">ই-মেইল গ্রাহক</li>@endsection
@push('styles')
<link rel="stylesheet" href="{{ asset('css/admin-products.css') }}?v={{ @filemtime(public_path('css/admin-products.css')) ?: 1 }}">
@endpush
@section('actions')<a class="btn btn-primary pr-btn" href="{{ route('admin.subscribers.export') }}" data-no-loading>CSV নামান</a>@endsection
@section('content')
<div class="d-flex flex-column gap-3">
    <nav class="pr-chips" aria-label="তালিকা">
        @foreach(['' => 'সবাই', 'newsletter' => 'খবরের ই-মেইল', 'webzine' => 'ওয়েবজিন'] as $k => $l)<a class="pr-chip {{ $list === $k ? 'is-active' : '' }}" href="{{ route('admin.subscribers.index', $k ? ['list' => $k] : []) }}">{{ $l }}</a>@endforeach
        <span class="pr-count">@bn($active) জন আছেন, @bn($left) জন ছেড়ে গেছেন</span>
    </nav>
    <div class="adm-card p-0 overflow-hidden"><div class="table-responsive">
        <table class="table align-middle mb-0 pr-table">
            <thead><tr><th class="ps-3">ই-মেইল</th><th>তালিকা</th><th>কবে থেকে</th><th>অবস্থা</th><th class="text-end pe-3">কাজ</th></tr></thead>
            <tbody>
                @forelse($rows as $s)
                    <tr><td class="ps-3 fw-semibold">{{ $s->email }}<div class="pr-t-sub">{{ $s->name }}</div></td>
                        <td>{{ strtr($s->lists, ['newsletter' => 'খবর', 'webzine' => 'ওয়েবজিন', ',' => ', ']) }}</td><td>@bnDate($s->created_at)</td>
                        <td><span class="pr-pill pr-pill--{{ $s->unsubscribed_at ? 'muted' : 'success' }}">{{ $s->unsubscribed_at ? 'ছেড়ে গেছেন' : 'আছেন' }}</span></td>
                        <td class="text-end pe-3"><form method="POST" action="{{ route('admin.subscribers.destroy', $s) }}" data-confirm="ঠিকানাটি মুছবেন?">@csrf @method('DELETE')<button class="btn btn-outline-danger pr-act">মুছুন</button></form></td></tr>
                @empty<tr><td colspan="5" class="text-center text-muted py-5">এখনো কেউ যোগ দেননি।</td></tr>@endforelse
            </tbody>
        </table>
    </div></div>
    {{ $rows->links() }}
</div>
@endsection
