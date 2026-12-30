@extends('layouts.admin')

@section('title', 'ভূমিকা ও অনুমতি')
@section('heading', 'ভূমিকা ও অনুমতি')

@section('breadcrumb')
    <li class="breadcrumb-item active">ভূমিকা ও অনুমতি</li>
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin-roles.css') }}?v={{ @filemtime(public_path('css/admin-roles.css')) }}">
@endpush

@section('actions')
    <button type="button" class="iam-btn primary" onclick="iamRoleForm(null)">নতুন ভূমিকা</button>
@endsection

@section('content')
@php
    $rolesC = collect($roles);
    $modCfg = \App\Models\AdminPermission::MODULE_CONFIG;
    $modShort = ['dashboard' => 'ড্যাশবোর্ড', 'catalog' => 'ক্যাটালগ', 'sales' => 'বিক্রি', 'accounting' => 'হিসাব', 'staff' => 'কর্মী', 'editorial' => 'সম্পাদনা', 'marketing' => 'প্রচার', 'support' => 'সহায়তা', 'ebooks' => 'ই-বুক', 'security' => 'নিরাপত্তা', 'system' => 'সিস্টেম'];
    $payload = [
        'roles' => $rolesC->map(fn ($r) => [
            'id' => $r->id, 'slug' => $r->slug, 'name' => \App\Support\Bn::name($r->name), 'department' => \App\Support\Bn::name($r->department),
            'description' => $r->description, 'color' => $r->badge_color ?: '#2563eb',
            'icon' => $r->icon ?: 'fa-solid fa-user-shield', 'system' => (bool) $r->is_system,
        ])->values(),
        'modules' => $permissions->map(fn ($perms, $key) => [
            'key' => $key,
            'title' => $modShort[$key] ?? ($modCfg[$key]['title'] ?? ucfirst($key)),
            'icon' => $modCfg[$key]['icon'] ?? 'fa-solid fa-folder',
            'color' => $modCfg[$key]['color'] ?? '#2563eb',
            'perms' => $perms->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'key' => $p->key, 'description' => $p->description])->values(),
        ])->values(),
        'matrix' => (object) $rolePermissions,
        'urls' => [
            'save'      => route('admin.roles.update'),
            'roleStore' => route('admin.roles.store'),
            'roleBase'  => url('/admin/roles'),
            'staffBase' => url('/admin/staff-iam'),
        ],
    ];
    $depts = ['Digital Marketing', 'Content & Editorial', 'Technical & IT', 'Operations & Support', 'Executive'];
    $templates = [
        ['ডিজিটাল মার্কেটার', 'Digital Marketing', '#0284c7', 'fa-solid fa-bullhorn', 'বিজ্ঞাপন, এসইও ও সোশ্যাল মিডিয়া দেখেন।'],
        ['প্রধান সম্পাদক', 'Content & Editorial', '#ca8a04', 'fa-solid fa-feather-pointed', 'পাণ্ডুলিপি সম্পাদনা, ব্লগ ও বইয়ের লেখা অনুমোদন।'],
        ['আইটি অ্যাডমিন', 'Technical & IT', '#16a34a', 'fa-solid fa-laptop-code', 'সাইট, ব্যাকআপ ও সার্ভার সেটিংস দেখেন।'],
        ['হিসাব কর্মকর্তা', 'Operations & Support', '#7c3aed', 'fa-solid fa-money-check-dollar', 'ভাউচার, পেমেন্ট ও হিসাবের রিপোর্ট দেখেন।'],
        ['সহায়তা কর্মী', 'Operations & Support', '#ea580c', 'fa-solid fa-headset', 'ক্রেতার কল, বার্তা ও অভিযোগের উত্তর দেন।'],
    ];
    $kpis = [
        ['ভূমিকা', $stats['total_roles'], \App\Support\Bn::text($stats['custom_roles']) . 'টি নিজের বানানো', '#2563eb'],
        ['অনুমতি', $stats['total_permissions'], \App\Support\Bn::text($permissions->count()) . 'টি বিভাগে', '#0891b2'],
        ['কর্মী', $stats['total_staff'], \App\Support\Bn::text($stats['active_staff']) . ' জন চালু' . ($stats['suspended_staff'] > 0 ? ' · ' . \App\Support\Bn::text($stats['suspended_staff']) . ' জন বন্ধ' : ''), '#16a34a'],
        ['আলাদা অনুমতি', $stats['direct_overrides'], 'জন কর্মীর নিজস্ব অনুমতি আছে', '#d97706'],
    ];
