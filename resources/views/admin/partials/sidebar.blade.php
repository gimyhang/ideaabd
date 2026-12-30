@php
    /**
     * Dynamic & Smart Accordion Nav tree for the admin panel.
     * Includes spotlight search filter, quick favorites strip, and auto-scroll.
     */
    $sidebarBadges = \Illuminate\Support\Facades\Cache::remember('admin_sidebar_pending_badges', 60, function () use ($adminPendingRegistrations) {
        $hasUsers = \App\Support\SchemaCache::has('users');
        $userStats = null;
        $mainRole = '(' . \App\Support\AccountRole::mainSql() . ')';
        if ($hasUsers) {
            $userStats = \App\Models\User::where('reg_status', 'pending')
                ->selectRaw("
                    COUNT(*) as total_pending,
                    SUM(CASE WHEN {$mainRole} = 'author' THEN 1 ELSE 0 END) as pending_authors,
                    SUM(CASE WHEN {$mainRole} = 'publisher' THEN 1 ELSE 0 END) as pending_publishers,
                    SUM(CASE WHEN {$mainRole} = 'seller' THEN 1 ELSE 0 END) as pending_sellers
                ")
                ->first();
        }
        $otherPending = DB::selectOne('SELECT '
            . (\App\Support\SchemaCache::has('author_payout_requests') ? "(SELECT COUNT(*) FROM `author_payout_requests` WHERE `status` = 'pending')" : '0') . ' AS `payouts`, '
            . (\App\Support\SchemaCache::has('author_honorariums') ? "(SELECT COUNT(*) FROM `author_honorariums` WHERE `payment_status` = 'pending')" : '0') . ' AS `honorariums`, '
            . (\App\Support\SchemaCache::has('password_reset_requests') ? "(SELECT COUNT(*) FROM `password_reset_requests` WHERE `status` = 'pending')" : '0') . ' AS `pw_reqs`, '
            . (\App\Support\SchemaCache::has('contact_inquiries') ? "(SELECT COUNT(*) FROM `contact_inquiries` WHERE `status` = 'new' AND `deleted_at` IS NULL)" : '0') . ' AS `inquiries`, '
            . (\App\Support\SchemaCache::has('reviews') ? "(SELECT COUNT(*) FROM `reviews` WHERE `is_approved` = 0)" : '0') . ' AS `reviews`'
        );
        return [
            'pending' => $adminPendingRegistrations ?? (int) ($userStats->total_pending ?? 0),
            'authors' => (int) ($userStats->pending_authors ?? 0),
            'publishers' => (int) ($userStats->pending_publishers ?? 0),
            'sellers' => (int) ($userStats->pending_sellers ?? 0),
            'payouts' => (int) ($otherPending->payouts ?? 0),
            'honorariums' => (int) ($otherPending->honorariums ?? 0),
            'password_requests' => (int) ($otherPending->pw_reqs ?? 0),
            'inquiries' => (int) ($otherPending->inquiries ?? 0),
            'reviews' => (int) ($otherPending->reviews ?? 0),
        ];
    });

    $sidebarBadges['stock'] = \App\Support\StockAlerts::count();
    $menu = \App\Support\AdminNavigation::groups(auth()->user(), $sidebarBadges);
    $t = [\App\Support\AdminNavigation::class, 'label'];

@endphp

<aside class="adm-side" data-sidebar>
    <div class="adm-side__header d-flex align-items-center justify-content-between">
        <a href="{{ route('admin.dashboard') }}" class="adm-brand text-decoration-none" title="{{ config('brand.name') }}">
            <x-brand-logo :size="24" :height="24" :width="24" />
            <span class="adm-brand__text">
                <span class="adm-brand__name d-block text-truncate">{{ config('brand.name') }}</span>
                <span class="adm-brand__sub text-truncate">{{ config('brand.tagline') }}</span>
            </span>
        </a>
        <button type="button" class="adm-side__close d-lg-none btn btn-sm text-white" data-side-close aria-label="মেনু বন্ধ করুন">
            <i class="fa-solid fa-xmark fs-5"></i>
        </button>
        <button type="button" class="adm-side__desktop-toggle d-none d-lg-flex btn btn-sm text-white-50 p-1 border-0" data-side-toggle title="মেনু" aria-label="মেনু">
            <i class="fa-solid fa-bars-staggered"></i>
        </button>
    </div>

    <!-- 1. Spotlight Search Bar (Instant Filter) -->
    <div class="adm-side__search-wrap" title="মেনু খুঁজুন">
        <div class="adm-side__search-box">
            <i class="fa-solid fa-magnifying-glass adm-side__search-icon"></i>
            <input type="text" id="admSidebarSearch" class="adm-side__search-input" placeholder="মেনু খুঁজুন" aria-label="মেনু খুঁজুন" autocomplete="off">
            <span id="admSidebarMatchCounter" class="adm-side__match-badge d-none">0</span>
            <span class="adm-side__search-shortcut" id="admSidebarShortcut">Ctrl K</span>
            <button type="button" id="admSidebarSearchClear" class="adm-side__search-clear" title="লেখা মুছুন" aria-label="লেখা মুছুন">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
    </div>

    <!-- 2. Recently opened pages (filled from this browser's history by the script below) -->
    <div class="adm-side__favorites" id="admRecent" role="group" aria-label="সম্প্রতি দেখা পাতা"></div>

    <!-- 3. Dynamic Collapsible Navigation Tree -->
    <nav class="adm-nav" id="admNavTree" aria-label="প্রধান মেনু">
        @foreach ($menu as $group => $items)
            @php
                $groupId = $group ? 'nav-grp-' . \Illuminate\Support\Str::slug($group) : 'nav-grp-main';

                // Check if any child item in this group is active
                $groupHasActive = false;
                foreach ($items as $chk) {
                    $chkBase = preg_replace('/\.index$/', '', $chk['route']);
                    if (request()->routeIs($chk['route']) || request()->routeIs($chkBase . '.*') || (!empty($chk['active']) && request()->routeIs(...$chk['active']))) {
                        $groupHasActive = true;
                        break;
                    }
                }
            @endphp

            @if (! empty($items))
                @if ($group && count($items) > 1)
                    <div class="adm-nav__group {{ $groupHasActive ? 'is-active-group' : 'is-collapsed' }}" data-group-id="{{ $groupId }}" data-feature-group="{{ $group }}">
                        <button type="button" class="adm-nav__group-header" aria-expanded="{{ $groupHasActive ? 'true' : 'false' }}" aria-controls="{{ $groupId }}" onclick="toggleNavGroup('{{ $groupId }}')">
                            <span>{{ $t($group) }}</span>
                            <i class="fa-solid fa-chevron-down adm-nav__group-chevron" aria-hidden="true"></i>
                        </button>
                        <div class="adm-nav__group-items" id="{{ $groupId }}">
                            @foreach ($items as $item)
                                @php
                                    $base = preg_replace('/\.index$/', '', $item['route']);
                                    // An *.index link only owns its whole prefix when no sibling link lives under it
                                    // (otherwise Stock/Purchases would stay lit on every sibling page).
                                    $ownsPrefix = collect($items)->filter(fn ($o) => $o['route'] !== $item['route'] && str_starts_with($o['route'], $base . '.'))->isEmpty();
                                    $isRouteActive = request()->routeIs($item['route']) || request()->routeIs($item['route'] . '.*') || ($ownsPrefix && request()->routeIs($base . '.*'))
                                        || (!empty($item['active']) && request()->routeIs(...$item['active']));
                                    // A sibling link that is exactly this page wins (Books vs Books › Find by cover)
                                    if ($isRouteActive && !request()->routeIs($item['route']) && collect($items)->contains(fn ($o) => $o['route'] !== $item['route'] && request()->routeIs($o['route']))) {
                                        $isRouteActive = false;
                                    }
                                    $active = isset($item['category']) ? ($isRouteActive && request('category') === $item['category']) : ($isRouteActive && empty(request('category')));
                                    // Invoices / Quotations / Calculator are views of one hub stream (stream=invoices, type=…)
                                    $onInvoiceStream = (request()->routeIs('admin.accounting.index') && request('stream') === 'invoices')
                                        || request()->routeIs('admin.accounting.invoices.*');
                                    if ($item['route'] === 'admin.accounting.invoices.index') {
                                        $itemType = $item['type'] ?? null;
                                        if ($itemType === 'calculator') {
                                            $active = $onInvoiceStream && (request('calculator') === '1' || request('calc') === '1');
                                        } elseif ($itemType === 'quotation') {
                                            $isQuot = ((request('type') === 'quotation') || (isset($invoice) && is_object($invoice) && (($invoice->type ?? null) === 'quotation'))) && !request('calculator') && !request('calc');
                                            $active = $onInvoiceStream && $isQuot;
                                        } else {
                                            $isInv = (request('type') !== 'quotation' && !request('calculator') && !request('calc')) && !(isset($invoice) && is_object($invoice) && (($invoice->type ?? null) === 'quotation'));
                                            $active = $onInvoiceStream && $isInv;
                                        }
                                    } elseif ($item['route'] === 'admin.accounting.index' && $onInvoiceStream) {
                                        $active = false;
                                    }
                                    // Registrations by kind: the link of the kind on screen is lit, the plain one for everything else
                                    if ($item['route'] === 'admin.registrations.index') {
                                        $kind = request('type') === 'customer' ? 'buyer' : request('type');
                                        $kind = request()->routeIs('admin.registrations.show', 'admin.registrations.edit') || !in_array($kind, ['seller', 'publisher', 'author', 'buyer'], true) ? null : $kind;
                                        $active = $isRouteActive && ($item['params']['type'] ?? null) === $kind;
                                    }
                                    $href = $item['url'] ?? route($item['route'], $item['params'] ?? []);
                                @endphp
                                <a href="{{ $href }}"
                                   class="adm-nav__link {{ $active ? 'is-active' : '' }} {{ !empty($item['sub']) ? 'adm-nav__link--sub' : ($item['route'] === 'admin.registrations.index' ? 'adm-nav__link--reg' : '') }}"
                                   data-label="{{ \App\Support\AdminNavigation::words($item, $group) }}"
                                   title="{{ $t($item['label']) }}" aria-label="{{ $t($item['label']) }}"
                                   @isset($item['target']) target="{{ $item['target'] }}" rel="noopener" @endisset
                                   @if ($active) id="activeNavItem" aria-current="page" @endif>
                                    
                                    <i class="fa-solid fa-{{ $item['icon'] }} {{ in_array($item['icon'], ['comment-sms', 'envelope-open-text', 'money-bill-transfer', 'credit-card', 'building-columns', 'hand-holding-dollar', 'wallet', 'receipt'], true) ? '' : 'adm-nav__compact-icon' }}" aria-hidden="true"></i>
                                    <span class="adm-nav__text">{{ $t($item['label']) }}</span>
                                    @if (! empty($item['badge']))
                                        <span class="badge {{ $item['badgeClass'] ?? 'bg-primary' }}">{{ \App\Support\Bn::num($item['badge']) }}</span>
                                    @endif
                                </a>
                            @endforeach
                        </div>
                    </div>
                @else
                    {{-- Top level (Dashboard) --}}
                    @foreach ($items as $item)
                        @php
                            $active = request()->routeIs($item['route'], preg_replace('/\.index$/', '', $item['route']) . '.*', ...($item['active'] ?? []));
                            $href = $item['url'] ?? route($item['route'], $item['params'] ?? []);
                        @endphp
                        <a href="{{ $href }}"
                           class="adm-nav__link {{ $active ? 'is-active' : '' }}"
                           data-label="{{ \App\Support\AdminNavigation::words($item) }}"
                           title="{{ $t($item['label']) }}" aria-label="{{ $t($item['label']) }}"
                           @isset($item['target']) target="{{ $item['target'] }}" rel="noopener" @endisset
                           @if ($active) id="activeNavItem" aria-current="page" @endif>
                            
                            <i class="fa-solid fa-{{ $item['icon'] }} adm-nav__compact-icon" aria-hidden="true"></i>
                            <span class="adm-nav__text">{{ $t($item['label']) }}</span>
                        </a>
                    @endforeach
                @endif
            @endif
        @endforeach
        <p id="admNavEmpty" class="small px-3 py-2" hidden>কোনো মেনু পাওয়া যায়নি।</p>
    </nav>

    <div class="adm-side__foot adm-brand__text d-flex justify-content-between align-items-center">
        <button type="button" class="adm-foldall" onclick="toggleAllNavGroups()" id="admToggleGroups">
            মেনু গুটিয়ে নিন
        </button>
    </div>
</aside>

{{-- Runs here, not at the end of the page: folds, short links and scroll are in place before the menu is drawn --}}
<script src="{{ asset('js/admin-sidebar.js') }}?v={{ @filemtime(public_path('js/admin-sidebar.js')) ?: 1 }}"></script>
<noscript><style>.adm-nav { visibility: visible !important; } .adm-nav__group.is-collapsed .adm-nav__group-items { display: flex !important; }</style></noscript>
