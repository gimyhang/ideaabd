@extends('layouts.app')

@php
    $siteName = \App\Support\SiteSetting::name() ?: 'আইডিয়া প্রকাশন';
    $customizer = \App\Support\SiteSetting::webzineCustomizer();
    $pageTitle = ($customizer['hero_title'] ?? 'ওয়েবজিন ও সাহিত্য সাময়িকী') . ' — ' . $siteName;
    $pageDesc = $customizer['hero_subtitle'] ?? 'ম্যাগাজিন অনুসারে সকল সংখ্যা আলাদা আলাদা বিভাগে সাজানো। আপনার পছন্দের সাময়িকীর সকল প্রকাশনা অনলাইনে পড়ুন।';
    $ogBanner = \App\Support\SiteSetting::blogOgBannerUrl() ?: asset('images/og-banner.jpg');
@endphp

@section('title', $pageTitle)
@section('meta_description', $pageDesc)
@section('meta_keywords', 'ওয়েবজিন, সাহিত্য সাময়িকী, গবেষণা পত্রিকা, আইডিয়া প্রকাশন, রংপুর প্রকাশনা, ম্যাগাজিন')
@section('og_type', 'website')
@section('og_title', $pageTitle)
@section('og_description', $pageDesc)
@section('og_image', $ogBanner)
@section('og_url', url('/webzines'))

@section('schema_json')
@php
    $webzineIndexSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'CollectionPage',
        'name' => $pageTitle,
        'description' => $pageDesc,
        'url' => url('/webzines'),
        'publisher' => [
            '@type' => 'Organization',
            'name' => $siteName,
            'url' => 'https://www.ideaabd.com',
        ],
    ];
@endphp
<script type="application/ld+json">
{!! json_encode($webzineIndexSchema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_HEX_TAG | JSON_HEX_AMP) !!}
</script>
@endsection

