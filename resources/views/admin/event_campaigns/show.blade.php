{{-- One campaign: who registered, their answers, SMS, prints and the look of its form. Style: css/admin-campaign-page.css, script: js/campaign-page.js --}}
@extends('layouts.admin')

@php
    use App\Support\Bn;
    use App\Support\CampaignFilter;
    use App\Support\CampaignTable;
    $me = auth()->user();
    $canManage = $me?->hasPermission('users.manage') ?? false;
    $canSend = $me?->hasPermission('support.broadcast') ?? false;
    $isScholarship = $campaign->isScholarship();
    $isLibrary = $campaign->isLibrary();
    $isWriter = $campaign->isWriter();
    $isEvent = !$isScholarship && !$isLibrary;
    $money = CampaignTable::hasMoney($campaign);
    $typeName = $isScholarship ? 'শিক্ষাবৃত্তি' : ($isLibrary ? 'পাঠাগার' : ($isWriter ? 'লেখক নিবন্ধন' : (\App\Models\EventCampaign::TYPE_LABELS[$campaign->type] ?? 'অনুষ্ঠান')));
    $closed = $campaign->closedReason();
    $stateName = ['inactive' => 'নিবন্ধন বন্ধ', 'expired' => 'সময় শেষ', 'full' => 'আসন পূর্ণ'][$closed] ?? 'নিবন্ধন চলছে';
    $words = \App\Support\CampaignSms::common($campaign);
    $logo = $campaign->formLogoUrl();
    $cols = CampaignTable::shown($campaign);
    $f = CampaignFilter::query(request());
    $sortNames = ['latest' => 'নতুন আগে', 'oldest' => 'পুরনো আগে', 'alpha' => 'নাম ক্রমে', 'reg_no' => 'নম্বর ক্রমে'];
    $file = fn (string $route, array $more = [], bool $withFilter = true) => route('admin.event-campaigns.' . $route, ['campaign' => $campaign->id] + $more + ($withFilter ? $f : []));

    $tabs = ['participants' => 'নিবন্ধনের তালিকা', 'geo' => 'কোন জেলা থেকে'];
    if ($isWriter || $totalLittleMagCount) {
        $tabs['littlemag'] = 'পত্রিকা ও সম্পাদক';
    }
    if ($canManage) {
        $tabs['form'] = 'ফরম সাজানো';
    }
    $tab = request('tab') === 'form-studio' ? 'form' : (string) request('tab');
    $tab = isset($tabs[$tab]) ? $tab : 'participants';

    $pills = ['' => ['সবাই', $counts['total'], 'total'], 'pending' => ['অপেক্ষমাণ', $counts['pending'], 'pending'], 'confirmed' => ['অনুমোদিত', $counts['confirmed'], 'confirmed']];
    if ($isScholarship || $counts['selected']) {
        $pills['selected'] = ['নির্বাচিত', $counts['selected'], 'selected'];
    }
    if ($isEvent) {
        $pills['attended'] = ['উপস্থিত', $counts['attended'], 'attended'];
    }
    $pills['rejected'] = ['বাতিল', $counts['rejected'], 'rejected'];
    $status = (string) request('status');
    $status = in_array($status, ['approved'], true) ? 'confirmed' : ($status === 'all' ? '' : $status);
    $clashOn = request()->boolean('has_conflict');

    $config = [
        'show' => route('admin.event-campaigns.show', $campaign->id),
        'dialogs' => route('admin.event-campaigns.registrations.dialogs', ['registration' => '__ID__']),
        'tab' => route('admin.event-campaigns.tab', ['campaign' => $campaign->id, 'tab' => '__TAB__']),
        'bulk' => route('admin.event-campaigns.bulk-action', $campaign->id),
        'per' => (string) ($campaign->table_settings['per_page'] ?? 25),
        'divisions' => \App\Support\BangladeshGeo::DIVISIONS,
        'districts' => collect($districtStats)->map(fn ($n, $d) => [(string) $d, $n])->values(),
        'cropper' => [asset('vendor/cropperjs-1.6.2/cropper.min.css'), asset('vendor/cropperjs-1.6.2/cropper.min.js')],
        'card' => [asset('vendor/html2canvas-1.4.1/html2canvas.min.js'), asset('js/admin-event-campaign.js') . '?v=' . @filemtime(public_path('js/admin-event-campaign.js'))],
        'cardCss' => asset('css/admin-event-campaign.css') . '?v=' . @filemtime(public_path('css/admin-event-campaign.css')),
    ];
    $v = fn (string $p) => asset($p) . '?v=' . @filemtime(public_path($p));
