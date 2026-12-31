@php
    $pageTitle = 'নিবন্ধন';
    if (request('type') === 'author') {
        $pageTitle = 'লেখক নিবন্ধন';
    } elseif (request('type') === 'publisher') {
        $pageTitle = 'প্রকাশক নিবন্ধন';
    } elseif (request('type') === 'seller') {
        $pageTitle = 'সেলার নিবন্ধন';
    } elseif (request('type') === 'buyer' || request('type') === 'customer') {
        $pageTitle = 'ক্রেতা নিবন্ধন';
    } elseif (request('status') === 'pending') {
        $pageTitle = 'অনুমোদনের অপেক্ষায়';
    }
    $sort = request('sort', 'pending_first');
    // always the plain address: /registrations/sellers would keep its own kind whatever is clicked
    $link = fn (array $change) => route('admin.registrations.index', array_filter([...request()->query(), ...$change], fn ($v) => is_string($v) && $v !== ''));
    $sortLink = fn (string $first, string $second) => $link(['sort' => $sort === $first ? $second : $first, 'page' => null]);
    $filtered = request()->anyFilled(['search', 'status', 'type', 'sort', 'per_page', 'date_from', 'date_to', 'more']);
    $typeNow = request('type') === 'customer' ? 'buyer' : (string) request('type');
    $columns = \App\Support\RegistrationColumns::COLUMNS[$typeNow] ?? [];
    $more = \App\Support\RegistrationColumns::FILTERS[$typeNow] ?? null;
    $isAdmin = auth()->user()->isAdmin();
    $canManage = auth()->user()->hasPermission('users.manage');
@endphp
@extends('layouts.admin')

@section('title', $pageTitle)
@section('heading', $pageTitle)

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.users') }}">ব্যবহারকারী</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $pageTitle }}</li>
@endsection

@section('actions')
    <div class="d-flex flex-wrap align-items-center gap-2">
        <a href="{{ $link(['export' => 'csv', 'page' => null]) }}" class="btn btn-outline-success btn-sm rounded-pill px-3">
            <i class="fa-solid fa-file-csv"></i> {{ $filtered ? 'বাছাই করা সব' : 'সব' }} CSV ডাউনলোড
        </a>
        <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3" onclick="window.print()">
            <i class="fa-solid fa-print"></i> এই পাতা প্রিন্ট
        </button>
        <a href="{{ route('admin.users') }}" class="btn btn-outline-dark btn-sm rounded-pill px-3">
            <i class="fa-solid fa-users"></i> ব্যবহারকারী
        </a>
    </div>
@endsection