@section('content')
<div class="container py-4 mb-5">
    <!-- Hero Banner -->
    <div class="card p-4 p-md-5 mb-4 border-0 shadow-sm rounded-4 position-relative overflow-hidden text-white" 
         style="background: linear-gradient(135deg, #07192f 0%, #0d2847 50%, #0369a1 100%);">
        <div class="position-absolute end-0 bottom-0 opacity-10 d-none d-md-block pe-4 pb-2" style="pointer-events: none;">
            <i class="fa-solid fa-newspaper" style="font-size: 14rem;"></i>
        </div>
        <div class="position-relative z-1" style="max-width: 680px;">
            @if(filled($customizer['hero_badge'] ?? null))
            <span class="badge bg-warning text-dark fw-bold px-3 py-1 mb-2 rounded-pill shadow-sm">
                <i class="fa-solid fa-feather-pointed me-1"></i>{{ $customizer['hero_badge'] ?? 'ম্যাগাজিন ও সাময়িকী কালেকশন' }}
            </span>
            @endif
            <h1 class="fw-bold display-6 mb-2" style="font-family: 'Noto Serif Bengali', serif;">
                {{ $customizer['hero_title'] ?? 'ওয়েবজিন ও ডিজিটাল পত্রিকা' }}
            </h1>
            @if(filled($customizer['hero_subtitle'] ?? null))
            <p class="fs-6 text-white-50 mb-4" style="line-height: 1.7;">
                {{ $customizer['hero_subtitle'] ?? 'ম্যাগাজিন অনুসারে সকল সংখ্যা আলাদা আলাদা বিভাগে সাজানো। আপনার পছন্দের সাময়িকীর সকল প্রকাশনা অনলাইনে পড়ুন।' }}
            </p>
            @endif
            
            <!-- Search Box -->
            <form action="{{ route('webzine.index') }}" method="GET" class="d-flex flex-column flex-sm-row gap-2">
                <div class="input-group shadow-sm rounded-pill overflow-hidden bg-white p-1">
                    <span class="input-group-text bg-transparent border-0 text-muted ps-3">
                        <i class="fas fa-search"></i>
                    </span>
                    <input type="text" name="search" value="{{ request('search') }}" 
                           class="form-control border-0 shadow-none ps-2" 
                           placeholder="ম্যাগাজিনের নাম, সংখ্যা বা বিষয় দিয়ে খুঁজুন...">
                    <button type="submit" class="btn btn-primary rounded-pill px-4 fw-semibold">
                        খুঁজুন
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Editorial Note & Callout Banner --}}
    @if(!empty($customizer['editorial_note']))
    <div class="card p-3 p-md-4 mb-4 border-0 rounded-4 shadow-xs" style="background: linear-gradient(135deg, #f0fdf4 0%, #ecfdf5 100%); border-left: 4px solid #10b981 !important;">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
            <div class="d-flex align-items-center gap-3">
                <div class="rounded-circle bg-emerald-100 text-emerald-700 d-flex align-items-center justify-content-center flex-shrink-0" style="width: 44px; height: 44px;">
                    <i class="fa-solid fa-feather-pointed fs-5"></i>
                </div>
                <div>
                    <h6 class="fw-bold text-dark mb-0.5" style="font-family: 'Noto Serif Bengali', serif;">সম্পাদকীয় বার্তা</h6>
                    <p class="small text-muted mb-0">{{ $customizer['editorial_note'] }}</p>
                </div>
            </div>
            @if(!empty($customizer['cta_button_text']))
                <a href="{{ url(($customizer['cta_button_url'] ?? null) ?: '/contact') }}" class="btn btn-emerald-solid btn-sm rounded-pill px-3.5 py-1.5 fw-bold text-white shadow-xs" style="background: #006a4e; text-decoration: none;">
                    <i class="fa-solid fa-paper-plane me-1"></i>{{ $customizer['cta_button_text'] }}
                </a>
            @endif
        </div>
    </div>
    @endif

    <!-- Magazine Categories & Issues Display -->
    @if(isset($magazineCategories) && $magazineCategories->isNotEmpty())
        @foreach($magazineCategories as $categoryName => $issues)
            <div class="card p-4 p-md-4 mb-4 border-0 shadow-sm rounded-4 bg-white">
                <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                    <h4 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2">
                        <span class="badge bg-primary rounded-pill px-3 py-1 small">
                            {{ $categoryName }}
                        </span>
                    </h4>
                    <span class="badge bg-light text-muted border">মোট @bn($issues->count())টি সংখ্যা</span>
                </div>

                <!-- Book-like Issues Grid -->
                <div class="row row-cols-2 row-cols-sm-3 row-cols-md-4 row-cols-lg-5 row-cols-xl-6 g-3 g-md-4">
                    @foreach($issues as $webzine)
                        <div class="col">
                            <div class="card h-100 border-0 shadow-sm rounded-3 overflow-hidden hover-lift p-2" style="transition: all 0.25s ease; background: #fafafa;">
                                <a href="{{ route('webzine.show', $webzine->slug) }}" class="text-decoration-none text-dark d-block">
                                    <!-- Book-like Cover with 7/10 Aspect Ratio -->
                                    <div class="position-relative overflow-hidden rounded-2 mb-2 shadow-sm" style="aspect-ratio: 7/10; background: #eef2f6;">
                                        @php
                                            $cover = $webzine->cover_image;
                                            $coverUrl = null;
                                            if ($cover) {
                                                $coverUrl = str_starts_with($cover, 'http') ? $cover : asset('storage/' . $cover);
                                            }
                                        @endphp
                                        @if($coverUrl)
                                            <img src="{{ $coverUrl }}" alt="{{ $webzine->title }}" class="w-100 h-100 object-fit-cover">
                                        @else
                                            <div class="w-100 h-100 d-flex flex-column align-items-center justify-content-center bg-light text-muted">
                                                <i class="fa-solid fa-newspaper fs-1 text-primary opacity-50 mb-1"></i>
                                                <span class="small fw-bold">ম্যাগাজিন</span>
                                            </div>
                                        @endif

                                        <span class="badge bg-dark bg-opacity-75 position-absolute top-0 start-0 m-2 small" style="font-size: 0.7rem;">
                                            {{ $webzine->issue_number ?: 'সংখ্যা' }}
                                        </span>
                                    </div>

                                    <h6 class="fw-bold text-dark text-truncate mb-1" style="font-size: 0.9rem;" title="{{ $webzine->title }}">
                                        {{ $webzine->title }}
                                    </h6>
                                    
                                    <div class="text-muted small text-truncate mb-2" style="font-size: 0.75rem;">
                                        <i class="fa-regular fa-calendar me-1"></i>
                                        {{ $webzine->publication_date ? date('M Y', strtotime($webzine->publication_date)) : 'সাম্প্রতিক সংখ্যা' }}
                                    </div>
                                </a>

                                <div class="mt-auto d-flex flex-column gap-1 pt-2 border-top">
                                    <a href="{{ route('webzine.read', $webzine->slug) }}" class="btn btn-primary btn-sm rounded-pill fw-semibold py-1" style="font-size: 0.78rem;">
                                        <i class="fa-solid fa-book-open me-1"></i> সংখ্যাটি পড়ুন
                                    </a>
                                    @if(!empty($webzine->description))
                                        <button type="button" class="btn-quick-audio w-100 justify-content-center" onclick="IdeaAudiobook.speakExcerpt('{{ addslashes(preg_replace('/\s+/', ' ', strip_tags($webzine->description))) }}', '{{ addslashes($webzine->title) }}')">
                                            <i class="fa-solid fa-headphones"></i> অডিও শুনুন
                                        </button>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach
    @else
        <div class="card p-5 text-center border-0 shadow-sm rounded-4 bg-light">
            <i class="fa-solid fa-newspaper fs-1 text-muted mb-3 opacity-50"></i>
            <h5 class="fw-bold text-dark">কোনো ম্যাগাজিন পাওয়া যায়নি</h5>
            <p class="text-muted small mb-3">নতুন সাহিত্য ও সাময়িকী সংখ্যা শীঘ্রই যুক্ত হবে।</p>
            <a href="{{ route('webzine.index') }}" class="btn btn-primary btn-sm rounded-pill px-4 align-self-center">সকল সংখ্যা দেখুন</a>
        </div>
    @endif
</div>
@endsection
