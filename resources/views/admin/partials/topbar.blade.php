@php
    $me      = auth()->user();
    $pending = $adminPendingRegistrations ?? 0;
    $initial = mb_substr(trim($me->name ?? 'A'), 0, 1);
    $can = fn (string $route) => Route::has($route) && \App\Http\Middleware\RoleMiddleware::canOpen($me, $route);
@endphp

<header class="adm-top">
    <div class="d-flex align-items-center gap-2">
        <button class="adm-iconbtn" data-side-toggle type="button" aria-label="Toggle sidebar" title="Menu">
            <span class="adm-kinetic-bars" aria-hidden="true"><span></span><span></span><span></span></span>
        </button>
        @if(!request()->routeIs('admin.dashboard'))
            <button class="adm-iconbtn adm-topbar-back-btn d-inline-flex align-items-center justify-content-center" type="button" 
                    onclick="if(window.history.length > 1 && document.referrer && document.referrer.indexOf(window.location.host) !== -1){ window.history.back(); } else { window.location.href='{{ route('admin.dashboard') }}'; }" 
                    title="Back" 
                    aria-label="Back to Previous Page">
                <i class="fa-solid fa-arrow-left"></i>
            </button>
        @endif
    </div>

    {{-- Global catalog search with dynamic spotlight style --}}
    @if ($can('admin.books'))
    <form class="adm-search d-none d-md-block" action="{{ Route::has('admin.books') ? route('admin.books') : url('/admin') }}" method="GET" role="search" id="admGlobalSearchForm">
        <div class="adm-search__inner position-relative">
            <i class="fa-solid fa-magnifying-glass adm-search__icon"></i>
            <input type="search" name="search" class="adm-search__input"
                   placeholder="Search (Ctrl+K)" value="{{ request('search') }}" aria-label="Search" autocomplete="off">
            <span class="adm-search__kbd"><kbd>⌘K</kbd></span>
        </div>
    </form>
    @endif

    <div class="d-flex align-items-center gap-2 ms-auto">
        {{-- Quick Create Dropdown --}}
        <div class="dropdown">
            <button class="btn btn-primary btn-sm d-flex align-items-center gap-1 dropdown-toggle fw-semibold py-1.5 px-2.5" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="fa-solid fa-circle-plus"></i>
                <span class="d-none d-sm-inline">Add</span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                @php
                    $addTypes = array_filter(['books' => 'Book', 'ebooks' => 'Ebook', 'blog' => 'Post', 'webzines' => 'Webzine', 'authors' => 'Author', 'publishers' => 'Publisher'],
                        fn ($k) => \App\Http\Middleware\RoleMiddleware::canOpen($me, 'admin.content.create', ['type' => $k]), ARRAY_FILTER_USE_KEY);
                    $addOrders = array_filter(['admin.purchases.create', 'subadmin.bills.create'], $can);
                @endphp
                @if ($addTypes)
                <li><h6 class="dropdown-header text-uppercase small text-muted">Catalog</h6></li>
                @foreach ($addTypes as $k => $label)
                    <li><a class="dropdown-item" href="{{ route('admin.content.create', $k) }}">{{ $label }}</a></li>
                @endforeach
                @endif
                @if ($addTypes && $addOrders)<li><hr class="dropdown-divider"></li>@endif
                @if ($addOrders)
                <li><h6 class="dropdown-header text-uppercase small text-muted">Orders</h6></li>
                @if ($can('admin.purchases.create'))
                    <li><a class="dropdown-item" href="{{ route('admin.purchases.create') }}">Purchase</a></li>
                @endif
                @if ($can('subadmin.bills.create'))
                    <li><a class="dropdown-item text-danger fw-bold" href="{{ route('subadmin.bills.create') }}">Bill</a></li>
                @endif
                @endif
            </ul>
        </div>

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
            $totalAlertCount = $alerts['total_count'] ?? 0;
        @endphp

        <div class="dropdown">
            <button class="adm-iconbtn text-decoration-none border-0 bg-transparent position-relative" 
                    type="button" data-bs-toggle="dropdown" aria-expanded="false" 
                    title="{{ $totalAlertCount > 0 ? $totalAlertCount . ' pending items require action' : 'No new notifications' }}">
                <i class="fa-solid fa-bell {{ $totalAlertCount > 0 ? 'text-primary' : '' }}"></i>
                @if ($totalAlertCount > 0)
                    <span class="badge bg-danger rounded-pill position-absolute top-0 end-0 translate-middle-y" style="font-size: 0.65rem; padding: 0.25em 0.5em;">
                        {{ $totalAlertCount }}
                    </span>
                @endif
            </button>
            <div class="dropdown-menu dropdown-menu-end shadow-lg rounded-4 p-0 border-0 overflow-hidden" style="width: 330px;">
                <div class="p-3 bg-primary text-white d-flex align-items-center justify-content-between">
                    <div>
                        <h6 class="fw-bold mb-0 text-white">Alerts</h6>
                        <small class="text-white-50" style="font-size: 0.72rem;">Pending</small>
                    </div>
                    @if($totalAlertCount > 0)
                        <span class="badge bg-white text-primary fw-bold rounded-pill px-2 py-0.5">{{ $totalAlertCount }} Pending</span>
                    @endif
                </div>

                <div class="p-2">
                    {{-- 1. Pending Ecommerce Orders --}}
                    @if(($alerts['orders'] ?? 0) > 0 && $can('admin.ecommerce-orders'))
                        <a href="{{ route('admin.ecommerce-orders', ['status' => 'pending']) }}" class="dropdown-item d-flex align-items-center justify-content-between p-2.5 rounded-3 mb-1 bg-light">
                            <div class="d-flex align-items-center gap-2">
                                <div>
                                    <div class="fw-bold text-dark small">Orders</div>
                                </div>
                            </div>
                            <span class="badge bg-warning-subtle text-warning-emphasis fw-bold rounded-pill px-2">{{ $alerts['orders'] }}</span>
                        </a>
                    @endif

                    {{-- 2. Pending Registrations --}}
                    @if(($alerts['registrations'] ?? 0) > 0 && $can('admin.registrations.index'))
                        <a href="{{ route('admin.registrations.index', ['status' => 'pending']) }}" class="dropdown-item d-flex align-items-center justify-content-between p-2.5 rounded-3 mb-1 bg-light">
                            <div class="d-flex align-items-center gap-2">
                                <div>
                                    <div class="fw-bold text-dark small">Registrations</div>
                                </div>
                            </div>
                            <span class="badge bg-danger-subtle text-danger fw-bold rounded-pill px-2">{{ $alerts['registrations'] }}</span>
                        </a>
                    @endif

                    {{-- 2.1 Author Profile Updates (Bio/Photo changes) --}}
                    @if(($alerts['author_updates'] ?? 0) > 0 && $can('admin.registrations.index'))
                        <a href="{{ route('admin.registrations.index', ['type' => 'author']) }}" class="dropdown-item d-flex align-items-center justify-content-between p-2.5 rounded-3 mb-1 bg-warning-subtle">
                            <div class="d-flex align-items-center gap-2">
                                <div>
                                    <div class="fw-bold text-dark small">Profiles</div>
                                </div>
                            </div>
                            <span class="badge bg-warning text-dark fw-bold rounded-pill px-2">{{ $alerts['author_updates'] }}</span>
                        </a>
                    @endif

                    {{-- 3. Pending Blog Posts --}}
                    @if(($alerts['blogs'] ?? 0) > 0 && $can('admin.blog'))
                        <a href="{{ route('admin.blog', ['status' => 'pending']) }}" class="dropdown-item d-flex align-items-center justify-content-between p-2.5 rounded-3 mb-1 bg-light">
                            <div class="d-flex align-items-center gap-2">
                                <div>
                                    <div class="fw-bold text-dark small">Posts</div>
                                </div>
                            </div>
                            <span class="badge bg-success-subtle text-success fw-bold rounded-pill px-2">{{ $alerts['blogs'] }}</span>
                        </a>
                    @endif

                    {{-- 4. Pending Book Requests --}}
                    @if(($alerts['book_requests'] ?? 0) > 0 && $can('admin.book-requests.index'))
                        <a href="{{ route('admin.book-requests.index', ['status' => 'pending']) }}" class="dropdown-item d-flex align-items-center justify-content-between p-2.5 rounded-3 mb-1 bg-light">
                            <div class="d-flex align-items-center gap-2">
                                <div>
                                    <div class="fw-bold text-dark small">Requests</div>
                                </div>
                            </div>
                            <span class="badge bg-info-subtle text-info fw-bold rounded-pill px-2">{{ $alerts['book_requests'] }}</span>
                        </a>
                    @endif

                    {{-- 5. Pending Author Submissions --}}
                    @if(($alerts['submissions'] ?? 0) > 0 && $can('admin.authors'))
                        <a href="{{ route('admin.authors') }}" class="dropdown-item d-flex align-items-center justify-content-between p-2.5 rounded-3 mb-1 bg-light">
                            <div class="d-flex align-items-center gap-2">
                                <div>
                                    <div class="fw-bold text-dark small">Submissions</div>
                                </div>
                            </div>
                            <span class="badge bg-secondary-subtle text-secondary fw-bold rounded-pill px-2">{{ $alerts['submissions'] }}</span>
                        </a>
                    @endif

                    @if($totalAlertCount === 0)
                        <div class="p-3 text-center text-muted">
                            
                            <div class="fw-bold small text-dark">Clear</div>
                        </div>
                    @endif
                </div>

                <div class="p-2 border-top bg-light text-center">
                    <a href="{{ route('admin.dashboard') }}" class="small fw-semibold text-primary text-decoration-none">
                        Dashboard
                    </a>
                </div>
            </div>
        </div>

        {{-- Dynamic Theme Customizer Trigger --}}
        <button class="adm-iconbtn text-decoration-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#admThemeCustomizerDrawer" aria-controls="admThemeCustomizerDrawer" title="Theme">
            <i class="fa-solid fa-palette text-primary"></i>
        </button>

        {{-- Dark / Light Mode Toggle --}}
        <button class="adm-iconbtn text-decoration-none" data-theme-toggle type="button" title="Mode">
            <i class="fa-solid fa-moon"></i>
        </button>

        {{-- View site --}}
        <a href="{{ route('home') }}" target="_blank" rel="noopener" class="adm-iconbtn text-decoration-none d-none d-sm-grid" title="Website">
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
                    <span class="d-block text-muted" style="font-size:.72rem">
                        {{ ['admin' => 'Administrator', 'sub_admin' => 'Sub-Admin', 'seller' => 'Seller'][$me->role ?? 'admin'] ?? ($me->role ?? 'Admin') }}
                    </span>
                </span>
                <i class="fa-solid fa-chevron-down text-muted small"></i>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-lg rounded-3 border-0 py-2" style="min-width: 230px;">
                <li class="px-3 py-2 border-bottom mb-1 bg-light rounded-top-3">
                    <div class="fw-bold small text-dark">{{ $me->name ?? 'Admin' }}</div>
                    <div class="text-muted text-truncate font-monospace" style="font-size:.72rem">{{ $me->email ?? 'admin@ideaabd.com' }}</div>
                    @if(!empty($me->reg_data['designation']))
                        <div class="badge bg-primary-subtle text-primary mt-1" style="font-size:.65rem">{{ $me->reg_data['designation'] }}</div>
                    @endif
                </li>
                
                @if (Route::has('admin.profile'))
                    <li>
                        <a class="dropdown-item py-1.5" href="{{ route('admin.profile') }}">
                            Profile
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item py-1.5" href="{{ route('admin.profile') }}#security">
                            Security
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item py-1.5" href="{{ route('admin.profile') }}#preferences">
                            Preferences
                        </a>
                    </li>
                    <li><hr class="dropdown-divider my-1"></li>
                @endif

                @if ($can('admin.roles.index'))
                    <li><a class="dropdown-item py-1.5" href="{{ route('admin.roles.index') }}">Roles</a></li>
                @endif
                @if ($can('admin.users'))
                    <li><a class="dropdown-item py-1.5" href="{{ route('admin.users') }}">Users</a></li>
                @endif

                @if($me && $me->isAdmin())
                    <li><hr class="dropdown-divider my-1"></li>
                    <li class="dropdown-header text-uppercase small text-muted px-3" style="font-size: 10px;">Portals</li>
                    <li><a class="dropdown-item py-1.5 text-success fw-semibold" href="{{ route('author.dashboard') }}">Author</a></li>
                    <li><a class="dropdown-item py-1.5 text-primary fw-semibold" href="{{ route('publisher.dashboard') }}">Publisher</a></li>
                    <li><a class="dropdown-item py-1.5 text-warning fw-semibold" href="{{ route('subadmin.dashboard') }}">Seller</a></li>
                    <li><a class="dropdown-item py-1.5 text-dark fw-semibold" href="{{ route('my-account') }}">Buyer</a></li>
                @endif

                <li><hr class="dropdown-divider my-1"></li>
                <li><a class="dropdown-item py-1.5" href="{{ route('home') }}" target="_blank" rel="noopener">Website</a></li>
                <li><hr class="dropdown-divider my-1"></li>
                <li>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="dropdown-item py-1.5 text-danger fw-semibold">
                            Logout
                        </button>
                    </form>
                </li>
            </ul>
        </div>
    </div>
</header>
