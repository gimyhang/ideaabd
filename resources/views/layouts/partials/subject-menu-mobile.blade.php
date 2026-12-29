{{-- The same menu inside the phone drawer: one 3D key for book subjects and one for each shop. --}}
@php
    $shownM = 10;
    $subjectTotalM = count($siteMenu['subjects']);
    $currentM = $onSubject ? (string) request('category') : '';
@endphp
<div class="smm" data-subject-menu-mobile>
    <div class="sm-find">
        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
        <input type="search" data-sm-find placeholder="বিষয় বা ক্যাটাগরি খুঁজুন" aria-label="বিষয় বা ক্যাটাগরি খুঁজুন" autocomplete="off">
    </div>
    <p class="sm-none" data-sm-none hidden>এই নামে কিছু নেই। অন্য শব্দে খুঁজুন।</p>

    <details class="smm-box" data-sm-group @if($onSubject) open @endif>
        <summary><i class="fa-solid fa-book" aria-hidden="true"></i><span>বইয়ের বিষয়</span>@if($subjectTotalM)<b class="sm-count">@bn($subjectTotalM)</b>@endif<i class="fa-solid fa-chevron-down smm-arrow" aria-hidden="true"></i></summary>
        <div class="smm-list">
            <a class="sm-link" href="{{ route('book.index') }}"><span class="sm-name">সব বই</span></a>
            @foreach ($siteMenu['subjects'] as $i => $s)
                <a class="sm-link {{ $currentM === $s['slug'] ? 'is-current' : '' }}" data-sm-row data-name="{{ mb_strtolower($s['name'] . ' ' . $s['slug']) }}" href="{{ route('book.index', ['category' => $s['slug']]) }}" @if($i >= $shownM) data-sm-extra hidden @endif>
                    <span class="sm-name">{{ $s['name'] }}</span>@if ($s['count'])<span class="sm-count">@bn($s['count'])</span>@endif
                </a>
                @foreach ($s['children'] as $c)
                    <a class="sm-link is-sub {{ $currentM === $c['slug'] ? 'is-current' : '' }}" data-sm-row data-name="{{ mb_strtolower($c['name'] . ' ' . $c['slug']) }}" href="{{ route('book.index', ['category' => $c['slug']]) }}" @if($i >= $shownM) data-sm-extra hidden @endif>
                        <span class="sm-name">{{ $c['name'] }}</span>@if ($c['count'])<span class="sm-count">@bn($c['count'])</span>@endif
                    </a>
                @endforeach
            @endforeach
            @if ($subjectTotalM > $shownM)
                <button type="button" class="sm-key sm-more" data-sm-more>আরও @bn($subjectTotalM - $shownM)টি বিষয় দেখুন</button>
            @endif
        </div>
    </details>

    @foreach ($siteMenu['shops'] as $shop)
        <details class="smm-box" data-sm-group @if(request()->routeIs($shop['route']) && request()->filled('category')) open @endif>
            <summary><i class="{{ $shop['icon'] }}" aria-hidden="true"></i><span>{{ $shop['name'] }}</span><i class="fa-solid fa-chevron-down smm-arrow" aria-hidden="true"></i></summary>
            <div class="smm-list">
                <a class="sm-link" data-sm-row data-name="{{ mb_strtolower($shop['name'] . ' ' . $shop['type']) }}" href="{{ route($shop['route']) }}"><span class="sm-name">সব {{ $shop['name'] }}</span></a>
                @foreach ($shop['categories'] as $c)
                    <a class="sm-link" data-sm-row data-name="{{ mb_strtolower($c['name'] . ' ' . $c['slug']) }}" href="{{ route($shop['route'], ['category' => $c['slug']]) }}"><span class="sm-name">{{ $c['name'] }}</span>@if($c['count'])<span class="sm-count">@bn($c['count'])</span>@endif</a>
                @endforeach
            </div>
        </details>
    @endforeach

    <div class="sm-foot">
        <a class="sm-key" href="{{ route('book.index', ['sort' => 'bestselling']) }}">বেস্টসেলার</a>
        <a class="sm-key" href="{{ route('book.index', ['sort' => 'latest']) }}">নতুন বই</a>
        @foreach ($siteMenu['bindings'] as $b)<a class="sm-key" href="{{ route('book.index', ['format' => $b['format']]) }}">{{ $b['name'] }}</a>@endforeach
        @foreach ($siteMenu['offers'] as $o)<a class="sm-key is-offer" href="{{ route('book.index', ['filter' => $o['filter']]) }}">{{ $o['name'] }}</a>@endforeach
    </div>
</div>
