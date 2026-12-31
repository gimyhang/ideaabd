{{-- One representative's month. $seller, $month, $figures, $cash, $closed, $entries, $stock, $stockLog, $attendance, $admin: bool --}}
@php
    use App\Models\SellerAttendance;
    use App\Models\SellerEntry;
    use App\Models\SellerStockEntry;
    use App\Support\Bn;

    $money = fn ($v) => ($v < 0 ? '−' : '') . '৳' . Bn::num(abs($v), fmod(round(abs($v), 2), 1) ? 2 : 0);
    $today = now()->toDateString();
    $kinds = $admin ? SellerEntry::KINDS : array_intersect_key(SellerEntry::KINDS, ['expense' => 1, 'handover' => 1]);
    $pageUrl = $admin ? route('admin.seller-ledger.show', $seller) : route('subadmin.ledger');
    $open = old('kind', 'expense');
@endphp
<link rel="stylesheet" href="{{ asset('css/seller-3d.css') }}?v={{ @filemtime(public_path('css/seller-3d.css')) ?: 1 }}">
<style>
    .sl-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: .7rem; margin-bottom: 1rem; }
    .sl-kind[hidden] { display: none; }
    .sl-acts { display: flex; flex-wrap: wrap; gap: .35rem; }
    .sl-acts input { min-width: 110px; flex: 1; }
    .sl-bad { color: #dc2626; font-weight: 800; }
</style>

<div data-no-brief>
    @if($errors->any())
        <div class="alert alert-danger" role="alert">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
    @endif

    <form method="GET" action="{{ $pageUrl }}" class="d-flex flex-wrap gap-2 align-items-end mb-3">
        <div><label class="form-label small fw-semibold mb-1" for="sl_month">মাস</label>
            <input type="month" class="form-control" id="sl_month" name="month" value="{{ $month }}" max="{{ now()->format('Y-m') }}"></div>
        <button class="s3d-btn s3d-btn--blue" type="submit">দেখুন</button>
        @if($closed)<span class="badge bg-dark align-self-center">এই মাসের হিসাব বন্ধ</span>@endif
    </form>

    <div class="sl-grid">
        <div class="s3d-stat"><small>বিক্রি</small><b>{{ $money($figures['sales']) }}</b></div>
        <div class="s3d-stat s3d-stat--green"><small>আদায়</small><b>{{ $money($figures['collected']) }}</b></div>
        @if($figures['online'] > 0)<div class="s3d-stat"><small>অনলাইন অর্ডার</small><b>{{ $money($figures['online']) }}</b></div>@endif
        @if($figures['pos'] > 0)<div class="s3d-stat"><small>কাউন্টারে বিক্রি</small><b>{{ $money($figures['pos']) }}</b></div>@endif
        <div class="s3d-stat s3d-stat--amber"><small>অনুমোদিত খরচ</small><b>{{ $money($figures['expense']) }}</b></div>
        <div class="s3d-stat s3d-stat--violet"><small>বেতন, কমিশন ও বোনাস</small><b>{{ $money($figures['earned']) }}</b></div>
        <div class="s3d-stat s3d-stat--green"><small>{{ $figures['payable'] < 0 ? 'অতিরিক্ত নেওয়া হয়েছে' : ($admin ? 'সেলার পাবেন' : 'আমার পাওনা') }}</small><b>{{ $money(abs($figures['payable'])) }}</b></div>
        <div class="s3d-stat {{ $cash > 0 ? 's3d-stat--amber' : '' }}"><small>হাতে থাকা বিক্রির নগদ (আজ পর্যন্ত)</small><b>{{ $money($cash) }}</b></div>
    </div>

    <section class="s3d-card" style="--c:#8b5cf6">
        <h3>পাওনার হিসাব</h3>
        <table class="table table-sm mb-0" data-no-wrap data-rsp="off">
            <tbody>
                @foreach([['বেতন', 'salary', ''], ['কমিশন', 'commission', ''], ['টার্গেট বোনাস', 'bonus', ''], ['নিজের পকেটের খরচ ফেরত', 'reimburse', '+'], ['অগ্রিম', 'advance', '−'], ['কর্তন', 'deduction', '−'], ['পরিশোধ হয়েছে', 'paid', '−']] as [$label, $key, $sign])
                    <tr><th class="fw-normal">{{ $label }}</th><td class="text-end">{{ $sign }} {{ $money($figures[$key]) }}</td></tr>
                @endforeach
                @if($figures['carry'] < 0)<tr><th class="fw-normal">আগের মাসে বেশি দেওয়া</th><td class="text-end">− {{ $money(abs($figures['carry'])) }}</td></tr>@endif
                <tr class="fw-bold"><th>বাকি পাওনা</th><td class="text-end {{ $figures['payable'] < 0 ? 'sl-bad' : '' }}">{{ $money($figures['payable']) }}</td></tr>
            </tbody>
        </table>
        @if($admin)<p class="mb-0 mt-3"><a class="s3d-btn s3d-btn--green" href="{{ route('admin.registrations.pay', [$seller, 'month' => $month]) }}">বিল যাচাই ও পরিশোধ</a></p>@endif
    </section>

    @if($admin)
        <section class="s3d-card" style="--c:#475569">
            <h3>লাভ-ক্ষতি (শুধু অ্যাডমিন)</h3>
            <p class="mb-1 small">বিক্রি {{ $money($figures['sales'] + $figures['online'] + $figures['pos']) }} − বইয়ের ক্রয়মূল্য {{ $money($figures['cost']) }} − খরচ {{ $money($figures['expense']) }} − বেতন-কমিশন (কর্তন বাদে) {{ $money($figures['earned'] - $figures['deduction']) }}</p>
            <p class="mb-0 fs-5 fw-bold {{ $figures['profit'] < 0 ? 'sl-bad' : 'text-success' }}">{{ $figures['profit'] < 0 ? 'নিট ক্ষতি' : 'নিট লাভ' }}: {{ $money(abs($figures['profit'])) }}</p>
            @if($figures['uncosted'] > 0)<p class="mb-0 mt-1 small sl-bad">{{ Bn::num($figures['uncosted']) }} কপি বইয়ের ক্রয়মূল্য দেওয়া নেই, তাই লাভ বেশি দেখাচ্ছে।</p>@endif
        </section>
    @endif

    @if(!$closed)
        <section class="s3d-card" style="--c:#059669">
            <h3>{{ $admin ? 'খরচ, জমা, অগ্রিম বা কর্তন যোগ করুন' : 'খরচ বা নগদ জমা দিন' }}</h3>
            <form method="POST" action="{{ $admin ? route('admin.seller-ledger.entry', $seller) : route('subadmin.ledger.submit') }}" enctype="multipart/form-data" class="row g-3" id="slForm">
                @csrf
                <div class="col-md-3"><label class="form-label small fw-semibold" for="sl_kind">কী যোগ করবেন</label>
                    <select class="form-select" name="kind" id="sl_kind">@foreach($kinds as $k => $label)<option value="{{ $k }}" @selected($open === $k)>{{ $label }}</option>@endforeach</select></div>
                <div class="col-md-3"><label class="form-label small fw-semibold" for="sl_amount">টাকা (৳)</label>
                    <input type="number" step="0.01" min="1" class="form-control" name="amount" id="sl_amount" value="{{ old('amount') }}" required></div>
                <div class="col-md-3"><label class="form-label small fw-semibold" for="sl_date">তারিখ</label>
                    <input type="date" class="form-control" name="entry_date" id="sl_date" max="{{ $today }}" value="{{ old('entry_date', $today) }}" required></div>
                @foreach(SellerEntry::CATEGORIES as $for => $list)
                    @if(isset($kinds[$for]))
                        <div class="col-md-3 sl-kind" data-for="{{ $for }}"><label class="form-label small fw-semibold">ধরন</label>
                            <select class="form-select" name="category" aria-label="ধরন">@foreach($list as $k => $label)<option value="{{ $k }}" @selected(old('category') === $k)>{{ $label }}</option>@endforeach</select></div>
                    @endif
                @endforeach
                <div class="col-md-3 sl-kind" data-for="expense"><label class="form-label small fw-semibold">টাকা কোথা থেকে</label>
                    <select class="form-select" name="source" aria-label="টাকা কোথা থেকে">@foreach(SellerEntry::SOURCES as $k => $label)<option value="{{ $k }}" @selected(old('source') === $k)>{{ $label }}</option>@endforeach</select></div>
                <div class="col-md-3 sl-kind" data-for="handover advance"><label class="form-label small fw-semibold">মাধ্যম</label>
                    <select class="form-select" name="method" aria-label="মাধ্যম">@foreach(SellerEntry::METHODS as $k => $label)<option value="{{ $k }}" @selected(old('method') === $k)>{{ $label }}</option>@endforeach</select></div>
                @if($admin)
                    <div class="col-md-3 sl-kind" data-for="advance deduction"><label class="form-label small fw-semibold">কোন মাসের পাওনা থেকে</label>
                        <input type="month" class="form-control" name="month" aria-label="কোন মাসের পাওনা থেকে" value="{{ old('month', $month) }}"></div>
                @endif
                <div class="col-md-6"><label class="form-label small fw-semibold" for="sl_note">বিবরণ / কারণ</label>
                    <input type="text" class="form-control" name="note" id="sl_note" maxlength="500" value="{{ old('note') }}"></div>
                <div class="col-md-6"><label class="form-label small fw-semibold" for="sl_receipt">রসিদের ছবি বা PDF (ঐচ্ছিক)</label>
                    <input type="file" class="form-control" name="receipt" id="sl_receipt" accept="image/jpeg,image/png,image/webp,application/pdf"></div>
                <div class="col-12"><button type="submit" class="s3d-btn s3d-btn--green">{{ $admin ? 'হিসাবে যোগ করুন' : 'অনুমোদনের জন্য পাঠান' }}</button></div>
            </form>
        </section>
    @endif

    <section class="s3d-card" style="--c:#0ea5e9">
        <h3>খরচ, জমা, অগ্রিম ও কর্তন</h3>
        @if($entries->isEmpty())
            <p class="mb-0 small text-muted">এ মাসে কিছু নেই।</p>
        @else
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0" data-no-wrap data-rsp="off">
                    <thead><tr class="small"><th>তারিখ</th><th>ধরন</th><th>বিবরণ</th><th class="text-end">টাকা</th><th>অবস্থা</th>@if($admin)<th>কাজ</th>@endif</tr></thead>
                    <tbody>
                        @foreach($entries as $e)
                            <tr>
                                <td class="text-nowrap">{{ Bn::date($e->entry_date) }}</td>
                                <td>{{ SellerEntry::KINDS[$e->kind] ?? $e->kind }}@if($e->category_label)<div class="small text-muted">{{ $e->category_label }}</div>@endif</td>
                                <td>{{ $e->note }}
                                    <div class="small text-muted">{{ collect([SellerEntry::SOURCES[$e->source] ?? null, SellerEntry::METHODS[$e->method] ?? null])->filter()->implode(' · ') }}</div>
                                    @if($e->receipt_path)<a class="small" target="_blank" rel="noopener" href="{{ $admin ? route('admin.seller-ledger.receipt', [$seller, $e]) : route('subadmin.ledger.receipt', $e) }}">রসিদ দেখুন</a>@endif
                                </td>
                                <td class="text-end fw-bold text-nowrap">{{ $money($e->amount) }}</td>
                                <td><span class="badge {{ ['pending' => 'bg-warning text-dark', 'approved' => 'bg-success', 'rejected' => 'bg-danger', 'void' => 'bg-secondary'][$e->status] }}">{{ SellerEntry::STATUSES[$e->status] }}</span>
                                    @if($e->review_note)<div class="small text-muted">{{ $e->review_note }}</div>@endif</td>
                                @if($admin)
                                    <td>
                                        @if(in_array($e->status, ['pending', 'approved']))
                                            <form method="POST" action="{{ route('admin.seller-ledger.review', [$seller, $e]) }}" class="sl-acts">
                                                @csrf
                                                @if($e->status === 'pending')<button class="btn btn-sm btn-success" name="action" value="approve" formnovalidate>অনুমোদন</button>@endif
                                                <input type="text" name="reason" class="form-control form-control-sm" placeholder="বাতিলের কারণ" aria-label="বাতিলের কারণ" maxlength="255" required>
                                                <button class="btn btn-sm btn-outline-danger" name="action" value="{{ $e->status === 'pending' ? 'reject' : 'void' }}">বাতিল</button>
                                            </form>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="s3d-card" style="--c:#d97706" id="stock">
        <h3>সেলারের কাছে থাকা বই</h3>
        @if($stock)
            <div class="table-responsive">
                <table class="table table-sm align-middle" data-no-wrap data-rsp="off">
                    <thead><tr class="small"><th>বই</th><th class="text-end">ইস্যু</th><th class="text-end">বিক্রি</th><th class="text-end">ফেরত</th><th class="text-end">হারানো</th><th class="text-end">হাতে / কম</th></tr></thead>
                    <tbody>
                        @foreach($stock as $s)
                            <tr><td>{{ $s['title'] }}</td><td class="text-end">{{ Bn::num($s['issue']) }}</td><td class="text-end">{{ Bn::num($s['sold']) }}</td><td class="text-end">{{ Bn::num($s['return']) }}</td><td class="text-end">{{ Bn::num($s['lost']) }}</td>
                                <td class="text-end fw-bold {{ $s['remaining'] < 0 ? 'sl-bad' : '' }}">{{ $s['remaining'] < 0 ? 'ইস্যুর চেয়ে ' . Bn::num(-$s['remaining']) . ' বেশি' : Bn::num($s['remaining']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="small text-muted">কোনো বই ইস্যু করা হয়নি।</p>
        @endif
        @if($admin)
            @if(!$closed)
                <form method="POST" action="{{ route('admin.seller-ledger.stock', $seller) }}" class="row g-2 align-items-end" id="slStock">
                    @csrf
                    <div class="col-md-4"><label class="form-label small fw-semibold" for="sl_book">বই (নাম লিখে বেছে নিন)</label>
                        <input class="form-control" name="book" id="sl_book" list="sl_books" autocomplete="off" value="{{ old('book') }}" data-search="{{ route('subadmin.books.search') }}" required>
                        <datalist id="sl_books"></datalist></div>
                    <div class="col-md-2"><label class="form-label small fw-semibold" for="sl_type">কী</label>
                        <select class="form-select" name="type" id="sl_type">@foreach(SellerStockEntry::TYPES as $k => $label)<option value="{{ $k }}" @selected(old('type') === $k)>{{ $label }}</option>@endforeach</select></div>
                    <div class="col-md-2"><label class="form-label small fw-semibold" for="sl_qty">কপি</label>
                        <input type="number" min="1" class="form-control" name="quantity" id="sl_qty" value="{{ old('quantity') }}" required></div>
                    <div class="col-md-2"><label class="form-label small fw-semibold" for="sl_sdate">তারিখ</label>
                        <input type="date" class="form-control" name="entry_date" id="sl_sdate" max="{{ $today }}" value="{{ $today }}" required></div>
                    <div class="col-md-2"><button type="submit" class="s3d-btn s3d-btn--amber w-100">যোগ করুন</button></div>
                </form>
            @endif
            @if($stockLog->isNotEmpty())
                <details class="mt-3"><summary class="small fw-semibold">এ মাসের ইস্যু-ফেরতের তালিকা</summary>
                    @foreach($stockLog as $log)
                        <div class="d-flex flex-wrap gap-2 align-items-center border-bottom py-1 small">
                            <span @class(['text-decoration-line-through text-muted' => $log->voided_at])>{{ Bn::date($log->entry_date) }} · {{ SellerStockEntry::TYPES[$log->type] }} · {{ $log->title }} · {{ Bn::num($log->quantity) }} কপি</span>
                            @if($log->voided_at)<span class="text-danger">{{ $log->void_reason }}</span>
                            @elseif(!$closed)
                                <form method="POST" action="{{ route('admin.seller-ledger.stock-void', [$seller, $log]) }}" class="sl-acts ms-auto">
                                    @csrf
                                    <input type="text" name="reason" class="form-control form-control-sm" placeholder="ভুল হলে কারণ" aria-label="বাতিলের কারণ" maxlength="255" required>
                                    <button class="btn btn-sm btn-outline-danger">বাতিল</button>
                                </form>
                            @endif
                        </div>
                    @endforeach
                </details>
            @endif
        @endif
    </section>

    <section class="s3d-card" style="--c:#e11d48" id="attendance">
        <h3>হাজিরা</h3>
        <p class="mb-2">উপস্থিত <b>{{ Bn::num($attendance['present']) }}</b> · দেরি <b>{{ Bn::num($attendance['late']) }}</b> · অনুপস্থিত <b>{{ Bn::num($attendance['absent']) }}</b></p>
        @if($admin && !$closed)
            <form method="POST" action="{{ route('admin.seller-ledger.attendance', $seller) }}" class="row g-2 align-items-end mb-2">
                @csrf
                <div class="col-md-3"><label class="form-label small fw-semibold" for="sl_adate">তারিখ</label>
                    <input type="date" class="form-control" name="date" id="sl_adate" max="{{ $today }}" value="{{ $today }}" required></div>
                <div class="col-md-3"><label class="form-label small fw-semibold" for="sl_astatus">অবস্থা</label>
                    <select class="form-select" name="status" id="sl_astatus">@foreach(SellerAttendance::STATUSES as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></div>
                <div class="col-md-4"><label class="form-label small fw-semibold" for="sl_anote">মন্তব্য</label>
                    <input class="form-control" name="note" id="sl_anote" maxlength="255"></div>
                <div class="col-md-2"><button type="submit" class="s3d-btn s3d-btn--rose w-100">সংরক্ষণ</button></div>
            </form>
            @if($attendance['suggested'] >= 1)
                <form method="POST" action="{{ route('admin.seller-ledger.entry', $seller) }}" class="alert alert-warning d-flex flex-wrap gap-2 align-items-center" data-keep
                      onsubmit="return confirm('অনুপস্থিতির কর্তন হিসাবে যোগ হবে। নিশ্চিত?')">
                    @csrf
                    <input type="hidden" name="kind" value="deduction"><input type="hidden" name="category" value="absent">
                    <input type="hidden" name="entry_date" value="{{ $today }}"><input type="hidden" name="month" value="{{ $month }}">
                    <input type="hidden" name="amount" value="{{ $attendance['suggested'] }}">
                    <input type="hidden" name="note" value="{{ Bn::num($attendance['absent']) }} দিন অনুপস্থিত">
                    <span>বেতনের অনুপাতে প্রস্তাবিত কর্তন: <b>{{ $money($attendance['suggested']) }}</b></span>
                    <button class="btn btn-sm btn-warning">কর্তন যোগ করুন</button>
                </form>
            @endif
            @if(($attendance['allowance'] ?? 0) >= 1)
                <form method="POST" action="{{ route('admin.seller-ledger.entry', $seller) }}" class="alert alert-success d-flex flex-wrap gap-2 align-items-center" data-keep>
                    @csrf
                    <input type="hidden" name="kind" value="expense"><input type="hidden" name="category" value="other"><input type="hidden" name="source" value="own">
                    <input type="hidden" name="entry_date" value="{{ min($today, \Illuminate\Support\Carbon::createFromFormat('!Y-m', $month)->endOfMonth()->toDateString()) }}"><input type="hidden" name="month" value="{{ $month }}">
                    <input type="hidden" name="amount" value="{{ $attendance['allowance'] }}">
                    <input type="hidden" name="note" value="{{ \App\Support\SellerLedger::ALLOWANCE }}">
                    <span>উপস্থিত দিনের ভাতা: <b>{{ $money($attendance['allowance']) }}</b></span>
                    <button class="btn btn-sm btn-success">ভাতা যোগ করুন</button>
                </form>
            @endif
        @endif
        @forelse($attendance['days'] as $day)
            <span class="badge me-1 mb-1 {{ ['present' => 'bg-success', 'late' => 'bg-warning text-dark', 'absent' => 'bg-danger'][$day->status] }}" title="{{ $day->note }}">{{ Bn::date($day->date) }} · {{ SellerAttendance::STATUSES[$day->status] }}</span>
        @empty
            <p class="mb-0 small text-muted">এ মাসে হাজিরা তোলা হয়নি।</p>
        @endforelse
    </section>
</div>
<script src="{{ asset('js/seller-ledger.js') }}?v={{ @filemtime(public_path('js/seller-ledger.js')) ?: 1 }}" defer></script>
