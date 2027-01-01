@extends('layouts.admin')

@section('title', 'বইয়ের ক্যাটাগরি ব্যবস্থাপনা')
@section('heading', 'ক্যাটাগরি')
@section('breadcrumb')
    <li class="breadcrumb-item active" aria-current="page">ক্যাটাগরি গ্যালারি</li>
@endsection

@section('actions')
    <div class="d-flex flex-wrap align-items-center gap-2">
        @if(auth()->user()->isAdmin())<a href="{{ route('admin.same-names') }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3 shadow-xs">একই নাম মার্জ</a>@endif
        <a href="{{ route('admin.books') }}" class="btn btn-outline-secondary rounded-pill px-3 py-2 shadow-xs fw-semibold d-inline-flex align-items-center gap-1.5">
            <i class="fa-solid fa-book text-muted"></i>
            <span>সকল বই দেখুন</span>
        </a>
        <a href="{{ route('admin.content.create', 'categories') }}" class="btn btn-primary rounded-pill px-3.5 py-2 shadow-sm fw-bold d-inline-flex align-items-center gap-2" style="background: linear-gradient(135deg, #2563eb, #1d4ed8); border: none;">
            <i class="fa-solid fa-circle-plus fs-6"></i>
            <span>নতুন ক্যাটাগরি তৈরি করুন</span>
        </a>
    </div>
@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('css/extracted/admin-categories.css') }}">
@endpush

@section('content')

{{-- Bento Metric Cards --}}
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="bento-stat-card d-flex align-items-center gap-3">
            <div class="bento-stat-icon bg-primary-subtle text-primary">
                <i class="fa-solid fa-layer-group"></i>
            </div>
            <div>
                <div class="small text-muted fw-semibold">সর্বমোট ক্যাটাগরি</div>
                <div class="fs-4 fw-bold text-dark">@bn($stats['total']) <span class="fs-6 fw-normal text-muted">টি</span></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="bento-stat-card d-flex align-items-center gap-3">
            <div class="bento-stat-icon bg-success-subtle text-success">
                <i class="fa-solid fa-circle-check"></i>
            </div>
            <div>
                <div class="small text-muted fw-semibold">সক্রিয় ক্যাটাগরি</div>
                <div class="fs-4 fw-bold text-success">@bn($stats['active']) <span class="fs-6 fw-normal text-muted">টি</span></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="bento-stat-card d-flex align-items-center gap-3">
            <div class="bento-stat-icon bg-warning-subtle text-warning">
                <i class="fa-solid fa-folder-open"></i>
            </div>
            <div>
                <div class="small text-muted fw-semibold">মূল বিষয়</div>
                <div class="fs-4 fw-bold text-warning">@bn($stats['parents']) <span class="fs-6 fw-normal text-muted">টি</span></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="bento-stat-card d-flex align-items-center gap-3">
            <div class="bento-stat-icon bg-info-subtle text-info">
                <i class="fa-solid fa-sitemap"></i>
            </div>
            <div>
                <div class="small text-muted fw-semibold">উপ-ক্যাটাগরি</div>
                <div class="fs-4 fw-bold text-info">@bn($stats['children']) <span class="fs-6 fw-normal text-muted">টি</span></div>
            </div>
        </div>
    </div>
</div>

