@extends('layouts.admin')

@section('title', 'লেখক')
@section('heading', 'লেখক')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/admin-authors.css') }}?v={{ @filemtime(public_path('css/admin-authors.css')) ?: 1 }}">
@endpush

@section('breadcrumb')
    <li class="breadcrumb-item active" aria-current="page">লেখক</li>
@endsection

@section('actions')
    <div class="ad-actions">
        <button type="button" class="btn btn-primary" onclick="openAddAuthorModal()">লেখক যোগ করুন</button>
        <button type="button" class="btn btn-outline-secondary" onclick="exportAuthorsToCSV()" title="এই বাছাইয়ের লেখকদের তালিকা নামান">নামান</button>
        <a href="{{ route('authors.index') }}" class="btn btn-outline-secondary" target="_blank" rel="noopener">সবার তালিকা ↗</a>
    </div>
@endsection

@section('content')
@php
    // One source for the filter cards: label, count, the query they apply.
    $adFilters = [
        'approved'  => ['Approved',   $stats['approved'] ?? 0,   []],
        'pending'   => ['Pending',    $stats['pending'] ?? 0,    ['author_type' => 'pending']],
        'all'       => ['All',        $stats['total'] ?? 0,      ['is_active' => 'all']],
        'verified'  => ['Verified',   $stats['verified'] ?? 0,   ['is_active' => 'all', 'is_verified' => '1']],
        'books'     => ['With books', $stats['with_books'] ?? 0, ['is_active' => 'all', 'has_books' => '1']],
        'nobooks'   => ['No books',   $stats['no_books'] ?? 0,   ['is_active' => 'all', 'has_books' => '0']],
        'portal'    => ['Portal',     $stats['registered_users'] ?? 0, ['is_active' => 'all', 'author_type' => 'registered']],
    ];
    $adActive = match (true) {
        request('author_type') === 'pending' || request('is_active') === '0' => 'pending',
        request('author_type') === 'registered' => 'portal',
        request('has_books') === '1' => 'books',
        request('has_books') === '0' => 'nobooks',
        request('is_verified') === '1' => 'verified',
        request('is_active') === 'all' => 'all',
        default => 'approved',
    };
@endphp

<div class="ad-page" id="adPage" data-url="{{ route('admin.authors') }}">

    @if (session('success'))
        <div class="alert alert-success alert-dismissible fade show mb-0" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="বন্ধ করুন"></button>
        </div>
    @endif

    {{-- filter cards: number + one tap filter --}}
    <nav class="ad-filters" aria-label="লেখক বাছাই">
        @foreach ($adFilters as $key => [$label, $count, $params])
            <a href="{{ route('admin.authors', array_merge(request()->only(['search', 'sort', 'per_page']), $params)) }}"
               class="ad-filter {{ $adActive === $key ? 'is-active' : '' }} {{ $key === 'pending' && $count > 0 ? 'has-alert' : '' }}"
               data-ad-filter="{{ $key }}" data-params='@json($params)'>
                <span class="ad-filter__label">{{ $label }}</span>
                <span class="ad-filter__count" data-ad-stat="{{ $key }}">{{ number_format($count) }}</span>
            </a>
        @endforeach
    </nav>

    {{-- search, sort, page size, view --}}
    <form class="ad-toolbar" id="authorsFilterForm" action="{{ route('admin.authors') }}" method="GET" role="search">
        @foreach (request()->only(['is_active', 'author_type', 'has_books', 'is_verified']) as $k => $v)
            <input type="hidden" name="{{ $k }}" value="{{ $v }}" data-ad-keep>
        @endforeach
        <div class="ad-search">
            <input type="search" name="search" id="authorSearchInput" value="{{ $search }}" class="form-control" placeholder="নাম, ফোন বা ই-মেইল…" autocomplete="off" aria-label="লেখক খুঁজুন">
            <span class="ad-search__spin" aria-hidden="true"></span>
        </div>
        <select name="sort" class="form-select ad-sort" aria-label="সাজান">
            @foreach (['latest' => 'Newest', 'oldest' => 'Oldest', 'name_asc' => 'Name A–Z', 'name_desc' => 'Name Z–A', 'books_desc' => 'Most books', 'books_asc' => 'Fewest books'] as $v => $l)
                <option value="{{ $v }}" @selected($sort === $v)>{{ $l }}</option>
            @endforeach
        </select>
        <select name="per_page" class="form-select ad-per" aria-label="প্রতি পাতায়">
            @foreach ([24, 48, 96] as $pp)
                <option value="{{ $pp }}" @selected($perPage === $pp)>{{ $pp }} / page</option>
            @endforeach
        </select>
        <div class="ad-view" role="group" aria-label="দেখুন">
            <button type="button" class="ad-view__btn" data-ad-view="grid" aria-pressed="true">কার্ড</button>
            <button type="button" class="ad-view__btn" data-ad-view="list" aria-pressed="false">তালিকা</button>
        </div>
        <noscript><button type="submit" class="btn btn-primary">খুঁজুন</button></noscript>
    </form>

    {{-- bulk bar: appears when authors are selected --}}
    <div class="ad-bulk d-none" id="bulkActionBar" role="region" aria-label="বাছাই করা লেখক">
        <span class="ad-bulk__count" id="selectedCountBadge">0 selected</span>
        <button type="button" class="btn btn-sm btn-light" onclick="selectAllAuthors(true)">এই পাতার সব বাছুন</button>
        <button type="button" class="btn btn-sm btn-light" onclick="selectAllAuthors(false)">মুছুন</button>
        <span class="ad-bulk__sep"></span>
        <button type="button" class="btn btn-sm btn-success" onclick="executeBulkAction('activate')">অনুমোদন</button>
        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="executeBulkAction('deactivate')">লুকান</button>
        <button type="button" class="btn btn-sm btn-outline-primary" onclick="executeBulkAction('verify')">যাচাই করুন</button>
        <button type="button" class="btn btn-sm btn-outline-danger" onclick="executeBulkAction('delete')">মুছুন</button>
    </div>

    {{-- results: cards or list, swapped in place by live filtering --}}
    <section class="ad-results" id="adResults" aria-live="polite" aria-busy="false">
        @include('admin.authors_grid_partial', ['authors' => $authors])
    </section>
