@extends('layouts.admin')
@section('title', 'পাঠকের মন্তব্য')
@section('heading', 'পাঠকের মন্তব্য')
@section('breadcrumb')<li class="breadcrumb-item active" aria-current="page">মন্তব্য</li>@endsection
@push('styles')
<link rel="stylesheet" href="{{ asset('css/admin-products.css') }}?v={{ @filemtime(public_path('css/admin-products.css')) ?: 1 }}">
@endpush
@section('content')
<div class="d-flex flex-column gap-3">
    <nav class="pr-chips" aria-label="অবস্থা">
        <a class="pr-chip {{ $state === 'waiting' ? 'is-active' : '' }}" href="{{ route('admin.reviews.index', ['kind' => $kind ?: null]) }}">অপেক্ষায় (@bn($counts['waiting']))</a>
        <a class="pr-chip {{ $state === 'shown' ? 'is-active' : '' }}" href="{{ route('admin.reviews.index', ['state' => 'shown', 'kind' => $kind ?: null]) }}">সাইটে আছে (@bn($counts['shown']))</a>
    </nav>
    <form class="adm-card p-3 d-flex flex-wrap gap-2" method="GET">
        <input type="hidden" name="state" value="{{ $state }}">
        <select name="kind" class="form-select w-auto" onchange="this.form.submit()" aria-label="কিসের মন্তব্য"><option value="">সব ধরনের</option>@foreach($kinds as $k => $l)<option value="{{ $k }}" @selected($kind === $k)>{{ $l }}</option>@endforeach</select>
        <input type="search" name="q" value="{{ request('q') }}" class="form-control flex-fill w-auto" placeholder="নাম বা মন্তব্যে খুঁজুন" aria-label="খুঁজুন">
        <button class="btn btn-primary pr-btn">খুঁজুন</button>
    </form>
    <form method="POST" action="{{ route('admin.reviews.decide') }}" class="adm-card p-0 overflow-hidden">
        @csrf
        <div class="table-responsive">
            <table class="table align-middle mb-0 pr-table">
                <thead><tr><th class="ps-3"><input type="checkbox" aria-label="সব বাছুন" onchange="this.closest('table').querySelectorAll('[name=\'ids[]\']').forEach(b => b.checked = this.checked)"></th><th>মন্তব্য</th><th>কোথায়</th><th>তারা</th><th class="pe-3">কবে</th></tr></thead>
                <tbody>
                    @forelse($reviews as $r)
                        @php [$what, $title] = $about($r); @endphp
                        <tr>
                            <td class="ps-3"><input type="checkbox" name="ids[]" value="{{ $r->id }}" aria-label="মন্তব্যটি বাছুন"></td>
                            <td style="min-width:260px"><b>{{ $r->user?->name ?: ($r->reviewer_name ?: 'পাঠক') }}</b><div>{{ $r->comment }}</div></td>
                            <td><span class="pr-pill">{{ $what }}</span><div class="pr-t-sub">{{ \Illuminate\Support\Str::limit($title, 50) }}</div></td>
                            <td class="text-nowrap">{{ $r->rating ? \App\Support\Bn::num($r->rating) . ' / ৫' : '—' }}</td>
                            <td class="pe-3 text-nowrap">@bnDate($r->created_at)</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-5">{{ $state === 'waiting' ? 'অনুমোদনের অপেক্ষায় কিছু নেই।' : 'কোনো মন্তব্য নেই।' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($reviews->isNotEmpty())
            <div class="p-3 d-flex flex-wrap gap-2">
                @if($state === 'waiting')<button name="action" value="approve" class="btn btn-primary pr-btn">বাছাইগুলো অনুমোদন করুন</button>@else<button name="action" value="hide" class="btn btn-outline-secondary pr-btn">সাইট থেকে সরান</button>@endif
                <button name="action" value="delete" class="btn btn-outline-danger pr-btn">মুছে ফেলুন</button>
            </div>
        @endif
    </form>
    {{ $reviews->links() }}
</div>
@endsection
