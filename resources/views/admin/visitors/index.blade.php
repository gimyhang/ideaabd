@extends('layouts.admin')

@section('title', 'ভিজিটর')
@section('heading', 'ভিজিটর ও নিরাপত্তা')

@section('breadcrumb')
    <li class="breadcrumb-item active" aria-current="page">ভিজিটর</li>
@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('css/admin-visitors.css') }}?v={{ @filemtime(public_path('css/admin-visitors.css')) ?: 1 }}">
@endpush

@section('actions')
    <div class="vr-top">
        <a href="#live-feed" class="vr-live" title="গত ৫ মিনিটে সক্রিয় ভিজিটর — লাইভ ফিডে যান">
            <span class="vr-live__dot"></span> লাইভ <b id="vrLiveCount">—</b>
        </a>
        @isset($cloudflare)
            @if($cloudflare['misconf'])
                <span class="vr-cf vr-cf--bad" title="ভিজিটরের IP হিসেবে Cloudflare-এর IP আসছে। .env-এর TRUSTED_PROXIES ঠিক করুন।"><i class="fa-solid fa-triangle-exclamation"></i> Cloudflare সেটআপ ভুল</span>
            @elseif($cloudflare['on'])
                <span class="vr-cf vr-cf--ok" title="সাইট Cloudflare-এর মাধ্যমে চলছে{{ $cloudflare['country'] ? ' · আপনার দেশ: ' . $cloudflare['country'] : '' }}{{ $cloudflare['only'] ? ' · সরাসরি সার্ভারে ঢোকা বন্ধ' : '' }}"><i class="fa-solid fa-shield-halved"></i> Cloudflare চালু{{ $cloudflare['only'] ? ' · লক' : '' }}</span>
            @else
                <span class="vr-cf vr-cf--off" title="এই অনুরোধ Cloudflare দিয়ে আসেনি। DNS-এ কমলা মেঘ (Proxied) চালু করুন; তার আগে ভিজিটরের দেশ 'অজানা' দেখাবে।"><i class="fa-solid fa-cloud"></i> Cloudflare বন্ধ</span>
            @endif
        @endisset
        <div class="vr-seg" role="tablist" aria-label="সময়কাল">
            @foreach($periods as $pk => $pl)
                <a href="{{ route('admin.visitor-reports', ['period' => $pk]) }}" class="{{ $period === $pk ? 'is-on' : '' }}" data-period="{{ $pk }}" role="tab" aria-selected="{{ $period === $pk ? 'true' : 'false' }}">{{ $pl }}</a>
            @endforeach
        </div>
        <button type="button" class="vr-btn vr-btn--soft" id="vrRefreshBtn" title="রিপোর্ট ও লাইভ ফিড রিফ্রেশ করুন">
            <i class="fa-solid fa-rotate"></i><span class="d-none d-sm-inline">রিফ্রেশ</span>
        </button>
        <a href="{{ route('admin.visitor-reports.export', ['period' => $period]) }}" class="vr-btn vr-btn--primary" id="vrExportBtn" title="বর্তমান সময়ের রিপোর্ট CSV ডাউনলোড">
            <i class="fa-solid fa-file-arrow-down"></i><span class="d-none d-sm-inline">CSV</span>
        </a>
    </div>
@endsection

@section('content')
@php
    $s = $security;
    $st = $storage ?? ['rows' => 0, 'db_mb' => null, 'pending_days' => 0];
    $durations = ['60' => '১ ঘণ্টা', '1440' => '২৪ ঘণ্টা', '10080' => '৭ দিন', 'forever' => 'স্থায়ী'];
    $unblockedSuspects = array_values(array_filter($s['suspects'], fn ($x) => !$x['blocked']));
