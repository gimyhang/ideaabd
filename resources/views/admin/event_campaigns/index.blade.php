{{-- All campaigns. Same style as one campaign's page (css/admin-campaign-page.css). --}}
@extends('layouts.admin')

@php
    use App\Support\Bn;
    $canManage = auth()->user()?->hasPermission('users.manage') ?? false;
    $canSend = auth()->user()?->hasPermission('support.broadcast') ?? false;
    $types = \App\Models\EventCampaign::TYPE_LABELS;
    $on = request()->only(['search', 'type', 'status']);
    $states = ['' => 'সব', 'active' => 'চলছে', 'inactive' => 'বন্ধ', 'expired' => 'সময় শেষ'];
    $why = ['inactive' => 'বন্ধ', 'expired' => 'সময় শেষ', 'full' => 'আসন পূর্ণ'];
@endphp

@section('heading', 'ক্যাম্পেইন')
@section('title', 'ক্যাম্পেইন')
@section('hide_header', true)

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin-campaign-page.css') }}?v={{ @filemtime(public_path('css/admin-campaign-page.css')) }}">
@endpush

@section('content')
<div class="cp" id="campaignList">
    <header class="cp-tabhead">
        <div><h1 class="cp-h1">ক্যাম্পেইন</h1><p>অনুষ্ঠান, লেখক, পাঠাগার আর শিক্ষাবৃত্তির নিবন্ধন ফরম</p></div>
        <div class="cp-tools">
            <a class="btn btn-light" href="{{ route('admin.libraries.index') }}">পাঠাগারের অনুদান</a>
            @if($canManage)<a class="btn btn-primary" href="{{ route('admin.event-campaigns.create') }}">নতুন ক্যাম্পেইন</a>@endif
        </div>
    </header>

    <ul class="cp-tiles">
        <li><span>মোট ক্যাম্পেইন</span><strong>{{ Bn::num($totalCampaigns) }}</strong></li>
        <li><span>এখন চালু</span><strong>{{ Bn::num($activeCampaigns) }}</strong></li>
        <li><span>মোট নিবন্ধন</span><strong>{{ Bn::num($totalRegistrations) }}</strong></li>
        <li><span>যাচাই করা টাকা</span><strong>{{ Bn::tk($totalCollected) }}</strong></li>
    </ul>

    <form class="cp-filter" method="GET" action="{{ route('admin.event-campaigns.index') }}" role="search">
        <div class="cp-pills" role="group" aria-label="অবস্থা দিয়ে বাছুন">
            @foreach($states as $key => $label)
                <a href="{{ route('admin.event-campaigns.index', array_filter(['status' => $key] + $on)) }}" @if((string) request('status') === $key) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </div>
        <div class="cp-row">
            <label class="cp-search"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><span class="visually-hidden">খুঁজুন</span><input type="search" name="search" value="{{ request('search') }}" placeholder="নাম বা পাতার ঠিকানা"></label>
            <select class="form-select" name="type" aria-label="ধরন" onchange="this.form.submit()"><option value="">সব ধরন</option>
                @foreach($types as $k => $l)<option value="{{ $k }}" @selected(request('type') === $k)>{{ $l }}</option>@endforeach</select>
            @if(request('status'))<input type="hidden" name="status" value="{{ request('status') }}">@endif
            <button class="cp-key">খুঁজুন</button>
            @if(array_filter($on))<a class="cp-key" href="{{ route('admin.event-campaigns.index') }}">বাছাই মুছুন</a>@endif
        </div>
    </form>

    <div class="cp-scroll" id="cpList">
        <table class="cp-table" id="participantsTable">
            <thead><tr><th>ক্যাম্পেইন</th><th>ধরন</th><th>নিবন্ধন</th><th>দেখা বাকি</th><th>ফি</th><th>অবস্থা</th><th class="cp-stick">কাজ</th></tr></thead>
            <tbody>
                @forelse($campaigns as $c)
                    @php $closed = $c->closedReason(); $logo = $c->formLogoUrl(); $open = route('admin.event-campaigns.show', $c->id); @endphp
                    <tr class="participant-row">
                        <td class="cp-who cp-who--plain">
                            <span class="cp-face cp-face--letter" aria-hidden="true">@if($logo)<img src="{{ $logo }}" alt="" loading="lazy">@else<i class="fa-solid {{ $c->defaultEmblem() }}"></i>@endif</span>
                            <div><a href="{{ $open }}"><strong>{{ $c->title }}</strong></a><small>/{{ $c->slug }} · {{ Bn::date($c->created_at) }}</small></div>
                        </td>
                        <td class="text-nowrap">{{ $types[$c->type] ?? $c->type }}</td>
                        <td>{{ Bn::num($c->registrations_count) }}@if($c->max_participants)<small>{{ Bn::num($c->max_participants) }}টি আসন</small>@endif</td>
                        <td>@if($c->pending_registrations_count)<a class="cp-state cp-state--pending" href="{{ route('admin.event-campaigns.show', ['campaign' => $c->id, 'status' => 'pending']) }}">{{ Bn::num($c->pending_registrations_count) }} বাকি</a>@else<span class="cp-dim">নেই</span>@endif</td>
                        <td class="text-nowrap">@if(!$c->has_fee_or_donation)<span class="cp-dim">ফি নেই</span>@elseif($c->is_donation_flexible)যার যত ইচ্ছা @if($c->min_donation > 0)<small>অন্তত {{ Bn::tk($c->min_donation) }}</small>@endif @else{{ Bn::tk($c->fee_amount) }}@endif</td>
                        <td><span class="cp-state cp-state--{{ $closed ? ($closed === 'full' ? 'pending' : 'plain') : 'confirmed' }}">{{ $why[$closed] ?? 'চলছে' }}</span></td>
                        <td class="cp-stick"><div class="cp-act">
                            <a class="cp-key" href="{{ $open }}">তালিকা</a>
                            <div class="dropdown">
                                <button type="button" class="cp-key cp-key--more" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" aria-label="{{ $c->title }}: আরও কাজ" title="আরও কাজ"><i class="fa-solid fa-ellipsis-vertical" aria-hidden="true"></i></button>
                                <ul class="dropdown-menu dropdown-menu-end cp-menu">
                                    <li><a class="dropdown-item" href="{{ $c->public_url }}" target="_blank" rel="noopener"><i class="fa-solid fa-up-right-from-square" aria-hidden="true"></i>ফরম দেখুন</a></li>
                                    <li><button type="button" class="dropdown-item" data-copy="{{ $c->public_url }}"><i class="fa-regular fa-copy" aria-hidden="true"></i><span>লিংক কপি</span></button></li>
                                    @if($canSend && $c->registrations_count)<li><a class="dropdown-item" href="{{ route('admin.event-campaigns.show', ['campaign' => $c->id, 'sms' => 1]) }}"><i class="fa-solid fa-comment-sms" aria-hidden="true"></i>এসএমএস পাঠান</a></li>@endif
                                    @if($canManage)
                                        <li><a class="dropdown-item" href="{{ route('admin.event-campaigns.edit', $c->id) }}"><i class="fa-solid fa-sliders" aria-hidden="true"></i>সব সেটিংস</a></li>
                                        <li><form method="POST" action="{{ route('admin.event-campaigns.clone', $c->id) }}">@csrf<button class="dropdown-item"><i class="fa-solid fa-clone" aria-hidden="true"></i>কপি বানান</button></form></li>
                                        <li><button type="button" class="dropdown-item" data-ask="{{ $c->is_active ? 'নিবন্ধন বন্ধ করবেন?' : 'নিবন্ধন চালু করবেন?' }}" data-text="{{ $c->title }}{{ $c->is_active ? ': নতুন আবেদন আর নেওয়া হবে না।' : ': আবার আবেদন করা যাবে।' }}" data-label="{{ $c->is_active ? 'বন্ধ করুন' : 'চালু করুন' }}" data-url="{{ route('admin.event-campaigns.toggle-status', $c->id) }}"><i class="fa-solid fa-power-off" aria-hidden="true"></i>{{ $c->is_active ? 'নিবন্ধন বন্ধ করুন' : 'নিবন্ধন চালু করুন' }}</button></li>
                                        <li><hr class="dropdown-divider"></li>
                                        <li><button type="button" class="dropdown-item text-danger" data-ask="ক্যাম্পেইন মুছবেন?" data-text="{{ $c->title }}. নিবন্ধিত মানুষের অ্যাকাউন্ট থেকে যাবে।" data-label="মুছে ফেলুন" data-method="DELETE" data-people="{{ $c->registrations_count }}" data-url="{{ route('admin.event-campaigns.destroy', $c->id) }}"><i class="fa-solid fa-trash-can" aria-hidden="true"></i>মুছে ফেলুন</button></li>
                                    @endif
                                </ul>
                            </div>
                        </div></td>
                    </tr>
                @empty
                    <tr class="cp-none"><td colspan="7"><strong>কোনো ক্যাম্পেইন পাওয়া যায়নি</strong><span>{{ array_filter($on) ? 'বাছাই বদলে দেখুন।' : 'প্রথমটি তৈরি করুন।' }}</span></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="cp-pager">{{ $campaigns->links() }}</div>
</div>

<dialog class="cp-ask" id="cpAsk" aria-labelledby="cpAskHead">
    <form method="POST">@csrf<input type="hidden" name="_method" value="POST">
        <h2 id="cpAskHead"></h2><p></p>
        <label class="form-label" hidden><span></span><input class="form-control" name="confirm_count" inputmode="numeric" autocomplete="off"></label>
        <div class="cp-ask__keys"><button type="button" class="btn btn-light" data-close>থাক</button><button class="btn btn-primary" data-ok></button></div>
    </form>
</dialog>
@endsection

@push('scripts')
<script>
(function () {
    const d = document.getElementById('cpAsk'), f = d.querySelector('form'), bn = n => String(n).replace(/\d/g, x => '০১২৩৪৫৬৭৮৯'[x]);
    d.querySelector('[data-close]').onclick = () => d.close();
    document.getElementById('campaignList').addEventListener('click', async e => {
        const c = e.target.closest('[data-copy]'), b = e.target.closest('[data-ask]');
        if (c) { try { await navigator.clipboard.writeText(c.dataset.copy); c.querySelector('span').textContent = 'কপি হয়েছে'; } catch (x) { prompt('লিংকটি কপি করুন', c.dataset.copy); } return; }
        if (!b) return;
        const people = Number(b.dataset.people || 0), box = d.querySelector('label'), ok = d.querySelector('[data-ok]');
        f.action = b.dataset.url;
        f.elements._method.value = b.dataset.method || 'POST';
        d.querySelector('h2').textContent = b.dataset.ask;
        d.querySelector('p').textContent = b.dataset.text;
        box.hidden = !people;
        box.querySelector('span').textContent = 'এতে ' + bn(people) + 'টি নিবন্ধন আছে। মুছতে হলে সংখ্যাটি লিখুন';
        f.elements.confirm_count.value = '';
        f.elements.confirm_count.required = people > 0;
        ok.textContent = b.dataset.label;
        ok.className = 'btn ' + (b.dataset.method ? 'btn-danger' : 'btn-primary');
        d.showModal();
    });
}());
</script>
@endpush
