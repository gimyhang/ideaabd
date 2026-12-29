@extends('seller.layout')
@section('title', 'অফিস')
@php
    use App\Support\Bn; use App\Models\SellerAssistant;
    $tone = ['open' => 'bg-warning text-dark', 'in_progress' => 'bg-info text-dark', 'resolved' => 'bg-success', 'closed' => 'bg-secondary'];
    $word = ['open' => 'অপেক্ষমাণ', 'in_progress' => 'কাজ চলছে', 'resolved' => 'সমাধান হয়েছে', 'closed' => 'বন্ধ'];
@endphp
@section('page')
    <div class="sb-two">
        <section class="s3d-card" style="--c:#2563eb" id="chat">
            <h3>{{ $admin ? $seller->name . '-এর সঙ্গে কথা' : 'অফিসের সঙ্গে কথা' }}</h3>
            <div class="sb-chat">
                @forelse($messages as $m)<p @class(['mine' => $m->from_office === $admin])>{{ $m->body }}<small>{{ $m->from_office ? 'অফিস' : ($m->sender?->name ?? $seller->name) }} · {{ Bn::date($m->created_at, true) }}{{ $m->from_office === $admin && $m->read_at ? ' · দেখেছেন' : '' }}</small></p>
                @empty<p>এখনো কোনো কথা হয়নি। কিছু জানার থাকলে লিখুন।</p>@endforelse
            </div>
            <form method="POST" action="{{ route('subadmin.office.message') }}" class="d-flex gap-2 mt-3">@include('seller.partials.own')<textarea name="body" rows="2" class="form-control" maxlength="3000" placeholder="লিখুন…" aria-label="বার্তা" required></textarea><button class="s3d-btn s3d-btn--blue s3d-btn--sm">পাঠান</button></form>
        </section>
        <section class="s3d-card" style="--c:#d97706">
            <h3>নোটিশ</h3>
            @unless($admin)
                <div class="d-flex flex-wrap gap-2 align-items-center mb-2"><button type="button" class="s3d-btn s3d-btn--amber s3d-btn--sm" data-push="{{ route('subadmin.office.push') }}" data-key="{{ $pushKey }}" data-token="{{ csrf_token() }}">নোটিফিকেশন চালু করুন</button><small data-push-say role="status">এই ফোনে নতুন খবর জানাবে।</small></div>
            @endunless
            @forelse($notices as $n)<div class="sb-line small"><span @class(['fw-bold' => !$n->read_at])>@if($n->link)<a href="{{ url($n->link) }}">{{ $n->message }}</a>@else{{ $n->message }}@endif</span><small class="text-muted">{{ Bn::date($n->created_at) }}</small></div>
            @empty<p class="sb-none">কোনো নোটিশ নেই।</p>@endforelse
        </section>
    </div>

    @if($ideas)
        <section class="s3d-card" style="--c:#059669">
            <h3>নতুন বই, কাকে বলবেন</h3>
            @foreach($ideas as $i)
                <div class="sb-line"><span><a class="fw-bold" target="_blank" rel="noopener" href="{{ route('book.show', $i['book']->slug) }}">{{ $i['book']->title }}</a> <small class="text-muted">{{ $i['book']->author_name }}</small>
                    @if($i['count'])<small class="d-block">এমন বই আগে কিনেছেন: @foreach($i['people'] as $p){{ $p['name'] }}@if($p['phone']) ({{ $p['phone'] }})@endif{{ $loop->last ? '' : ', ' }}@endforeach{{ $i['count'] > count($i['people']) ? ' ও আরও ' . Bn::num($i['count'] - count($i['people'])) . ' জন' : '' }}</small>@endif</span></div>
            @endforeach
        </section>
    @endif

    @if($guides->isNotEmpty())
        <section class="s3d-card" style="--c:#7c3aed">
            <h3>প্রশিক্ষণ</h3>
            @foreach($guides as $g)
                <details class="mb-2"><summary>{{ $g->title }}</summary>
                    @if($url = $g->embedUrl())<div class="ratio ratio-16x9 mb-2" style="max-width: 640px"><iframe src="{{ $url }}" title="{{ $g->title }}" loading="lazy" allowfullscreen></iframe></div>
                    @elseif($g->video_url)<p><a target="_blank" rel="noopener noreferrer" href="{{ $g->video_url }}">ভিডিও দেখুন</a></p>@endif
                    @if($g->body)<p class="mb-0" style="white-space: pre-line">{{ $g->body }}</p>@endif
                </details>
            @endforeach
        </section>
    @endif

    <div class="sb-two">
        <section class="s3d-card" style="--c:#e11d48" id="tickets">
            <h3>সমস্যা বা অভিযোগ</h3>
            @foreach($tickets as $t)
                <details class="mb-2"><summary>{{ $t->subject }} <span class="badge {{ $tone[$t->status] ?? 'bg-secondary' }}">{{ $word[$t->status] ?? $t->status }}</span></summary>
                    <div class="sb-chat">@foreach($t->messages as $m)<p @class(['mine' => (bool) $m->is_admin_reply === $admin])>{{ $m->message }}<small>{{ $m->is_admin_reply ? 'অফিস' : $seller->name }} · {{ Bn::date($m->created_at) }}</small></p>@endforeach</div>
                    @unless($admin)<form method="POST" action="{{ route('my-account.tickets.reply', $t->id) }}" class="d-flex gap-2 mt-2">@csrf<input name="message" class="form-control form-control-sm" maxlength="3000" placeholder="উত্তর লিখুন" aria-label="উত্তর" required><button class="s3d-btn s3d-btn--sm">পাঠান</button></form>@endunless
                </details>
            @endforeach
            @if($admin)
                @if($tickets->isEmpty())<p class="sb-none">কোনো টিকিট নেই।</p>@endif
            @else
                <form method="POST" action="{{ route('my-account.tickets.store') }}" class="sb-form">
                    @csrf
                    <label>কী নিয়ে<select name="department" class="form-select"><option value="payments">টাকা ও কমিশন</option><option value="orders">অর্ডার ও বই</option><option value="technical">সাইট চলছে না</option><option value="general">অন্য কিছু</option></select></label>
                    <label>শিরোনাম<input name="subject" class="form-control" maxlength="150" value="{{ old('subject') }}" required></label>
                    <label class="wide">বিস্তারিত<textarea name="message" rows="3" class="form-control" maxlength="3000" required>{{ old('message') }}</textarea></label>
                    <button class="s3d-btn s3d-btn--rose s3d-btn--sm">জানান</button>
                </form>
            @endif
        </section>

        <section class="s3d-card" style="--c:#0891b2">
            <h3>কাগজের মেয়াদ</h3>
            @forelse($documents as $d)
                <div class="sb-line"><span><b>{{ $d->name }}</b>@if($d->number) · {{ $d->number }}@endif<small @class(['d-block', 'text-danger fw-bold' => $d->expires_on->lte(today()->addDays(30))])>{{ Bn::date($d->expires_on) }} {{ $d->expires_on->lt(today()) ? '· মেয়াদ শেষ' : 'পর্যন্ত' }}</small></span>
                    <form method="POST" action="{{ route('subadmin.office.document-delete', $d) }}" onsubmit="return confirm('সরাবেন?')">@include('seller.partials.own') @method('DELETE')<button class="btn btn-sm btn-link text-danger">সরান</button></form></div>
            @empty<p class="sb-none">ট্রেড লাইসেন্স, চুক্তি ইত্যাদির মেয়াদ লিখে রাখলে ৩০ দিন আগে মনে করিয়ে দেবে।</p>@endforelse
            <form method="POST" action="{{ route('subadmin.office.document') }}" class="sb-form mt-3">
                @include('seller.partials.own')
                <label>কাগজ<input name="name" class="form-control" maxlength="191" required></label><label>নম্বর<input name="number" class="form-control" maxlength="100"></label><label>মেয়াদ শেষ<input type="date" name="expires_on" class="form-control" required></label>
                <button class="s3d-btn s3d-btn--sm">যোগ করুন</button>
            </form>
        </section>

        <section class="s3d-card" style="--c:#4338ca">
            <h3>সহকারী</h3>
            @foreach($assistants as $a)
                <form method="POST" action="{{ route('subadmin.office.assistant-update', $a) }}" class="mb-3">
                    @include('seller.partials.own')
                    <b>{{ $a->user?->name }}</b> · {{ $a->user?->phone }} <span class="badge {{ !$a->approved_at ? 'bg-warning text-dark' : ($a->is_active ? 'bg-success' : 'bg-secondary') }}">{{ !$a->approved_at ? 'অ্যাডমিনের অনুমোদন বাকি' : ($a->is_active ? 'চালু' : 'বন্ধ') }}</span>
                    <div class="d-flex flex-wrap gap-3 my-1">@foreach(SellerAssistant::ABILITIES as $k => $w)<label class="small"><input type="checkbox" class="form-check-input" name="abilities[]" value="{{ $k }}" @checked(in_array($k, (array) $a->abilities, true))> {{ $w }}</label>@endforeach</div>
                    <button name="action" value="save" class="s3d-btn s3d-btn--sm">সংরক্ষণ</button> <button name="action" value="toggle" class="s3d-btn s3d-btn--sm {{ $a->is_active ? 's3d-btn--rose' : 's3d-btn--green' }}">{{ $a->is_active ? 'বন্ধ করুন' : 'চালু করুন' }}</button>
                </form>
            @endforeach
            <details @if($errors->hasAny(['abilities', 'password', 'email'])) open @endif><summary>নতুন সহকারী</summary>
                <p class="small text-muted">সহকারী নিজের ফোন ও পাসওয়ার্ড দিয়ে লগইন করে আপনার হয়ে বিল করতে পারবেন। টিক দেওয়া কাজ ছাড়া কিছু খুলবে না। আগে অ্যাডমিনকে অনুমোদন দিতে হবে।</p>
                <form method="POST" action="{{ route('subadmin.office.assistant') }}" class="sb-form" autocomplete="off">
                    @include('seller.partials.own')
                    <label>নাম<input name="name" class="form-control" maxlength="120" value="{{ old('name') }}" required></label><label>ফোন<input type="tel" name="phone" class="form-control" value="{{ old('phone') }}" required></label>
                    <label>ইমেইল (না থাকলে খালি)<input type="email" name="email" class="form-control" value="{{ old('email') }}"></label><label>পাসওয়ার্ড<input type="password" name="password" class="form-control" minlength="8" autocomplete="new-password" required></label>
                    <div class="wide d-flex flex-wrap gap-3">@foreach(SellerAssistant::ABILITIES as $k => $w)<label class="small fw-normal"><input type="checkbox" class="form-check-input" name="abilities[]" value="{{ $k }}" @checked(in_array($k, (array) old('abilities', []), true))> {{ $w }}</label>@endforeach</div>
                    <button class="s3d-btn s3d-btn--sm">যোগ করুন</button>
                </form></details>
        </section>

        <section class="s3d-card" style="--c:#475569">
            <h3>কোন কোন ডিভাইসে লগইন</h3>
            @forelse($devices as $d)
                <div class="sb-line small"><span><b>{{ $d->label }}</b>@if($d->id === (int) session('seller_device')) <span class="badge bg-success">এই ডিভাইস</span>@endif<span class="d-block text-muted">{{ $d->ip }} · শেষ দেখা {{ $d->seen_at ? Bn::date($d->seen_at, true) : '—' }}</span></span>
                    @if($d->ended_at)<span class="badge bg-secondary">বন্ধ</span>@elseif($d->id !== (int) session('seller_device'))<form method="POST" action="{{ route('subadmin.office.device-end', $d) }}">@include('seller.partials.own')<button class="s3d-btn s3d-btn--rose s3d-btn--sm">বন্ধ করুন</button></form>@endif</div>
            @empty<p class="sb-none">এখনো কোনো তথ্য নেই।</p>@endforelse
        </section>
    </div>
@endsection
@push('scripts')<script>document.querySelectorAll('.sb-chat').forEach(function (b) { b.scrollTop = b.scrollHeight; });</script>@endpush