@endphp

@section('heading', 'ক্যাম্পেইনের আবেদন')
@section('title', $campaign->title)
@section('hide_header', true)

@push('styles')
    <link rel="stylesheet" href="{{ $v('css/admin-campaign-page.css') }}">
@endpush

@section('content')
<div class="cp" id="campaignPage" style="--cp-accent: {{ \App\Models\EventCampaign::hexColor($campaign->theme_color, '#0b5cad') }}">
    <nav class="cp-crumb" aria-label="কোথায় আছেন"><a href="{{ route('admin.event-campaigns.index') }}">ক্যাম্পেইন</a><span aria-hidden="true">/</span><span id="breadcrumbTitle">{{ $campaign->title }}</span></nav>

    <header class="cp-hero">
        <div class="cp-hero__logo">
            <img id="heroFormLogoImg" @if($logo) src="{{ $logo }}" @else hidden @endif alt="{{ $campaign->title }}-এর লোগো">
            <i id="heroFormLogoIcon" class="fa-solid {{ $campaign->logoLook()['icon'] }}" aria-hidden="true" @if($logo) hidden @endif></i>
        </div>
        <div class="cp-hero__text">
            <p class="cp-hero__tags"><span>{{ $typeName }}</span><span class="cp-state cp-state--{{ $closed ? 'rejected' : 'confirmed' }}" id="cpOpenState">{{ $stateName }}</span>@if($campaign->badge_text && $campaign->badge_text !== $typeName)<span id="headerBadge">{{ $campaign->badge_text }}</span>@endif</p>
            <h1 id="headerTitle">{{ $campaign->title }}</h1>
            <p class="cp-hero__facts">
                <span id="heroVenueDisplay">{{ $words['{venue}'] }}</span>
                <span id="heroDateDisplay">{{ $words['{date}'] }}</span>
                @if($campaign->ends_at)<span>আবেদনের শেষ দিন {{ Bn::date($campaign->ends_at) }}</span>@endif
            </p>
            <p class="cp-hero__link"><a id="cpPublicLink" href="{{ $campaign->public_url }}" target="_blank" rel="noopener">{{ $campaign->public_url }}</a><button type="button" class="cp-key copy-btn" id="cpPublicCopy" data-copy="{{ $campaign->public_url }}">লিংক কপি</button></p>
        </div>
        <div class="cp-hero__keys">
            @if($canManage)<button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#cpAdd">নতুন নিবন্ধন</button>@endif
            @if($canSend)<button type="button" class="btn btn-light" data-cp="broadcast" data-group="confirmed">এসএমএস পাঠান</button>@endif
            @if($canManage && !$isScholarship)<button type="button" class="btn btn-light" data-cp="card">কার্ড ডিজাইন</button>@endif
            <div class="dropdown">
                <button type="button" class="btn btn-light dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">আরও</button>
                <ul class="dropdown-menu dropdown-menu-end cp-menu">
                    <li><a class="dropdown-item" href="{{ $campaign->public_url }}" target="_blank" rel="noopener"><i class="fa-solid fa-up-right-from-square" aria-hidden="true"></i>ফরম দেখুন</a></li>
                    <li><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#cpQr"><i class="fa-solid fa-qrcode" aria-hidden="true"></i>কিউআর কোড</button></li>
                    @if($isLibrary)<li><a class="dropdown-item" href="{{ route('admin.libraries.index') }}"><i class="fa-solid fa-book-open" aria-hidden="true"></i>পাঠাগারের অনুদান</a></li>@endif
                    @if($canManage)
                        <li><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#cpTitle"><i class="fa-solid fa-pen" aria-hidden="true"></i>নাম ও ঠিকানা বদলান</button></li>
                        <li><a class="dropdown-item" href="{{ route('admin.event-campaigns.edit', $campaign->id) }}"><i class="fa-solid fa-sliders" aria-hidden="true"></i>সব সেটিংস</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><button type="button" class="dropdown-item {{ $campaign->is_active ? 'text-danger' : '' }}" data-cp="open-close" data-url="{{ route('admin.event-campaigns.toggle-status', $campaign->id) }}" data-active="{{ $campaign->is_active ? 1 : 0 }}"><i class="fa-solid fa-power-off" aria-hidden="true"></i><span>{{ $campaign->is_active ? 'নিবন্ধন বন্ধ করুন' : 'নিবন্ধন চালু করুন' }}</span></button></li>
                    @endif
                </ul>
            </div>
        </div>
    </header>

    <ul class="cp-tiles">
        <li><span>মোট নিবন্ধন</span><strong data-count="total">{{ Bn::num($counts['total']) }}</strong>
            @if($campaign->max_participants)<small>{{ Bn::num($campaign->max_participants) }}টি আসনের মধ্যে</small><progress max="{{ $campaign->max_participants }}" value="{{ min($counts['total'], $campaign->max_participants) }}" aria-label="কত আসন ভরেছে"></progress>@endif</li>
        <li><span>অনুমোদিত</span><strong data-count="confirmed">{{ Bn::num($counts['confirmed']) }}</strong></li>
        <li class="{{ $counts['pending'] ? 'is-due' : '' }}"><span>দেখা বাকি</span><strong data-count="pending">{{ Bn::num($counts['pending']) }}</strong></li>
        <li><span>জেলা</span><strong>{{ Bn::num($totalGeoDistricts) }}</strong><small>{{ Bn::num($totalGeoDivisions) }}টি বিভাগ</small></li>
        @if($money)<li><span>যাচাই করা টাকা</span><strong>{{ Bn::tk($totalCollected) }}</strong></li>@endif
    </ul>

    <div class="cp-tabs" role="tablist" aria-label="পাতার অংশ">
        @foreach($tabs as $key => $label)
            <button type="button" role="tab" id="cpTab-{{ $key }}" data-cp="tab" data-tab="{{ $key }}" aria-controls="cpPane-{{ $key }}" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" @if($tab !== $key) tabindex="-1" @endif>{{ $label }}</button>
        @endforeach
    </div>

    <section class="cp-pane" id="cpPane-participants" role="tabpanel" aria-labelledby="cpTab-participants" @if($tab !== 'participants') hidden @endif>
        <form class="cp-filter" id="cpFilter" method="GET" action="{{ route('admin.event-campaigns.show', $campaign->id) }}" role="search">
            <input type="hidden" name="status" value="{{ $status }}">
            <input type="hidden" name="has_conflict" value="{{ $clashOn ? 1 : '' }}">
            <input type="hidden" name="conflict_type" value="{{ $clashOn ? request('conflict_type') : '' }}">
            <div class="cp-pills" role="group" aria-label="অবস্থা দিয়ে বাছুন">
                @foreach($pills as $key => [$label, $n, $count])
                    <button type="button" data-cp="pill" data-status="{{ $key }}" aria-pressed="{{ !$clashOn && $status === (string) $key ? 'true' : 'false' }}">{{ $label }} <b data-count="{{ $count }}">{{ Bn::num($n) }}</b></button>
                @endforeach
                <button type="button" data-cp="pill" data-clash="1" aria-pressed="{{ $clashOn ? 'true' : 'false' }}" @if(!$totalConflictCount && !$clashOn) hidden @endif>মিলিয়ে দেখুন <b data-count="conflicts">{{ Bn::num($totalConflictCount) }}</b></button>
            </div>
            <div class="cp-clashbar" id="cpClashBar" @if(!$clashOn) hidden @endif>
                <span>জেলা-বিভাগ মেলে না, বা একই নম্বর/ই-মেইল একাধিক নিবন্ধনে আছে।</span>
                <button type="button" class="cp-key" data-cp="clash-type" data-type="" aria-pressed="{{ request('conflict_type') ? 'false' : 'true' }}">সব</button>
                <button type="button" class="cp-key" data-cp="clash-type" data-type="geo" aria-pressed="{{ request('conflict_type') === 'geo' ? 'true' : 'false' }}">জেলা-বিভাগ <b data-count="geo">{{ Bn::num($geoConflictCount) }}</b></button>
                <button type="button" class="cp-key" data-cp="clash-type" data-type="phone" aria-pressed="{{ request('conflict_type') === 'phone' ? 'true' : 'false' }}">নম্বর ও ই-মেইল <b data-count="phone">{{ Bn::num($phoneConflictCount) }}</b></button>
                @if($canManage)<button type="button" class="cp-key cp-key--yes" data-cp="geo-all" data-url="{{ route('admin.event-campaigns.bulk-resolve-geo', $campaign->id) }}">সবার বিভাগ জেলা দেখে ঠিক করুন</button>@endif
            </div>
            <div class="cp-row">
                <label class="cp-search"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><span class="visually-hidden">খুঁজুন</span><input type="search" name="search" value="{{ request('search') }}" placeholder="নাম, মোবাইল, নম্বর বা জেলা" autocomplete="off"></label>
                <select class="form-select" name="division" aria-label="বিভাগ"><option value="">সব বিভাগ</option>
                    @foreach($divisionStats as $name => $n)<option value="{{ $name }}" @selected(request('division') === (string) $name)>{{ $name }} ({{ Bn::num($n) }})</option>@endforeach</select>
                <select class="form-select" name="district" aria-label="জেলা" data-now="{{ request('district') }}"><option value="">সব জেলা</option>
                    @if(request('district'))<option selected>{{ request('district') }}</option>@endif</select>
                @if($categoryStats)
                    <select class="form-select" name="category" aria-label="ক্যাটাগরি"><option value="">সব ক্যাটাগরি</option>
                        @foreach($categoryStats as $name => $n)<option value="{{ $name }}" @selected(request('category') === (string) $name)>{{ $name }} ({{ Bn::num($n) }})</option>@endforeach</select>
                @endif
                @if($money)
                    <select class="form-select" name="payment_status" aria-label="পেমেন্ট"><option value="">সব পেমেন্ট</option>
                        @foreach(\Illuminate\Support\Arr::except(\App\Models\EventRegistration::PAYMENT_LABELS, ['paid']) as $k => $l)<option value="{{ $k }}" @selected(request('payment_status') === $k)>{{ $l }}</option>@endforeach</select>
                @endif
                <select class="form-select" name="sort" aria-label="সাজান">@foreach($sortNames as $k => $l)<option value="{{ $k }}" @selected($sort === $k)>{{ $l }}</option>@endforeach</select>
                <noscript><button class="btn btn-primary">খুঁজুন</button></noscript>
                <button type="button" class="cp-key" data-cp="clear" id="cpClear" @if(!$activeFilters) hidden @endif>বাছাই মুছুন</button>
            </div>
            <div class="cp-row cp-row--end">
                <p class="cp-found" aria-live="polite"><strong data-count="shown">{{ Bn::num($registrations->total()) }}</strong> জন <span id="cpFoundWord">{{ $activeFilters ? 'এই বাছাইয়ে' : 'মোট' }}</span></p>
                <label class="cp-per">এক পাতায় <select class="form-select" name="per_page">@foreach([10, 25, 50, 100, 250] as $n)<option value="{{ $n }}" @selected($perPage === $n)>{{ Bn::num($n) }}</option>@endforeach</select></label>
                @if($canManage)<button type="button" class="cp-key" data-bs-toggle="modal" data-bs-target="#cpCols">কলাম</button>@endif
                <div class="dropdown">
                    <button type="button" class="cp-key dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">নামান ও প্রিন্ট</button>
                    <ul class="dropdown-menu dropdown-menu-end cp-menu cp-menu--wide">
                        <li><h3 class="dropdown-header">এখন যে বাছাই চালু আছে, সেটির</h3></li>
                        <li><a class="dropdown-item" data-file href="{{ $file('export', $isScholarship ? [] : ['type' => 'list']) }}"><i class="fa-solid fa-file-csv" aria-hidden="true"></i>তালিকা (সিএসভি)</a></li>
                        <li><a class="dropdown-item" data-file data-all href="{{ $file('print-all', $f['status'] ?? null ? [] : ['status' => 'all']) }}" target="_blank" rel="noopener"><i class="fa-solid fa-print" aria-hidden="true"></i>তালিকা প্রিন্ট</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><h3 class="dropdown-header">শুধু অনুমোদিতদের</h3></li>
                        <li><a class="dropdown-item" href="{{ $file('print-all', [], false) }}" target="_blank" rel="noopener"><i class="fa-solid fa-print" aria-hidden="true"></i>তালিকা প্রিন্ট</a></li>
                        @if($isEvent)
                            <li><a class="dropdown-item" href="{{ $file('cards.download-all', [], false) }}" target="_blank" rel="noopener"><i class="fa-solid fa-id-card" aria-hidden="true"></i>সব কার্ড একসঙ্গে</a></li>
                            <li><a class="dropdown-item" href="{{ $file('coupons', [], false) }}" target="_blank" rel="noopener"><i class="fa-solid fa-ticket" aria-hidden="true"></i>খাবার ও ড্র কুপন</a></li>
                            <li><a class="dropdown-item" href="{{ $file('coupons', ['guest' => 1], false) }}" target="_blank" rel="noopener"><i class="fa-solid fa-user-plus" aria-hidden="true"></i>অতিথির কুপন</a></li>
                        @endif
                    </ul>
                </div>
            </div>
        </form>

        @if($canManage || $canSend)
            <div class="cp-bulk" id="cpBulk" hidden>
                <strong><span id="cpPicked">০</span> জনকে বেছেছেন</strong>
                <div>
                    @if($canManage)
                        @if($isScholarship)<button type="button" class="cp-key cp-key--yes" data-cp="bulk" data-action="select_scholarship">বৃত্তির জন্য বাছুন</button>@endif
                        <button type="button" class="cp-key cp-key--yes" data-cp="bulk" data-action="approve">অনুমোদন</button>
                        <button type="button" class="cp-key cp-key--no" data-cp="bulk" data-action="reject">বাতিল</button>
                        <button type="button" class="cp-key" data-cp="bulk" data-action="mark_pending">অপেক্ষমাণ</button>
                        @if($isEvent)<button type="button" class="cp-key" data-cp="bulk" data-action="mark_attended">উপস্থিত</button>@endif
                        @if($money)<button type="button" class="cp-key" data-cp="bulk" data-action="verify_payment">পেমেন্ট যাচাই</button>@endif
                    @endif
                    @if($canSend)<button type="button" class="cp-key" data-cp="broadcast" data-group="custom_ids">এসএমএস</button>@endif
                    @if($canManage)<button type="button" class="cp-key cp-key--no" data-cp="bulk" data-action="delete">মুছুন</button>@endif
                    <button type="button" class="cp-link" data-cp="unpick">টিক তুলে দিন</button>
                </div>
            </div>
        @endif

        <div class="cp-scroll" id="cpList">
            <table class="cp-table cp-table--{{ $campaign->table_settings['density'] ?? 'standard' }}" id="participantsTable">
                <thead><tr>
                    @foreach($cols as $key => $label)
                        @if($key === 'select')<th class="cp-tick"><input class="form-check-input" type="checkbox" id="cpPickAll" aria-label="এই পাতার সবাইকে বাছুন"></th>
                        @else<th scope="col" class="{{ $key === 'actions' ? 'cp-stick' : '' }}">{{ $label }}</th>@endif
                    @endforeach
                </tr></thead>
                <tbody id="cpRows">@include('admin.event_campaigns.partials.rows')</tbody>
            </table>
        </div>
        <div class="cp-pager" id="cpPager">{{ $registrations->links() }}</div>
    </section>

    @foreach(array_diff_key($tabs, ['participants' => 1]) as $key => $label)
        <section class="cp-pane" id="cpPane-{{ $key }}" role="tabpanel" aria-labelledby="cpTab-{{ $key }}" data-lazy="{{ $key }}" @if($tab !== $key) hidden @endif><p class="cp-wait">আনা হচ্ছে…</p></section>
    @endforeach
