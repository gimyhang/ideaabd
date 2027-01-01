@extends('layouts.admin')

@section('title', 'কাউন্টার (POS)')
@section('heading', 'কাউন্টার (POS)')

@section('breadcrumb')
    <li class="breadcrumb-item active">কাউন্টার</li>
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin-pos.css') }}?v={{ @filemtime(public_path('css/admin-pos.css')) }}">
@endpush

@section('actions')
    <div class="ps-actions">
        <button type="button" class="ps-btn ps-btn--warn" data-action="sync" id="psSyncBtn" hidden>
            <i class="fa-solid fa-cloud-arrow-up"></i> <span id="psSyncCount">0</span> অফলাইন বিল
        </button>
        <button type="button" class="ps-btn" data-action="held" title="রাখা বিল (F9)">
            <i class="fa-solid fa-pause"></i> রাখা বিল <span class="ps-count" id="psHeldCount">0</span>
        </button>
        <button type="button" class="ps-btn" data-action="shift" title="শিফটের হিসাব">
            <i class="fa-solid fa-file-invoice"></i> হিসাব
        </button>
        @if($mine)
            <a class="ps-btn" href="{{ route('admin.pos.my-stall') }}"><i class="fa-solid fa-chart-simple"></i> আমার স্টল</a>
        @elseif(!$self && \App\Support\FairStall::ready() && \App\Http\Middleware\RoleMiddleware::canOpen(auth()->user(), 'admin.pos.stalls.index'))
            <a class="ps-btn" href="{{ route('admin.pos.stalls.index') }}"><i class="fa-solid fa-store"></i> স্টল</a>
        @endif
        @unless($self)
        <button type="button" class="ps-btn ps-btn--icon" data-bs-toggle="modal" data-bs-target="#psSettingsModal" title="POS সেটিংস">
            <i class="fa-solid fa-gear"></i>
        </button>
        @endunless
        <button type="button" class="ps-btn ps-btn--icon" data-action="sound" title="শব্দ চালু/বন্ধ">
            <i class="fa-solid fa-volume-high" id="psSoundIcon"></i>
        </button>
        <button type="button" class="ps-btn ps-btn--icon" data-bs-toggle="modal" data-bs-target="#psKeysModal" title="শর্টকাট">
            <i class="fa-solid fa-keyboard"></i>
        </button>
    </div>
@endsection