{{-- Search & Filters Bar --}}
<div class="filter-glass-card mb-4">
    <form method="GET" action="{{ route('admin.categories') }}" id="catFilterForm" class="row g-2 align-items-center">
        <div class="col-12 col-md-4">
            <div class="input-group">
                <span class="input-group-text bg-transparent border-end-0 text-muted"><i class="fa-solid fa-magnifying-glass"></i></span>
                <input type="text" name="search" class="form-control border-start-0 rounded-end-3" placeholder="ক্যাটাগরি নাম বা স্লাগ খুঁজুন..." value="{{ request('search') }}">
            </div>
        </div>
        <div class="col-6 col-md-2">
            <select name="parent_id" class="form-select rounded-3" onchange="document.getElementById('catFilterForm').submit();">
                <option value="">— সকল বিষয় —</option>
                <option value="root" @selected(request('parent_id') === 'root')>মূল বিষয় সমূহ</option>
                @foreach ($parentCategories as $pId => $pName)
                    <option value="{{ $pId }}" @selected((string)request('parent_id') === (string)$pId)>
                        উপ: {{ $pName }}
                    </option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-2">
            <select name="is_active" class="form-select rounded-3" onchange="document.getElementById('catFilterForm').submit();">
                <option value="">— সকল স্ট্যাটাস —</option>
                <option value="1" @selected(request('is_active') === '1')>সক্রিয়</option>
                <option value="0" @selected(request('is_active') === '0')>নিষ্ক্রিয়</option>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <select name="per_page" class="form-select rounded-3" onchange="document.getElementById('catFilterForm').submit();">
                <option value="20" @selected($perPage == 20)>২০টি করে</option>
                <option value="40" @selected($perPage == 40)>৪০টি করে (ডিফল্ট)</option>
                <option value="80" @selected($perPage == 80)>৮০টি করে</option>
                <option value="100" @selected($perPage == 100)>১০০টি করে</option>
            </select>
        </div>
        <div class="col-6 col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-grow-1 rounded-3 fw-bold">
                ফিল্টার
            </button>
            @if(request()->hasAny(['search', 'parent_id', 'is_active', 'per_page']))
                <a href="{{ route('admin.categories') }}" class="btn btn-outline-secondary rounded-3" title="রিসেট">
                    <i class="fa-solid fa-rotate-left"></i>
                </a>
            @endif
        </div>
    </form>
</div>

{{-- Gallery Toolbar & View Mode --}}
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 px-1">
    <div class="text-muted small fw-semibold">
        <i class="fa-solid fa-folder-open text-primary me-1.5"></i>
        মোট <strong>@bn($categories->total())</strong>টি ক্যাটাগরির মধ্যে @bn($categories->firstItem() ?? 0) - @bn($categories->lastItem() ?? 0) প্রদর্শিত হচ্ছে
    </div>
    <div class="d-flex align-items-center gap-2">
        <span class="small text-muted me-1 d-none d-sm-inline">ভিউ মোড:</span>
        <div class="btn-group" role="group">
            <button type="button" class="view-pill-btn active" id="btnViewGrid" onclick="switchView('grid')">
                <i class="fa-solid fa-table-cells-large"></i> <span>ফোল্ডার গ্যালারি</span>
            </button>
            <button type="button" class="view-pill-btn" id="btnViewTable" onclick="switchView('table')">
                <i class="fa-solid fa-list"></i> <span>তালিকা</span>
            </button>
        </div>
    </div>
</div>

