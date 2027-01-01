@php
    $me      = auth()->user();
    $pending = $adminPendingRegistrations ?? 0;
    $initial = mb_substr(trim($me->name ?? 'A'), 0, 1);
    $can = fn (string $route) => Route::has($route) && \App\Http\Middleware\RoleMiddleware::canOpen($me, $route);
@endphp

<header class="adm-top">
    <div class="d-flex align-items-center gap-2">
        <button class="adm-iconbtn" data-side-toggle type="button" aria-label="মেনু" title="মেনু">
            <i class="fa-solid fa-bars" aria-hidden="true"></i>
        </button>
        @if(!request()->routeIs('admin.dashboard'))
            <button class="adm-iconbtn adm-topbar-back-btn d-inline-flex align-items-center justify-content-center" type="button" 
                    onclick="if(window.history.length > 1 && document.referrer && document.referrer.indexOf(window.location.host) !== -1){ window.history.back(); } else { window.location.href='{{ route('admin.dashboard') }}'; }" 
                    title="আগের পাতা" 
                    aria-label="আগের পাতা">
                <i class="fa-solid fa-arrow-left"></i>
            </button>
        @endif
    </div>

    {{-- Global catalog search with dynamic spotlight style --}}
    @if ($can('admin.books'))
    <form class="adm-search d-none d-md-block" action="{{ request()->routeIs('admin.products.*') && $can('admin.products.index') ? route('admin.products.index') : (request()->routeIs('admin.ecommerce-orders') ? route('admin.ecommerce-orders') : route('admin.books')) }}" method="GET" role="search" id="admGlobalSearchForm">
        <div class="adm-search__inner position-relative">
            <i class="fa-solid fa-magnifying-glass adm-search__icon"></i>
            <input type="search" name="search" class="adm-search__input"
                   placeholder="খুঁজুন" value="{{ request('search') }}" aria-label="খুঁজুন" autocomplete="off">
            @if($can('admin.products.index'))
            <select class="adm-search__kind" aria-label="কী খুঁজবেন" onchange="this.form.action = this.value">
                <option value="{{ route('admin.books') }}">বই</option>
                <option value="{{ route('admin.products.index') }}" @selected(request()->routeIs('admin.products.*'))>পণ্য</option>
                @if($can('admin.ecommerce-orders'))<option value="{{ route('admin.ecommerce-orders') }}" @selected(request()->routeIs('admin.ecommerce-orders'))>অর্ডার</option>@endif
            </select>
            @endif
        </div>
    </form>
    @endif

    <div class="d-flex align-items-center gap-2 ms-auto">
        @php
            $addTypes = array_filter(['books' => 'বই', 'ebooks' => 'ই-বুক', 'blog' => 'ব্লগের লেখা', 'webzines' => 'ওয়েবজিন', 'authors' => 'লেখক', 'publishers' => 'প্রকাশক'],
                fn ($k) => \App\Http\Middleware\RoleMiddleware::canOpen($me, 'admin.content.create', ['type' => $k]), ARRAY_FILTER_USE_KEY);
            $addOrders = array_filter(['admin.purchases.create', 'subadmin.bills.create'], $can);
        @endphp
        @if ($addTypes || $addOrders)
        <div class="dropdown">
            <button class="btn btn-primary btn-sm d-flex align-items-center gap-1 dropdown-toggle fw-semibold py-1.5 px-2.5" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="নতুন যোগ করুন">
                <span>যোগ করুন</span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                @if ($addTypes)
                <li><h6 class="dropdown-header text-uppercase small text-muted">ক্যাটালগ</h6></li>
                @foreach ($addTypes as $k => $label)
                    <li><a class="dropdown-item" href="{{ route('admin.content.create', $k) }}">{{ $label }}</a></li>
                @endforeach
                @endif
                @if ($addTypes && $addOrders)<li><hr class="dropdown-divider"></li>@endif
                @if ($addOrders)
                <li><h6 class="dropdown-header text-uppercase small text-muted">কেনা ও বিল</h6></li>
                @if ($can('admin.purchases.create'))
                    <li><a class="dropdown-item" href="{{ route('admin.purchases.create') }}">নতুন ক্রয়</a></li>
                @endif
                @if ($can('subadmin.bills.create'))
                    <li><a class="dropdown-item" href="{{ route('subadmin.bills.create') }}">নতুন বিল</a></li>
                @endif
                @endif
            </ul>
        </div>

        @endif

        {{-- Unified Real-Time Notification Center Dropdown --}}
        @php
            $alerts = $adminPendingAlerts ?? [
                'total_count'   => $pending,
                'has_alerts'    => $pending > 0,
                'orders'        => 0,
                'registrations' => $pending,
                'blogs'         => 0,
                'book_requests' => 0,
                'submissions'   => 0,
            ];
            // books nobody can order count as work; blanks in the text are only listed, or they would drown the orders
            $bookGaps = $can('admin.books') ? ($adminBookGaps ?? []) : [];
            // news from the counters: a register opened, a bill to be cancelled, a big discount, bills still on a device
            $posNews = $me?->isAdmin() && \App\Models\AdminNotice::ready() ? once(fn () => \App\Models\AdminNotice::unread()->limit(50)->get()) : collect();
            $totalAlertCount = ($alerts['total_count'] ?? 0) + ($bookGaps['price'] ?? 0) + $posNews->count();
        @endphp

        @if ($me?->role !== \App\Models\User::ROLE_SELLER){{-- the office's work, not a seller's --}}
        <div class="dropdown">
            <button class="adm-iconbtn text-decoration-none border-0 bg-transparent position-relative" 
                    type="button" data-bs-toggle="dropdown" aria-expanded="false" 
                    title="{{ $totalAlertCount > 0 ? \App\Support\Bn::num($totalAlertCount) . 'টি কাজ বাকি' : 'নতুন কিছু নেই' }}">
                <i class="fa-solid fa-bell {{ $totalAlertCount > 0 ? 'text-primary' : '' }}"></i>
                @if ($totalAlertCount > 0)
                    <span class="badge bg-danger rounded-pill position-absolute top-0 end-0 translate-middle-y" style="font-size: 12px; padding: 0.25em 0.5em;">
                        {{ \App\Support\Bn::num($totalAlertCount) }}
                    </span>
                @endif
            </button>
            <div class="dropdown-menu dropdown-menu-end shadow-lg rounded-4 p-0 border-0 overflow-hidden" style="width: 330px;">
                <div class="p-3 bg-primary text-white d-flex align-items-center justify-content-between">
                    <div>
                        <h6 class="fw-bold mb-0 text-white">কাজ বাকি</h6>
                        <small class="text-white-50" style="font-size: 12px;">যেগুলো দেখা দরকার</small>
                    </div>
                    @if($totalAlertCount > 0)
                        <span class="badge bg-white text-primary fw-bold rounded-pill px-2 py-0.5">@bn($totalAlertCount)টি</span>
                    @endif
                </div>

                <div class="p-2" style="max-height: 70vh; overflow-y: auto">
                    {{-- 0. The counters --}}
                    @foreach($posNews->take(5) as $news)
                        <a href="{{ route('admin.pos.stalls.notice', $news) }}" class="dropdown-item d-flex align-items-start gap-2 p-2.5 rounded-3 mb-1 bg-light" data-pos-news>
                            <i class="fa-solid {{ \App\Models\AdminNotice::ICONS[$news->type] ?? 'fa-bell' }} text-primary mt-1" aria-hidden="true"></i>
                            <span class="text-wrap small"><span class="d-block fw-bold text-dark">{{ $news->message }}</span><span class="text-muted">{{ \App\Support\Bn::text($news->created_at->format('d/m h:i A')) }}</span></span>
                        </a>
                    @endforeach
                    @if($posNews->count() > 5)<a href="{{ route('admin.pos.stalls.index') }}#notices" class="dropdown-item text-center small fw-bold">কাউন্টারের সব খবর</a>@endif

                    {{-- 1. Pending Ecommerce Orders --}}
                    @if(($alerts['orders'] ?? 0) > 0 && $can('admin.ecommerce-orders'))
                        <a href="{{ route('admin.ecommerce-orders', ['status' => 'pending']) }}" class="dropdown-item d-flex align-items-center justify-content-between p-2.5 rounded-3 mb-1 bg-light">
                            <div class="d-flex align-items-center gap-2">
                                <div>
                                    <div class="fw-bold text-dark small">অর্ডার</div>
                                </div>
                            </div>
                            <span class="badge bg-warning-subtle text-warning-emphasis fw-bold rounded-pill px-2">{{ \App\Support\Bn::num($alerts['orders']) }}</span>
                        </a>
                    @endif

                    {{-- 2. Pending Registrations --}}
                    @if(($alerts['registrations'] ?? 0) > 0 && $can('admin.registrations.index'))
                        <a href="{{ route('admin.registrations.index', ['status' => 'pending']) }}" class="dropdown-item d-flex align-items-center justify-content-between p-2.5 rounded-3 mb-1 bg-light">
                            <div class="d-flex align-items-center gap-2">
                                <div>
                                    <div class="fw-bold text-dark small">নিবন্ধন</div>
                                </div>
                            </div>
                            <span class="badge bg-danger-subtle text-danger fw-bold rounded-pill px-2">{{ \App\Support\Bn::num($alerts['registrations']) }}</span>
                        </a>
                    @endif

                    {{-- 2.1 Author Profile Updates (Bio/Photo changes) --}}
                    @if(($alerts['author_updates'] ?? 0) > 0 && $can('admin.registrations.index'))
                        <a href="{{ route('admin.registrations.index', ['type' => 'author']) }}" class="dropdown-item d-flex align-items-center justify-content-between p-2.5 rounded-3 mb-1 bg-warning-subtle">
                            <div class="d-flex align-items-center gap-2">
                                <div>
                                    <div class="fw-bold text-dark small">লেখকের প্রোফাইল বদল</div>
                                </div>
                            </div>
                            <span class="badge bg-warning text-dark fw-bold rounded-pill px-2">{{ \App\Support\Bn::num($alerts['author_updates']) }}</span>
                        </a>
                    @endif

                    {{-- 3. Pending Blog Posts --}}
                    @if(($alerts['blogs'] ?? 0) > 0 && $can('admin.blog'))
                        <a href="{{ route('admin.blog', ['status' => 'pending']) }}" class="dropdown-item d-flex align-items-center justify-content-between p-2.5 rounded-3 mb-1 bg-light">
                            <div class="d-flex align-items-center gap-2">
                                <div>
                                    <div class="fw-bold text-dark small">ব্লগের লেখা</div>
                                </div>
                            </div>
                            <span class="badge bg-success-subtle text-success fw-bold rounded-pill px-2">{{ \App\Support\Bn::num($alerts['blogs']) }}</span>
                        </a>
                    @endif

                    {{-- 4. Pending Book Requests --}}
                    @if(($alerts['book_requests'] ?? 0) > 0 && $can('admin.book-requests.index'))
                        <a href="{{ route('admin.book-requests.index', ['status' => 'pending']) }}" class="dropdown-item d-flex align-items-center justify-content-between p-2.5 rounded-3 mb-1 bg-light">
                            <div class="d-flex align-items-center gap-2">
                                <div>
                                    <div class="fw-bold text-dark small">বইয়ের অনুরোধ</div>
                                </div>
                            </div>
                            <span class="badge bg-info-subtle text-info fw-bold rounded-pill px-2">{{ \App\Support\Bn::num($alerts['book_requests']) }}</span>
                        </a>
                    @endif

                    {{-- 5. Pending Author Submissions --}}
                    @if(($alerts['submissions'] ?? 0) > 0 && $can('admin.authors'))
                        <a href="{{ route('admin.authors') }}" class="dropdown-item d-flex align-items-center justify-content-between p-2.5 rounded-3 mb-1 bg-light">
                            <div class="d-flex align-items-center gap-2">
                                <div>
                                    <div class="fw-bold text-dark small">পাণ্ডুলিপি</div>
                                </div>
                            </div>
                            <span class="badge bg-secondary-subtle text-secondary fw-bold rounded-pill px-2">{{ \App\Support\Bn::num($alerts['submissions']) }}</span>
                        </a>
                    @endif

                    {{-- 6. Books on the site with something missing --}}
                    @foreach(['price' => ['দাম ছাড়া বই', 'দাম না দিলে অর্ডার হয় না', 'bg-danger-subtle text-danger'], 'info' => ['তথ্য কম থাকা বই', 'প্রচ্ছদ, লেখক, পরিচিতি, বিভাগ বা পৃষ্ঠাসংখ্যা নেই', 'bg-warning-subtle text-warning-emphasis']] as $gKey => [$gName, $gWhy, $gTone])
                        @if(($bookGaps[$gKey] ?? 0) > 0)
                        <a href="{{ route('admin.books', ['missing' => $gKey, 'is_active' => 1]) }}" class="dropdown-item d-flex align-items-center justify-content-between gap-2 p-2.5 rounded-3 mb-1 bg-light">
                            <div class="text-wrap">
                                <div class="fw-bold text-dark small">{{ $gName }}</div>
                                <div class="text-muted" style="font-size: 12px;">{{ $gWhy }}</div>
                            </div>
                            <span class="badge {{ $gTone }} fw-bold rounded-pill px-2">{{ \App\Support\Bn::num($bookGaps[$gKey]) }}</span>
                        </a>
                        @endif
                    @endforeach

                    @if($totalAlertCount === 0 && ! ($bookGaps['info'] ?? 0))
                        <div class="p-3 text-center text-muted">
                            
                            <div class="fw-bold small text-dark">এখন কোনো কাজ বাকি নেই</div>
                        </div>
                    @endif
                </div>

                {{-- filled by admin-order-alerts.js until this browser has answered --}}
                <div id="orderAlertSlot" class="adm-newsrow"></div>
            </div>
        </div>
        @endif

        {{-- Dynamic Theme Customizer Trigger --}}
        <button class="adm-iconbtn text-decoration-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#admThemeCustomizerDrawer" aria-controls="admThemeCustomizerDrawer" title="রঙ ও সাজ" aria-label="রঙ ও সাজ">
            <i class="fa-solid fa-palette text-primary"></i>
        </button>

        {{-- Dark / Light Mode Toggle --}}
        <button class="adm-iconbtn text-decoration-none" data-theme-toggle type="button" title="দিন বা রাতের রঙ" aria-label="দিন বা রাতের রঙ">
            <i class="fa-solid fa-moon"></i>
        </button>

        {{-- View site --}}
        <a href="{{ route('home') }}" target="_blank" rel="noopener" class="adm-iconbtn text-decoration-none d-none d-sm-grid" title="ওয়েবসাইট দেখুন" aria-label="ওয়েবসাইট দেখুন">
            <i class="fa-solid fa-globe"></i>
        </a>

        {{-- Profile Dropdown --}}
        <div class="dropdown">
            <button class="btn d-flex align-items-center gap-2 px-2" data-bs-toggle="dropdown" aria-expanded="false">
                @php
                    $meAvatarUrl = $me ? $me->avatar_url : null;
                    if ($meAvatarUrl && (str_contains($meAvatarUrl, 'ui-avatars.com') || str_starts_with($meAvatarUrl, 'data:image/svg'))) { $meAvatarUrl = null; }
                @endphp
                @if($meAvatarUrl)
                    <img src="{{ $meAvatarUrl }}" alt="{{ $me->name }}" width="34" height="34" decoding="async" class="rounded-circle object-fit-cover shadow-xs border border-2 border-primary" style="width: 34px; height: 34px;" onerror="this.outerHTML='<span class=&quot;adm-avatar shadow-xs&quot;>{{ $initial }}</span>'">
                @else
                    <span class="adm-avatar shadow-xs">{{ $initial }}</span>
                @endif
                <span class="text-start d-none d-lg-block lh-sm">
                    <span class="d-block fw-semibold small">{{ $me->name ?? 'Admin' }}</span>
                    <span class="d-block text-muted" style="font-size: 12px">
                        {{ ['admin' => 'প্রধান অ্যাডমিন', 'sub_admin' => 'কর্মকর্তা', 'seller' => 'সেলার'][$me->role ?? 'admin'] ?? ($me->role ?? 'Admin') }}
                    </span>
                </span>
                <i class="fa-solid fa-chevron-down text-muted small"></i>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-lg rounded-3 border-0 py-2" style="min-width: 230px;">
                <li class="px-3 py-2 border-bottom mb-1 bg-light rounded-top-3">
                    <div class="fw-bold small text-dark">{{ $me->name ?? 'Admin' }}</div>
                    <div class="text-muted text-truncate font-monospace" style="font-size: 12px">{{ $me->email ?? 'admin@ideaabd.com' }}</div>
                    @if(!empty($me->reg_data['designation']))
                        <div class="badge bg-primary-subtle text-primary mt-1" style="font-size: 12px">{{ $me->reg_data['designation'] }}</div>
                    @endif
                </li>
                
                @if (Route::has('admin.profile'))
                    <li>
                        <a class="dropdown-item py-1.5" href="{{ route('admin.profile') }}">
                            প্রোফাইল
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item py-1.5" href="{{ route('admin.profile') }}#security">
                            নিরাপত্তা
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item py-1.5" href="{{ route('admin.profile') }}#preferences">
                            পছন্দ
                        </a>
                    </li>
                    <li><hr class="dropdown-divider my-1"></li>
                @endif

                @if($me && $me->isAdmin())
                    <li><hr class="dropdown-divider my-1"></li>
                    <li class="dropdown-header text-uppercase small text-muted px-3" style="font-size: 12px;">অন্য ড্যাশবোর্ড</li>
                    <li><a class="dropdown-item py-1.5" href="{{ route('author.dashboard') }}">লেখক</a></li>
                    <li><a class="dropdown-item py-1.5" href="{{ route('publisher.dashboard') }}">প্রকাশক</a></li>
                    <li><a class="dropdown-item py-1.5" href="{{ route('subadmin.dashboard') }}">সেলার</a></li>
                    <li><a class="dropdown-item py-1.5" href="{{ route('my-account') }}">ক্রেতা</a></li>
                @endif

                <li><hr class="dropdown-divider my-1"></li>
                <li>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="dropdown-item py-1.5 text-danger fw-semibold">
                            লগআউট
                        </button>
                    </form>
                </li>
            </ul>
        </div>
    </div>
</header>