@endphp

<div id="iamRoot" class="d-flex flex-column gap-4">

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show rounded-4 mb-0"><i class="fa-solid fa-circle-check me-2"></i>{{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="বন্ধ করুন"></button></div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show rounded-4 mb-0"><i class="fa-solid fa-triangle-exclamation me-2"></i>{{ session('error') }}<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="বন্ধ করুন"></button></div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger rounded-4 mb-0"><ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    <script type="application/json" id="iamData">{!! json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>

    {{-- KPIs --}}
    <div class="iam-kpis">
        @foreach($kpis as [$label, $num, $sub, $color])
            <div class="iam-kpi" style="--c: {{ $color }}">
                <div class="l">{{ $label }}</div>
                <div class="n">{{ \App\Support\Bn::text(number_format($num)) }}</div>
                <div class="s">{{ $sub }}</div>
            </div>
        @endforeach
    </div>

    <div class="iam-card">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 p-3 border-bottom" style="border-color: var(--iam-line) !important">
            <ul class="nav iam-tabs" role="tablist">
                <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#iamAccess" type="button"><i class="fa-solid fa-key"></i> প্রবেশাধিকার</button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#iamRoles" type="button"><i class="fa-solid fa-users-gear"></i> ভূমিকা <span class="badge bg-primary rounded-pill">{{ \App\Support\Bn::text($rolesC->count()) }}</span></button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#staffTabPane" type="button"><i class="fa-solid fa-user-shield"></i> কর্মী <span class="badge bg-success rounded-pill">{{ $stats['total_staff'] }}</span></button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#iamAudit" type="button"><i class="fa-solid fa-clock-rotate-left"></i> কাজের খাতা</button></li>
            </ul>
        </div>

        <div class="tab-content p-3 p-md-4">

            {{-- ===== ACCESS ===== --}}
            <div class="tab-pane fade show active" id="iamAccess">
                @if($permissions->isEmpty())
                    <div class="iam-empty"><i class="fa-solid fa-database fs-2 mb-2 d-block"></i>কোনো অনুমতি নেই। আগে অনুমতির সিডার চালান।</div>
                @else
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                        <div class="position-relative">
                            <i class="fa-solid fa-magnifying-glass position-absolute" style="left:11px;top:11px;font-size:12px;color:var(--iam-muted)"></i>
                            <input type="search" id="iamSearch" class="iam-input" style="padding-left:32px;min-width:240px" placeholder="অনুমতি খুঁজুন" autocomplete="off">
                        </div>
                        <span class="iam-seg-btns">
                            <button type="button" class="iam-btn active" data-act="mode" data-mode="all">সব</button>
                            <button type="button" class="iam-btn" data-act="mode" data-mode="on">চালু</button>
                            <button type="button" class="iam-btn" data-act="mode" data-mode="off">বন্ধ</button>
                        </span>
                        <span class="iam-seg-btns ms-auto">
                            <button type="button" class="iam-btn active" data-act="view" data-view="editor"><i class="fa-solid fa-sliders"></i> সম্পাদক</button>
                            <button type="button" class="iam-btn" data-act="view" data-view="matrix"><i class="fa-solid fa-table-cells"></i> পাশাপাশি দেখুন</button>
                        </span>
                    </div>

                    <div id="iamEditorWrap" class="iam-layout">
                        <div>
                            <input type="search" id="iamRoleSearch" class="iam-input w-100 mb-2" placeholder="ভূমিকা খুঁজুন" autocomplete="off">
                            <div class="iam-rail" id="iamRail"></div>
                        </div>
                        <div id="iamEditor"></div>
                    </div>
                    <div id="iamMatrix" hidden></div>

                    <div class="iam-save" id="iamSave">
                        <b><span id="iamDirtyN">0</span> সংরক্ষণ বাকি <span id="iamDirtyS">টি বদল</span></b>
                        <button type="button" class="iam-btn sm" data-act="discard">বাদ দিন</button>
                        <button type="button" class="iam-btn sm primary" data-act="save">সংরক্ষণ</button>
                    </div>
                @endif
            </div>

            {{-- ===== ROLES ===== --}}
            <div class="tab-pane fade" id="iamRoles">
                <div class="row g-3">
                    @foreach($rolesC as $r)
                        @php
                            $count = $r->slug === 'admin' ? $permissions->flatten()->count() : count($rolePermissions[$r->slug] ?? []);
                            $rjson = ['id' => $r->id, 'name' => $r->name, 'department' => $r->department, 'color' => $r->badge_color ?: '#2563eb', 'icon' => $r->icon ?: 'fa-solid fa-user-shield', 'description' => $r->description];
                        @endphp
                        <div class="col-12 col-md-6 col-xl-4">
                            <div class="iam-card iam-rcard" style="--c: {{ $r->badge_color }}">
                                <div class="d-flex align-items-center gap-3">
                                    <span class="iam-role-ico lg" style="background: {{ $r->badge_color }}"><i class="{{ $r->icon }}"></i></span>
                                    <div class="flex-grow-1" style="min-width:0">
                                        <h6 class="fw-bold mb-0 text-truncate">{{ \App\Support\Bn::name($r->name) }}</h6>
                                        <small class="iam-muted">{{ \App\Support\Bn::name($r->department) }}</small>
                                    </div>
                                    <span class="iam-tag">{{ $r->is_system ? 'সিস্টেম' : 'নিজের মতো' }}</span>
                                </div>
                                <p class="iam-muted small mb-0" style="min-height:36px">{{ $r->description ?: 'No description.' }}</p>
                                <div class="d-flex gap-4 small">
                                    <div><span class="iam-muted d-block">কর্মী</span><b class="fs-6">{{ \App\Support\Bn::text($r->getUsersCount()) }}</b></div>
                                    <div><span class="iam-muted d-block">অনুমতি</span><b class="fs-6">{{ \App\Support\Bn::text($count) }}</b></div>
                                    <code class="ms-auto align-self-end">{{ $r->slug }}</code>
                                </div>
                                <div class="d-flex gap-2 pt-2 border-top" style="border-color: var(--iam-line) !important">
                                    @if(!$r->is_system)
                                        <button type="button" class="iam-btn sm" data-role-edit="{{ json_encode($rjson) }}">সম্পাদনা</button>
                                    @endif
                                    <button type="button" class="iam-btn sm" data-role-clone="{{ json_encode(['id' => $r->id, 'name' => $r->name]) }}"><i class="fa-solid fa-copy"></i> নকল করুন</button>
                                    @if(!$r->is_system)
                                        <form action="{{ route('admin.roles.destroy', $r->id) }}" method="POST" class="ms-auto"
                                              data-confirm="“{{ \App\Support\Bn::name($r->name) }}” ভূমিকা মুছবেন? যেসব কর্মীর এই ভূমিকা আছে তাঁদের অনুমতি চলে যাবে।" data-confirm-title="ভূমিকা মুছুন" data-confirm-icon="warning" data-confirm-btn="Yes, delete" data-cancel-btn="Cancel">
                                            @csrf @method('DELETE')
                                            <button class="iam-btn sm danger icon" title="মুছুন"><i class="fa-solid fa-trash-can"></i></button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- ===== STAFF ===== --}}
            <div class="tab-pane fade" id="staffTabPane">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <form action="{{ route('admin.roles.index') }}" method="GET" id="iamStaffFilters" class="d-flex flex-wrap gap-2">
                        <input type="search" name="search" class="iam-input" style="min-width:240px" value="{{ request('search') }}" placeholder="নাম, ই-মেইল বা ফোন" autocomplete="off">
                        <select name="role" class="iam-select">
                            <option value="">সব ভূমিকা</option>
                            @foreach($rolesC as $rf)<option value="{{ $rf->slug }}" @selected(request('role') === $rf->slug)>{{ \App\Support\Bn::name($rf->name) }}</option>@endforeach
                        </select>
                        <select name="status" class="iam-select">
                            <option value="">সব অবস্থা</option>
                            <option value="active" @selected(request('status') === 'active')>চালু</option>
                            <option value="inactive" @selected(request('status') === 'inactive')>স্থগিত</option>
                        </select>
                        @if(request()->hasAny(['search', 'role', 'status']))
                            <a href="{{ route('admin.roles.index') }}#staffTabPane" class="iam-btn"><i class="fa-solid fa-rotate-left"></i> মুছে দিন</a>
                        @endif
                    </form>
                    <div class="d-flex gap-2">
                        <a href="{{ route('admin.users') }}" class="iam-btn"><i class="fa-solid fa-user-gear"></i> পদোন্নতি</a>
                        <a href="{{ route('admin.sub-admins.create') }}" class="iam-btn primary"><i class="fa-solid fa-user-plus"></i> নিয়োগ</a>
                    </div>
                </div>

                @if($staffUsers->isEmpty())
                    <div class="iam-empty"><i class="fa-solid fa-users-slash fs-2 mb-2 d-block"></i>কোনো কর্মী পাওয়া যায়নি।</div>
                @else
                    <div class="table-responsive">
                        <table class="iam-table staff">
                            <thead><tr><th>কর্মী</th><th>ভূমিকা</th><th>প্রবেশাধিকার</th><th class="text-center">অবস্থা</th><th class="text-end">কাজ</th></tr></thead>
                            <tbody>
                            @foreach($staffUsers as $u)
                                @php
                                    $grants = $u->directPermissions->where('pivot.is_granted', 1)->count();
                                    $denies = $u->directPermissions->where('pivot.is_granted', 0)->count();
                                @endphp
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="iam-avatar">{{ strtoupper(mb_substr($u->name, 0, 1)) }}</div>
                                            <div><b>{{ $u->name }}</b><div class="iam-muted" style="font-size:12px">{{ $u->email }}@if($u->phone) · {{ $u->phone }}@endif</div></div>
                                        </div>
                                    </td>
                                    <td>
                                        @if($u->customRole)
                                            <span class="iam-chip" style="background: {{ $u->customRole->badge_color }}"><i class="{{ $u->customRole->icon }}"></i> {{ $u->customRole->name }}</span>
                                        @else
                                            <span class="iam-chip-s mute">{{ $u->getRoleDisplayName() }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if($grants || $denies)
                                            @if($grants)<span class="iam-chip-s ok">+{{ $grants }} দেওয়া</span>@endif
                                            @if($denies)<span class="iam-chip-s bad">−{{ $denies }} বন্ধ</span>@endif
                                        @else
                                            <span class="iam-muted small">ভূমিকা অনুযায়ী</span>
                                        @endif
                                    </td>
                                    <td class="text-center"><span class="iam-chip-s {{ $u->is_active ? 'ok' : 'bad' }}">{{ $u->is_active ? 'চালু' : 'স্থগিত' }}</span></td>
                                    <td class="text-end">
                                        <div class="d-inline-flex gap-1">
                                            <button type="button" class="iam-btn sm" data-staff-inspect="{{ json_encode(['id' => $u->id, 'name' => $u->name]) }}"><i class="fa-solid fa-user-gear"></i> আলাদা করে</button>
                                            <button type="button" class="iam-btn sm icon" title="ভূমিকা ও আইপি" data-staff-edit="{{ json_encode(['id' => $u->id, 'name' => $u->name, 'role' => $u->custom_role_id, 'ip' => $u->ip_whitelist]) }}"><i class="fa-solid fa-sliders"></i></button>
                                            <form action="{{ route('admin.staff.toggle-status', $u->id) }}" method="POST" data-confirm="{{ $u->is_active ? 'স্থগিত করুন' : 'চালু করুন' }} {{ $u->name }}?" data-confirm-title="অবস্থা বদলান" data-confirm-btn="Yes" data-cancel-btn="Cancel">@csrf
                                                <button class="iam-btn sm icon" title="{{ $u->is_active ? 'স্থগিত করুন' : 'চালু করুন' }}"><i class="fa-solid {{ $u->is_active ? 'fa-user-lock' : 'fa-user-check' }}"></i></button>
                                            </form>
                                            <form action="{{ route('admin.staff.terminate-sessions', $u->id) }}" method="POST" data-confirm="Sign {{ $u->name }} out of every device?" data-confirm-title="সব জায়গা থেকে লগআউট" data-confirm-btn="Yes, sign out" data-cancel-btn="Cancel">@csrf
                                                <button class="iam-btn sm danger icon" title="সব জায়গা থেকে লগআউট"><i class="fa-solid fa-right-from-bracket"></i></button>
                                            </form>
                                            <form action="{{ route('admin.users.revoke-role', $u->id) }}" method="POST" data-confirm="Remove {{ $u->name }}'s staff role and make them a regular customer?" data-confirm-title="ভূমিকা তুলে নিন" data-confirm-icon="warning" data-confirm-btn="Yes, revoke" data-cancel-btn="Cancel">@csrf
                                                <button class="iam-btn sm danger icon" title="ভূমিকা তুলে নিন"><i class="fa-solid fa-user-xmark"></i></button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="d-flex justify-content-end mt-3">{{ $staffUsers->links() }}</div>
                @endif
            </div>

            {{-- ===== AUDIT ===== --}}
            <div class="tab-pane fade" id="iamAudit">
                <div class="d-flex justify-content-end mb-3"><a href="{{ route('admin.activity-logs') }}" class="iam-btn"><i class="fa-solid fa-list"></i> সব কাজের খাতা</a></div>
                <div class="table-responsive">
                    <table class="iam-table staff">
                        <thead><tr><th>কখন</th><th>এডমিন</th><th>কাজ</th><th>বিস্তারিত</th><th class="text-end">আইপি</th></tr></thead>
                        <tbody>
                        @forelse($recentLogs as $log)
                            <tr>
                                <td class="text-nowrap">{{ \App\Support\Bn::text($log->created_at ? $log->created_at->format('d M Y, h:i A') : '—') }}<div class="iam-muted" style="font-size: 12px">{{ \App\Support\Bn::text($log->created_at ? $log->created_at->locale('bn')->diffForHumans() : '') }}</div></td>
                                <td><b>{{ $log->user?->name ?? 'সিস্টেম' }}</b><div class="iam-muted" style="font-size: 12px">{{ $log->user?->email }}</div></td>
                                <td><span class="iam-chip-s mute">{{ $log->action_type }}</span></td>
                                <td>{{ $log->description }}</td>
                                <td class="text-end iam-muted" style="font-size:12px">{{ $log->ip_address ?: '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><div class="iam-empty">সম্প্রতি কোনো কাজ নেই।</div></td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    {{-- ===== Modals ===== --}}
    <div class="modal fade" id="iamRoleModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content rounded-4 shadow-lg">
            <div class="modal-header"><h6 class="modal-title fw-bold"><span>নতুন ভূমিকা</span></h6><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button></div>
            <form method="POST" action="{{ route('admin.roles.store') }}">
                @csrf
                <input type="hidden" name="_method" value="PUT" disabled>
                <div class="modal-body">
                    <div class="mb-3" data-when="create">
                        <div class="small fw-bold mb-2 iam-muted">তৈরি নমুনা থেকে শুরু</div>
                        <div class="d-flex flex-wrap gap-2">
                            @foreach($templates as [$tn, $td, $tc, $ti, $tdesc])
                                <button type="button" class="iam-btn sm" data-tpl="{{ json_encode(['name' => $tn, 'dept' => $td, 'color' => $tc, 'icon' => $ti, 'desc' => $tdesc]) }}"><i class="{{ $ti }}" style="color: {{ $tc }}"></i> {{ $tn }}</button>
                            @endforeach
                        </div>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-7"><label class="form-label small fw-bold">নাম</label><input type="text" name="name" class="form-control" required maxlength="100"></div>
                        <div class="col-md-5"><label class="form-label small fw-bold">বিভাগ</label>
                            <select name="department" class="form-select" required>@foreach($depts as $d)<option value="{{ $d }}">{{ \App\Support\Bn::name($d) }}</option>@endforeach</select></div>
                        <div class="col-md-6"><label class="form-label small fw-bold">পাতার ঠিকানা (slug) <span class="iam-muted fw-normal">(না দিলেও চলে)</span></label><input type="text" name="slug" class="form-control font-monospace" maxlength="60" placeholder="marketing_lead"></div>
                        <div class="col-md-3"><label class="form-label small fw-bold">রঙ</label><input type="color" name="badge_color" class="form-control form-control-color w-100" value="#2563eb"></div>
                        <div class="col-md-3"><label class="form-label small fw-bold">আইকন</label><input type="text" name="icon" class="form-control" value="fa-solid fa-user-shield" maxlength="60"></div>
                        <div class="col-12"><label class="form-label small fw-bold">বিবরণ</label><textarea name="description" class="form-control" rows="2" maxlength="500"></textarea></div>
                    </div>
                </div>
                <div class="modal-footer"><button type="button" class="iam-btn" data-bs-dismiss="modal">বাতিল</button><button class="iam-btn primary">সংরক্ষণ</button></div>
            </form>
        </div></div>
    </div>

    <div class="modal fade" id="iamCloneModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered"><div class="modal-content rounded-4 shadow-lg">
            <div class="modal-header"><h6 class="modal-title fw-bold">নকল করুন <span class="iam-clone-from"></span></h6><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button></div>
            <form method="POST" action="">
                @csrf
                <div class="modal-body"><p class="iam-muted small">একই অনুমতি নিয়ে নতুন ভূমিকা তৈরি হবে।</p>
                    <label class="form-label small fw-bold">নতুন নাম</label><input type="text" name="new_name" class="form-control" required maxlength="100"></div>
                <div class="modal-footer"><button type="button" class="iam-btn" data-bs-dismiss="modal">বাতিল</button><button class="iam-btn primary">নকল করুন</button></div>
            </form>
        </div></div>
    </div>

    <div class="modal fade" id="iamStaffModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered"><div class="modal-content rounded-4 shadow-lg">
            <div class="modal-header"><h6 class="modal-title fw-bold"><span class="iam-staff-name"></span></h6><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button></div>
            <form method="POST" action="">
                @csrf
                <div class="modal-body">
                    <label class="form-label small fw-bold">ভূমিকা</label>
                    <select name="custom_role_id" class="form-select mb-3">
                        <option value="">সাধারণ ভূমিকা</option>
                        @foreach($rolesC as $ra)@if($ra->slug !== 'admin')<option value="{{ $ra->id }}">{{ \App\Support\Bn::name($ra->name) }} ({{ \App\Support\Bn::name($ra->department) }})</option>@endif @endforeach
                    </select>
                    <label class="form-label small fw-bold">অনুমোদিত আইপি</label>
                    <input type="text" name="ip_whitelist" class="form-control font-monospace" placeholder="103.145.23.10, 192.168.1.1">
                    <div class="iam-muted small mt-1">কমা দিয়ে লিখুন। খালি রাখলে সব আইপি চলবে।</div>
                </div>
                <div class="modal-footer"><button type="button" class="iam-btn" data-bs-dismiss="modal">বাতিল</button><button class="iam-btn primary">সংরক্ষণ</button></div>
            </form>
        </div></div>
    </div>

    <div class="modal fade" id="iamInspector" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable"><div class="modal-content rounded-4 shadow-lg">
            <div class="modal-header"><div><h6 class="modal-title fw-bold mb-0">আলাদা · <span class="iam-insp-name"></span></h6><small class="iam-muted iam-insp-sub"></small></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button></div>
            <form method="POST" action="">
                @csrf
                <div class="modal-body">
                    <div id="iamInspLoader" class="text-center py-5"><div class="spinner-border text-primary"></div></div>
                    <div id="iamInspBody" hidden>
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                            <div class="small iam-muted">সাধারণত ভূমিকা অনুযায়ী · <b class="text-success">দিন</b> অনুমতি দেয় · <b class="text-danger">বন্ধ</b> বন্ধ করে।</div>
                            <input type="search" id="iamInspSearch" class="iam-input" placeholder="অনুমতি খুঁজুন">
                        </div>
                        <div class="iam-insp-list d-flex flex-column gap-3"></div>
                    </div>
                </div>
                <div class="modal-footer"><button type="button" class="iam-btn" data-bs-dismiss="modal">বাতিল</button><button class="iam-btn primary">সংরক্ষণ</button></div>
            </form>
        </div></div>
    </div>
</div>
@endsection

@push('scripts')
    <script src="{{ asset('js/admin-roles.js') }}?v={{ @filemtime(public_path('js/admin-roles.js')) }}" defer></script>
@endpush
