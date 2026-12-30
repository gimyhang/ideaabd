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
    <div class="adm-side__search-wrap">
        <div class="adm-side__search-box">
            <i class="fa-solid fa-magnifying-glass adm-side__search-icon"></i>
            <input type="text" id="admSidebarSearch" class="adm-side__search-input" placeholder="মেনু খুঁজুন" aria-label="মেনু খুঁজুন" autocomplete="off">
            <span id="admSidebarMatchCounter" class="adm-side__match-badge d-none">0</span>
            <span class="adm-side__search-shortcut" id="admSidebarShortcut">Ctrl K</span>
            <button type="button" id="admSidebarSearchClear" class="adm-side__search-clear" title="সার্চ মুছুন">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
    </div>

    <!-- 2. Recently opened pages (filled from this browser's history by the script below) -->
    <div class="adm-side__favorites" id="admRecent" aria-label="সম্প্রতি দেখা" hidden></div>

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
                @if ($group)
                    <div class="adm-nav__group {{ $groupHasActive ? 'is-active-group' : '' }}" data-group-id="{{ $groupId }}" data-feature-group="{{ $group }}">
                        <button type="button" class="adm-nav__group-header" aria-expanded="true" aria-controls="{{ $groupId }}" onclick="toggleNavGroup('{{ $groupId }}')">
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
                                   class="adm-nav__link {{ $active ? 'is-active' : '' }}" @if (!empty($item['sub'])) style="margin-inline-start: 16px;" @endif
                                   data-label="{{ strtolower($item['label'] . ' ' . $group . ' ' . $t($item['label']) . ' ' . $t($group)) }}"
                                   data-tooltip="{{ $t($item['label']) }}" aria-label="{{ $t($item['label']) }}"
                                   @isset($item['target']) target="{{ $item['target'] }}" rel="noopener" @endisset
                                   @if ($active) id="activeNavItem" aria-current="page" @endif>
                                    
                                    <i class="fa-solid fa-{{ $item['icon'] }} {{ in_array($item['icon'], ['comment-sms', 'envelope-open-text', 'money-bill-transfer', 'credit-card', 'building-columns', 'hand-holding-dollar', 'wallet', 'receipt'], true) ? '' : 'adm-nav__compact-icon' }}" aria-hidden="true"></i>
                                    <span class="adm-nav__text">{{ $t($item['label']) }}</span>
                                    @if (! empty($item['badge']))
                                        <span class="badge {{ $item['badgeClass'] ?? 'bg-primary' }}">{{ $item['badge'] }}</span>
                                    @endif
                                </a>
                            @endforeach
                        </div>
                    </div>
                @else
                    {{-- Top level (Dashboard) --}}
                    @foreach ($items as $item)
                        @php
                            $active = request()->routeIs($item['route']);
                            $href = $item['url'] ?? route($item['route']);
                        @endphp
                        <a href="{{ $href }}"
                           class="adm-nav__link {{ $active ? 'is-active' : '' }}"
                           data-label="{{ strtolower($item['label'] . ' ' . $t($item['label'])) }}"
                           data-tooltip="{{ $t($item['label']) }}" aria-label="{{ $t($item['label']) }}"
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
            সব বিভাগ গুটিয়ে নিন
        </button>
    </div>
</aside>

@push('scripts')
<script>
(function() {
    // 1. Accordion Group State & LocalStorage Management
    const STORAGE_KEY = 'adm_nav_folded';   // null = never touched: only the group in use is open
    let collapsedGroups = null;
    try {
        collapsedGroups = JSON.parse(localStorage.getItem(STORAGE_KEY));
    } catch(e) {
        collapsedGroups = null;
    }

    // Recently opened menu pages: the current one is remembered, the others become quick chips
    (function () {
        const KEY = 'adm_recent_pages', box = document.getElementById('admRecent');
        let list = [];
        try { list = JSON.parse(localStorage.getItem(KEY)) || []; } catch (e) {}
        const known = new Set(Array.from(document.querySelectorAll('#admNavTree .adm-nav__link')).map(a => a.getAttribute('href')));
        if (!Array.isArray(list)) list = [];
        list = list.filter(x => x && known.has(x.h)); // menu changed or no permission any more
        const cur = document.getElementById('activeNavItem');
        if (cur) {
            const h = cur.getAttribute('href'), t = (cur.querySelector('.adm-nav__text') || cur).textContent.trim();
            list = [{ h, t }].concat(list.filter(x => x.h !== h)).slice(0, 7);
            try { localStorage.setItem(KEY, JSON.stringify(list)); } catch (e) {}
        }
        if (!box) return;
        const chips = list.filter(x => !cur || x.h !== cur.getAttribute('href')).slice(0, 5);
        chips.forEach(x => {
            const a = document.createElement('a');
            a.className = 'adm-side__fav-chip';
            a.href = x.h; a.title = x.t; a.setAttribute('data-tooltip', x.t);
            const sp = document.createElement('span'); sp.textContent = x.t; a.appendChild(sp);
            box.appendChild(a);
        });
        box.hidden = chips.length === 0;
    })();

    const tree = document.getElementById('admNavTree');
    const groups = Array.from(tree.querySelectorAll('.adm-nav__group'));
    const links = Array.from(tree.querySelectorAll('.adm-nav__link'));
    const searchInput = document.getElementById('admSidebarSearch');
    const clearBtn = document.getElementById('admSidebarSearchClear');
    const shortcutBadge = document.getElementById('admSidebarShortcut');
    const matchBadge = document.getElementById('admSidebarMatchCounter');
    const toggleAll = document.getElementById('admToggleGroups');
    const folded = new Set(Array.isArray(collapsedGroups) ? collapsedGroups : groups.map(group => group.dataset.groupId));
    groups.filter(group => group.classList.contains('is-active-group'))
        .forEach(group => folded.delete(group.dataset.groupId));

    function setFolded(group, collapsed) {
        group.classList.toggle('is-collapsed', collapsed);
        group.querySelector('button').setAttribute('aria-expanded', String(!collapsed));
    }

    function updateToggleLabel() {
        toggleAll.textContent = groups.some(group => !group.classList.contains('is-collapsed'))
            ? 'সব বিভাগ গুটিয়ে নিন' : 'সব বিভাগ খুলুন';
    }

    function remember(group, collapse) {
        if (collapse) folded.add(group.dataset.groupId);
        else folded.delete(group.dataset.groupId);
        setFolded(group, collapse);
    }

    function saveGroups() {
        localStorage.setItem(STORAGE_KEY, JSON.stringify(Array.from(folded)));
        updateToggleLabel();
    }

    window.toggleNavGroup = function(groupId) {
        const group = document.getElementById(groupId).closest('.adm-nav__group');
        const collapse = !group.classList.contains('is-collapsed');
        if (searchInput.value.trim()) return setFolded(group, collapse);
        remember(group, collapse);
        saveGroups();
    };

    window.toggleAllNavGroups = function() {
        const collapse = groups.some(group => !group.classList.contains('is-collapsed'));
        groups.forEach(group => remember(group, collapse));
        saveGroups();
    };

    function filterMenu() {
        const term = searchInput.value.trim().toLowerCase();
        let matches = 0;
        links.forEach(link => {
            link.hidden = !link.dataset.label.includes(term);
            if (!link.hidden) matches++;
        });
        groups.forEach(group => {
            group.hidden = !group.querySelector('.adm-nav__link:not([hidden])');
            setFolded(group, !term && folded.has(group.dataset.groupId));
        });
        clearBtn.style.display = term ? 'block' : 'none';
        shortcutBadge.hidden = Boolean(term);
        matchBadge.textContent = String(matches);
        matchBadge.classList.toggle('d-none', !term);
        document.getElementById('admNavEmpty').hidden = matches > 0;
        toggleAll.hidden = Boolean(term) || !groups.length;
        updateToggleLabel();
    }

    function clearSearchFilter() {
        searchInput.value = '';
        filterMenu();
    }

    searchInput.addEventListener('input', filterMenu);
    searchInput.addEventListener('keydown', function(e) {
        if (e.key !== 'ArrowDown') return;
        const first = links.find(link => link.getClientRects().length > 0);
        if (first) {
            e.preventDefault();
            first.focus();
        }
    });
    clearBtn.addEventListener('click', function() {
        clearSearchFilter();
        searchInput.focus();
    });
    shortcutBadge.textContent = /Mac|iPhone|iPad/.test(navigator.platform) ? '⌘ K' : 'Ctrl K';
    filterMenu();

    // Global Shortcut: Ctrl+K or Cmd+K focuses search
    document.addEventListener('keydown', function(e) {
        if ((e.ctrlKey || e.metaKey) && e.key === 'k') {
            e.preventDefault();
            if (searchInput) {
                const mobile = window.matchMedia('(max-width: 991.98px)').matches;
                if (mobile ? !document.body.classList.contains('side-open') : document.body.classList.contains('side-mini')) {
                    document.querySelector('.adm-top [data-side-toggle]').click();
                }
                searchInput.focus();
                searchInput.select();
            }
        } else if (e.key === 'Escape' && document.activeElement === searchInput) {
            searchInput.value = '';
            clearSearchFilter();
            searchInput.blur();
        }
    });

    // 3. Smart Auto-Scroll to Active Item on Page Load & Drawer Open
    function scrollToActiveNav() {
        const activeItem = document.getElementById('activeNavItem');
        const navContainer = document.getElementById('admNavTree');
        if (activeItem && navContainer) {
            const itemRect = activeItem.getBoundingClientRect();
            const navRect = navContainer.getBoundingClientRect();
            if (itemRect.top < navRect.top || itemRect.bottom > navRect.bottom) {
                activeItem.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        }
    }

    setTimeout(scrollToActiveNav, 180);
    window.addEventListener('side-open', function() {
        setTimeout(scrollToActiveNav, 250);
    });
})();
</script>
@endpush
