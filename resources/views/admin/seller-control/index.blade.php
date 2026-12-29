@extends('layouts.admin')
@php use App\Support\Bn; use App\Models\SellerContest; use App\Models\SellerAssistant; use App\Models\User; $names = $sellers->pluck('name', 'id'); @endphp
@section('title', 'সেলার নিয়ন্ত্রণ')
@section('heading', 'সেলার নিয়ন্ত্রণ')
@section('breadcrumb')<li class="breadcrumb-item active" aria-current="page">সেলার নিয়ন্ত্রণ</li>@endsection
@section('content')
@include('admin.seller-control._top')
<div class="sb-page" data-no-brief>
    <div class="d-flex flex-wrap gap-2">
        <a class="s3d-btn s3d-btn--blue s3d-btn--sm" href="{{ route('admin.seller-control.compare') }}">দুই সেলারের তুলনা</a>
        <a class="s3d-btn s3d-btn--green s3d-btn--sm" href="{{ route('admin.seller-ledger.index') }}">আয়-ব্যয়</a>
        <a class="s3d-btn s3d-btn--slate s3d-btn--sm" href="{{ route('subadmin.dashboard') }}">সেলার ড্যাশবোর্ড</a>
    </div>

    <section class="s3d-card" style="--c:#e11d48" id="asks"><h3>সেলারদের আবেদন ({{ Bn::num($asks->count()) }})</h3>
        @forelse($asks as $ask)@include('seller.partials.request-row', ['ask' => $ask, 'admin' => true])@empty<p class="sb-none">কোনো আবেদন অপেক্ষায় নেই।</p>@endforelse
    </section>

    <div class="sb-two">
        <section class="s3d-card" style="--c:#2563eb"><h3>সেলার</h3>
            @forelse($sellers as $s)<div class="sb-line"><span><b>{{ $s->name }}</b> <small class="text-muted">{{ $s->phone }}</small>@if(!$s->is_active || $s->reg_status !== User::STATUS_APPROVED) <span class="badge bg-warning text-dark">সক্রিয় নয়</span>@endif</span>
                <span class="d-flex flex-wrap gap-2"><a class="s3d-btn s3d-btn--sm" href="{{ route('admin.seller-control.show', $s) }}">সীমা ও অনুমতি</a><a class="s3d-btn s3d-btn--slate s3d-btn--sm" href="{{ route('subadmin.dashboard', ['seller_id' => $s->id]) }}">ড্যাশবোর্ড</a></span></div>
            @empty<p class="sb-none">এখনো কোনো সেলার নেই।</p>@endforelse
        </section>
        <section class="s3d-card" style="--c:#0891b2"><h3>কথাবার্তা</h3>
            @forelse($chats as $c)<div class="sb-line"><span><b>{{ $names[$c->seller_id] ?? '#' . $c->seller_id }}</b>@if($c->waiting > 0) <span class="badge bg-danger">{{ Bn::num($c->waiting) }}টি নতুন</span>@endif</span><a class="s3d-btn s3d-btn--blue s3d-btn--sm" href="{{ route('subadmin.office', ['seller_id' => $c->seller_id]) }}#chat">খুলুন</a></div>
            @empty<p class="sb-none">এখনো কেউ কিছু লেখেননি।</p>@endforelse
        </section>
    </div>

    <section class="s3d-card" style="--c:#b45309" id="unusual"><h3>খেয়াল করার মতো (শেষ ৩০ দিন)</h3>
        @forelse(array_slice($unusual, 0, 40) as $u)<div class="sb-line small"><span><span class="badge bg-warning text-dark">{{ $u['why'] }}</span> <b>{{ $u['seller'] }}</b> · {{ $u['what'] }}</span><span class="text-muted">{{ Bn::date($u['when']) }}@if($u['link']) · <a href="{{ $u['link'] }}">দেখুন</a>@endif</span></div>
        @empty<p class="sb-none">অস্বাভাবিক কিছু পাওয়া যায়নি।</p>@endforelse
    </section>

    <section class="s3d-card" style="--c:#4338ca" id="common"><h3>সব সেলারের নিয়ম</h3>
        <form method="POST" action="{{ route('admin.seller-control.common') }}" class="sb-form">@csrf
            @include('admin.seller-control._limits', ['common' => true])
            <label>প্রতি ১০০ টাকায় কত পয়েন্ট<input type="number" name="points_per_100" min="0" max="100" step="0.1" class="form-control" value="{{ old('points_per_100', $own['points_per_100'] ?? '') }}" placeholder="০ = বন্ধ"></label>
            <label>এক পয়েন্টের দাম (৳)<input type="number" name="point_value" min="0" max="100" step="0.01" class="form-control" value="{{ old('point_value', $own['point_value'] ?? '') }}" placeholder="০"></label>
            <div class="form-check wide"><input type="checkbox" class="form-check-input" id="smsOn" name="sms_on" value="1" @checked(old('sms_on', $rules['sms_on']))><label for="smsOn">সেলাররা ক্রেতাকে SMS পাঠাতে পারবেন (প্রতি SMS-এ আপনার খরচ হয়)</label></div>
            <button class="s3d-btn s3d-btn--sm">সংরক্ষণ</button>
        </form>
        <p class="small text-muted mt-2 mb-0">সবার সর্বোচ্চ ছাড় ঠিক হয় <a href="{{ route('admin.seller-ledger.index') }}">আয়-ব্যয়</a> পাতায়।</p>
    </section>

    <div class="sb-two">
        <section class="s3d-card" style="--c:#d97706"><h3>সবাইকে নোটিশ</h3>
            <form method="POST" action="{{ route('admin.seller-control.broadcast') }}">@csrf
                <textarea name="message" class="form-control mb-2" rows="2" maxlength="500" placeholder="কী জানাবেন" aria-label="নোটিশ" required>{{ old('message') }}</textarea>
                <input name="link" class="form-control mb-2" maxlength="255" value="{{ old('link') }}" placeholder="সাইটের ভেতরের লিংক, যেমন /books (না দিলেও হয়)" aria-label="লিংক">
                <details class="mb-2"><summary class="small">শুধু কয়েকজনকে</summary>@foreach($sellers as $s)<label class="me-3 small"><input type="checkbox" class="form-check-input" name="to[]" value="{{ $s->id }}"> {{ $s->name }}</label>@endforeach</details>
                <button class="s3d-btn s3d-btn--amber s3d-btn--sm">পাঠান</button>
            </form>
            @foreach($batches as $b)<div class="sb-line small"><span>{{ $b->message }}</span><span class="text-muted">{{ Bn::date($b->at) }} · {{ Bn::num($b->n) }} জনের {{ Bn::num($b->seen) }} জন দেখেছেন</span></div>@endforeach
        </section>
        <section class="s3d-card" style="--c:#7c3aed"><h3>প্রতিযোগিতা</h3>
            @foreach($contests as ['contest' => $c, 'top' => $top])<div class="sb-line small"><span><b>{{ $c->title }}</b> · {{ SellerContest::METRICS[$c->metric] ?? '' }}<span class="d-block text-muted">{{ Bn::date($c->from_on) }} – {{ Bn::date($c->to_on) }}</span>@foreach($top as $i => $t)@if($t['score'] > 0)<span class="d-block">{{ Bn::num($i + 1) }}. {{ $t['name'] }}: {{ $c->metric === 'copies' ? Bn::num($t['score']) . ' কপি' : Bn::tk($t['score']) }}</span>@endif @endforeach</span>
                <form method="POST" action="{{ route('admin.seller-control.contest-delete', $c) }}" onsubmit="return confirm('প্রতিযোগিতাটি মুছবেন?')">@csrf @method('DELETE')<button class="btn btn-sm btn-link text-danger">মুছুন</button></form></div>@endforeach
            <details class="mt-2" @if($contests->isEmpty()) open @endif><summary>নতুন প্রতিযোগিতা</summary>
                <form method="POST" action="{{ route('admin.seller-control.contest') }}" class="sb-form">@csrf
                    <label class="wide">নাম<input name="title" class="form-control" maxlength="191" value="{{ old('title') }}" required></label>
                    <label>কিসে জিতবেন<select name="metric" class="form-select">@foreach(SellerContest::METRICS as $k => $w)<option value="{{ $k }}">{{ $w }}</option>@endforeach</select></label>
                    <label>শুধু এই বই<span class="d-block"><input type="hidden" name="book_id"><input type="text" class="form-control" placeholder="সব বই" data-book-pick="{{ route('subadmin.books.search') }}"></span></label>
                    <label>শুরু<input type="date" name="from_on" class="form-control" value="{{ old('from_on') }}" required></label><label>শেষ<input type="date" name="to_on" class="form-control" value="{{ old('to_on') }}" required></label>
                    <label class="wide">পুরস্কার<input name="prize" class="form-control" maxlength="255" value="{{ old('prize') }}"></label>
                    <button class="s3d-btn s3d-btn--sm">শুরু করুন</button>
                </form></details>
        </section>
        <section class="s3d-card" style="--c:#0f766e"><h3>সহকারী</h3>
            @forelse($assistants as $a)<div class="sb-line small"><span><b>{{ $a->user?->name }}</b> · {{ $a->user?->phone }}<span class="d-block text-muted">সেলার: {{ $a->seller?->name }} · {{ implode(', ', array_intersect_key(SellerAssistant::ABILITIES, array_flip((array) $a->abilities))) }}</span></span>
                <form method="POST" action="{{ route('admin.seller-control.assistant', $a) }}">@csrf<button name="action" value="{{ $a->approved_at ? 'block' : 'approve' }}" class="s3d-btn s3d-btn--sm {{ $a->approved_at ? 's3d-btn--rose' : 's3d-btn--green' }}">{{ $a->approved_at ? 'বন্ধ করুন' : 'অনুমোদন দিন' }}</button></form></div>
            @empty<p class="sb-none">কোনো সেলার সহকারী যোগ করেননি।</p>@endforelse
        </section>
        <section class="s3d-card" style="--c:#475569"><h3>কাগজের মেয়াদ শেষের দিকে</h3>
            @forelse($documents as $d)<div class="sb-line small"><span><b>{{ $d->user?->name }}</b> · {{ $d->name }}{{ $d->number ? ' · ' . $d->number : '' }}</span><b @class(['text-danger' => $d->expires_on->lt(today())])>{{ Bn::date($d->expires_on) }}</b></div>
            @empty<p class="sb-none">আগামী ৩০ দিনে কারও কাগজের মেয়াদ শেষ হচ্ছে না।</p>@endforelse
        </section>
    </div>

    <section class="s3d-card" style="--c:#7c3aed"><h3>প্রশিক্ষণ</h3>
        @foreach($guides as $g)<details class="mb-2"><summary>{{ $g->title }}</summary>
            <form method="POST" action="{{ route('admin.seller-control.guide') }}" class="sb-form">@csrf<input type="hidden" name="id" value="{{ $g->id }}">
                <label>শিরোনাম<input name="title" class="form-control" maxlength="191" value="{{ $g->title }}" required></label><label>ভিডিও<input type="url" name="video_url" class="form-control" value="{{ $g->video_url }}"></label><label>ক্রম<input type="number" name="sort" min="0" class="form-control" value="{{ $g->sort }}"></label><label class="wide">লেখা<textarea name="body" rows="3" class="form-control">{{ $g->body }}</textarea></label>
                <button class="s3d-btn s3d-btn--sm">সংরক্ষণ</button></form>
            <form method="POST" action="{{ route('admin.seller-control.guide-delete', $g) }}" onsubmit="return confirm('মুছবেন?')">@csrf @method('DELETE')<button class="btn btn-sm btn-link text-danger px-0">মুছুন</button></form></details>@endforeach
        <details @if($guides->isEmpty()) open @endif><summary>নতুন</summary>
            <form method="POST" action="{{ route('admin.seller-control.guide') }}" class="sb-form">@csrf
                <label>শিরোনাম<input name="title" class="form-control" maxlength="191" required></label><label>ভিডিওর ঠিকানা (YouTube)<input type="url" name="video_url" class="form-control"></label><label>ক্রম<input type="number" name="sort" min="0" class="form-control" value="0"></label><label class="wide">লেখা<textarea name="body" rows="3" class="form-control" maxlength="10000"></textarea></label>
                <button class="s3d-btn s3d-btn--sm">যোগ করুন</button></form></details>
    </section>
</div>
@endsection
@push('scripts')<script src="{{ asset('js/seller-tools.js') }}?v={{ @filemtime(public_path('js/seller-tools.js')) ?: 1 }}"></script>@endpush
