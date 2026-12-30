@extends('layouts.admin')

@section('title', 'নিরাপত্তা')
@section('heading', 'নিরাপত্তা')

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.users') }}">ব্যবহারকারী</a></li>
    <li class="breadcrumb-item active">নিরাপত্তা</li>
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin-security.css') }}?v={{ @filemtime(public_path('css/admin-security.css')) }}">
@endpush

@section('actions')
    <button type="button" class="sec-btn danger" data-bs-toggle="modal" data-bs-target="#manualBlockIpModal"><i class="fa-solid fa-ban"></i> আইপি বন্ধ করুন</button>
    <button type="button" class="sec-btn" data-bs-toggle="modal" data-bs-target="#forceLogoutModal"><i class="fa-solid fa-right-from-bracket"></i> সব জায়গা থেকে লগআউট</button>
    <button type="button" class="sec-btn" data-bs-toggle="modal" data-bs-target="#quickOtpModal"><i class="fa-solid fa-shield-halved"></i> একবারের পাসওয়ার্ড</button>
    <button type="button" class="sec-btn primary" onclick="openAutoPasswordModal()"><i class="fa-solid fa-key"></i> পাসওয়ার্ড বানান</button>
@endsection

@section('content')
@php
    $circ = 2 * M_PI * 54;
    $threatTotal = max(1, array_sum($threats));
    $tabs = [
        'requests' => ['label' => 'পাসওয়ার্ডের আবেদন', 'icon' => 'fa-key', 'badge' => $stats['pending_requests']],
        'ips'      => ['label' => 'আইপি ঠিকানা', 'icon' => 'fa-network-wired', 'badge' => $stats['total_blocked_ips']],
        'issues'   => ['label' => 'সন্দেহজনক', 'icon' => 'fa-triangle-exclamation', 'badge' => $stats['security_issues']],
        'activity' => ['label' => 'কাজ', 'icon' => 'fa-clock-rotate-left', 'badge' => 0],
    ];
    $activeTab = $tab === 'blocked' ? 'ips' : $tab;
    $iconFor = fn ($t) => match (true) {
        str_contains($t, 'unblock') => ['fa-lock-open', 'ok'],
        str_contains($t, 'block') => ['fa-ban', 'danger'],
        in_array($t, ['terminate_sessions', 'force_logout'], true) => ['fa-right-from-bracket', 'warn'],
        default => ['fa-key', ''],
    };
    $gradeLabel = ['strong' => 'সুরক্ষা ভালো', 'fair' => 'সুরক্ষা মোটামুটি', 'weak' => 'ঝুঁকি আছে'];
@endphp

