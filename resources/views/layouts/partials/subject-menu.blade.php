{{--
    The "বিষয়" key of the main menu and its panel: book subjects on the left, product categories of every shop on
    the right, offers and bindings below. Data: App\Support\SiteMenu. Look: public/css/subject-menu.css,
    opening, closing, search and keyboard: public/js/subject-menu.js. A click on the key opens the books page.
--}}
@php
    $current = $onSubject ? (string) request('category') : '';
    $shown = 24;
    $subjectTotal = count($siteMenu['subjects']);
@endphp
<li class="nav-item site-nav__item sm-item" data-subject-menu>
    <a class="nav-link site-nav__link site-nav__all {{ $onSubject ? 'is-active' : '' }}" href="{{ route('book.index') }}" id="subjectMenuKey"
       aria-haspopup="true" aria-expanded="false" aria-controls="subjectMenu" @if($onSubject) aria-current="true" @endif>
        <span>বিষয়</span>
        <i class="fa-solid fa-chevron-down nav-arrow" aria-hidden="true"></i>
    </a>

    <div class="sm-panel" id="subjectMenu" role="region" aria-labelledby="subjectMenuKey">
        <div class="sm-find">
            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
            <input type="search" data-sm-find placeholder="বিষয় বা ক্যাটাগরি খুঁজুন" aria-label="বিষয় বা ক্যাটাগরি খুঁজুন" autocomplete="off">
            <a class="sm-key is-main" href="{{ route('book.index') }}">সব বই দেখুন</a>
        </div>
        <p class="sm-none" data-sm-none hidden>এই নামে কিছু নেই। অন্য শব্দে খুঁজুন।</p>

        <div class="sm-cols {{ $subjectTotal < 7 ? 'is-few' : '' }}">
            <section class="sm-books" data-sm-group aria-label="বইয়ের বিষয়">
                <h3 class="sm-title">বইয়ের বিষয় @if($subjectTotal)<small>@bn($subjectTotal)টি</small>@endif</h3>
                @if ($subjectTotal)
                    <ul class="sm-grid">
                        @foreach ($siteMenu['subjects'] as $i => $s)
                            <li data-sm-row data-name="{{ mb_strtolower($s['name'] . ' ' . $s['slug']) }}" @if($i >= $shown) data-sm-extra hidden @endif>
                                <a class="sm-link {{ $current === $s['slug'] ? 'is-current' : '' }}" href="{{ route('book.index', ['category' => $s['slug']]) }}" title="{{ $s['name'] }}">
                                    <span class="sm-icon" style="background: {{ $s['bg'] }}">@if($s['image'])<img src="{{ $s['image'] }}" alt="" loading="lazy" width="28" height="28">@else<i class="{{ $s['icon'] }}" aria-hidden="true"></i>@endif</span>
                                    <span class="sm-name">{{ $s['name'] }}</span>
                                    @if ($s['count'])<span class="sm-count" aria-label="@bn($s['count'])টি বই">@bn($s['count'])</span>@endif
                                </a>
                                @if ($s['children'])
                                    <div class="sm-subs">
                                        @foreach ($s['children'] as $c)
                                            <a class="{{ $current === $c['slug'] ? 'is-current' : '' }}" data-sm-row data-name="{{ mb_strtolower($c['name'] . ' ' . $c['slug']) }}" href="{{ route('book.index', ['category' => $c['slug']]) }}">{{ $c['name'] }}@if($c['count']) <small>@bn($c['count'])</small>@endif</a>
                                        @endforeach
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    @if ($subjectTotal > $shown)
                        <button type="button" class="sm-key sm-more" data-sm-more>আরও @bn($subjectTotal - $shown)টি বিষয় দেখুন</button>
                    @endif
                @else
                    <p class="sm-note">এখনো কোনো বিষয় যোগ হয়নি। <a href="{{ route('book.index') }}">সব বই দেখুন</a></p>
                @endif
            </section>

            <section class="sm-shops" aria-label="প্রোডাক্ট ক্যাটাগরি">
                <h3 class="sm-title">প্রোডাক্ট ক্যাটাগরি</h3>
                @foreach ($siteMenu['shops'] as $shop)
                    <div class="sm-shop" data-sm-group>
                        <a class="sm-shop-name" href="{{ route($shop['route']) }}" data-sm-row data-name="{{ mb_strtolower($shop['name'] . ' ' . $shop['type']) }}"><i class="{{ $shop['icon'] }}" aria-hidden="true"></i>{{ $shop['name'] }}</a>
                        <div class="sm-chips">
                            @foreach ($shop['categories'] as $c)
                                <a class="sm-chip" data-sm-row data-name="{{ mb_strtolower($c['name'] . ' ' . $c['slug']) }}" href="{{ route($shop['route'], ['category' => $c['slug']]) }}">{{ $c['name'] }}@if($c['count']) <small>@bn($c['count'])</small>@endif</a>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </section>
        </div>

        <div class="sm-foot">
            <a class="sm-key" href="{{ route('book.index', ['sort' => 'bestselling']) }}">বেস্টসেলার</a>
            <a class="sm-key" href="{{ route('book.index', ['sort' => 'latest']) }}">নতুন বই</a>
            @foreach ($siteMenu['bindings'] as $b)<a class="sm-key" href="{{ route('book.index', ['format' => $b['format']]) }}">{{ $b['name'] }}</a>@endforeach
            @foreach ($siteMenu['offers'] as $o)<a class="sm-key is-offer" href="{{ route('book.index', ['filter' => $o['filter']]) }}">{{ $o['name'] }}</a>@endforeach
        </div>
    </div>
</li>