</div>

{{-- ========================================================================= --}}
{{-- 5. MODALS (ADD, EDIT, DETAILS 360°, PASSWORD RESET, AVATAR LIGHTBOX)      --}}
{{-- ========================================================================= --}}

{{-- Modal 1: Add Author --}}
<div class="modal fade" id="addAuthorModal" tabindex="-1" aria-labelledby="addAuthorModalLabel" aria-hidden="true" data-bs-backdrop="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header bg-light border-0 py-3 px-4">
                <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2" id="addAuthorModalLabel">
                    
                    <span>নতুন লেখক প্রোফাইল তৈরি করুন</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            <form id="addAuthorForm" onsubmit="submitAddAuthor(event)" enctype="multipart/form-data">
                @csrf
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-7">
                            <label class="form-label small fw-bold text-dark">লেখকের নাম (Author Name) <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control" required oninput="generateSlugPreview(this.value, 'addAuthorSlug')">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label small fw-bold text-dark">ইউআরএল স্লাগ (URL Slug)</label>
                            <input type="text" name="slug" id="addAuthorSlug" class="form-control font-monospace" placeholder="kazi-nazrul-islam">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">মোবাইল ফোন নম্বর</label>
                            <input type="text" name="phone" class="form-control" placeholder="01XXXXXXXXX">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">ইমেইল অ্যাড্রেস</label>
                            <input type="email" name="email" class="form-control" placeholder="author@example.com">
                        </div>

                        <div class="col-md-12">
                            <label class="form-label small fw-bold text-dark">ব্যক্তিগত ওয়েবসাইট / সোশ্যাল লিঙ্ক</label>
                            <input type="url" name="website" class="form-control" placeholder="https://...">
                        </div>

                        <div class="col-md-12">
                            <label class="form-label small fw-bold text-dark">লেখকের পরিচিতি ও বায়োগ্রাফি (Bio)</label>
                            <textarea name="bio" class="form-control" rows="3" placeholder="লেখকের জীবনবৃত্তান্ত, সাহিত্যকর্ম ও পরিচিতি..."></textarea>
                        </div>

                        <div class="col-md-12">
                            <label class="form-label small fw-bold text-dark">লেখকের প্রোফাইল ছবি (Avatar Photo)</label>
                            <div class="d-flex align-items-center gap-3 p-3 rounded-3 bg-light border">
                                <div class="rounded-circle overflow-hidden bg-white border border-2 border-primary-subtle d-flex align-items-center justify-content-center shadow-sm flex-shrink-0" 
                                     style="width: 58px; height: 58px;" id="addAvatarPreviewBox">
                                    <i class="fa-solid fa-camera text-muted fs-4"></i>
                                </div>
                                <div class="flex-grow-1">
                                    <input type="file" name="avatar_file" class="form-control form-control-sm" accept="image/*" onchange="previewImageInput(this, 'addAvatarPreviewBox')">
                                    <div class="form-text small text-muted">JPG, PNG বা WebP ফরম্যাট (সর্বোচ্চ ৪MB)।</div>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="form-check form-switch mt-2">
                                <input class="form-check-input" type="checkbox" name="is_active" id="addAuthorActive" value="1" checked>
                                <label class="form-check-label small fw-semibold" for="addAuthorActive">বুকশপে সক্রিয় রাখুন (Active)</label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-check form-switch mt-2">
                                <input class="form-check-input" type="checkbox" name="is_verified" id="addAuthorVerified" value="1">
                                <label class="form-check-label small fw-semibold" for="addAuthorVerified">ভেরিফাইড লেখক (Verified Badge)</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light border-0 py-3 px-4">
                    <button type="button" class="btn btn-light border rounded-pill px-4" data-bs-dismiss="modal">বাতিল</button>
                    <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold shadow-sm d-inline-flex align-items-center gap-1" id="btnAddAuthorSubmit">
                        <i class="fa-solid fa-check"></i> <span>সংরক্ষণ করুন</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Modal 2: Edit Author --}}