@section('content')
<div class="ps" id="posApp" data-self="{{ $self ? 1 : 0 }}">

    {{-- register + today --}}
    <section class="ps-top">
        <div class="ps-register" id="psRegister" data-open="{{ $register ? '1' : '0' }}">
            <div class="ps-register__dot"></div>
            <div class="ps-register__text">
                <div class="ps-register__name" data-f="reg-name">{{ $register->name ?? 'রেজিস্টার খোলা নেই' }}</div>
                <div class="ps-register__sub" data-f="reg-sub">{{ $counter ? 'খুলেছেন ' . ($counter['by'] ?? '—') . ', ' . $counter['at'] : ($mine ? $mine->stall->name . ' · ' : '') . 'বিক্রি শুরু করতে রেজিস্টার খুলুন' }}</div>
                <select class="ps-register__pick" id="psCounters" aria-label="কোন রেজিস্টারে বিল হবে" @if(empty($counter['others'])) hidden @endif>
                    @foreach($counter['others'] ?? [] as $o)<option value="{{ $o['id'] }}" @selected($o['id'] === $counter['id'])>{{ $o['name'] }}</option>@endforeach
                </select>
            </div>
            <button type="button" class="ps-link" data-action="open-register" data-f="reg-btn" @if($register && $self) hidden @endif>{{ $register ? 'আরেকটি' : 'খুলুন' }}</button>
        </div>

        <div class="ps-stats" id="psStats">
            <div class="ps-stat"><span>আজ বিক্রি</span><strong data-stat="sales">৳@bn($today['sales'])</strong></div>
            <div class="ps-stat"><span>বিল</span><strong data-stat="bills">@bn($today['bills'])</strong></div>
            <div class="ps-stat"><span>বই</span><strong data-stat="copies">@bn($today['copies'])</strong></div>
            <div class="ps-stat"><span>অনলাইনে</span><strong data-stat="online">৳@bn($today['online'])</strong></div>
            @if($today['here'] !== null)<div class="ps-stat"><span>স্টলে আছে</span><strong data-stat="here">@bn($today['here'])</strong></div>@endif
            <div class="ps-stat ps-stat--cash"><span>ড্রয়ারে</span><strong data-stat="drawer">{{ $today['drawer'] === null ? '—' : '৳' . \App\Support\Bn::num($today['drawer']) }}</strong></div>
        </div>
    </section>

    @if($mine && $arrived = \App\Support\StallHandover::waiting($mine->location_id))<a class="ps-arrived" href="{{ route('admin.pos.my-stall') }}#handover">স্টলে নতুন @bn($arrived->items->sum('sent')) কপি এসেছে। গুনে বুঝে নিন</a>@endif

    <div class="ps-offline" id="psOffline" hidden>
        <i class="fa-solid fa-wifi"></i>
        ইন্টারনেট নেই। বিল এই ডিভাইসে জমা থাকবে, সংযোগ ফিরলে নিজে থেকে সার্ভারে যাবে।
    </div>

    <div class="ps-offline" id="psOthers" hidden></div>

    <div class="ps-tabs" role="tablist">
        <button type="button" class="is-active" data-view="books"><i class="fa-solid fa-book"></i> বই</button>
        <button type="button" data-view="cart"><i class="fa-solid fa-receipt"></i> বিল <span class="ps-count" data-f="cart-count">0</span></button>
    </div>

    <div class="ps-main">
        {{-- books --}}
        <section class="ps-panel ps-books" aria-label="বই">
            <div class="ps-search">
                <i class="fa-solid fa-barcode ps-search__icon"></i>
                <input type="search" id="psSearch" placeholder="বইয়ের নাম, লেখক, ISBN বা বারকোড" autocomplete="off" spellcheck="false" autofocus>
                <kbd class="ps-search__kbd">F2</kbd>
                <button type="button" class="ps-search__cam" data-action="camera" title="ক্যামেরায় স্ক্যান"><i class="fa-solid fa-camera"></i></button>
                <button type="button" class="ps-search__cam" data-action="cover" title="প্রচ্ছদের ছবি দেখে বই খুঁজুন"><i class="fa-solid fa-book-open"></i></button>
            </div>

            {{-- shelves: publisher, then category within it (admin-pos.js fills both from the catalogue, with counts) --}}
            <div class="ps-shelves" id="psChips">
                <div class="ps-chips ps-chips--pubs" id="psPubs" role="tablist" aria-label="প্রকাশনী">
                    <button type="button" class="ps-chip is-active" data-pub="own">আইডিয়া প্রকাশন</button>
                    <button type="button" class="ps-chip" data-pub="all">সব প্রকাশনী</button>
                </div>
                <div class="ps-chips ps-chips--cats" id="psCats" aria-label="বিভাগ"></div>
            </div>

            <div class="ps-search-info" id="psSearchInfo" role="status" hidden></div>
            <div class="ps-grid" id="psGrid"></div>
            <div class="ps-empty" id="psGridEmpty" hidden>
                <i class="fa-solid fa-book-open"></i>
                <p>কোনো বই মেলেনি। অন্য নাম, বারকোড বা বিভাগ দিয়ে দেখুন।</p>
            </div>
            <div class="ps-grid-foot" id="psGridFoot" hidden></div>
        </section>

        {{-- bill --}}
        <aside class="ps-panel ps-cart" aria-label="বিল">
            <header class="ps-cart__head">
                <div>
                    <h2>বিল</h2>
                    <span data-f="cart-summary">খালি</span>
                </div>
                <div class="ps-cart__tools">
                    <button type="button" class="ps-btn ps-btn--sm" data-action="manual" title="হাতে লিখে আইটেম যোগ (F6)">হাতে লিখুন</button>
                    <button type="button" class="ps-btn ps-btn--sm" data-action="hold" title="বিল রেখে দিন (F8)"><i class="fa-solid fa-pause"></i> রাখুন</button>
                    <button type="button" class="ps-btn ps-btn--sm ps-btn--ghost-danger" data-action="clear" title="খালি করুন"><i class="fa-solid fa-trash-can"></i></button>
                </div>
            </header>

            <form class="ps-manual" id="psManual" hidden novalidate autocomplete="off">
                <input type="text" name="title" placeholder="বই বা আইটেমের নাম" maxlength="200" required list="psTitles">
                <datalist id="psTitles"></datalist>
                <input type="number" name="price" placeholder="দাম" min="0" step="any" inputmode="decimal" required>
                <input type="number" name="qty" value="1" min="1" max="999" inputmode="numeric" aria-label="কপি">
                <button type="submit" class="ps-btn ps-btn--primary">যোগ</button>
            </form>

            <div class="ps-exchange" id="psExchange" hidden>
                <span data-f="exchange"></span>
                <button type="button" class="ps-link" data-action="exchange-off">বাদ দিন</button>
            </div>
            <ul class="ps-lines" id="psLines"></ul>
            <div class="ps-lines-empty" id="psLinesEmpty">
                <i class="fa-solid fa-barcode"></i>
                <p>বারকোড স্ক্যান করুন বা বইয়ে চাপুন</p>
            </div>

            <div class="ps-cart__body">
                @if($self)
                    <p class="ps-seller__own">সেলার: <b>{{ $self }}</b> · ছাড় সর্বোচ্চ @bn($limit)%</p>
                @elseif($sellers)
                    <label class="ps-seller" for="psSeller"><span class="ps-label">সেলার</span>
                        <select id="psSeller">
                            <option value="">অফিসের বিক্রি</option>
                            @foreach($sellers as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                        </select></label>
                @endif
                <div class="ps-customer">
                    <input type="tel" id="psPhone" inputmode="tel" placeholder="ফোন (ঐচ্ছিক)" autocomplete="off" maxlength="20">
                    <input type="text" id="psName" placeholder="গ্রাহকের নাম" autocomplete="off" maxlength="150">
                    <button type="button" class="ps-customer__hint" id="psCustomerHint" hidden></button>
                    <input type="text" id="psNote" class="ps-customer__wide" placeholder="নোট (ঐচ্ছিক)" autocomplete="off" maxlength="300">
                    <label class="ps-customer__wide ps-expected" id="psExpectedBox" hidden><span class="ps-label">প্রি-অর্ডারের বই দেবেন</span><input type="date" id="psExpected" min="{{ today()->toDateString() }}"></label>
                </div>

                <div class="ps-discount">
                    <div class="ps-discount__row">
                        <span class="ps-label">ছাড়</span>
                        <div class="ps-seg" role="group">
                            <button type="button" class="is-active" data-disc-mode="percent">%</button>
                            <button type="button" data-disc-mode="flat">৳</button>
                        </div>
                        <input type="number" id="psDiscount" min="0" step="any" inputmode="decimal" value="0">
                    </div>
                    <div class="ps-presets" id="psPresets">
                        @foreach($settings['presets'] as $p)
                            <button type="button" data-preset="{{ $p }}" @class(['is-active' => $p === 0])>{{ \App\Support\Bn::num($p) }}%</button>
                        @endforeach
                    </div>
                    <label class="ps-print"><input type="checkbox" id="psKeepDiscount"> সব বিলে এই ছাড় রাখুন</label>
                </div>

                <dl class="ps-sum">
                    <div><dt>মোট</dt><dd data-f="subtotal">৳০</dd></div>
                    <div class="ps-sum__disc" hidden><dt>ছাড়</dt><dd data-f="discount">−৳০</dd></div>
                    <div class="ps-sum__back" hidden><dt>ফেরত বইয়ের দাম</dt><dd data-f="credit">−৳০</dd></div>
                    <div class="ps-sum__total"><dt data-f="total-word">দিতে হবে</dt><dd data-f="total">৳০</dd></div>
                </dl>

                <div class="ps-methods" id="psMethods" role="radiogroup" aria-label="পেমেন্ট">
                    @foreach($methods as $key => $m)
                        <label class="ps-method-opt" style="--m: {{ $m['color'] }}">
                            <input type="radio" name="psMethod" value="{{ $key }}" data-kind="{{ $m['kind'] }}" @checked($loop->first)>
                            <span>{{ $m['label'] }}</span>
                        </label>
                    @endforeach
                </div>

                {{-- cash: what the customer hands over, and the change --}}
                <div class="ps-pay" data-pay="cash">
                    <div class="ps-pay__row">
                        <label for="psTendered" class="ps-label">পেলাম</label>
                        <input type="number" id="psTendered" min="0" step="any" inputmode="decimal" placeholder="০">
                        <div class="ps-change"><span>ফেরত</span><strong data-f="change">৳০</strong></div>
                    </div>
                    <div class="ps-notes" id="psNotes"></div>
                </div>

                {{-- mobile banking / card --}}
                <div class="ps-pay" data-pay="online" hidden>
                    <div class="ps-pay__to" data-f="pay-to" hidden></div>
                    <input type="text" id="psTrx" class="font-monospace" placeholder="TrxID / রেফারেন্স (ঐচ্ছিক)" maxlength="100" autocomplete="off" spellcheck="false">
                </div>

                {{-- part cash, part online --}}
                <div class="ps-pay" data-pay="split" hidden>
                    <div class="ps-pay__row">
                        <label for="psSplitCash" class="ps-label">ক্যাশে</label>
                        <input type="number" id="psSplitCash" min="0" step="any" inputmode="decimal" placeholder="০">
                        <div class="ps-change"><span>অনলাইনে</span><strong data-f="split-online">৳০</strong></div>
                    </div>
                    <input type="text" id="psSplitTrx" class="font-monospace" placeholder="অনলাইন অংশের TrxID (ঐচ্ছিক)" maxlength="100" autocomplete="off" spellcheck="false">
                </div>

                <div class="ps-cart__foot">
                    <label class="ps-print"><input type="checkbox" id="psAutoPrint" checked> রসিদ প্রিন্ট</label>
                    <button type="button" class="ps-checkout" id="psCheckout" data-action="checkout" disabled>
                        <span data-f="checkout-label">বিল করুন</span> <kbd>F4</kbd>
                    </button>
                </div>
            </div>
        </aside>
    </div>

    {{-- phone: running bill at the bottom while choosing books --}}
    <div class="ps-mobilebar" id="psMobileBar" hidden>
        <button type="button" data-view="cart"><small data-f="cart-summary">খালি</small><strong data-f="total">৳০</strong><span class="ps-mobilebar__go">বিল দেখুন</span></button>
        <button type="button" class="ps-mobilebar__cash" data-action="cash">ক্যাশ নিয়ে বিল করুন</button>
    </div>

    <section class="ps-panel ps-sales" id="psPeople" @if(!$people && !($goal ?? null)) hidden @endif>
        @include('admin.pos.partials.sellers', ['links' => auth()->user()->isAdmin()])
    </section>

    {{-- today's bills --}}
    <section class="ps-panel ps-sales">
        <header class="ps-sales__head">
            <div>
                <h2 data-f="bills-title">আজকের বিল</h2>
                <span>আজ বাতিল <span data-stat="voided">@bn($today['voided'])</span></span>
            </div>
            <div class="ps-sales__find">
                <input type="search" id="psSalesSearch" placeholder="রসিদ, ফোন, বই খুঁজুন" autocomplete="off">
                <input type="date" id="psSalesDay" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" aria-label="কোন দিনের বিল">
                <button type="button" class="ps-btn ps-btn--sm" data-action="all-days">সব দিন</button>
            </div>
        </header>
        <div class="table-responsive">
            <table class="ps-table">
                <thead>
                    <tr><th>রসিদ</th><th>গ্রাহক</th><th>সেলার</th><th>বই</th><th>মাধ্যম</th><th class="text-end">টাকা</th><th></th></tr>
                </thead>
                <tbody id="psSalesRows">
                    {!! $bills['rows'] !!}
                </tbody>
            </table>
        </div>
        <button type="button" class="ps-more" id="psMore" data-action="more-bills" @if($bills['rows_total'] <= $bills['rows_shown']) hidden @endif>আরও <span data-f="bills-left">@bn($bills['rows_total'] - $bills['rows_shown'])</span>টি বিল দেখুন</button>
    </section>
</div>

{{-- books of an older bill come back --}}
<div class="modal fade ps-modal" id="psExchangeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="psExchangeForm" novalidate>
            <div class="modal-header">
                <h5 class="modal-title">কোন বই ফেরত নিলেন</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ"></button>
            </div>
            <div class="modal-body" id="psExchangeLines"></div>
            <div class="modal-footer">
                <button type="submit" class="ps-btn ps-btn--primary w-100">নতুন বই বাছুন</button>
            </div>
        </form>
    </div>
</div>

{{-- find a book from a photo of its cover (admin/books/scan in a frame; it posts back the book to add) --}}
<div class="modal fade ps-modal" id="psCoverModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-fullscreen-sm-down">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">প্রচ্ছদ দেখে খুঁজুন</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ"></button>
            </div>
            <div class="modal-body p-0">
                <iframe id="psCoverFrame" data-src="{{ route('admin.books.scan', ['embed' => 1]) }}" title="প্রচ্ছদ দেখে খুঁজুন" allow="camera" style="width: 100%; height: min(80vh, 760px); border: 0; display: block;"></iframe>
            </div>
        </div>
    </div>
</div>

{{-- camera scanner --}}
<div class="modal fade ps-modal" id="psCameraModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">ক্যামেরায় স্ক্যান</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ"></button>
            </div>
            <div class="modal-body">
                <div class="ps-cam" id="psCamBox"><div class="ps-cam__frame"></div></div>
                <div class="ps-cam__status">
                    <span>স্ক্যান হয়েছে: <strong data-f="cam-count">০</strong></span>
                    <span data-f="cam-state">ক্যামেরা চালু হচ্ছে…</span>
                </div>
                <div class="ps-cam__last" data-f="cam-last" hidden></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="ps-checkout w-100" data-bs-dismiss="modal" data-view="cart">শেষ, বিল দেখুন</button>
            </div>
        </div>
    </div>
</div>

{{-- held bills --}}
<div class="modal fade ps-modal" id="psHeldModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">রাখা বিল</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ"></button>
            </div>
            <div class="modal-body" id="psHeldList"></div>
        </div>
    </div>
</div>

{{-- shift report + close register --}}
<div class="modal fade ps-modal" id="psShiftModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">শিফটের হিসাব</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ"></button>
            </div>
            <div class="modal-body">
                <div id="psShiftBody"><div class="ps-loading"><i class="fa-solid fa-spinner fa-spin"></i></div></div>
                <div class="ps-form-error" id="psUnsentWarn" hidden></div>
                <form id="psCloseForm" class="ps-close" hidden novalidate>
                    <label class="ps-label" for="psClosingCash">ড্রয়ারে গুনে পেলাম</label>
                    <div class="ps-close__row">
                        <input type="number" id="psClosingCash" name="closing_cash" min="0" step="any" inputmode="decimal" required>
                        <span class="ps-close__diff" data-f="close-diff"></span>
                    </div>
                    <input type="text" name="notes" placeholder="নোট (ঐচ্ছিক)" maxlength="500">
                    <div class="ps-form-error" data-f="error" hidden></div>
                    <button type="submit" class="ps-btn ps-btn--danger w-100">রেজিস্টার বন্ধ করুন</button>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="ps-btn" data-action="print-shift">প্রিন্ট</button>
                <button type="button" class="ps-btn" data-bs-dismiss="modal">বন্ধ</button>
            </div>
        </div>
    </div>
</div>

{{-- open register --}}
<div class="modal fade ps-modal" id="psOpenModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="psOpenForm" novalidate>
            <div class="modal-header">
                <h5 class="modal-title">রেজিস্টার খুলুন</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ"></button>
            </div>
            <div class="modal-body ps-form">
                @if($mine)
                    <p class="ps-hint mb-2">স্টল: <b>{{ $mine->stall->name }}</b></p>
                @else
                <label class="ps-label" for="psRegName">নাম</label>
                <input id="psRegName" name="name" maxlength="150" required value="{{ $register ? '' : 'দোকানের কাউন্টার' }}" placeholder="দোকানের কাউন্টার">
                <label class="ps-label" for="psRegLoc">জায়গা</label>
                <input id="psRegLoc" name="location" maxlength="150">
                <label class="ps-label" for="psRegPlace">কোন স্টক থেকে বিক্রি</label>
                @if($places->count() > 1)
                    <select id="psRegPlace" name="location_id">
                        @foreach($places as $p)
                            <option value="{{ $p->is_central ? '' : $p->id }}" data-name="{{ $p->is_central ? '' : $p->name }}">{{ $p->name }} · {{ \App\Support\Bn::num((int) $p->units) }} কপি</option>
                        @endforeach
                    </select>
                @else
                    <div class="ps-hint">মূল গুদাম@unless($self) · <a href="{{ route(\App\Support\FairStall::ready() ? 'admin.pos.stalls.index' : 'admin.inventory.locations') }}">স্টল যোগ করুন</a>@endunless</div>
                @endif
                @endif
                <label class="ps-label" for="psRegCash">ড্রয়ারে শুরুর ক্যাশ</label>
                <input id="psRegCash" name="opening_cash" type="number" min="0" step="any" inputmode="decimal" required value="0">
                <div class="ps-form-error" data-f="error" hidden></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="ps-btn" data-bs-dismiss="modal">বাতিল</button>
                <button type="submit" class="ps-btn ps-btn--primary">খুলুন</button>
            </div>
        </form>
    </div>
</div>

{{-- counter settings --}}
<div class="modal fade ps-modal" id="psSettingsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="psSettingsForm" novalidate>
            <div class="modal-header">
                <h5 class="modal-title">POS সেটিংস</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ"></button>
            </div>
            <div class="modal-body ps-form">
                <label class="ps-switch">
                    <input type="checkbox" name="sell_without_stock" @checked($settings['sell_without_stock'])>
                    <span><strong>স্টক না থাকলেও বিক্রি</strong><small>সিস্টেমে স্টক ০ হলেও বই বিলে নেওয়া যাবে। স্টক ০-এর নিচে নামবে না।</small></span>
                </label>
                <label class="ps-switch">
                    <input type="checkbox" name="edit_price" @checked($settings['edit_price'])>
                    <span><strong>বিলে দাম বদলানো</strong><small>বিলের দামে চাপ দিয়ে ওই বইয়ের দাম বদলানো যাবে। রসিদে আসল দামও থাকবে।</small></span>
                </label>
                <label class="ps-label" for="psPresetInput">ছাড়ের বোতাম (%)</label>
                <input id="psPresetInput" name="presets" value="{{ implode(', ', $settings['presets']) }}" placeholder="0, 10, 15, 20, 25" maxlength="100">
                <label class="ps-label" for="psAlertOff">এর বেশি ছাড় দিলে অ্যাডমিন খবর পাবেন (%)</label>
                <input id="psAlertOff" name="alert_discount" type="number" min="0" max="100" inputmode="numeric" value="{{ $settings['alert_discount'] }}">
                <div class="ps-form-error" data-f="error" hidden></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="ps-btn" data-bs-dismiss="modal">বাতিল</button>
                <button type="submit" class="ps-btn ps-btn--primary">সংরক্ষণ</button>
            </div>
        </form>
    </div>
</div>

{{-- shortcuts --}}
<div class="modal fade ps-modal" id="psKeysModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">শর্টকাট</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ"></button>
            </div>
            <div class="modal-body">
                <dl class="ps-keys">
                    <dt><kbd>F2</kbd></dt><dd>খোঁজা / স্ক্যান</dd>
                    <dt><kbd>লিখুন</kbd></dt><dd>প্রথম বইটি বিলে</dd>
                    <dt><kbd>F4</kbd></dt><dd>বিল করুন</dd>
                    <dt><kbd>F6</kbd></dt><dd>হাতে লিখে আইটেম যোগ</dd>
                    <dt><kbd>F8</kbd></dt><dd>বিল রেখে দিন</dd>
                    <dt><kbd>F9</kbd></dt><dd>রাখা বিল</dd>
                </dl>
            </div>
        </div>
    </div>
</div>

<script type="application/json" id="posConfig">@json($posConfig)</script>
@endsection

@push('scripts')
    <script src="{{ asset('vendor/quagga2-1.8.4/quagga.min.js') }}" defer></script>
    <script src="{{ asset('js/admin-pos.js') }}?v={{ @filemtime(public_path('js/admin-pos.js')) }}" defer></script>
@endpush