</div>

<datalist id="cpDistricts">@foreach(\App\Support\BangladeshGeo::DIVISIONS as $list)@foreach($list as $d)<option value="{{ $d }}">@endforeach @endforeach</datalist>
<div id="cpDialogs"></div>
<div id="cpCard"></div>

<div class="modal fade" id="cpQr" tabindex="-1" aria-labelledby="cpQrTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm"><div class="modal-content cp-win">
        <div class="modal-header"><h2 class="modal-title" id="cpQrTitle">ফরমের কিউআর কোড</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button></div>
        @php $qr = \App\Services\BarcodeService::generateQrCodeDataUri($campaign->public_url, 320); @endphp
        <div class="modal-body text-center"><img src="{{ $qr }}" alt="নিবন্ধন ফরমের কিউআর কোড" width="220" height="220"><p class="cp-hint">মোবাইলের ক্যামেরা ধরলে ফরম খুলবে।</p></div>
        <div class="modal-footer"><a class="btn btn-light" href="{{ $qr }}" download="qr-{{ $campaign->slug }}">ছবি নামান</a></div>
    </div></div>
</div>

@if($canManage)
    @include('admin.event_campaigns.partials.add_registration')

    <div class="modal fade" id="cpTitle" tabindex="-1" aria-labelledby="cpTitleHead" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content cp-win" id="editTitleForm" action="{{ route('admin.event-campaigns.update-title', $campaign->id) }}" method="POST" data-cp-form="title">
                @csrf @method('PATCH')
                <div class="modal-header"><h2 class="modal-title" id="cpTitleHead">নাম ও ঠিকানা</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button></div>
                <div class="modal-body">
                    <label class="form-label" for="cpT1">ক্যাম্পেইনের নাম</label><input class="form-control" id="cpT1" name="title" value="{{ $campaign->title }}" maxlength="255" required>
                    <label class="form-label" for="cpT2">ছোট পরিচয়</label><input class="form-control" id="cpT2" name="badge_text" value="{{ $campaign->badge_text }}" maxlength="50">
                    <label class="form-label" for="cpT3">পাতার ঠিকানা</label>
                    <div class="input-group"><span class="input-group-text">{{ preg_replace('#^https?://#', '', url('/')) }}/</span><input class="form-control" id="cpT3" name="slug" value="{{ $campaign->slug }}" maxlength="100" required pattern="[A-Za-z0-9_\-]+" title="ইংরেজি অক্ষর, সংখ্যা আর হাইফেন"></div>
                    <p class="cp-hint">ঠিকানা বদলালেও আগে পাঠানো লিংক চলবে।</p>
                    <p class="cp-err" role="alert" hidden></p>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">বাতিল</button><button type="submit" class="btn btn-primary">সংরক্ষণ করুন</button></div>
            </form>
        </div>
    </div>

    <div class="modal fade" id="cpCols" tabindex="-1" aria-labelledby="cpColsHead" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content cp-win" action="{{ route('admin.event-campaigns.table-settings', $campaign->id) }}" method="POST" data-cp-form="reload">
                @csrf
                <div class="modal-header"><h2 class="modal-title" id="cpColsHead">তালিকায় কী কী দেখাবে</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button></div>
                <div class="modal-body">
                    <div class="cp-cols">
                        @foreach(\Illuminate\Support\Arr::except(CampaignTable::all($campaign), ['actions']) as $key => $label)
                            <label class="cp-check"><input class="form-check-input" type="checkbox" name="columns[]" value="{{ $key }}" @checked(isset($cols[$key]))> {{ $label }}</label>
                        @endforeach
                        <input type="hidden" name="columns[]" value="actions">
                    </div>
                    <div class="row g-2">
                        <div class="col-6"><label class="form-label" for="cpC1">এক পাতায়</label><select class="form-select" id="cpC1" name="per_page">@foreach([10, 25, 50, 100, 250] as $n)<option value="{{ $n }}" @selected(($campaign->table_settings['per_page'] ?? 25) == $n)>{{ Bn::num($n) }} জন</option>@endforeach</select></div>
                        <div class="col-6"><label class="form-label" for="cpC2">সারির ফাঁক</label><select class="form-select" id="cpC2" name="density">@foreach(['compact' => 'কম', 'standard' => 'মাঝারি', 'spacious' => 'বেশি'] as $k => $l)<option value="{{ $k }}" @selected(($campaign->table_settings['density'] ?? 'standard') === $k)>{{ $l }}</option>@endforeach</select></div>
                    </div>
                    <p class="cp-err" role="alert" hidden></p>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">বাতিল</button><button type="submit" class="btn btn-primary">সংরক্ষণ করুন</button></div>
            </form>
        </div>
    </div>
@endif

@if($canSend)
    @include('admin.event_campaigns.partials.broadcast_sms_modal')
@endif
<script type="application/json" id="cpConfig">@json($config, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG)</script>
@endsection

@push('scripts')
    <script src="{{ $v('js/campaign-page.js') }}" defer></script>
@endpush