<div class="modal fade" id="editAuthorModal" tabindex="-1" aria-labelledby="editAuthorModalLabel" aria-hidden="true" data-bs-backdrop="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header bg-light border-0 py-3 px-4">
                <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2" id="editAuthorModalLabel">
                    
                    <span>লেখকের তথ্য সম্পাদনা করুন</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            <form id="editAuthorForm" onsubmit="submitEditAuthor(event)" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="author_id" id="editAuthorId">
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-7">
                            <label class="form-label small fw-bold text-dark">লেখকের নাম <span class="text-danger">*</span></label>
                            <input type="text" name="name" id="editAuthorName" class="form-control" required>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label small fw-bold text-dark">ইউআরএল স্লাগ</label>
                            <input type="text" name="slug" id="editAuthorSlug" class="form-control font-monospace">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">মোবাইল ফোন নম্বর</label>
                            <input type="text" name="phone" id="editAuthorPhone" class="form-control">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">ইমেইল অ্যাড্রেস</label>
                            <input type="email" name="email" id="editAuthorEmail" class="form-control">
                        </div>

                        <div class="col-md-12">
                            <label class="form-label small fw-bold text-dark">ব্যক্তিগত ওয়েবসাইট / লিঙ্ক</label>
                            <input type="url" name="website" id="editAuthorWebsite" class="form-control">
                        </div>

                        <div class="col-md-12">
                            <label class="form-label small fw-bold text-dark">লেখকের পরিচিতি (Bio)</label>
                            <textarea name="bio" id="editAuthorBio" class="form-control" rows="3"></textarea>
                        </div>

                        <div class="col-md-12">
                            <label class="form-label small fw-bold text-dark">প্রোফাইল ছবি পরিবর্তন করুন</label>
                            <div class="d-flex align-items-center gap-3 p-3 rounded-3 bg-light border">
                                <div class="rounded-circle overflow-hidden bg-white border border-2 border-primary-subtle d-flex align-items-center justify-content-center shadow-sm flex-shrink-0" 
                                     style="width: 58px; height: 58px;" id="editAvatarPreviewBox">
                                    <i class="fa-solid fa-user text-muted fs-4"></i>
                                </div>
                                <div class="flex-grow-1">
                                    <input type="file" name="avatar_file" class="form-control form-control-sm" accept="image/*" onchange="previewImageInput(this, 'editAvatarPreviewBox')">
                                    <div class="form-text small text-muted">নতুন ছবি আপলোড করতে নির্বাচন করুন।</div>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="form-check form-switch mt-2">
                                <input class="form-check-input" type="checkbox" name="is_active" id="editAuthorActive" value="1">
                                <label class="form-check-label small fw-semibold" for="editAuthorActive">সক্রিয় রাখুন (Active)</label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-check form-switch mt-2">
                                <input class="form-check-input" type="checkbox" name="is_verified" id="editAuthorVerified" value="1">
                                <label class="form-check-label small fw-semibold" for="editAuthorVerified">ভেরিফাইড লেখক (Verified)</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light border-0 py-3 px-4">
                    <button type="button" class="btn btn-light border rounded-pill px-4" data-bs-dismiss="modal">বাতিল</button>
                    <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold shadow-sm d-inline-flex align-items-center gap-1" id="btnEditAuthorSubmit">
                        <i class="fa-solid fa-save"></i> <span>পরিবর্তন সংরক্ষণ</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Modal 3: Author 360° Profile Details --}}