@section('content')
<style>
/* the book search in the top bar has nothing to do with this list */
#admGlobalSearchForm { display: none !important; }
.reg-page { padding-bottom: 190px; } /* room to scroll the last rows above the floating reminders */
.reg-kpi { display: block; padding: .7rem 1rem; border-radius: 14px; background: #fff; border: 1px solid #e2e8f0; border-left: 5px solid var(--k); text-decoration: none; color: #0f172a; }
/*dm*/ :where(.dark-mode body, body.dark-mode) .reg-kpi { background: #1c2738; border: 1px solid #4d5a6a; color: #dae2ec; }
.reg-kpi small { display: block; color: #55637a; font-weight: 700; }
/*dm*/ :where(.dark-mode body, body.dark-mode) .reg-kpi small { color: #b6c6da; }
.reg-kpi b { font-size: 1.45rem; line-height: 1.25; }
.reg-kpi.is-on { background: color-mix(in srgb, var(--k) 14%, #fff); border-color: var(--k); box-shadow: 0 0 0 2px var(--k); }
/*dm*/ :where(.dark-mode body, body.dark-mode) .reg-kpi.is-on { background: color-mix(in srgb, var(--k) 14%, #1c2738); }
.reg-chip { display: inline-flex; align-items: center; gap: .4rem; min-height: 38px; padding: 0 .95rem; border-radius: 999px; border: 1px solid #cbd5e1; background: #fff; color: #1e293b; font-weight: 700; font-size: .85rem; text-decoration: none; }
/*dm*/ :where(.dark-mode body, body.dark-mode) .reg-chip { background: #1c2738; border: 1px solid #4f5b68; color: #d2dce8; }
.reg-chip:hover { border-color: #0284c7; color: #0369a1; }
/*dm*/ :where(.dark-mode body, body.dark-mode) .reg-chip:hover { color: #97d8fc; }
.reg-chip.is-on { background: #0369a1; border-color: #0369a1; color: #fff; }
/* the four kinds on the first page */
.reg-kinds { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: .75rem; }
.reg-kind { padding: .9rem 1rem; border-radius: 16px; background: #fff; border: 1px solid #e2e8f0; border-top: 4px solid var(--k); box-shadow: 0 3px 0 #dbe3ee, 0 8px 18px -12px rgba(15, 23, 42, .35); }
/*dm*/ :where(.dark-mode body, body.dark-mode) .reg-kind { background: #1c2738; border: 1px solid #4d5a6a; }
.reg-kind__top { display: flex; align-items: center; justify-content: space-between; color: #0f172a; font-weight: 700; text-decoration: none; }
/*dm*/ :where(.dark-mode body, body.dark-mode) .reg-kind__top { color: #dae2ec; }
.reg-kind__top i { color: var(--k); margin-inline-end: .4rem; }
/*dm*/ :where(.dark-mode body, body.dark-mode) .reg-kind__top i { color: color-mix(in srgb, var(--k) 50%, #fff); }
.reg-kind__top b { font-size: 1.5rem; }
.reg-kind__nums { display: flex; flex-wrap: wrap; gap: .35rem; margin-top: .5rem; }
.reg-kind__nums a { padding: .25rem .6rem; border-radius: 999px; background: #f1f5f9; color: #334155; font-size: .8rem; text-decoration: none; }
/*dm*/ :where(.dark-mode body, body.dark-mode) .reg-kind__nums a { background: #202b3f; color: #c7d3e2; }
.reg-kind__nums a.is-wait { background: #fef3c7; color: #92400e; font-weight: 700; }
/*dm*/ :where(.dark-mode body, body.dark-mode) .reg-kind__nums a.is-wait { background: #564c22; color: #f6bf9d; }
.reg-kind__nums a:hover { outline: 2px solid var(--k); }
/* one kind only: its own columns need the room */
.reg-table.has-cols .reg-col-act { width: 170px; } .reg-table.has-cols .reg-col-status { width: 150px; }
.reg-cell { overflow-wrap: anywhere; } .reg-cell[data-col="kind"] { white-space: nowrap; } .reg-cell__name { display: none; color: #55637a; }
/*dm*/ :where(.dark-mode body, body.dark-mode) .reg-cell__name { color: #b6c6da; }
@media (max-width: 1199.98px) { .reg-cell { display: inline-block !important; width: auto !important; } .reg-cell__name { display: inline; } }
body.dark-mode .reg-kind { background: #1e293b; border-color: #334155; border-top-color: var(--k); box-shadow: none; }
body.dark-mode .reg-kind__top { color: #e2e8f0; } body.dark-mode .reg-kind__nums a:not(.is-wait) { background: #0f172a; color: #cbd5e1; }
.reg-box { padding: .9rem 1rem; border-radius: 16px; background: #fff; border: 1px solid #e2e8f0; }
/*dm*/ :where(.dark-mode body, body.dark-mode) .reg-box { background: #1c2738; border: 1px solid #4d5a6a; }
.reg-list { overflow: visible !important; }
.reg-table { width: 100%; }
.reg-table th, .reg-table td { padding: .75rem .7rem !important; vertical-align: middle; font-size: .86rem; }
.reg-table thead th { position: sticky; top: var(--reg-head, 0px); z-index: 5; font-size: .8rem; }
.reg-table thead th { background-color: #eef4fc !important; }
/*dm*/ :where(.dark-mode body, body.dark-mode) .reg-table thead th { background-color: #233143 !important; }
.reg-table thead a { color: inherit; text-decoration: none; }
.reg-table tbody tr.is-pending > td { background-color: #fff7e0 !important; }
/*dm*/ :where(.dark-mode body, body.dark-mode) .reg-table tbody tr.is-pending > td { background-color: #4e411e !important; }
.reg-col-status { width: 175px; } .reg-col-date { width: 130px; } .reg-col-act { width: 290px; }
.reg-actions { display: flex; flex-wrap: wrap; gap: .4rem; justify-content: flex-end; }
.reg-btn { min-height: 40px; display: inline-flex; align-items: center; gap: .35rem; border-radius: 10px; white-space: nowrap; }
.reg-pick { width: fit-content; }
.reg-bulk { position: sticky; top: var(--reg-head, 0px); z-index: 6; }   /* the buttons stay in reach while ticking a long list */
.reg-reason { max-width: 170px; white-space: normal; line-height: 1.35; }
.reg-contact a { color: #475569; text-decoration: none; overflow-wrap: anywhere; }
/*dm*/ :where(.dark-mode body, body.dark-mode) .reg-contact a { color: #becbdd; }
.reg-contact a:hover { color: #0369a1; text-decoration: underline; }
/*dm*/ :where(.dark-mode body, body.dark-mode) .reg-contact a:hover { color: #97d8fc; }
@media (max-width: 1199.98px) {
    /* every row becomes a card, so nothing is pushed off the screen */
    .reg-table, .reg-table tbody, .reg-table tr, .reg-table td { display: block; width: 100% !important; min-width: 0 !important; }
    .reg-table thead { display: none; }
    .reg-table tbody tr { position: relative; border-bottom: 8px solid #eef2f7; padding: .35rem 0; }
/*dm*/ :where(.dark-mode body, body.dark-mode) .reg-table tbody tr { border-bottom: 8px solid #404f68; }
    .reg-table td { border: 0; padding: .35rem .8rem !important; text-align: left !important; }
    .reg-table td.reg-col-check { position: absolute; right: 0; top: .5rem; width: auto !important; z-index: 1; }
    .reg-table td.reg-col-status > div { align-items: flex-start !important; }
    .reg-actions { justify-content: flex-start; }
    .reg-table td.reg-col-check + td { padding-right: 2.8rem !important; }
}
@media (max-width: 575.98px) { .reg-btn { min-height: 44px; } }
[data-bs-theme="dark"] .reg-kpi, [data-bs-theme="dark"] .reg-box, [data-bs-theme="dark"] .reg-chip:not(.is-on), body.dark-mode .reg-kpi, body.dark-mode .reg-box, body.dark-mode .reg-chip:not(.is-on) { background: #1e293b; border-color: #334155; color: #e2e8f0; }
body.dark-mode .reg-kpi { border-left-color: var(--k); }
body.dark-mode .reg-kpi.is-on { border-color: var(--k); }
body.dark-mode .reg-table thead th { background-color: #0f172a !important; }
body.dark-mode .reg-table tbody tr.is-pending > td { background-color: #33290f !important; }
body.dark-mode .reg-table tbody tr { border-color: #0f172a; }
body.dark-mode .reg-contact a { color: #cbd5e1; }
body.dark-mode .reg-box .form-label { color: #cbd5e1 !important; }
body.dark-mode .modal-content { background: #1e293b; color: #f8fafc; }
body.dark-mode .modal-header, body.dark-mode .modal-footer { background: #0f172a !important; border-color: #334155 !important; }
body.dark-mode .modal-body .form-control, body.dark-mode .modal-body .form-select { background: #0f172a; color: #f8fafc; border-color: #334155; }
@media print { .reg-filters, .reg-actions, .reg-col-check, .reg-pick, .reg-bulk { display: none !important; } .reg-page { padding-bottom: 0; } .reg-table thead th { position: static; } }
</style>

<div class="reg-page d-flex flex-column gap-3">

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show mb-0 rounded-4" role="alert">{{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="বন্ধ করুন"></button></div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show mb-0 rounded-4" role="alert">{{ session('error') }}<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="বন্ধ করুন"></button></div>
    @endif

    {{-- 1. counts by status, then by role; fetched again after a change --}}
    <div id="regCounts" class="d-flex flex-column gap-3">
    <div class="row g-2">
        @foreach ([['', 'মোট', 'all', '#0284c7', 'statAllCount'], ['pending', 'অপেক্ষমাণ', 'pending', '#f59e0b', 'statPendingCount'], ['approved', 'অনুমোদিত', 'approved', '#16a34a', 'statApprovedCount'], ['rejected', 'বাতিল', 'rejected', '#dc2626', 'statRejectedCount']] as [$value, $label, $key, $colour, $statId])
            <div class="col-6 col-md-3">
                <a class="reg-kpi {{ (string) request('status') === $value ? 'is-on' : '' }}" style="--k: {{ $colour }};"
                   href="{{ $link(['status' => $value ?: null, 'page' => null]) }}">
                    <small>{{ $label }}</small>
                    <b id="{{ $statId }}" data-count="{{ $counts[$key] }}">@bn($counts[$key])</b>
                </a>
            </div>
        @endforeach
    </div>
    @if ($cards)
        <div class="reg-kinds">
            @foreach (['seller' => ['#2563eb', 'store'], 'publisher' => ['#0891b2', 'building'], 'author' => ['#16a34a', 'pen-fancy'], 'buyer' => ['#475569', 'bag-shopping']] as $value => [$colour, $icon])
                <div class="reg-kind" style="--k: {{ $colour }};" data-kind="{{ $value }}">
                    <a class="reg-kind__top" href="{{ $link(['type' => $value, 'status' => null, 'page' => null]) }}"><span><i class="fa-solid fa-{{ $icon }}" aria-hidden="true"></i>{{ \App\Support\AccountRole::label($value) }}</span><b>@bn($cards[$value]['all'])</b></a>
                    <div class="reg-kind__nums">
                        @foreach (['pending' => 'অপেক্ষমাণ', 'approved' => $value === 'buyer' ? 'সাধারণ' : 'অনুমোদিত', 'rejected' => 'বাতিল'] as $state => $label)
                            @continue($value === 'buyer' && $state !== 'approved' && !$cards[$value][$state])
                            <a class="{{ $state === 'pending' && $cards[$value][$state] ? 'is-wait' : '' }}" href="{{ $link(['type' => $value, 'status' => $state, 'page' => null]) }}">{{ $label }} @bn($cards[$value][$state])</a>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    @else
    <div class="d-flex flex-wrap gap-2 align-items-center" aria-label="ভূমিকা অনুযায়ী">
        <a class="reg-chip {{ $typeNow === '' ? 'is-on' : '' }}" href="{{ $link(['type' => null, 'more' => null, 'page' => null]) }}">সব ভূমিকা (@bn($counts['roles']))</a>
        @foreach (['author' => ['লেখক', 'authors'], 'buyer' => ['ক্রেতা', 'customers'], 'publisher' => ['প্রকাশক', 'publishers'], 'seller' => ['সেলার', 'sellers']] as $value => [$label, $key])
            <a class="reg-chip {{ $typeNow === $value ? 'is-on' : '' }}" href="{{ $link(['type' => $value, 'more' => null, 'page' => null]) }}">{{ $label }} (@bn($counts[$key]))</a>
        @endforeach
    </div>
    @endif
    </div>

    {{-- 2. search and filters --}}
    <div class="reg-box reg-filters">
        <form action="{{ route('admin.registrations.index') }}" method="GET" class="row g-2 align-items-end" data-fold="আরও বাছাই">
            <div class="col-12 col-xl-4">
                <label class="form-label small fw-semibold mb-1" for="regSearch">খুঁজুন</label>
                <input type="search" id="regSearch" name="search" class="form-control" placeholder="নাম, ইমেইল, ফোন, দোকান বা #আইডি" value="{{ request('search') }}">
            </div>
            <div class="col-6 col-md-3 col-xl-2 fold-x">
                <label class="form-label small fw-semibold mb-1" for="regStatus">অবস্থা</label>
                <select id="regStatus" name="status" class="form-select" onchange="this.form.submit()">
                    <option value="">সব অবস্থা</option>
                    @foreach (['pending' => 'অপেক্ষমাণ', 'preliminary' => 'পত্র পাঠানো', 'approved' => 'অনুমোদিত', 'rejected' => 'বাতিল', 'unrecorded' => 'অনুমোদনের রেকর্ড নেই'] as $value => $label)
                        <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-3 col-xl-2 fold-x">
                <label class="form-label small fw-semibold mb-1" for="regType">ভূমিকা</label>
                <select id="regType" name="type" class="form-select" onchange="if (this.form.more) this.form.more.value = ''; this.form.submit()">
                    <option value="">সব ভূমিকা</option>
                    @foreach (['author' => 'লেখক', 'buyer' => 'ক্রেতা', 'publisher' => 'প্রকাশক', 'seller' => 'সেলার'] as $value => $label)
                        <option value="{{ $value }}" @selected($typeNow === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            @if ($more)
                <div class="col-6 col-md-3 col-xl-2 fold-x">
                    <label class="form-label small fw-semibold mb-1" for="regMore">{{ $more[0] }}</label>
                    <select id="regMore" name="more" class="form-select" onchange="this.form.submit()">
                        <option value="">সব</option>
                        @foreach ($more[1] as $value => $label)
                            <option value="{{ $value }}" @selected(request('more') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="col-6 col-md-3 col-xl-2 fold-x">
                <label class="form-label small fw-semibold mb-1" for="regSort">সাজান</label>
                <select id="regSort" name="sort" class="form-select" onchange="this.form.submit()">
                    @foreach (['pending_first' => 'অপেক্ষমাণ আগে', 'latest' => 'নতুন আগে', 'oldest' => 'পুরনো আগে', 'name_asc' => 'নাম (অ → হ)', 'name_desc' => 'নাম (হ → অ)'] as $value => $label)
                        <option value="{{ $value }}" @selected($sort === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-3 col-xl-2 fold-x">
                <label class="form-label small fw-semibold mb-1" for="regPer">প্রতি পাতায়</label>
                <select id="regPer" name="per_page" class="form-select" onchange="this.form.submit()">
                    @foreach ([10, 20, 50, 100] as $size)
                        <option value="{{ $size }}" @selected((int) request('per_page', 20) === $size)>@bn($size)টি</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-3 col-xl-2 fold-x">
                <label class="form-label small fw-semibold mb-1" for="regFrom">তারিখ থেকে</label>
                <input type="date" id="regFrom" name="date_from" class="form-control" value="{{ request('date_from') }}">
            </div>
            <div class="col-6 col-md-3 col-xl-2 fold-x">
                <label class="form-label small fw-semibold mb-1" for="regTo">তারিখ পর্যন্ত</label>
                <input type="date" id="regTo" name="date_to" class="form-control" value="{{ request('date_to') }}">
            </div>
            <div class="col-12 col-md-6 col-xl-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary px-4"><i class="fa-solid fa-magnifying-glass"></i> খুঁজুন</button>
                @if($filtered)
                    <a href="{{ route('admin.registrations.index') }}" class="btn btn-outline-danger">রিসেট</a>
                @endif
            </div>
        </form>
    </div>

    {{-- 3. several applications at once (the table heading, with its own tick box, is hidden on small screens) --}}
    @if (request('status') === 'unrecorded')
        <div class="alert alert-warning mb-0 rounded-4">এই অ্যাকাউন্টগুলোর সেলার, প্রকাশক বা লেখক ড্যাশবোর্ড চালু, কিন্তু কে অনুমোদন দিয়েছেন তা লেখা নেই। পুরনো অ্যাকাউন্টেও এমন হতে পারে। চেনা না হলে বাতিল করুন বা আবার অপেক্ষমাণ করুন।</div>
    @endif
    @if ($canManage && $registrations->isNotEmpty())
        <label class="reg-box reg-pick d-flex align-items-center gap-2 fw-semibold" style="min-height: 44px; cursor: pointer;">
            <input type="checkbox" class="form-check-input m-0" id="regPickAll"> এই পাতার সব (@bn($registrations->count())টি) বাছুন
        </label>
    @endif
    <div class="reg-box reg-bulk d-none d-flex flex-wrap align-items-center gap-2" id="regBulk">
        <strong id="regBulkCount"></strong>
        <button type="button" class="btn btn-sm btn-success reg-btn" id="regBulkApprove" onclick="bulkApprove()">একসাথে অনুমোদন</button>
        <button type="button" class="btn btn-sm btn-outline-danger reg-btn" id="regBulkReject" onclick="bulkReject()">একসাথে বাতিল</button>
        @if(auth()->user()->isAdmin())
            <button type="button" class="btn btn-sm btn-danger reg-btn" id="regBulkDelete" data-url="{{ route('admin.registrations.bulk-delete') }}" onclick="bulkDelete()">মুছে ফেলুন</button>
        @endif
        <span class="small text-muted" id="regBulkSellerNote">সেলারদের অনুমোদন সারির ড্রপডাউন থেকে একজন করে দিতে হয়।</span>
    </div>

    {{-- 4. the list --}}
    <div class="card border-0 shadow-sm rounded-4 reg-list">
        @if ($registrations->isEmpty())
            <div class="p-5 text-center">
                <h5 class="fw-bold mb-1">কোনো আবেদন পাওয়া যায়নি</h5>
                <p class="text-muted small mb-3">অন্য শব্দ বা ফিল্টার দিয়ে দেখুন।</p>
                <a href="{{ route('admin.registrations.index') }}" class="btn btn-sm btn-light border rounded-pill px-4">সব আবেদন দেখুন</a>
            </div>
        @else
            <table class="table table-hover align-middle mb-0 reg-table {{ $columns ? 'has-cols' : '' }}" id="registrationsTable" data-no-wrap data-rsp="off">
                <thead>
                    <tr>
                        <th style="width: 44px;"><input type="checkbox" class="form-check-input" id="regCheckAll" aria-label="সব বাছুন"></th>
                        <th><a href="{{ $sortLink('name_asc', 'name_desc') }}">আবেদনকারী <i class="fa-solid fa-sort opacity-50"></i></a></th>
                        @foreach ($columns as $heading)<th>{{ $heading }}</th>@endforeach
                        <th class="text-center reg-col-status">অবস্থা</th>
                        @if (!$columns)<th class="reg-col-date"><a href="{{ $sortLink('latest', 'oldest') }}">তারিখ <i class="fa-solid fa-sort opacity-50"></i></a></th>@endif
                        <th class="text-end reg-col-act">কাজ</th>
                    </tr>
                </thead>
                <tbody>
                    @php $canViewDocument = $canManage; @endphp
                    @foreach ($registrations as $user)
                        @php
                            $regData = is_array($user->reg_data) ? $user->reg_data : [];
                            $cleanBio = !empty($regData['bio']) ? trim(strip_tags($regData['bio'])) : null;
                            $mainRole = \App\Support\AccountRole::main($user);
                            $house = $regData['publisher_name'] ?? $regData['publishing_house_name'] ?? null;
                            $place = !empty($regData['district']) ? $regData['district'] . (!empty($regData['thana']) ? ', ' . $regData['thana'] : '') : ($regData['address'] ?? null);
                        @endphp
                        <tr id="regRow-{{ $user->id }}" class="{{ $user->reg_status === 'pending' ? 'is-pending' : '' }}">
                            <td class="reg-col-check">
                                <input type="checkbox" class="form-check-input reg-check" value="{{ $user->id }}" aria-label="{{ $user->name }} বাছুন" data-name="{{ $user->name }}"
                                       data-seller="{{ $mainRole === 'seller' ? 1 : 0 }}" data-buyer="{{ $mainRole === 'buyer' ? 1 : 0 }}">
                            </td>
                            <td>
                                <div class="d-flex align-items-start gap-3">
                                    <button type="button" class="rounded-circle overflow-hidden flex-shrink-0 border p-0 bg-info-subtle fw-bold text-primary" style="width: 42px; height: 42px;"
                                            onclick="openRegDetailsModal({{ $user->id }})" aria-label="{{ $user->name }}">
                                        @if(!empty($user->avatar))
                                            <img src="{{ str_starts_with($user->avatar, 'http') ? $user->avatar : asset('storage/' . ltrim($user->avatar, '/')) }}" class="w-100 h-100 object-fit-cover" alt="">
                                        @else
                                            {{ mb_substr($user->name, 0, 1) }}
                                        @endif
                                    </button>
                                    <div style="min-width: 0;">
                                        <div class="d-flex flex-wrap align-items-center gap-2">
                                            <a href="#0" role="button" class="fw-bold text-dark text-decoration-none" onclick="event.preventDefault(); openRegDetailsModal({{ $user->id }})">{{ $user->name }}</a>
                                            <span class="d-inline-flex flex-wrap align-items-center gap-1" id="roleBadge-{{ $user->id }}">@include('admin.registrations.role-badges')</span>
                                            <span class="text-muted small">আইডি #@bn($user->id)</span>
                                        </div>
                                        <div class="reg-contact small d-flex flex-wrap column-gap-3">
                                            @if($user->phone)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $user->phone) }}"><i class="fa-solid fa-phone me-1"></i>{{ $user->phone }}</a>@endif
                                            @if($user->email)<a href="mailto:{{ $user->email }}"><i class="fa-solid fa-envelope me-1"></i>{{ $user->email }}</a>@endif
                                        </div>
                                        @if ($columns)
                                            <div class="small text-muted">{{ $user->created_at ? \App\Support\Bn::digits($user->created_at->locale('bn')->translatedFormat('j F, Y')) : '' }}</div>
                                        @else
                                        <div class="small text-muted d-flex flex-wrap column-gap-3">
                                            @if($mainRole === 'author' && !empty($regData['pen_name']))<span>লেখকনাম: <strong>{{ $regData['pen_name'] }}</strong></span>@endif
                                            @if($mainRole === 'seller' && !empty($regData['shop_name']))<span>দোকান: <strong>{{ $regData['shop_name'] }}</strong></span>@endif
                                            @if($mainRole === 'publisher' && !empty($house))<span>প্রকাশনী: <strong>{{ $house }}</strong></span>@endif
                                            @if($mainRole === 'author' && !empty($regData['genre']))<span>বিষয়: {{ Str::limit($regData['genre'], 30) }}</span>@endif
                                            @if($place)<span><i class="fa-solid fa-location-dot me-1"></i>{{ Str::limit($place, 40) }}</span>@endif
                                        </div>
                                        @endif
                                        @if ($user->reg_status === 'pending' && $mainRole !== 'buyer')
                                            @php $missing = \App\Support\RegistrationColumns::missing($user); @endphp
                                            <div class="small {{ $missing ? 'text-danger' : 'text-success' }}" id="regMissing-{{ $user->id }}">{{ $missing ? 'বাকি: ' . implode(', ', $missing) : 'সব তথ্য দেওয়া আছে' }}</div>
                                        @endif
                                        @if($cleanBio && !$columns)
                                            <div class="small text-muted">
                                                <span class="bio-short-{{ $user->id }}">{{ Str::limit($cleanBio, 60) }}</span>
                                                <span class="bio-full-{{ $user->id }} d-none">{{ $cleanBio }}</span>
                                                @if(mb_strlen($cleanBio) > 60)
                                                    <button type="button" class="btn btn-link btn-sm p-0 align-baseline" onclick="toggleBioSeeMore({{ $user->id }}, this)">আরও পড়ুন</button>
                                                @endif
                                            </div>
                                        @endif
                                        @if(($regData['profile_update_status'] ?? '') === 'updated')
                                            <div id="authorUpdateBadge-{{ $user->id }}"><span class="badge bg-warning text-dark rounded-pill">প্রোফাইল হালনাগাদ হয়েছে</span></div>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            @foreach ($columns as $column => $heading)
                                @php $cell = $cells[$user->id][$column] ?? ''; @endphp
                                <td class="small reg-cell" data-col="{{ $column }}" @if ($cell !== '') title="{{ $cell }}" @endif><span class="reg-cell__name">{{ $heading }}: </span>{{ \App\Support\RegistrationColumns::short($column, $cell) }}</td>
                            @endforeach
                            <td class="text-center reg-col-status" id="statusBadgeCell-{{ $user->id }}">
                                @include('admin.registrations.status-control')
                            </td>
                            @if (!$columns)
                            <td class="text-muted small reg-col-date">
                                @if($user->created_at)
                                    <div>{{ \App\Support\Bn::digits($user->created_at->locale('bn')->translatedFormat('j F, Y')) }}</div>
                                    <div>{{ \App\Support\Bn::digits($user->created_at->locale('bn')->diffForHumans()) }}</div>
                                @else
                                    —
                                @endif
                            </td>
                            @endif
                            <td class="text-end reg-col-act">
                                <div class="reg-actions" id="regActions-{{ $user->id }}">
                                    @include('admin.registrations.row-actions')
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 p-3 border-top">
                <span class="text-muted small">মোট @bn($registrations->total())টির মধ্যে @bn($registrations->firstItem())–@bn($registrations->lastItem()) দেখানো হচ্ছে</span>
                @if ($registrations->hasPages())
                    <div>{{ $registrations->links() }}</div>
                @endif
            </div>
        @endif
    </div>
</div>

{{-- ========================================================================= --}}
{{-- 4. MODALS (DETAILS PREVIEW, REJECT WITH REASON, ROLE ASSIGNMENT)           --}}
{{-- ========================================================================= --}}

{{-- Modal 1: Registration Details Preview --}}
<div class="modal fade" id="regDetailsModal" tabindex="-1" aria-labelledby="regDetailsModalLabel" aria-hidden="true" data-bs-backdrop="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header bg-dark text-white border-0 py-3 px-4">
                <div class="d-flex align-items-center gap-3">
                    <div class="rounded-circle overflow-hidden bg-white border border-2 border-white flex-shrink-0" 
                         style="width: 52px; height: 52px;" id="modalAvatarBox"></div>
                    <div>
                        <h5 class="modal-title fw-bold mb-0 text-white" id="modalUserName">আনা হচ্ছে...</h5>
                        <div class="small opacity-75" id="modalUserRoleBadge"></div>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            <div class="modal-body p-4" id="modalDetailsBody">
                <div class="text-center py-5">
                    <div class="spinner-border text-primary" role="status"></div>
                    <div class="small text-muted mt-2">আবেদনের তথ্য আনা হচ্ছে...</div>
                </div>
            </div>
            <div class="modal-footer bg-light border-0 py-3 px-4 d-flex justify-content-between">
                <div id="modalFooterActions" class="d-flex flex-wrap gap-2"></div>
                <button type="button" class="btn btn-secondary btn-sm rounded-pill px-4" data-bs-dismiss="modal">বন্ধ করুন</button>
            </div>
        </div>
    </div>
</div>

{{-- Modal 2: Reject Registration with Reason --}}
<div class="modal fade" id="rejectReasonModal" tabindex="-1" aria-labelledby="rejectReasonModalLabel" aria-hidden="true" data-bs-backdrop="true">
    <div class="modal-dialog modal-dialog-centered modal-md">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header bg-danger text-white border-0 py-3 px-4">
                <h6 class="modal-title fw-bold text-white mb-0 d-flex align-items-center gap-2" id="rejectReasonModalLabel">
                    
                    <span>আবেদন বাতিল করুন</span>
                </h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            <form id="rejectReasonForm" onsubmit="submitAjaxReject(event)">
                @csrf
                <input type="hidden" name="user_id" id="rejectUserId">
                <div class="modal-body p-4">
                    <p class="small text-muted mb-3">
                        <strong id="rejectTargetUserName" class="text-dark"></strong> — এর আবেদন বাতিল করা হচ্ছে। বাতিল হলে তিনি লগইন বা কিছু প্রকাশ করতে পারবেন না। কারণটি তাঁকে ইমেইলে জানানো হবে।
                    </p>
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark">বাতিলের কারণ <span class="text-danger">*</span></label>
                        <textarea name="reason" id="rejectReasonText" class="form-control rounded-3" rows="3" required placeholder="কেন বাতিল করা হচ্ছে লিখুন"></textarea>
                    </div>
                </div>
                <div class="modal-footer bg-light border-0 py-3 px-4">
                    <button type="button" class="btn btn-light border rounded-pill px-4" data-bs-dismiss="modal">ফিরে যান</button>
                    <button type="submit" class="btn btn-danger rounded-pill px-4 fw-bold shadow-sm" id="btnRejectSubmit">
                        <i class="fa-solid fa-ban me-1"></i> বাতিল করুন
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Modal 3: Universal Role Assignment & Promotion Modal --}}
<div class="modal fade" id="regAssignRoleModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow-lg overflow-hidden">
            <div class="modal-header py-3 px-4 bg-dark text-white border-0">
                <h6 class="modal-title fw-bold text-white d-flex align-items-center gap-2">
                    
                    <span>ভূমিকা ও পদবি নির্ধারণ</span>
                </h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            <form action="" method="POST" id="regAssignRoleForm">
                @csrf
                <div class="modal-body p-4">
                    <div class="p-3 bg-light rounded-3 mb-3 border">
                        <small class="text-muted d-block" style="font-size: 12px;">আবেদনকারী:</small>
                        <h6 class="fw-bold mb-0 text-dark" id="regAssignModalUserName"></h6>
                        <small class="text-primary font-monospace fw-semibold" id="regAssignModalCurrentRole"></small>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark">ভূমিকা</label>
                        <select name="role" id="regAssignRoleSelect" class="form-select rounded-3 py-2 fw-semibold" required onchange="handleRegRoleSelectChange(this)">
                            @include('admin.registrations.role-options')
                        </select>
                        <input type="hidden" name="custom_role_id" id="regAssignCustomRoleId" value="">
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6" id="regAssignStatusBox">
                            <label class="form-label small fw-bold text-dark">অবস্থা</label>
                            <select name="reg_status" id="regAssignRegStatus" class="form-select rounded-3">
                                <option value="approved">অনুমোদিত</option>
                                <option value="pending">অপেক্ষমাণ</option>
                                <option value="rejected">বাতিল</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold text-dark">অ্যাকাউন্ট</label>
                            <select name="is_active" id="regAssignIsActive" class="form-select rounded-3">
                                <option value="1">সক্রিয়</option>
                                <option value="0">নিষ্ক্রিয়</option>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark" id="regAssignNoteLabel" for="regAssignNote">নোট (ঐচ্ছিক)</label>
                        <textarea name="notes" id="regAssignNote" maxlength="500" class="form-control rounded-3" rows="2"></textarea>
                    </div>

                    <div class="form-check mb-3">
                        <input type="checkbox" class="form-check-input" name="keep_roles" value="1" id="regAssignKeep">
                        <label class="form-check-label small" for="regAssignKeep">আগের ড্যাশবোর্ডও চালু থাকবে (যেমন একজন একই সঙ্গে সেলার ও লেখক)</label>
                    </div>
                    <div class="alert alert-warning border-0 rounded-3 small py-2 d-none" id="regAssignSellerNote">সেলারের অনুমোদনের অবস্থা তালিকার সারির ড্রপডাউন থেকে বদলান।</div>
                    <div class="alert alert-info border-0 rounded-3 small mb-0 py-2">
                        <i class="fa-solid fa-circle-info me-1"></i> সুপার অ্যাডমিন যেকোনো আবেদনকারীকে সরাসরি নিয়োগ, পদোন্নতি বা ভূমিকা বদল করতে পারেন।
                    </div>
                </div>
                <div class="modal-footer bg-light py-2.5 px-4 border-top">
                    <button type="button" class="btn btn-light rounded-pill px-3" data-bs-dismiss="modal">ফিরে যান</button>
                    <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold shadow-sm">
                        ভূমিকা সংরক্ষণ করুন
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/admin-delete-accounts.js') }}?v={{ @filemtime(public_path('js/admin-delete-accounts.js')) }}"></script>
<script>
const csrfToken = '{{ csrf_token() }}';
const bn = n => Number(n || 0).toLocaleString('bn-BD');
const ROLE_NAMES = @json(\App\Support\AccountRole::LABELS);
const CAN_MANAGE = @json($canManage);
const COMM_ERROR = 'সার্ভারের সঙ্গে যোগাযোগ হয়নি। আবার চেষ্টা করুন।';

// applicants type their own names: they must never be read as HTML
function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

function showToast(message, isSuccess = true) {
    if (typeof window.SwalToast === 'function') {
        window.SwalToast(isSuccess ? 'success' : 'error', escapeHtml(message));
    } else {
        (window.adminNotice || alert)(message);
    }
}

async function askConfirm(title, text, button, danger = false) {
    if (typeof window.SwalConfirm === 'function') {
        const result = await window.SwalConfirm({
            title: title, html: escapeHtml(text), icon: 'warning',
            confirmButtonText: button, cancelButtonText: 'ফিরে যান',
            confirmButtonColor: danger ? '#ef4444' : '#16a34a'
        });
        return result.isConfirmed;
    }
    return confirm(`${title}\n${text}`);
}

async function send(url, method, body) {
    const res = await fetch(url, {
        method: method,
        headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json', 'Content-Type': 'application/json' },
        body: body ? JSON.stringify(body) : undefined
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || !data.success) throw Object.assign(new Error(data.message || COMM_ERROR), { redirect: data.redirect });
    return data;
}

window.toggleBioSeeMore = function(userId, btn) {
    const shortEl = document.querySelector(`.bio-short-${userId}`);
    const fullEl = document.querySelector(`.bio-full-${userId}`);
    if (!shortEl || !fullEl) return;
    const open = fullEl.classList.toggle('d-none') === false;
    shortEl.classList.toggle('d-none', open);
    btn.textContent = open ? 'সংক্ষেপে' : 'আরও পড়ুন';
};

// Redraw a row's status and buttons after a change and move the counters
window.applyStatus = function(userId, data) {
    const cell = document.getElementById(`statusBadgeCell-${userId}`);
    const row = document.getElementById(`regRow-${userId}`);
    if (!cell || !data.status_html) return;

    cell.innerHTML = data.status_html;
    row?.classList.toggle('is-pending', data.reg_status === 'pending');
    document.getElementById(`regMissing-${userId}`)?.classList.toggle('d-none', data.reg_status !== 'pending');

    const actions = document.getElementById(`regActions-${userId}`);
    if (actions && data.actions_html) actions.innerHTML = data.actions_html;

    const role = document.getElementById(`roleBadge-${userId}`);
    if (role && data.role_html) role.innerHTML = data.role_html;

    refreshCounts();
};

// The boxes and tabs are counted by the server, so they always agree with the list
let countsTimer;
function refreshCounts() {
    clearTimeout(countsTimer);
    countsTimer = setTimeout(async () => {
        try {
            const page = new DOMParser().parseFromString(await (await fetch(location.href)).text(), 'text/html');
            const fresh = page.getElementById('regCounts');
            if (fresh) document.getElementById('regCounts').innerHTML = fresh.innerHTML;
        } catch (err) { /* the numbers are right again on the next visit */ }
    }, 400);
}

// The status menu on a seller's row
window.changeSellerStatus = async function(userId, userName, select) {
    const before = select.dataset.status;
    const next = select.value;
    select.value = before; // the menu shows the new value only once the server has saved it

    if (next === 'rejected') {
        openRejectModal(userId, userName); // a reason is required
        return;
    }
    const question = next === 'preliminary'
        ? 'নিয়োগপত্র প্রার্থীর কাছে খুলবেন? তিনি নিজের অ্যাকাউন্টে পড়ে স্বাক্ষর করতে পারবেন।'
        : next === 'approved'
        ? 'অনুমোদন দেবেন? সেলার ড্যাশবোর্ড চালু হবে।'
        : 'আবার অপেক্ষমাণ করবেন? অনুমোদন না দেওয়া পর্যন্ত সেলার ড্যাশবোর্ড বন্ধ থাকবে।';
    if (!await askConfirm(userName, question, 'হ্যাঁ')) return;
    const keep = next === 'approved' ? await askKeep(select.dataset.held) : false;
    if (keep === null) return;

    select.disabled = true;
    try {
        const data = await send(`/admin/registrations/${userId}/status`, 'POST', { status: next, keep_roles: keep });
        applyStatus(userId, data);
        showToast(data.message, true);
    } catch (err) {
        select.disabled = false;
        showToast(err.message, false);
        // what is left has to be done on the letter's page
        if (err.redirect && await askConfirm(userName, err.message, 'নিয়োগপত্র খুলুন')) location.href = err.redirect;
    }
};

// The new portal opens beside the ones already held, or in their place. true / false / null (changed their mind)
async function askKeep(held) {
    if (!held) return false;
    const text = `এই অ্যাকাউন্টে আগে থেকে ${held} ড্যাশবোর্ড আছে। নতুন ভূমিকার সঙ্গে সেটিও চালু রাখবেন?`;
    if (typeof window.SwalConfirm !== 'function') return confirm(text);
    const result = await window.SwalConfirm({ title: 'আগের ভূমিকা রাখবেন?', html: escapeHtml(text), icon: 'question', confirmButtonText: 'হ্যাঁ, দুটিই থাকুক', cancelButtonText: 'না, শুধু নতুনটি', confirmButtonColor: '#16a34a' });
    return result.isConfirmed ? true : result.dismiss === 'cancel' ? false : null;
}

window.ajaxApproveUser = async function(userId, userName = '', btn = null) {
    if (!await askConfirm(userName, 'অনুমোদন দিলে অ্যাকাউন্টটি সক্রিয় হবে এবং ইমেইল যাবে।', 'অনুমোদন দিন')) return;
    const keep = await askKeep(btn?.dataset.held);
    if (keep === null) return;
    if (btn) btn.disabled = true;
    try {
        const data = await send(`/admin/registrations/${userId}/approve`, 'PATCH', { keep_roles: keep });
        applyStatus(userId, data);
        showToast(data.message, true);
        const modalEl = document.getElementById('regDetailsModal');
        if (modalEl?.classList.contains('show')) bootstrap.Modal.getInstance(modalEl)?.hide();
    } catch (err) {
        if (btn) btn.disabled = false;
        showToast(err.message, false);
    }
};

let bulkIds = [];

window.openRejectModal = function(userId, userName) {
    bulkIds = [];
    showRejectModal(userId, userName);
};

function showRejectModal(userId, userName) {
    document.getElementById('rejectUserId').value = userId;
    document.getElementById('rejectTargetUserName').textContent = userName;
    document.getElementById('rejectReasonText').value = '';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('rejectReasonModal')).show();
}

window.submitAjaxReject = async function(event) {
    event.preventDefault();
    const reason = document.getElementById('rejectReasonText').value;
    const submitBtn = document.getElementById('btnRejectSubmit');
    const label = submitBtn.innerHTML;
    const ids = bulkIds.length ? bulkIds : [document.getElementById('rejectUserId').value];
    submitBtn.disabled = true;
    submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>হচ্ছে...';

    let failed = 0;
    for (const id of ids) {
        try {
            const data = await send(`/admin/registrations/${id}/reject`, 'PATCH', { reason: reason });
            applyStatus(id, data);
            if (ids.length === 1) showToast(data.message, true);
        } catch (err) {
            failed++;
            if (ids.length === 1) showToast(err.message, false);
        }
    }
    if (ids.length > 1) showToast(failed ? `${bn(ids.length - failed)}টি বাতিল হয়েছে, ${bn(failed)}টি হয়নি।` : `${bn(ids.length)}টি আবেদন বাতিল করা হয়েছে।`, !failed);
    submitBtn.disabled = false;
    submitBtn.innerHTML = label;
    if (failed < ids.length) bootstrap.Modal.getOrCreateInstance(document.getElementById('rejectReasonModal')).hide();
};

window.toggleUserActiveStatus = async function(userId, switchEl) {
    const turningOn = switchEl.checked;
    const ok = await askConfirm(turningOn ? 'অ্যাকাউন্ট চালু করবেন?' : 'অ্যাকাউন্ট বন্ধ করবেন?',
        turningOn ? 'তিনি আবার লগইন করতে পারবেন।' : 'বন্ধ থাকা অবস্থায় তিনি লগইন করতে পারবেন না।', 'হ্যাঁ', !turningOn);
    if (!ok) { switchEl.checked = !turningOn; return; }

    switchEl.disabled = true;
    try {
        const data = await send(`/admin/registrations/${userId}/toggle-status`, 'PATCH');
        switchEl.checked = !!data.is_active;
        switchEl.title = data.is_active ? 'অ্যাকাউন্ট চালু আছে' : 'অ্যাকাউন্ট বন্ধ আছে';
        const labelEl = document.getElementById(`activeLabel-${userId}`);
        if (labelEl) labelEl.textContent = data.is_active ? 'সক্রিয়' : 'নিষ্ক্রিয়';
        showToast(data.message, true);
    } catch (err) {
        switchEl.checked = !turningOn;
        showToast(err.message, false);
    } finally {
        switchEl.disabled = false;
    }
};

window.ajaxDeleteUser = async function(userId, userName) {
    if (!await askConfirm('স্থায়ীভাবে মুছবেন?', `${userName} — এর আবেদন ও অ্যাকাউন্ট মুছে যাবে। বিল, অর্ডার, বই বা লেখা থাকলে অ্যাকাউন্ট বন্ধ হবে, কিন্তু সেই রেকর্ড থাকবে।`, 'হ্যাঁ, মুছুন', true)) return;
    try {
        const data = await send(`/admin/registrations/${userId}`, 'DELETE');
        showToast(data.message, true);
        // counts, numbering and the empty state all come from the server
        setTimeout(() => location.reload(), 900);
    } catch (err) {
        showToast(err.message, false);
    }
};

window.ajaxSyncAuthor = async function(userId, btn) {
    btn.disabled = true;
    try {
        const data = await send(`/admin/registrations/${userId}/sync-author`, 'POST', {});
        showToast(data.message || 'লেখক তালিকা হালনাগাদ হয়েছে।', true);
        const badge = document.getElementById(`authorUpdateBadge-${userId}`);
        if (badge) badge.innerHTML = '<span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill">হালনাগাদ সম্পন্ন</span>';
    } catch (err) {
        showToast(err.message, false);
    } finally {
        btn.disabled = false;
    }
};

window.openRegDetailsModal = function(userId) {
    const modalEl = document.getElementById('regDetailsModal');
    if (!modalEl) return;

    modalEl.dataset.applicant = String(userId);
    document.getElementById('modalUserName').textContent = 'আনা হচ্ছে...';
    document.getElementById('modalUserRoleBadge').textContent = `আইডি: ${userId}`;
    const avatarBox = document.getElementById('modalAvatarBox');
    avatarBox.innerHTML = '<div class="w-100 h-100 d-flex align-items-center justify-content-center text-secondary"><div class="spinner-border spinner-border-sm" role="status"></div></div>';
    document.getElementById('modalDetailsBody').innerHTML = '<div class="text-center py-5"><div class="spinner-border text-primary" role="status"></div><div class="small text-muted mt-2">আবেদনের তথ্য আনা হচ্ছে...</div></div>';
    document.getElementById('modalFooterActions').innerHTML = '';
    bootstrap.Modal.getOrCreateInstance(modalEl).show();

    fetch(`/admin/registrations/${userId}/details`, { headers: { 'Accept': 'application/json' } })
    .then(res => res.json())
    .then(data => {
        if (modalEl.dataset.applicant !== String(userId)) return;
        if (!data.success || !data.user) throw new Error('Missing application');
        const u = data.user;
        const seller = u.is_seller;

        document.getElementById('modalUserName').textContent = u.name;
        document.getElementById('modalUserRoleBadge').textContent = `${u.role_text} · আইডি: ${u.id}`;
        avatarBox.textContent = u.name.slice(0, 1);
        if (data.avatar_url) {
            const photo = new Image();
            photo.src = data.avatar_url;
            photo.alt = '';
            photo.className = 'w-100 h-100 object-fit-cover';
            avatarBox.replaceChildren(photo);
        }
        document.getElementById('modalDetailsBody').innerHTML = data.summary_html;

        const footer = document.getElementById('modalFooterActions');
        footer.innerHTML = !CAN_MANAGE ? data.actions_html : `
            ${data.actions_html}
            ${data.author_slug ? `<a href="/authors/${encodeURIComponent(data.author_slug)}" target="_blank" rel="noopener noreferrer" class="btn btn-outline-info btn-sm rounded-pill px-3">পাবলিক প্রোফাইল</a>` : ''}
            <a href="/admin/registrations/${u.id}/edit" class="btn btn-outline-primary btn-sm rounded-pill px-3">সম্পাদনা</a>
            ${u.reg_status !== 'rejected' && u.reg_type !== 'buyer' ? '<button type="button" class="btn btn-outline-danger btn-sm rounded-pill px-3 fw-semibold" data-reg-reject>আবেদন বাতিল</button>' : ''}
            ${u.reg_status !== 'approved' && !seller ? '<button type="button" class="btn btn-success btn-sm rounded-pill px-3 fw-bold" data-held="${escapeHtml(u.held)}" data-reg-approve>অনুমোদন দিন</button>' : ''}
            ${u.reg_status === 'approved' ? '<span class="badge bg-success-subtle text-success border border-success-subtle py-2 px-3 rounded-pill">অনুমোদিত অ্যাকাউন্ট</span>' : ''}
        `;
        footer.querySelector('[data-reg-reject]')?.addEventListener('click', () => {
            bootstrap.Modal.getInstance(modalEl)?.hide();
            openRejectModal(u.id, u.name);
        });
        const approve = footer.querySelector('[data-reg-approve]');
        approve?.addEventListener('click', () => ajaxApproveUser(u.id, u.name, approve));
    })
    .catch(() => {
        if (modalEl.dataset.applicant !== String(userId)) return;
        document.getElementById('modalDetailsBody').innerHTML = '<div class="alert alert-danger mb-0">আবেদনের তথ্য আনা যায়নি।</div>';
    });
};

window.handleRegRoleSelectChange = function(selectEl) {
    const opt = selectEl.options[selectEl.selectedIndex];
    document.getElementById('regAssignCustomRoleId').value = (opt && opt.getAttribute('data-custom-id')) || '';
};

function paintAssignNote() {
    const refused = document.getElementById('regAssignRegStatus').value === 'rejected';
    document.getElementById('regAssignNote').required = refused;
    document.getElementById('regAssignNoteLabel').textContent = refused ? 'বাতিলের কারণ (আবশ্যক)' : 'নোট (ঐচ্ছিক)';
}
document.getElementById('regAssignRegStatus').addEventListener('change', paintAssignNote);

window.openRegAssignRoleModal = function(userId, userName, currentRole, customRoleId, regStatus, isActive, seller = false) {
    document.getElementById('regAssignRoleForm').action = `/admin/users/${userId}/assign-role`;
    document.getElementById('regAssignModalUserName').textContent = `${userName} (আইডি: ${userId})`;
    document.getElementById('regAssignModalCurrentRole').textContent = 'বর্তমান ভূমিকা: ' + (ROLE_NAMES[currentRole] || currentRole);

    const roleSelect = document.getElementById('regAssignRoleSelect');
    roleSelect.value = currentRole;
    handleRegRoleSelectChange(roleSelect);
    document.getElementById('regAssignRegStatus').value = regStatus || 'approved';
    document.getElementById('regAssignKeep').checked = false;
    paintAssignNote();
    document.getElementById('regAssignIsActive').value = isActive ? '1' : '0';
    // a seller's approval is changed from the row only; the current value still travels with the form
    document.getElementById('regAssignStatusBox').classList.toggle('d-none', seller);
    document.getElementById('regAssignSellerNote').classList.toggle('d-none', !seller);

    bootstrap.Modal.getOrCreateInstance(document.getElementById('regAssignRoleModal')).show();
};

// ── several rows at once ──
const checked = () => [...document.querySelectorAll('.reg-check:checked')];
const statusOf = box => document.querySelector(`#statusBadgeCell-${box.value} [data-status]`)?.dataset.status;
const pickAll = ['regCheckAll', 'regPickAll'].map(id => document.getElementById(id)).filter(Boolean);
function paintBulk() {
    const count = checked().length;
    const rejected = checked().filter(box => statusOf(box) === 'rejected').length;
    const boxes = document.querySelectorAll('.reg-check').length;
    pickAll.forEach(all => { all.checked = count > 0 && count === boxes; all.indeterminate = count > 0 && count < boxes; });
    document.getElementById('regBulkReject').classList.toggle('d-none', rejected === count);
    const del = document.getElementById('regBulkDelete');
    if (del) del.textContent = `${bn(count)}টি মুছে ফেলুন`;
    document.getElementById('regBulk').classList.toggle('d-none', !count);
    document.getElementById('regBulkCount').textContent = `${bn(count)}টি বাছা হয়েছে`;
}
pickAll.forEach(all => all.addEventListener('change', e => {
    document.querySelectorAll('.reg-check').forEach(box => box.checked = e.target.checked);
    paintBulk();
}));
document.querySelectorAll('.reg-check').forEach(box => box.addEventListener('change', paintBulk));

window.bulkApprove = async function() {
    const sellers = checked().filter(box => box.dataset.seller === '1' && statusOf(box) !== 'approved').length;
    const left = sellers ? ` ${bn(sellers)} জন সেলার বাদ থাকলেন; তাঁদের সারির ড্রপডাউন থেকে অনুমোদন দিন।` : '';
    const ids = checked().filter(box => box.dataset.seller === '0'
        && statusOf(box) !== 'approved').map(box => box.value);
    if (!ids.length) { showToast('বাছাই করা সারিতে এখানে অনুমোদন দেওয়ার মতো আবেদন নেই।' + left, false); return; }
    if (!await askConfirm('একসাথে অনুমোদন', `${bn(ids.length)}টি আবেদন অনুমোদন দেবেন?${left}`, 'অনুমোদন দিন')) return;

    let failed = 0;
    for (const id of ids) {
        try { applyStatus(id, await send(`/admin/registrations/${id}/approve`, 'PATCH', { keep_roles: true })); } catch (err) { failed++; }
    }
    showToast((failed ? `${bn(ids.length - failed)}টি অনুমোদিত, ${bn(failed)}টি হয়নি।` : `${bn(ids.length)}টি আবেদন অনুমোদন করা হয়েছে।`) + left, !failed);
};

window.bulkReject = function() {
    // a customer has no application to refuse: the switch on the row closes the account
    const ids = checked().filter(box => box.dataset.buyer === '0').map(box => box.value);
    if (!ids.length) { showToast('ক্রেতার কোনো আবেদন নেই। অ্যাকাউন্ট বন্ধ করতে সারির সুইচ ব্যবহার করুন।', false); return; }
    bulkIds = ids;
    showRejectModal(ids[0], `${bn(ids.length)}টি বাছাই করা আবেদন`);
};

window.bulkDelete = function() {
    window.deleteAccounts(checked().map(box => ({ id: Number(box.value), name: box.dataset.name, status: statusOf(box) })), document.getElementById('regBulkDelete'));
};

// the column headings stay below the top bar while the list scrolls
(function () {
    const bar = document.querySelector('.adm-top');
    const place = () => {
        const fixed = bar && ['sticky', 'fixed'].includes(getComputedStyle(bar).position);
        document.documentElement.style.setProperty('--reg-head', (fixed ? bar.offsetHeight : 0) + 'px');
    };
    place();
    window.addEventListener('resize', place);
})();
</script>
@endpush