{{-- 1. MODERN FULL-BLEED FOLDER COVER GRID VIEW (8-10 Columns on Desktop) --}}
<div id="categoryGridView" class="mb-4">
    @if($categories->count() > 0)
        <div class="cat-modern-grid">
            @foreach($categories as $cat)
                @php
                    $isRoot = is_null($cat->parent_id);

                    // Collect all cover images for this category
                    $covers = collect();

                    // 1. Custom category image if set
                    if (!empty($cat->icon_or_image) && (str_starts_with($cat->icon_or_image, 'http') || str_starts_with($cat->icon_or_image, '/') || str_starts_with($cat->icon_or_image, 'storage/') || str_starts_with($cat->icon_or_image, 'assets/'))) {
                        $url = str_starts_with($cat->icon_or_image, 'http') ? $cat->icon_or_image : asset($cat->icon_or_image);
                        $covers->push([
                            'url' => $url,
                            'title' => $cat->name
                        ]);
                    }

                    // 2. Recent book cover images from recentBooks relation
                    if ($cat->recentBooks && $cat->recentBooks->isNotEmpty()) {
                        foreach ($cat->recentBooks->take(6) as $rBook) {
                            $c = $rBook->cover_image;
                            if (!empty($c)) {
                                $cUrl = str_starts_with($c, 'http') ? $c : (str_starts_with($c, 'storage/') ? asset($c) : (str_starts_with($c, '/storage/') ? asset(ltrim($c, '/')) : asset('storage/' . $c)));
                                if (!$covers->contains('url', $cUrl)) {
                                    $covers->push([
                                        'url' => $cUrl,
                                        'title' => $rBook->title ?? $cat->name
                                    ]);
                                }
                            }
                        }
                    }

                    $totalCovers = $covers->count();
                @endphp

                <div class="cat-modern-card">
                    {{-- Card Top Bar: Book Count Chip & Status Dot --}}
                    <div class="cat-top-bar">
                        <a href="{{ route('admin.books', ['category_id' => $cat->id]) }}" class="text-decoration-none" title="এই ক্যাটাগরির @bn($cat->books_count ?? 0)টি বই দেখুন">
                            <span class="cat-book-chip">
                                <i class="fa-solid fa-book-bookmark text-primary"></i>
                                <span>@bn($cat->books_count ?? 0)</span>
                            </span>
                        </a>
                        <span class="cat-live-dot {{ $cat->is_active ? 'active' : 'inactive' }}" 
                              title="{{ $cat->is_active ? 'সক্রিয় ক্যাটাগরি' : 'নিষ্ক্রিয় ক্যাটাগরি' }}"></span>
                    </div>

                    {{-- 100px Stage: Full-bleed Cover Area --}}
                    <div class="cat-stage-box" role="link" tabindex="0" id="stage_{{ $cat->id }}" data-total="{{ $totalCovers }}" 
                         onclick="window.location.href='{{ route('admin.content.edit', ['type' => 'categories', 'id' => $cat->id]) }}'"
                         title="{{ $cat->name }}">
                        @if($totalCovers > 0)
                            <div class="cat-slide-wrap">
                                @foreach($covers as $index => $coverItem)
                                    <img src="{{ $coverItem['url'] }}" 
                                         alt="{{ $coverItem['title'] }}" 
                                         class="cat-book-img {{ $index === 0 ? 'active' : '' }}" 
                                         data-slide-index="{{ $index }}"
                                         loading="lazy"
                                         onerror="this.style.display='none';">
                                @endforeach
                            </div>

                            @if($totalCovers > 1)
                                <span class="cat-slide-badge">
                                    <i class="fa-solid fa-layer-group me-1 opacity-75"></i>১/@bn($totalCovers)
                                </span>
                            @endif
                        @else
                            {{-- Modern Gradient Folder Graphic (100px full area) --}}
                            <div class="w-100 h-100 d-flex flex-column align-items-center justify-content-center text-white" 
                                 style="background: {{ $isRoot ? 'linear-gradient(135deg, #b45309, #92400e)' : 'linear-gradient(135deg, #2563eb, #1d4ed8)' }}; padding: 6px;">
                                <i class="fas {{ $isRoot ? 'fa-folder-open' : 'fa-folder' }} fs-4 mb-1 opacity-90"></i>
                                <span style="font-size: 12px; font-weight: 700; line-height: 1.1; opacity: 0.95; text-transform: uppercase;">
                                    {{ Str::limit($cat->slug, 10, '') }}
                                </span>
                            </div>
                        @endif

                        {{-- Hover Interactive Slide Arrows --}}
                        @if($totalCovers > 1)
                            <button type="button" class="cat-nav-pill prev" onclick="cycleCategorySlide({{ $cat->id }}, -1, event)" title="পূর্ববর্তী কভার">
                                <i class="fa-solid fa-chevron-left"></i>
                            </button>
                            <button type="button" class="cat-nav-pill next" onclick="cycleCategorySlide({{ $cat->id }}, 1, event)" title="পরবর্তী কভার">
                                <i class="fa-solid fa-chevron-right"></i>
                            </button>
                        @endif
                    </div>

                    {{-- Category Title (Bengali Typography) - Padding 0 underneath --}}
                    <a href="{{ route('admin.content.edit', ['type' => 'categories', 'id' => $cat->id]) }}" 
                       class="cat-title-text" 
                       title="{{ $cat->name }} ({{ $cat->slug }})">
                        {{ $cat->name }}
                    </a>

                    {{-- Hierarchy Pill (Root or Parent Name) --}}
                    @if($cat->parent)
                        <span class="cat-parent-tag bg-info-subtle text-info border border-info-subtle" title="মূল ক্যাটাগরি: {{ $cat->parent->name }}">
                            ↳ {{ Str::limit($cat->parent->name, 12) }}
                        </span>
                    @else
                        <span class="cat-parent-tag bg-warning-subtle text-warning border border-warning-subtle">
                            মূল বিষয়
                        </span>
                    @endif

                    {{-- Action Icons Row --}}
                    <div class="cat-actions-bar">
                        {{-- View Books in Admin --}}
                        <a href="{{ route('admin.books', ['category_id' => $cat->id]) }}" 
                           class="cat-action-circle act-view" 
                           title="এই ক্যাটাগরির বইগুলো দেখুন">
                            <i class="fa-solid fa-arrow-up-right-from-square"></i>
                        </a>

                        {{-- Edit Category --}}
                        <a href="{{ route('admin.content.edit', ['type' => 'categories', 'id' => $cat->id]) }}" 
                           class="cat-action-circle act-edit" 
                           title="সম্পাদনা করুন">
                            <i class="fa-solid fa-pen-to-square"></i>
                        </a>

                        {{-- Delete Category --}}
                        <button type="button" 
                                onclick="confirmCategoryDelete({{ $cat->id }}, '{{ addslashes($cat->name) }}')" 
                                class="cat-action-circle act-del" 
                                title="মুছে ফেলুন">
                            <i class="fa-solid fa-trash-can"></i>
                        </button>
                    </div>
                </div>
            @endforeach
        </div>
    @else
        <div class="bento-stat-card p-5 text-center text-muted">
            <div class="mb-3">
                <i class="fa-solid fa-folder-open fs-1 text-muted opacity-50"></i>
            </div>
            <h5 class="fw-bold text-dark">কোন ক্যাটাগরি পাওয়া যায়নি!</h5>
            <p class="small text-muted mb-3">আপনার সার্চ ফিল্টারে কোন তথ্য নেই অথবা নতুন ক্যাটাগরি তৈরি করুন।</p>
            <a href="{{ route('admin.content.create', 'categories') }}" class="btn btn-primary rounded-pill px-4">
                নতুন ক্যাটাগরি তৈরি করুন
            </a>
        </div>
    @endif