<div class="sec d-flex flex-column gap-4" id="secRoot" data-live-url="{{ route('admin.users.security.live-stats') }}">

    {{-- Flash --}}
    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show rounded-4 mb-0" role="alert"><i class="fa-solid fa-circle-check me-2"></i>{{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="বন্ধ করুন"></button></div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show rounded-4 mb-0" role="alert"><i class="fa-solid fa-triangle-exclamation me-2"></i>{{ session('error') }}<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="বন্ধ করুন"></button></div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger rounded-4 mb-0"><ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    {{-- One-time secrets --}}
    @if(session('success_generated_password'))
        @php $pData = session('success_generated_password'); @endphp
        <div class="sec-secret">
            <div>
                <div class="fw-bold mb-1"><i class="fa-solid fa-shield-halved me-1 text-success"></i> নতুন পাসওয়ার্ড তৈরি হয়েছে</div>
                <div class="small opacity-75">{{ $pData['user_name'] }} · {{ $pData['user_email'] ?: $pData['user_phone'] }}@if($pData['force_change']) · প্রথমবার ঢুকেই বদলাতে হবে @endif</div>
                <div class="small mt-1 text-warning"><i class="fa-solid fa-eye-slash me-1"></i> একবারই দেখা যাবে — এখনই কপি করুন</div>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <code>{{ $pData['password'] }}</code>
                <button type="button" class="sec-btn" onclick="copyText(@js($pData['password']), 'Password copied!')"><i class="fa-solid fa-copy"></i> কপি</button>
                @if(!empty($pData['user_phone']))
                    <a class="sec-btn ok" target="_blank" rel="noopener" href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $pData['user_phone']) }}?text={{ urlencode('Hello ' . $pData['user_name'] . ', your new Idea Prokashon password is: ' . $pData['password'] . ' — please change it after signing in.') }}"><i class="fab fa-whatsapp"></i> হোয়াটসঅ্যাপ</a>
                @endif
            </div>
        </div>
    @endif

    @if(session('success_otp'))
        @php $otpData = session('success_otp'); @endphp
        <div class="sec-secret" style="background:linear-gradient(135deg,#1e3a8a,#2563eb)">
            <div>
                <div class="fw-bold mb-1"><i class="fa-solid fa-shield-halved me-1 text-warning"></i> একবারের পাসওয়ার্ড তৈরি হয়েছে</div>
                <div class="small opacity-75">{{ $otpData['user_name'] }} · {{ $otpData['user_email'] ?: $otpData['user_phone'] }} · মেয়াদ {{ $otpData['expires_at'] }}</div>
                <div class="small mt-1 text-warning"><i class="fa-solid fa-eye-slash me-1"></i> একবারই দেখা যাবে — এখনই কপি করুন</div>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <code>{{ $otpData['otp'] }}</code>
                <button type="button" class="sec-btn" onclick="copyText(@js($otpData['otp']), 'OTP copied!')"><i class="fa-solid fa-copy"></i> কপি</button>
                @if(!empty($otpData['user_phone']))
                    <a class="sec-btn ok" target="_blank" rel="noopener" href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $otpData['user_phone']) }}?text={{ urlencode('Hello ' . $otpData['user_name'] . ', your one-time password is: ' . $otpData['otp'] . ' (valid for 24 hours)') }}"><i class="fab fa-whatsapp"></i> হোয়াটসঅ্যাপ</a>
                @endif
            </div>
        </div>
    @endif

    {{-- Hero: score + checks --}}
    <div class="sec-hero">
        <div class="sec-card sec-card-pad sec-score">
            <div class="sec-ring" data-score="{{ $health['score'] }}" data-grade="{{ $health['grade'] }}">
                <svg viewBox="0 0 120 120" aria-hidden="true">
                    <circle class="track" cx="60" cy="60" r="54" fill="none" stroke-width="10"/>
                    <circle class="bar" cx="60" cy="60" r="54" fill="none" stroke-width="10" stroke-dasharray="{{ $circ }}" stroke-dashoffset="{{ $circ }}"/>
                </svg>
                <div class="sec-ring-num"><b>{{ \App\Support\Bn::text($health['score']) }}</b><small>/ ১০০</small></div>
            </div>
            <div>
                <span class="sec-grade {{ $health['grade'] }}">
                    <i class="fa-solid {{ $health['grade'] === 'strong' ? 'fa-shield-halved' : ($health['grade'] === 'fair' ? 'fa-shield-halved' : 'fa-shield-exclamation') }}"></i>
                    {{ $gradeLabel[$health['grade']] }}
                </span>
                <h5 class="fw-bold mb-1">নিরাপত্তার নম্বর</h5>
                <p class="muted small mb-2">সাইটের সেটিংস ও এডমিন অ্যাকাউন্ট দেখে হিসাব করা।</p>
                <div class="sec-live" id="secLive"><span>চলছে</span></div>
            </div>
        </div>

        <div class="sec-card sec-card-pad">
            <div class="fw-bold mb-3">নিরাপত্তার তালিকা</div>
            <div class="sec-checks" data-fold="যেগুলো ঠিক আছে">
                @foreach($health['checks'] as $c)
                    <div class="sec-check {{ $c['state'] }} {{ $c['state'] === 'ok' ? 'fold-x' : '' }}">
                        <div class="sec-dot"><i class="fa-solid {{ $c['state'] === 'ok' ? 'fa-check' : ($c['state'] === 'warn' ? 'fa-exclamation' : 'fa-xmark') }}"></i></div>
                        <div><b>{{ $c['label'] }}</b><span>{{ $c['detail'] }}</span></div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    {{-- KPIs --}}
    <div class="sec-kpis">
        @foreach([
            ['pending_requests', 'অপেক্ষমাণ আবেদন', 'fa-envelope-open-text', '#d97706', 'পাসওয়ার্ড ভুলে গেছেন'],
            ['security_issues', 'সন্দেহজনক', 'fa-triangle-exclamation', '#dc2626', '৩ বা তার বেশি ভুল চেষ্টা'],
            ['total_blocked_ips', 'বন্ধ আইপি', 'fa-ban', '#7f1d1d', 'নিজে থেকে বা হাতে বন্ধ'],
            ['locked_10min_ips', 'সাময়িক বন্ধ', 'fa-clock', '#0891b2', '১০ মিনিটের জন্য'],
            ['forced_changes', 'পাসওয়ার্ড বদল বাকি', 'fa-key', '#2563eb', 'বদলাতে বলা হয়েছে'],
        ] as [$key, $label, $icon, $color, $sub])
            <div class="sec-card sec-kpi" style="--kpi: {{ $color }}">
                <div class="lbl"><i class="fa-solid {{ $icon }} me-1"></i>{{ $label }}</div>
                <div class="num" data-stat="{{ $key }}">{{ \App\Support\Bn::text(number_format($stats[$key])) }}</div>
                <div class="sub">{{ $sub }}</div>
            </div>
        @endforeach
    </div>

    {{-- Threat distribution --}}
    <div class="sec-card sec-card-pad">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <div class="fw-bold">ঝুঁকি ধরে আইপি</div>
            <span class="muted small">{{ \App\Support\Bn::text(array_sum($threats)) }} টি নজরে</span>
        </div>
        <div class="sec-threat">
            <i class="c" style="width: {{ $threats['critical'] / $threatTotal * 100 }}%"></i>
            <i class="h" style="width: {{ $threats['high'] / $threatTotal * 100 }}%"></i>
            <i class="m" style="width: {{ $threats['medium'] / $threatTotal * 100 }}%"></i>
            <i class="l" style="width: {{ $threats['low'] / $threatTotal * 100 }}%"></i>
        </div>
        <div class="sec-legend">
            <span>● মারাত্মক <b data-threat="critical">{{ $threats['critical'] }}</b></span>
            <span>● বেশি <b data-threat="high">{{ $threats['high'] }}</b></span>
            <span>● মাঝারি <b data-threat="medium">{{ $threats['medium'] }}</b></span>
            <span>● কম <b data-threat="low">{{ $threats['low'] }}</b></span>
        </div>
    </div>

    {{-- Main panel --}}
    <div class="sec-card" style="overflow:hidden">
        <div class="sec-bar">
            <div class="sec-tabs">
                @foreach($tabs as $key => $t)
                    <a class="sec-tab {{ $activeTab === $key ? 'active' : '' }}" href="{{ route('admin.users.security.index', ['tab' => $key]) }}">
                        <i class="fa-solid {{ $t['icon'] }}"></i> {{ $t['label'] }}
                        @if($t['badge'] > 0)<span class="pill">{{ $t['badge'] }}</span>@endif
                    </a>
                @endforeach
            </div>
            <div class="d-flex gap-2 flex-wrap">
                @if(in_array($tab, ['ips', 'issues', 'blocked'], true))
                    <a class="sec-btn" href="{{ route('admin.users.security.export', array_filter(['tab' => $tab, 'q' => $q, 'status' => $status])) }}"><i class="fa-solid fa-file-csv"></i> CSV নামান</a>
                @endif
                <form action="{{ route('admin.users.security.clean-expired') }}" method="POST" class="d-inline">
                    @csrf
                    <button type="submit" class="sec-btn" title="মেয়াদ শেষ সাময়িক বন্ধ মুছুন"><i class="fa-solid fa-broom"></i> পুরোনো বন্ধগুলো মুছুন</button>
                </form>
            </div>
        </div>

        <form method="GET" id="secFilters" class="sec-bar" style="border-bottom:1px solid var(--sec-line)">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <div class="sec-filters">
                <div class="sec-search">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="search" name="q" value="{{ $q }}" class="sec-input" placeholder="{{ $tab === 'requests' ? 'Name, email, phone or IP' : ($tab === 'activity' ? 'Description or IP' : 'IP or username') }}" autocomplete="off">
                </div>
                @if($tab === 'requests')
                    <select name="status" class="sec-select">
                        <option value="">সব অবস্থা</option>
                        @foreach(['pending' => 'অপেক্ষমাণ', 'resolved' => 'সমাধান হয়েছে', 'rejected' => 'বাতিল হয়েছে'] as $v => $l)
                            <option value="{{ $v }}" @selected($status === $v)>{{ $l }}</option>
                        @endforeach
                    </select>
                @elseif($tab !== 'activity')
                    <select name="status" class="sec-select">
                        <option value="">সব অবস্থা</option>
                        @foreach(['blocked' => 'বন্ধ করা', 'locked' => 'Locked', 'issue' => 'সন্দেহজনক', 'critical' => 'Critical', 'high' => 'বেশি', 'medium' => 'মাঝারি', 'low' => 'কম'] as $v => $l)
                            <option value="{{ $v }}" @selected($status === $v)>{{ $l }}</option>
                        @endforeach
                    </select>
                @endif
                @if($q !== '' || $status !== '')
                    <a href="{{ route('admin.users.security.index', ['tab' => $tab]) }}" class="sec-btn sm">মুছে দিন</a>
                @endif
            </div>
            <span class="muted small">আপনার আইপি: <span class="mono">{{ $myIp }}</span></span>
        </form>

        {{-- ============ REQUESTS ============ --}}
        @if($tab === 'requests')
            <div class="sec-table-wrap">
                <table class="sec-table">
                    <thead><tr><th>ব্যবহারকারী</th><th>পরিচয়</th><th>বার্তা</th><th>আইপি ও সময়</th><th class="c">অবস্থা</th><th class="r">কাজ</th></tr></thead>
                    <tbody>
                    @forelse($requests as $req)
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="sec-avatar">{{ mb_substr($req->user_name ?? ($req->user?->name ?? 'U'), 0, 1) }}</div>
                                    <div>
                                        <div class="fw-bold">{{ $req->user_name ?: ($req->user?->name ?? 'Unknown') }}</div>
                                        @if($req->user)<span class="sec-chip mute">{{ $req->user->role }}</span>@endif
                                    </div>
                                </div>
                            </td>
                            <td class="mono fw-semibold">{{ $req->identity }}</td>
                            <td style="max-width:260px"><div class="muted small">{{ $req->reason_notes ?: 'Could not reset the password by link' }}</div>
                                @if($req->otp_code)<span class="sec-chip info mono mt-1">ওটিপি {{ $req->otp_code }}</span>@endif
                            </td>
                            <td><div class="mono small">{{ $req->user_ip ?: '—' }}</div><div class="muted" style="font-size: 12px" title="{{ $req->created_at }}">{{ \App\Support\Bn::text($req->created_at->locale('bn')->diffForHumans()) }}</div></td>
                            <td class="c">
                                @if($req->status === 'resolved')<span class="sec-chip ok"><i class="fa-solid fa-circle-check"></i> কোড পাঠানো হয়েছে</span>
                                @elseif($req->status === 'rejected')<span class="sec-chip bad">বাতিল হয়েছে</span>
                                @else<span class="sec-chip warn"><i class="fa-solid fa-hourglass-half"></i> অপেক্ষমাণ</span>@endif
                            </td>
                            <td class="r">
                                <div class="d-inline-flex gap-1">
                                    <form action="{{ route('admin.users.security.generate-otp') }}" method="POST">@csrf
                                        <input type="hidden" name="request_id" value="{{ $req->id }}">
                                        <button class="sec-btn sm"><i class="fa-solid fa-key"></i> ওটিপি</button>
                                    </form>
                                    @if($req->user)
                                        <button type="button" class="sec-btn sm primary" onclick='openAutoPasswordModal(@json($req->user->id), @json($req->user->name), @json($req->identity))'><i class="fa-solid fa-lock"></i> পাসওয়ার্ড</button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><div class="sec-empty"><i class="fa-solid fa-inbox"></i>কোনো আবেদন নেই।</div></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @if($requests->hasPages())<div class="p-3 d-flex justify-content-between align-items-center"><span class="muted small">মোট {{ \App\Support\Bn::text($requests->total()) }}</span>{{ $requests->links() }}</div>@endif

        {{-- ============ ACTIVITY ============ --}}
        @elseif($tab === 'activity')
            @if($activity && $activity->count())
                <ul class="sec-timeline">
                    @foreach($activity as $a)
                        @php [$ic, $tone] = $iconFor($a->action_type); @endphp
                        <li>
                            <span class="dot {{ $tone }}"><i class="fa-solid {{ $ic }}"></i></span>
                            <div class="d-flex justify-content-between gap-3 flex-wrap">
                                <div>{{ $a->description }}</div>
                                <span class="muted small" title="{{ $a->created_at }}">{{ \App\Support\Bn::text($a->created_at->locale('bn')->diffForHumans()) }}</span>
                            </div>
                            <div class="muted small mt-1"><i class="fa-solid fa-user-shield me-1"></i>{{ $a->user?->name ?? 'সিস্টেম' }} · <span class="mono">{{ $a->ip_address ?: '—' }}</span></div>
                        </li>
                    @endforeach
                </ul>
                @if($activity->hasPages())<div class="p-3">{{ $activity->links() }}</div>@endif
            @else
                <div class="sec-empty"><i class="fa-solid fa-clock-rotate-left" style="color:var(--sec-muted)"></i>এখনো কোনো ঘটনা নেই।</div>
            @endif

        {{-- ============ IPS ============ --}}
        @else
            <div class="sec-table-wrap">
                <table class="sec-table">
                    <thead><tr>
                        <th style="width:36px"><input type="checkbox" id="secCheckAll" class="form-check-input" aria-label="সব বাছুন"></th>
                        <th>আইপি</th><th>শেষ যে নামে</th><th class="c">ভুল চেষ্টা</th><th class="c">অবস্থা</th><th>শেষ চেষ্টা</th><th class="r">কাজ</th>
                    </tr></thead>
                    <tbody>
                    @forelse($blockedLogs as $log)
                        @php
                            $locked = !$log->is_blocked && $log->locked_until && \Carbon\Carbon::now()->lt($log->locked_until);
                            $att = (int) $log->attempt_count;
                            $lvl = $log->threat_level ?: 'low';
                        @endphp
                        <tr>
                            <td><input type="checkbox" class="form-check-input sec-row-check" value="{{ $log->ip_address }}" @disabled($log->ip_address === $myIp) aria-label="{{ $log->ip_address }}"></td>
                            <td>
                                <div class="mono fw-bold">{{ $log->ip_address }}@if($log->ip_address === $myIp) <span class="sec-chip info">আপনি</span>@endif</div>
                                @if($log->is_blocked && $log->block_reason)<div class="muted" style="font-size: 12px;max-width:240px">{{ $log->block_reason }}</div>@endif
                            </td>
                            <td class="fw-semibold">{{ $log->last_username ?: '—' }}</td>
                            <td class="c">
                                <span class="sec-attempts" title="{{ $att }}">@for($i = 1; $i <= 5; $i++)<i class="{{ $i <= $att ? ($att >= 5 ? 'hot' : 'on') : '' }}"></i>@endfor</span>
                                <div class="muted" style="font-size: 12px">{{ $att }}</div>
                            </td>
                            <td class="c">
                                @if($log->is_blocked)<span class="sec-chip bad"><i class="fa-solid fa-ban"></i> বন্ধ করা</span>
                                @elseif($locked)<span class="sec-chip warn"><i class="fa-solid fa-clock"></i> বন্ধ · {{ \App\Support\Bn::text($log->locked_until->locale('bn')->diffForHumans(null, true)) }}</span>
                                @elseif($log->is_security_issue)<span class="sec-chip bad"><i class="fa-solid fa-shield-halved"></i> সন্দেহজনক</span>
                                @else<span class="sec-chip mute">সাধারণ</span>@endif
                                <div class="mt-1"><span class="sec-chip {{ in_array($lvl, ['critical', 'high']) ? 'bad' : ($lvl === 'medium' ? 'warn' : 'mute') }}" style="font-size: 12px">{{ strtoupper($lvl) }}</span></div>
                            </td>
                            <td><div class="small">{{ \App\Support\Bn::text($log->updated_at->format('d M, h:i A')) }}</div><div class="muted" style="font-size: 12px">{{ \App\Support\Bn::text($log->updated_at->locale('bn')->diffForHumans()) }}</div></td>
                            <td class="r">
                                <div class="d-inline-flex gap-1">
                                    @if($log->is_blocked || $locked || $log->is_security_issue)
                                        <form action="{{ route('admin.users.security.unblock-ip') }}" method="POST"
                                              data-confirm="Unblock and clean {{ $log->ip_address }}?" data-confirm-title="আইপি খুলে দিন" data-confirm-icon="question"
                                              data-confirm-btn="Yes, unblock" data-cancel-btn="Cancel">@csrf
                                            <input type="hidden" name="ip_address" value="{{ $log->ip_address }}">
                                            <button class="sec-btn sm ok"><i class="fa-solid fa-lock-open"></i> খুলে দিন</button>
                                        </form>
                                    @endif
                                    @if(!$log->is_blocked && $log->ip_address !== $myIp)
                                        <form action="{{ route('admin.users.security.block-ip') }}" method="POST"
                                              data-confirm="Block {{ $log->ip_address }}?" data-confirm-title="আইপি বন্ধ করুন" data-confirm-icon="warning"
                                              data-confirm-btn="Yes, block" data-cancel-btn="Cancel">@csrf
                                            <input type="hidden" name="ip_address" value="{{ $log->ip_address }}">
                                            <button class="sec-btn sm danger icon" title="বন্ধ করুন"><i class="fa-solid fa-ban"></i></button>
                                        </form>
                                    @endif
                                    @if($log->last_username)
                                        <button type="button" class="sec-btn sm icon" title="পাসওয়ার্ড বানান" onclick='openAutoPasswordModal("", "", @json($log->last_username))'><i class="fa-solid fa-key"></i></button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><div class="sec-empty"><i class="fa-solid fa-shield-halved"></i>কোনো আইপি নেই — সব ঠিক আছে।</div></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @if($blockedLogs->hasPages())<div class="p-3 d-flex justify-content-between align-items-center"><span class="muted small">মোট {{ \App\Support\Bn::text($blockedLogs->total()) }}</span>{{ $blockedLogs->links() }}</div>@endif
        @endif
    </div>

    <form id="secBulkForm" action="{{ route('admin.users.security.bulk') }}" method="POST" class="d-none">@csrf<input type="hidden" name="action" value=""></form>
    <div class="sec-bulk" id="secBulk">
        <b><span id="secBulkCount">0</span> বাছাই করা</b>
        <button type="button" class="sec-btn sm ok" data-bulk="unblock"><i class="fa-solid fa-lock-open"></i> খুলে দিন</button>
        <button type="button" class="sec-btn sm danger" data-bulk="block"><i class="fa-solid fa-ban"></i> বন্ধ করুন</button>
    </div>

    {{-- ===== Modals ===== --}}
    <div class="modal fade" id="autoPasswordModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content rounded-4 shadow-lg">
                <div class="modal-header"><h6 class="modal-title fw-bold">পাসওয়ার্ড বানান</h6><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button></div>
                <form action="{{ route('admin.users.security.auto-generate-password') }}" method="POST" autocomplete="off">@csrf
                    <input type="hidden" name="user_id" id="modalAutoPassUserId" data-pick-id>
                    <div class="modal-body">
                        <label class="form-label small fw-bold">ব্যবহারকারী (নাম, ই-মেইল বা ফোন)</label>
                        <div class="sec-pick mb-3">
                            <input type="text" name="identity" id="modalAutoPassIdentity" class="form-control mono" data-sec-pick="{{ route('admin.users.security.lookup') }}" placeholder="লিখতে শুরু করুন…" required>
                            <div class="sec-pick-list"></div>
                        </div>
                        <div class="d-flex justify-content-between"><label class="form-label small fw-bold mb-1">নতুন পাসওয়ার্ড</label>
                            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" onclick="generateRandomPassString()"><i class="fa-solid fa-rotate me-1"></i>আবার তৈরি করুন</button></div>
                        <div class="input-group">
                            <input type="text" name="custom_password" id="modalAutoPassString" class="form-control mono fw-bold" minlength="10" maxlength="100">
                            <button type="button" class="btn btn-outline-secondary" title="কপি" onclick="copyText(document.getElementById('modalAutoPassString').value, 'Password copied!')"><i class="fa-solid fa-copy"></i></button>
                        </div>
                        <div class="sec-meter" id="modalPassMeter"><i></i></div>
                        <div class="d-flex justify-content-between small muted mt-1"><span>কমপক্ষে ১০টি অক্ষর, অক্ষর ও সংখ্যা মিলিয়ে</span><b id="modalPassMeterLbl"></b></div>
                        <div class="form-check form-switch mt-3 p-3 rounded-3" style="background:var(--sec-soft)">
                            <input class="form-check-input ms-0 me-2" type="checkbox" name="force_change" value="1" id="forceChangeToggle" checked>
                            <label class="form-check-label small fw-semibold" for="forceChangeToggle">প্রথম লগইনে পাসওয়ার্ড বদলাতে হবে</label>
                        </div>
                    </div>
                    <div class="modal-footer"><button type="button" class="sec-btn" data-bs-dismiss="modal">বাতিল</button><button class="sec-btn primary">পাসওয়ার্ড দিন ও খুলে দিন</button></div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="quickOtpModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered"><div class="modal-content rounded-4 shadow-lg">
            <div class="modal-header"><h6 class="modal-title fw-bold">একবারের পাসওয়ার্ড</h6><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button></div>
            <form action="{{ route('admin.users.security.generate-otp') }}" method="POST" autocomplete="off">@csrf
                <input type="hidden" name="user_id" data-pick-id>
                <div class="modal-body">
                    <p class="muted small">২৪ ঘণ্টার কোড তৈরি হবে। পরের লগইনে নতুন পাসওয়ার্ড দিতে হবে।</p>
                    <div class="sec-pick"><input type="text" name="identity" class="form-control mono" data-sec-pick="{{ route('admin.users.security.lookup') }}" placeholder="ই-মেইল, ফোন বা নাম" required><div class="sec-pick-list"></div></div>
                </div>
                <div class="modal-footer"><button type="button" class="sec-btn" data-bs-dismiss="modal">বাতিল</button><button class="sec-btn primary">কোড তৈরি করুন</button></div>
            </form>
        </div></div>
    </div>

    <div class="modal fade" id="forceLogoutModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered"><div class="modal-content rounded-4 shadow-lg">
            <div class="modal-header"><h6 class="modal-title fw-bold">সব জায়গা থেকে লগআউট</h6><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button></div>
            <form action="{{ route('admin.users.security.force-logout') }}" method="POST" autocomplete="off">@csrf
                <div class="modal-body">
                    <p class="muted small">সব ডিভাইস থেকে লগআউট হবে। অ্যাকাউন্ট অন্যের হাতে গেছে মনে হলে ব্যবহার করুন।</p>
                    <div class="sec-pick"><input type="text" class="form-control" data-sec-pick="{{ route('admin.users.security.lookup') }}" placeholder="ব্যবহারকারী খুঁজে বাছুন" required><input type="hidden" name="user_id" data-pick-id><div class="sec-pick-list"></div></div>
                    <small class="muted">তালিকা থেকে বাছুন।</small>
                </div>
                <div class="modal-footer"><button type="button" class="sec-btn" data-bs-dismiss="modal">বাতিল</button><button class="sec-btn danger"><i class="fa-solid fa-right-from-bracket"></i> সব জায়গা থেকে লগআউট</button></div>
            </form>
        </div></div>
    </div>

    <div class="modal fade" id="manualBlockIpModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered"><div class="modal-content rounded-4 shadow-lg">
            <div class="modal-header"><h6 class="modal-title fw-bold text-danger">আইপি বন্ধ করুন</h6><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button></div>
            <form action="{{ route('admin.users.security.block-ip') }}" method="POST">@csrf
                <div class="modal-body">
                    <label class="form-label small fw-bold">আইপি ঠিকানা (IPv4 বা IPv6)</label>
                    <input type="text" name="ip_address" class="form-control mono mb-3" placeholder="103.205.71.12" required>
                    <label class="form-label small fw-bold">কারণ (ঐচ্ছিক)</label>
                    <input type="text" name="block_reason" class="form-control" maxlength="255" placeholder="সন্দেহজনক কাজ">
                    <div class="small muted mt-2"><i class="fa-solid fa-circle-info me-1"></i> আপনার এখনকার আইপি ({{ $myIp }}) বন্ধ করা যাবে না।</div>
                </div>
                <div class="modal-footer"><button type="button" class="sec-btn" data-bs-dismiss="modal">বাতিল</button><button class="sec-btn danger">আইপি বন্ধ করুন</button></div>
            </form>
        </div></div>
    </div>
</div>
@endsection

@push('scripts')
    <script src="{{ asset('js/admin-security.js') }}?v={{ @filemtime(public_path('js/admin-security.js')) }}" defer></script>
@endpush