<div class="modal fade" id="authorDetailsModal" tabindex="-1" aria-labelledby="authorDetailsModalLabel" aria-hidden="true" data-bs-backdrop="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header bg-primary text-white border-0 py-3 px-4">
                <h5 class="modal-title fw-bold text-white d-flex align-items-center gap-2" id="authorDetailsModalLabel">
                    <span>লেখক প্রোফাইল ৩৬০° ভিউ</span>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            <div class="modal-body p-4" id="authorDetailsContent">
                <div class="text-center py-5">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">আসছে…</span>
                    </div>
                    <p class="text-muted small mt-2">লেখকের সম্পূর্ণ তথ্য লোড হচ্ছে...</p>
                </div>
            </div>
            <div class="modal-footer bg-light border-0 py-3 px-4">
                <button type="button" class="btn btn-secondary btn-sm rounded-pill px-4" data-bs-dismiss="modal">বন্ধ করুন</button>
            </div>
        </div>
    </div>
</div>

{{-- Modal 4: Reset Password & WhatsApp Credential Share --}}
<div class="modal fade" id="authorPasswordResetModal" tabindex="-1" aria-labelledby="authorPasswordResetModalLabel" aria-hidden="true" data-bs-backdrop="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header bg-light border-0 py-3 px-4">
                <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2" id="authorPasswordResetModalLabel">
                    
                    <span>লেখক পোর্টাল পাসওয়ার্ড রিসেট</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            <form id="authorPasswordResetForm" onsubmit="submitAuthorPasswordReset(event)">
                @csrf
                <input type="hidden" id="resetAuthorId">
                <div class="modal-body p-4">
                    <p class="text-muted small mb-3">
                        <strong class="text-dark" id="resetAuthorNameTitle">লেখক</strong> এর লেখক পোর্টালে লগইন করার জন্য নতুন পাসওয়ার্ড নির্ধারণ বা স্বয়ংক্রিয়ভাবে জেনারেট করুন।
                    </p>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark">নতুন পাসওয়ার্ড</label>
                        <div class="input-group">
                            <input type="text" id="resetNewPassword" class="form-control font-monospace" placeholder="নতুন পাসওয়ার্ড লিখুন বা তৈরি করুন...">
                            <button class="btn btn-outline-secondary" type="button" onclick="generateRandomPassword()" title="অটো জেনারেট">
                                <i class="fa-solid fa-wand-magic-sparkles me-1"></i> জেনারেট
                            </button>
                        </div>
                    </div>

                    {{-- Result Area after successful reset --}}
                    <div id="resetSuccessBox" class="alert alert-success d-none rounded-3 border-0 p-3 mb-0">
                        <div class="fw-bold mb-1 text-success d-flex align-items-center gap-1.5">
                            <i class="fa-solid fa-circle-check"></i> <span>পাসওয়ার্ড সফলভাবে আপডেট হয়েছে!</span>
                        </div>
                        <div class="small text-dark mb-2">
                            <strong>ইউজারনেম:</strong> <span id="resLoginId" class="font-monospace"></span><br>
                            <strong>পাসওয়ার্ড:</strong> <span id="resPassword" class="font-monospace fw-bold text-primary"></span>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <button type="button" class="btn btn-xs btn-outline-dark rounded-pill" onclick="copyPasswordDetails()">
                                <i class="fa-solid fa-copy me-1"></i> তথ্য কপি করুন
                            </button>
                            <a href="#" target="_blank" rel="noopener" id="btnWhatsappShare" class="btn btn-xs btn-success rounded-pill d-none">
                                <i class="fa-brands fa-whatsapp me-1"></i> WhatsApp-এ পাঠান
                            </a>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light border-0 py-3 px-4">
                    <button type="button" class="btn btn-light border rounded-pill px-4" data-bs-dismiss="modal">বন্ধ করুন</button>
                    <button type="submit" class="btn btn-warning text-dark fw-bold rounded-pill px-4 shadow-sm d-inline-flex align-items-center gap-1" id="btnSubmitResetPass">
                        <i class="fa-solid fa-key"></i> <span>পাসওয়ার্ড সেট করুন</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Modal 5: Avatar Lightbox Preview --}}
<div class="modal fade" id="avatarLightboxModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 bg-transparent text-center">
            <div class="position-relative d-inline-block mx-auto">
                <img id="lightboxImg" src="" alt="Author Avatar" class="rounded-4 shadow-lg border border-3 border-white object-fit-cover" style="max-width: 260px; max-height: 260px;">
                <h6 id="lightboxTitle" class="text-white fw-bold mt-2 text-shadow"></h6>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>window.__AUTHORS_CFG__={quickStoreUrl:@json(route("admin.authors.quick-store")),bulkActionUrl:@json(route("admin.authors.bulk-action")),indexUrl:@json(route("admin.authors")),loginUrl:@json(route("login"))};</script>
<script src="{{ asset('js/extracted/admin-authors.js') }}"></script>
@endpush