</div>

{{-- 2. TABLE VIEW (Alternate Mode) --}}
<div id="categoryTableView" class="bento-stat-card p-0 overflow-hidden mb-4" style="display: none;">
    <div class="table-responsive mb-0">
        <table class="table table-hover align-middle mb-0" style="font-size: 0.92rem;">
            <thead class="table-light">
                <tr>
                    <th class="py-3 px-3" style="width: 50px;">#</th>
                    <th class="py-3 px-3" style="width: 70px;">কভার</th>
                    <th class="py-3 px-3">ক্যাটাগরি নাম ও স্লাগ</th>
                    <th class="py-3 px-3">মূল বিষয়</th>
                    <th class="py-3 px-3 text-center">সংযুক্ত বই</th>
                    <th class="py-3 px-3 text-center">ক্রম</th>
                    <th class="py-3 px-3 text-center">স্ট্যাটাস</th>
                    <th class="py-3 px-3 text-end" style="width: 140px;">অ্যাকশন</th>
                </tr>
            </thead>
            <tbody>
                @forelse($categories as $cat)
                    <tr>
                        <td class="px-3 text-muted">{{ \App\Support\Bn::text($loop->iteration + ($categories->currentPage() - 1) * $categories->perPage()) }}</td>
                        <td class="px-3">
                            <div class="rounded-3 overflow-hidden d-flex align-items-center justify-content-center bg-light border shadow-2xs" style="width: 44px; height: 56px;">
                                @php
                                    $firstCover = null;
                                    if (!empty($cat->icon_or_image) && (str_starts_with($cat->icon_or_image, 'http') || str_starts_with($cat->icon_or_image, '/') || str_starts_with($cat->icon_or_image, 'storage/'))) {
                                        $firstCover = str_starts_with($cat->icon_or_image, 'http') ? $cat->icon_or_image : asset($cat->icon_or_image);
                                    } elseif ($cat->recentBooks && $cat->recentBooks->isNotEmpty() && !empty($cat->recentBooks->first()->cover_image)) {
                                        $c = $cat->recentBooks->first()->cover_image;
                                        $firstCover = str_starts_with($c, 'http') ? $c : (str_starts_with($c, 'storage/') ? asset($c) : asset('storage/' . $c));
                                    }
                                @endphp
                                @if($firstCover)
                                    <img src="{{ $firstCover }}" alt="{{ $cat->name }}" class="w-100 h-100 object-fit-cover">
                                @else
                                    <i class="fas {{ $cat->parent_id ? 'fa-folder text-info' : 'fa-folder text-warning' }} fs-5"></i>
                                @endif
                            </div>
                        </td>
                        <td class="px-3">
                            <div class="fw-bold text-dark">
                                <a href="{{ route('admin.content.edit', ['type' => 'categories', 'id' => $cat->id]) }}" class="text-dark text-decoration-none hover-primary">
                                    {{ $cat->name }}
                                </a>
                            </div>
                            <small class="text-muted font-monospace">{{ $cat->slug }}</small>
                            @if($cat->description)
                                <div class="text-muted small text-truncate" style="max-width: 300px;">{{ $cat->description }}</div>
                            @endif
                        </td>
                        <td class="px-3">
                            @if($cat->parent)
                                <span class="badge bg-light text-dark border">
                                    <i class="fa-solid fa-folder-open text-primary me-1"></i> {{ $cat->parent->name }}
                                </span>
                            @else
                                <span class="badge bg-primary-subtle text-primary border">মূল বিষয়</span>
                            @endif
                        </td>
                        <td class="px-3 text-center">
                            <a href="{{ route('admin.books', ['category_id' => $cat->id]) }}" class="badge bg-secondary-subtle text-secondary fw-semibold text-decoration-none px-2.5 py-1 rounded-pill">
                                @bn($cat->books_count ?? 0)টি বই
                            </a>
                        </td>
                        <td class="px-3 text-center text-muted">@bn($cat->sort_order ?? 0)</td>
                        <td class="px-3 text-center">
                            @if($cat->is_active)
                                <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill">সক্রিয়</span>
                            @else
                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill">নিষ্ক্রিয়</span>
                            @endif
                        </td>
                        <td class="px-3 text-end">
                            <div class="d-inline-flex gap-1">
                                <a href="{{ route('admin.books', ['category_id' => $cat->id]) }}"
                                   class="btn btn-sm btn-outline-secondary py-1 px-2" title="বইগুলো দেখুন">
                                    <i class="fa-solid fa-arrow-up-right-from-square"></i>
                                </a>
                                <a href="{{ route('admin.content.edit', ['type' => 'categories', 'id' => $cat->id]) }}"
                                   class="btn btn-sm btn-outline-primary py-1 px-2" title="সম্পাদনা">
                                    <i class="fa-solid fa-pen-to-square"></i>
                                </a>
                                <button type="button" 
                                        onclick="confirmCategoryDelete({{ $cat->id }}, '{{ addslashes($cat->name) }}')"
                                        class="btn btn-sm btn-outline-danger py-1 px-2" title="মুছে ফেলুন">
                                    <i class="fa-solid fa-trash-can"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="text-center py-5 text-muted">
                            <i class="fa-solid fa-folder-open fs-2 mb-2 d-block text-muted opacity-50"></i>
                            কোন ক্যাটাগরি পাওয়া যায়নি।
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- Pagination Bar --}}
@if($categories->hasPages())
    <div class="bento-stat-card p-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div class="small text-muted fw-semibold">
            পৃষ্ঠা <strong>@bn($categories->currentPage())</strong> / @bn($categories->lastPage())
        </div>
        <div>
            {{ $categories->links() }}
        </div>
    </div>
@endif

{{-- Hidden Delete Form for JS Submissions --}}
<form id="globalCategoryDeleteForm" method="POST" action="" class="d-none">
    @csrf
    @method('DELETE')
</form>

@endsection

@push('scripts')
<script>window.__CAT_CFG__={baseUrl:@json(url("admin/content/categories"))};</script>
<script src="{{ asset('js/extracted/admin-categories.js') }}"></script>
@endpush