@endphp
<div class="vrx" id="vrRoot"
     data-period="{{ $period }}"
     data-my-ip="{{ $myIp }}"
     data-data-url="{{ route('admin.visitor-reports.data') }}"
     data-live-url="{{ route('admin.visitor-reports.live') }}"
     data-ip-url="{{ route('admin.visitor-reports.ip') }}"
     data-export-url="{{ route('admin.visitor-reports.export') }}"
     data-block-url="{{ route('admin.visitor-reports.block') }}"
     data-block-bulk-url="{{ route('admin.visitor-reports.block-bulk') }}"
     data-unblock-url="{{ route('admin.visitor-reports.unblock') }}"
     data-cleanup-url="{{ route('admin.visitor-reports.cleanup') }}">

    {{-- Quick Jump & One-Click Bar --}}
    <div class="vr-quickbar mb-3">
        <nav class="vr-nav" aria-label="সেকশন">
            <a href="#overview" class="vr-nav__pill is-on"><i class="fa-solid fa-chart-line"></i> ওভারভিউ</a>
            <a href="#security" class="vr-nav__pill">
                <i class="fa-solid fa-shield-halved"></i> নিরাপত্তা
                @if(count($unblockedSuspects))
                    <span class="vr-pill-badge vr-pill-badge--danger" id="vrNavSuspectBadge">{{ \App\Support\Bn::text(count($unblockedSuspects)) }}</span>
                @endif
            </a>
            <a href="#live-feed" class="vr-nav__pill"><i class="fa-solid fa-satellite-dish"></i> লাইভ ভিজিট</a>
            <a href="#storage" class="vr-nav__pill"><i class="fa-solid fa-database"></i> স্টোরেজ</a>
        </nav>
        <div class="vr-quickbar__acts">
            @if(count($unblockedSuspects))
                <button type="button" class="vr-btn vr-btn--danger vr-btn--sm" id="vrQuickBulkBlock"
                        data-ips='@json(array_column($unblockedSuspects, "ip"))'>
                    <i class="fa-solid fa-ban"></i> সব সন্দেহজনক ব্লক (<span data-suspect-open>{{ \App\Support\Bn::text(count($unblockedSuspects)) }}</span>)
                </button>
            @endif
            <button type="button" class="vr-btn vr-btn--warn vr-btn--sm" data-cleanup-days="7" title="টোটাল ভিজিট অক্ষত রেখে ৭ দিন আগের সব লগ মুছুন">
                <i class="fa-solid fa-broom"></i> ৭ দিন আগের মুছুন
            </button>
            <button type="button" class="vr-btn vr-btn--soft vr-btn--sm" data-cleanup-days="15" title="টোটাল ভিজিট অক্ষত রেখে ১৫ দিন আগের সব লগ মুছুন">
                <i class="fa-solid fa-broom"></i> ১৫ দিন আগের মুছুন
            </button>
        </div>
    </div>

    {{-- ================= OVERVIEW ================= --}}
    <div id="overview">
        <div class="vr-kpis mb-3" id="vrKpis" aria-live="polite">
            <div class="vr-kpi vr-kpi--total" id="vrAllTimeKpi">
                <div class="vr-kpi__top"><span class="vr-kpi__ic"><i class="fa-solid fa-globe"></i></span><span class="vr-kpi__lb">সর্বমোট ভিজিট</span></div>
                <div class="vr-kpi__v" id="vrAllTimeViews">—</div>
                <div class="vr-kpi__d" id="vrAllTimeSub">লগ মুছলেও অক্ষত থাকে</div>
            </div>
            @foreach([['views', 'পেজ ভিউ', 'fa-eye'], ['uniques', 'ইউনিক ভিজিটর', 'fa-user'], ['ppv', 'প্রতিজন পেজ', 'fa-layer-group'], ['mobile', 'মোবাইল থেকে', 'fa-mobile-screen']] as [$k, $l, $i])
                <div class="vr-kpi" data-kpi="{{ $k }}">
                    <div class="vr-kpi__top"><span class="vr-kpi__ic"><i class="fa-solid {{ $i }}"></i></span><span class="vr-kpi__lb">{{ $l }}</span></div>
                    <div class="vr-kpi__v">—</div>
                    <div class="vr-kpi__d"></div>
                </div>
            @endforeach
        </div>

        <div class="row g-3 mb-3">
            <div class="col-12 col-xl-8">
                <div class="vr-card h-100">
                    <div class="vr-card__head">
                        <h6><i class="fa-solid fa-chart-area"></i> ট্রাফিক</h6>
                        <div class="vr-legend"><span><i style="background: var(--vr-a)"></i> ভিউ</span><span><i style="background: var(--vr-b)"></i> ইউনিক</span></div>
                    </div>
                    <div class="vr-chart"><canvas id="vrTrend" aria-label="ট্রাফিক চার্ট" role="img"></canvas></div>
                </div>
            </div>
            <div class="col-12 col-xl-4">
                <div class="vr-card h-100">
                    <div class="vr-card__head"><h6><i class="fa-solid fa-display"></i> ডিভাইস</h6></div>
                    <div class="vr-donut"><canvas id="vrDevices" aria-label="ডিভাইস চার্ট" role="img"></canvas><div class="vr-donut__c"><b id="vrMobilePct">—</b><span>মোবাইল</span></div></div>
                    <div class="vr-bars mt-2" id="vrDeviceList"></div>
                </div>
            </div>
        </div>

        <div class="row g-3 mb-3" data-fold="কখন ও কোথা থেকে আসে" data-fold-self>
            <div class="col-12 col-xl-8">
                <div class="vr-card h-100">
                    <div class="vr-card__head"><h6><i class="fa-solid fa-fire"></i> কখন বেশি আসে</h6><small class="text-muted">দিন × ঘণ্টা</small></div>
                    <div class="vr-heat" id="vrHeat"></div>
                </div>
            </div>
            <div class="col-12 col-xl-4">
                <div class="vr-card h-100">
                    <div class="vr-card__head"><h6><i class="fa-solid fa-arrows-split-up-and-left"></i> কোথা থেকে আসে</h6></div>
                    <div class="vr-bars" id="vrChannels"></div>
                </div>
            </div>
        </div>

        <div class="row g-3 mb-3" data-fold="দেশ, ব্রাউজার ও পাতার হিসাব" data-fold-self>
            <div class="col-12 col-md-6 col-xl-4">
                <div class="vr-card h-100">
                    <div class="vr-card__head"><h6><i class="fa-solid fa-earth-asia"></i> দেশ</h6></div>
                    <div class="vr-bars" id="vrCountries"></div>
                </div>
            </div>
            <div class="col-12 col-md-6 col-xl-4">
                <div class="vr-card h-100">
                    <div class="vr-card__head">
                        <h6><i class="fa-solid fa-microchip"></i> প্রযুক্তি</h6>
                        <div class="vr-mini-seg" id="vrTechSeg"><button type="button" class="is-on" data-tech="browsers">ব্রাউজার</button><button type="button" data-tech="os">সিস্টেম</button><button type="button" data-tech="models">মডেল</button></div>
                    </div>
                    <div class="vr-bars" id="vrTech"></div>
                </div>
            </div>
            <div class="col-12 col-xl-4">
                <div class="vr-card h-100">
                    <div class="vr-card__head"><h6><i class="fa-solid fa-book"></i> বেশি দেখা বই</h6></div>
                    <ol class="vr-rank" id="vrBooks"></ol>
                </div>
            </div>
        </div>

        <div class="vr-card mb-4">
            <div class="vr-card__head"><h6><i class="fa-solid fa-file-lines"></i> বেশি দেখা পেজ</h6><small class="text-muted" id="vrBuilt"></small></div>
            <div class="table-responsive"><table class="table vr-table mb-0"><thead><tr><th>পেজ</th><th class="text-end">ভিউ</th><th class="text-end">ইউনিক</th><th style="width: 30%"></th></tr></thead><tbody id="vrPages"></tbody></table></div>
        </div>
    </div>

    {{-- ================= SECURITY (admin only) ================= --}}
    <section class="vr-sec mb-4" id="security" aria-labelledby="vrSecTitle">
        <div class="vr-sec__head">
            <div>
                <h5 id="vrSecTitle"><i class="fa-solid fa-shield-halved"></i> নিরাপত্তা</h5>
                <div class="small text-muted">
                    সুরক্ষা {{ $s['guard_on'] ? 'চালু' : 'বন্ধ' }} · এক IP থেকে মিনিটে {{ $s['limits']['per_min'] }}টির বেশি অনুরোধ আটকায় ·
                    ভুয়া পাথে {{ $s['limits']['strikes'] }} বার ঢোকার চেষ্টা করলে {{ $s['limits']['block_min'] }} মিনিট ব্লক · আপনার IP
                    <button type="button" class="vr-code-copy" data-copy-ip="{{ $myIp }}" title="নিজের IP কপি করুন"><code>{{ $myIp }}</code> <i class="fa-regular fa-copy"></i></button>
                </div>
            </div>
            <span class="vr-guard {{ $s['guard_on'] ? 'is-on' : '' }}"><i class="fa-solid {{ $s['guard_on'] ? 'fa-lock' : 'fa-lock-open' }}"></i> {{ $s['guard_on'] ? 'সুরক্ষিত' : 'সুরক্ষা বন্ধ' }}</span>
        </div>

        <div class="vr-sec__kpis">
            <div><span>সন্দেহজনক IP (২৪ ঘণ্টা)</span><b class="{{ count($s['suspects']) ? 'text-danger' : '' }}" id="vrSuspectCount">{{ \App\Support\Bn::text(number_format(count($s['suspects']))) }}</b></div>
            <div><span>ব্লক করা IP</span><b id="vrBlockedCount">{{ \App\Support\Bn::text(number_format($s['blocked']->count())) }}</b><small id="vrAutoBlockCount">{{ $s['auto'] }}টি স্বয়ংক্রিয়</small></div>
            <div><span>বট / স্ক্রিপ্টের ভিউ (২৪ ঘণ্টা)</span><b>{{ \App\Support\Bn::text(number_format($s['bot_hits'])) }}</b></div>
            <div><span>আলাদা IP (২৪ ঘণ্টা)</span><b>{{ \App\Support\Bn::text(number_format($s['ips_24h'])) }}</b></div>
        </div>

        <div class="row g-3">
            <div class="col-12 col-xl-7">
                <div class="vr-card h-100">
                    <div class="vr-card__head flex-wrap">
                        <h6><i class="fa-solid fa-user-secret"></i> সন্দেহজনক IP <small class="text-muted fw-normal">(সার্চ ইঞ্জিন ও সদস্য বাদে)</small></h6>
                        @if(count($unblockedSuspects))
                            <button type="button" class="vr-btn vr-btn--danger vr-btn--xs" id="vrBulkBlockBtn"
                                    data-ips='@json(array_column($unblockedSuspects, "ip"))'>
                                <i class="fa-solid fa-ban"></i> সবগুলো ২৪ ঘঃ ব্লক (<span data-suspect-open>{{ \App\Support\Bn::text(count($unblockedSuspects)) }}</span>)
                            </button>
                        @endif
                    </div>
                    @if(empty($s['suspects']))
                        <div class="vr-empty"><i class="fa-solid fa-circle-check text-success"></i> গত ২৪ ঘণ্টায় সন্দেহজনক কিছু নেই।</div>
                    @else
                        <div class="table-responsive">
                            <table class="table vr-table mb-0" id="vrSuspectTable">
                                <thead><tr><th>আইপি</th><th title="০–১০০: নকল সার্চ ইঞ্জিন, স্ক্রিপ্ট, ফিল্টার ঘোরা, দ্রুত গতি, অতিরিক্ত ভিউ — প্রতিটি লক্ষণে পয়েন্ট যোগ হয়">ঝুঁকি ও কারণ</th><th class="text-end">ভিউ</th><th class="text-end">এক-ক্লিক অ্যাকশন</th></tr></thead>
                                <tbody>
                                @foreach($s['suspects'] as $x)
                                    <tr data-suspect-ip="{{ $x['ip'] }}">
                                        <td>
                                            <div class="d-flex align-items-center gap-1">
                                                <button type="button" class="vr-ip" data-ip="{{ $x['ip'] }}">{{ $x['flag'] }} {{ $x['ip'] }}</button>
                                                <button type="button" class="vr-icbtn" data-copy-ip="{{ $x['ip'] }}" title="IP কপি"><i class="fa-regular fa-copy"></i></button>
                                            </div>
                                            <div class="small text-muted">{{ $x['place'] ?: 'অজানা' }} · {{ $x['last'] }}</div>
                                        </td>
                                        <td>@isset($x['risk'])<span class="vr-risk vr-risk--{{ $x['level'] }}" title="ঝুঁকি-স্কোর ১০০-এর মধ্যে">{{ ['high' => 'উচ্চ', 'mid' => 'মাঝারি', 'low' => 'কম'][$x['level']] }} · {{ $x['risk'] }}</span>@endisset @foreach($x['why'] as $w)<span class="vr-why">{{ $w }}</span>@endforeach</td>
                                        <td class="text-end fw-semibold">{{ \App\Support\Bn::text(number_format($x['hits'])) }}</td>
                                        <td class="text-end text-nowrap" data-suspect-act>
                                            @if($x['blocked'])
                                                <button type="button" class="vr-btn vr-btn--soft vr-btn--xs" data-quick-unblock="{{ $x['ip'] }}">
                                                    <i class="fa-solid fa-lock-open"></i> আনব্লক
                                                </button>
                                            @else
                                                <div class="vr-split">
                                                    <button type="button" class="vr-btn vr-btn--danger vr-btn--xs"
                                                            data-quick-block="{{ $x['ip'] }}"
                                                            data-duration="1440"
                                                            data-reason="{{ implode(', ', $x['why']) }}">
                                                        <i class="fa-solid fa-ban"></i> ২৪ ঘঃ ব্লক
                                                    </button>
                                                    <button type="button" class="vr-btn vr-btn--soft vr-btn--xs"
                                                            data-quick-block="{{ $x['ip'] }}"
                                                            data-duration="forever"
                                                            data-reason="{{ implode(', ', $x['why']) }}"
                                                            title="স্থায়ীভাবে ব্লক করুন">
                                                        স্থায়ী
                                                    </button>
                                                </div>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
            <div class="col-12 col-xl-5">
                <div class="vr-card h-100">
                    <div class="vr-card__head"><h6><i class="fa-solid fa-ban"></i> ব্লক তালিকা</h6><small class="text-muted">এক ক্লিকে আনব্লক</small></div>
                    <form method="POST" action="{{ route('admin.visitor-reports.block') }}" class="vr-addblock" id="vrAddBlockForm">
                        @csrf
                        <input type="text" name="ip" class="form-control form-control-sm" required pattern="[0-9a-fA-F:.]{3,45}" aria-label="আইপি">
                        <select name="duration" class="form-select form-select-sm" aria-label="কতক্ষণ">
                            @foreach($durations as $dv => $dl)<option value="{{ $dv }}" @selected($dv === 'forever')>{{ $dl }}</option>@endforeach
                        </select>
                        <input type="text" name="reason" class="form-control form-control-sm" maxlength="200" placeholder="কারণ (ঐচ্ছিক)" aria-label="কারণ">
                        <button type="submit" class="vr-btn vr-btn--dark vr-btn--sm">ব্লক</button>
                    </form>
                    <div id="vrBlockedWrap">
                        @if($s['blocked']->isEmpty())
                            <div class="vr-empty">কোনো IP ব্লক করা নেই।</div>
                        @else
                            <ul class="vr-blist" id="vrBlockedList">
                                @foreach($s['blocked'] as $b)
                                    <li data-blocked-ip="{{ $b->ip }}">
                                        <div class="min-w-0">
                                            <button type="button" class="vr-ip" data-ip="{{ $b->ip }}">{{ $b->ip }}</button>
                                            <span class="vr-tag {{ $b->source === 'auto' ? 'vr-tag--auto' : 'vr-tag--manual' }}">{{ $b->source === 'auto' ? 'স্বয়ংক্রিয়' : 'অ্যাডমিন' }}</span>
                                            <div class="small text-muted text-truncate">{{ $b->reason }} · {{ \App\Support\Bn::text($b->expires_at ? \Illuminate\Support\Carbon::parse($b->expires_at)->diffForHumans(null, true) . ' বাকি' : 'স্থায়ী') }}</div>
                                        </div>
                                        <button type="button" class="vr-btn vr-btn--soft vr-btn--xs" data-quick-unblock="{{ $b->ip }}" title="এক ক্লিকে আনব্লক">
                                            <i class="fa-solid fa-lock-open"></i> আনব্লক
                                        </button>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- ================= STORAGE & LOG MAINTENANCE ================= --}}
    <section class="vr-card vr-storage mb-4" id="storage">
        <div class="vr-storage__left">
            <div class="vr-storage__ic"><i class="fa-solid fa-database"></i></div>
            <div>
                <h6 class="mb-1 fw-bold">ভিজিটর লগ ও স্টোরেজ</h6>
                <div class="small text-muted">
                    মোট লগ: <b id="vrStorageRows">{{ \App\Support\Bn::text(number_format($st['rows'])) }}</b>টি
                    @if($st['db_mb'] !== null)
                        · ডাটাবেস: <b id="vrStorageMb">{{ \App\Support\Bn::text($st['db_mb']) }} এমবি</b>
                    @endif
                    · সামারি বাকি: <b id="vrStoragePending">{{ \App\Support\Bn::text(number_format($st['pending_days'])) }}</b> দিন
                </div>
                <div class="small text-success mt-1"><i class="fa-solid fa-shield-halved me-1"></i>মোছার আগে ডেইলি সামারিতে সেভ হয় — <b>সর্বমোট ভিজিট ও ৩০/৯০ দিনের কাউন্ট</b> কখনো কমবে না।</div>
            </div>
        </div>
        <div class="vr-storage__acts">
            <button type="button" class="vr-btn vr-btn--soft vr-btn--sm" data-cleanup-days="0">
                <i class="fa-solid fa-layer-group"></i> সামারি আপডেট
            </button>
            <button type="button" class="vr-btn vr-btn--soft vr-btn--sm" data-cleanup-days="15">
                <i class="fa-solid fa-broom"></i> ১৫ দিন আগের সব মুছুন
            </button>
            <button type="button" class="vr-btn vr-btn--warn vr-btn--sm" data-cleanup-days="7">
                ৭ দিন আগের সব মুছুন
            </button>
        </div>
    </section>

    {{-- ================= LIVE FEED ================= --}}
    <div class="vr-card mb-4" id="live-feed">
        <div class="vr-card__head flex-wrap gap-2">
            <div class="d-flex align-items-center flex-wrap gap-2">
                <h6><i class="fa-solid fa-satellite-dish"></i> লাইভ ভিজিট</h6>
                <button type="button" class="vr-auto" id="vrToggleAuto" title="স্বয়ংক্রিয় আপডেট চালু/বিরতি (প্রতি ১৫ সেকেন্ড)">
                    <i class="fa-solid fa-pause"></i> <span>স্বয়ংক্রিয়</span>
                </button>
                <button type="button" class="vr-icbtn" id="vrPollNow" title="এখনই নতুন ভিজিট আনুন">
                    <i class="fa-solid fa-rotate"></i>
                </button>
            </div>
            <div class="d-flex align-items-center flex-wrap gap-2 ms-auto">
                <div class="vr-chips" id="vrFeedFilters" role="group" aria-label="ফিল্টার">
                    <button type="button" class="vr-chip is-on" data-filter="all">সব</button>
                    <button type="button" class="vr-chip" data-filter="human">মানুষ</button>
                    <button type="button" class="vr-chip" data-filter="bot">বট</button>
                    <button type="button" class="vr-chip" data-filter="mobile">মোবাইল</button>
                    <button type="button" class="vr-chip" data-filter="blocked">ব্লকড</button>
                </div>
                <div class="vr-search">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="search" id="vrFeedSearch" placeholder="IP, পেজ, শহর, উৎস…" aria-label="খুঁজুন">
                </div>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table vr-table vr-feed mb-0">
                <thead><tr><th>সময়</th><th>ভিজিটর</th><th>পেজ</th><th>ডিভাইস</th><th>উৎস</th><th class="text-end">অ্যাকশন</th></tr></thead>
                <tbody id="vrFeed"><tr><td colspan="6" class="text-center text-muted py-4">লোড হচ্ছে…</td></tr></tbody>
            </table>
        </div>
    </div>
</div>

{{-- Toast stack for instant one-click feedback + Undo --}}
<div class="vr-toasts" id="vrToasts" aria-live="polite" aria-atomic="true"></div>

{{-- IP details --}}
<div class="modal fade" id="vrIpModal" tabindex="-1" aria-labelledby="vrIpTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable modal-fullscreen-md-down">
        <div class="modal-content rounded-4 border-0">
            <div class="modal-header">
                <div class="d-flex align-items-center gap-2">
                    <h6 class="modal-title fw-bold font-monospace mb-0" id="vrIpTitle">আইপি</h6>
                    <button type="button" class="vr-icbtn" id="vrIpCopyBtn" title="IP কপি করুন"><i class="fa-regular fa-copy"></i></button>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            <div class="modal-body" id="vrIpBody"></div>
            <div class="modal-footer" id="vrIpFoot"></div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>window.vrInitial = @json($data);</script>
<script src="{{ asset('vendor/chart.js-4.4.1/chart.umd.min.js') }}"></script>
<script src="{{ asset('js/admin-visitors.js') }}?v={{ @filemtime(public_path('js/admin-visitors.js')) ?: 1 }}"></script>
@endpush
