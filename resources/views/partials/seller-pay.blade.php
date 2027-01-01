{{-- Month history, what stands behind the chosen month's commission, payments and requests.
     $seller, $history, $month, $lines, $bills, $payouts, $requests, $closed, $admin: bool --}}
@php
    use App\Models\SellerPayPlan;
    use App\Models\SellerPayout;
    use App\Support\Bn;

    $monthName = fn (string $m) => Bn::digits(\Illuminate\Support\Carbon::createFromFormat('!Y-m', $m)->locale('bn')->translatedFormat('F Y'));
    $pageUrl = fn (string $m) => $admin ? route('admin.registrations.pay', [$seller, 'month' => $m]) : route('subadmin.pay', ['month' => $m]);
    $tk = fn ($v) => Bn::tk($v);
    $date = fn ($d) => Bn::date($d);
    $row = $history[$month] ?? null;
    $perBill = collect($lines)->filter(fn ($l) => $l['bill'])->groupBy(fn ($l) => $l['bill']->id)
        ->map(fn ($set) => ['earned' => $set->where('confirmed', true)->sum('commission'), 'waiting' => $set->where('confirmed', false)->sum('commission')]);
@endphp
<link rel="stylesheet" href="{{ asset('css/seller-3d.css') }}?v={{ @filemtime(public_path('css/seller-3d.css')) ?: 1 }}">

@include('seller.partials.flash')

<section class="s3d-card" style="--c:#8b5cf6">
    <h3>মাসভিত্তিক হিসাব</h3>
    @if(!$history)
        <p class="mb-0 small text-muted">বেতন / কমিশন এখনো ঠিক করা হয়নি।</p>
    @else
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0 sp-cards" data-no-wrap data-rsp="off">
                <thead><tr class="small"><th>মাস</th><th class="text-end">নিশ্চিত ভিত্তি</th><th class="text-end">টার্গেট</th><th class="text-end">বেতন</th><th class="text-end">কমিশন</th><th class="text-end">বোনাস</th><th class="text-end">মোট</th><th class="text-end">সমন্বয়</th><th class="text-end">পরিশোধ</th><th class="text-end">বাকি</th></tr></thead>
                <tbody>
                    @foreach($history as $m => $h)
                        <tr @class(['table-active' => $m === $month, 'sp-old' => $loop->index >= 12 && $m !== $month && $h['due'] <= 0]) @if($loop->index >= 12 && $m !== $month && $h['due'] <= 0) hidden @endif>
                            <td class="full"><a href="{{ $pageUrl($m) }}" class="fw-bold">{{ $monthName($m) }}</a>@if($h['closed'])<div class="small text-muted">বন্ধ</div>@endif</td>
                            <td class="text-end" data-label="নিশ্চিত ভিত্তি">{{ $tk($h['base']) }}@if($h['pending'] > 0)<div class="small text-warning-emphasis">অপেক্ষমাণ {{ $tk($h['pending']) }}</div>@endif</td>
                            <td class="text-end" data-label="টার্গেট">@if($h['target'] > 0){{ Bn::num($h['progress']) }}% {{ $h['met'] ? '✓' : '' }}<div class="small text-muted">{{ $tk($h['target']) }}</div>@elseif($h['team_target'] <= 0)—@endif @if($h['team_target'] > 0)<div class="small text-muted">সবার মিলে {{ Bn::num($h['team_progress']) }}%{{ $h['team_met'] ? ' ✓' : '' }}, {{ $tk($h['team_target']) }}</div>@endif</td>
                            <td class="text-end" data-label="বেতন">{{ $tk($h['salary']) }}</td>
                            <td class="text-end" data-label="কমিশন">{{ $tk($h['commission']) }}@if($h['clawback'] < 0)<div class="small text-danger">বাতিল বিক্রির ফেরত −{{ $tk(-$h['clawback']) }}</div>@endif @if($h['released'] > 0)<div class="small text-muted">আগের মাসের আটকানো {{ $tk($h['released']) }} সহ</div>@elseif($h['held'] > 0)<div class="small text-warning-emphasis">টার্গেটের অপেক্ষায় {{ $tk($h['held']) }}</div>@endif</td>
                            <td class="text-end" data-label="বোনাস">{{ $tk($h['bonus']) }}</td>
                            <td class="text-end fw-bold" data-label="মোট">{{ $tk($h['total']) }}</td>
                            <td class="text-end" data-label="সমন্বয়" title="খরচ ফেরত − অগ্রিম − কর্তন">{{ $h['net'] < 0 ? '−' . $tk(-$h['net']) : ($h['net'] > 0 ? '+' . $tk($h['net']) : '—') }}@if($h['carry'] < 0)<div class="small text-muted">আগের মাসের −{{ $tk(-$h['carry']) }}</div>@endif</td>
                            <td class="text-end text-success" data-label="পরিশোধ">{{ $tk($h['paid']) }}</td>
                            <td data-label="বাকি" class="text-end fw-bold {{ $h['due'] > 0 ? 'text-danger' : 'text-muted' }}">{{ $h['due'] < 0 ? 'অতিরিক্ত ' . $tk(-$h['due']) : $tk($h['due']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr class="fw-bold"><td class="full">সব মাস মিলিয়ে</td><td colspan="2"></td>@foreach(['salary' => 'বেতন', 'commission' => 'কমিশন', 'bonus' => 'বোনাস', 'total' => 'মোট'] as $k => $label)<td class="text-end" data-label="{{ $label }}">{{ $tk(array_sum(array_column($history, $k))) }}</td>@endforeach<td></td><td class="text-end" data-label="পরিশোধ">{{ $tk(array_sum(array_column($history, 'paid'))) }}</td><td class="text-end" data-label="বাকি">{{ $tk(array_sum(array_column($history, 'due'))) }}</td></tr></tfoot>
            </table>
        </div>
        @if(count($history) > 12)<button type="button" class="btn btn-sm btn-link" onclick="document.querySelectorAll('.sp-old').forEach(r => r.hidden = false); this.remove()">এক বছরের আগের মাসগুলোও দেখুন</button>@endif
        @include('seller.partials.month-chart')
    @endif
</section>

@if($admin && $row && $row['due'] > 0)
    @php
        $payNow = max(0, min($row['due'], $row['due_now']));
        $ask = $requests->first(fn ($r) => $r->type === 'payout' && $r->status === 'open' && $r->month === $month);
        $offer = $ask && $ask->amount > 0 ? min((float) $ask->amount, $row['due']) : ($payNow >= 1 ? $payNow : $row['due']);
    @endphp
    <section class="s3d-card" id="pay" style="--c:#059669">
        <h3>পরিশোধ লিখুন — {{ $monthName($month) }}</h3>
        <form method="POST" action="{{ route('admin.registrations.payout', $seller) }}" class="row g-3" data-pay-form>
            @csrf
            <input type="hidden" name="client_uid" value="{{ \Illuminate\Support\Str::uuid() }}">
            <input type="hidden" name="month" value="{{ $month }}">
            <div class="col-md-3"><label class="form-label small fw-semibold" for="po_amount">টাকা (৳)</label>
                <input type="number" step="0.01" min="1" max="{{ $row['due'] }}" name="amount" id="po_amount" class="form-control" value="{{ old('amount', $offer) }}" required>
                <div class="form-text">আজ পর্যন্ত পাওনা {{ $tk($payNow) }}@if($row['due_now'] < $row['due']), পুরো মাসে {{ $tk($row['due']) }}@endif</div>
                @if($ask)<div class="form-text">সেলার {{ $tk($ask->amount) }} চেয়েছেন। টাকা দিলে আবেদনটি নিজে শেষ হবে।</div>@endif</div>
            <div class="col-md-3"><label class="form-label small fw-semibold" for="po_method">মাধ্যম</label>
                <select name="method" id="po_method" class="form-select">@foreach(SellerPayout::METHODS as $k => $label)<option value="{{ $k }}" @selected(old('method', $account['method'] ?? 'cash') === $k)>{{ $label }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label small fw-semibold" for="po_date">তারিখ</label>
                <input type="date" name="paid_on" id="po_date" class="form-control" min="{{ $month }}-01" max="{{ now()->toDateString() }}" value="{{ old('paid_on', now()->toDateString()) }}" required></div>
            <div class="col-md-3"><label class="form-label small fw-semibold" for="po_ref">লেনদেন নম্বর</label>
                <input type="text" name="reference" id="po_ref" class="form-control" maxlength="100" value="{{ old('reference') }}" autocomplete="off"><div class="form-text">বিকাশ, নগদ বা ব্যাংকে দিলে লিখতেই হবে।</div></div>
            <div class="col-12"><label class="form-label small fw-semibold" for="po_note">মন্তব্য</label>
                <input type="text" name="note" id="po_note" class="form-control" maxlength="500" value="{{ old('note') }}"></div>
            @if($row['due_now'] < $row['due'])<div class="col-12"><label class="form-check"><input type="checkbox" class="form-check-input" name="ahead" value="1" id="po_ahead" data-now="{{ $payNow }}" @checked(old('ahead'))> <span class="form-check-label">আগাম দিচ্ছি (মাসের বাকি দিনের বেতনও)</span></label></div>@endif
            @if(($asEmployee ?? collect())->isNotEmpty())<div class="col-12"><label class="form-check"><input type="checkbox" class="form-check-input" name="also_employee" value="1" @checked(old('also_employee'))> <span class="form-check-label">কর্মচারী হিসেবে পাওয়া বেতনের সঙ্গে দুবার হচ্ছে না, দেখে নিয়েছি</span></label></div>@endif
            <div class="col-12"><button type="submit" class="s3d-btn s3d-btn--green">পরিশোধ সংরক্ষণ করুন</button></div>
        </form>
    </section>
@endif

<section class="s3d-card" style="--c:#0ea5e9">
    <h3>{{ $monthName($month) }} — বিল ও যাচাই</h3>
    @if($admin)<p class="small text-muted">নগদ টাকা জমা অনুমোদন করলেই নিজে নিজে যাচাই হয়। বিকাশ, নগদ (Nagad), কার্ড ও ব্যাংকের টাকা পেয়েছেন মিলিয়ে নিয়ে এখানে টিক দিন।</p>@endif
    @if($bills->isEmpty())
        <p class="mb-0 small text-muted">এ মাসে কোনো ইনভয়েস নেই।</p>
    @else
        <form method="POST" action="{{ $admin ? route('admin.registrations.verify-bills', $seller) : '#' }}">
            @csrf
            <div class="table-responsive">
                <table class="table table-sm align-middle sp-cards" data-no-wrap data-rsp="off">
                    <thead><tr class="small">@if($admin)<th><input type="checkbox" class="form-check-input" aria-label="যাচাই বাকি সব বাছুন" title="যাচাই বাকি সব বাছুন" onclick="this.closest('table').querySelectorAll('tbody input[data-open]').forEach(c => c.checked = this.checked)"></th>@endif<th>বিল</th><th>গ্রাহক</th><th class="text-end">মোট</th><th class="text-end">আদায়</th><th class="text-end">কমিশন</th><th>যাচাই</th></tr></thead>
                    <tbody>
                        @foreach($bills as $bill)
                            @php
                                $confirmed = (float) $bill->confirmed_sum;
                                $open = round((float) $bill->paid_amount - $confirmed, 2);
                            @endphp
                            <tr>
                                @if($admin)<td><input type="checkbox" class="form-check-input" name="bill_ids[]" value="{{ $bill->id }}" @if($open > 0) data-open @endif aria-label="{{ $bill->bill_no }}"></td>@endif
                                <td class="full"><a href="{{ route('subadmin.bills.show', $bill) }}" class="fw-semibold">{{ $bill->bill_no }}</a><div class="small text-muted">{{ $date($bill->bill_date) }}</div></td>
                                <td class="full" data-label="গ্রাহক">{{ $bill->customer_name }}</td>
                                <td class="text-end" data-label="মোট">{{ $tk($bill->total) }}</td>
                                <td class="text-end" data-label="আদায়">{{ $tk($bill->paid_amount) }}</td>
                                <td class="text-end" data-label="কমিশন">
                                    @php $own = $perBill->get($bill->id); @endphp
                                    {{ $tk($own['earned'] ?? 0) }}
                                    @if(($own['waiting'] ?? 0) > 0)<div class="small text-warning-emphasis">+{{ $tk($own['waiting']) }} অপেক্ষমাণ</div>@endif
                                </td>
                                <td data-label="যাচাই">
                                    @if($open > 0)<span class="badge bg-warning text-dark">{{ $tk($open) }} যাচাই বাকি</span>
                                    @elseif($bill->verified_at || $confirmed > 0)<span class="badge bg-success">যাচাই করা</span>
                                    @else<span class="badge bg-secondary">টাকা আসেনি</span>@endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($admin)
                <button type="submit" name="action" value="verify" class="s3d-btn s3d-btn--blue">বাছাই করা বিল যাচাই করুন</button>
                @if(!$closed)<button type="submit" name="action" value="unverify" class="s3d-btn s3d-btn--slate" onclick="return confirm('বাছাই করা বিলের যাচাই বাতিল হবে। টাকা মূল হিসাব থেকে ও কমিশন সেলারের হিসাব থেকে সরে যাবে। বাতিল করবেন?')">যাচাই বাতিল</button>
                @else<span class="small text-muted">মাসটি বন্ধ, তাই যাচাই বাতিল করা যাবে না।</span>@endif
            @endif
        </form>
    @endif
</section>

@php $orderLines = collect($lines)->filter(fn ($l) => $l['order']); @endphp
@if($orderLines->isNotEmpty())
    <section class="s3d-card" style="--c:#0891b2">
        <h3>{{ $monthName($month) }} — অনলাইন অর্ডার</h3>
        @foreach($orderLines as $l)
            <div class="sb-line"><span><b>{{ $l['order']->order_number }}</b> · {{ $date($l['date']) }}</span><span class="text-end">{{ $tk($l['amount']) }}<small class="d-block text-success">কমিশন {{ $tk($l['commission']) }}</small></span></div>
        @endforeach
    </section>
@endif

@php $counterLines = collect($lines)->filter(fn ($l) => $l['pos'] ?? null); @endphp
@if($counterLines->isNotEmpty())
    <section class="s3d-card" style="--c:#b45309">
        <h3>{{ $monthName($month) }} — কাউন্টারে বিক্রি</h3>
        @foreach($counterLines as $l)
            <div class="sb-line"><span><b>{{ $l['pos']->receipt_no }}</b> · {{ $date($l['date']) }}@if($l['amount'] < 0) · ফেরত@endif</span><span class="text-end">{{ $tk($l['amount']) }}@if(!$l['confirmed'])<small class="d-block text-warning-emphasis">{{ $l['why'] ?? 'নিশ্চিত হওয়া বাকি' }}, কমিশন {{ $tk($l['value']) }}</small>@elseif($l['value'] != 0 && $l['commission'] == 0)<small class="d-block text-warning-emphasis">টার্গেটের অপেক্ষায় {{ $tk($l['value']) }}</small>@else<small class="d-block text-success">কমিশন {{ $tk($l['commission']) }}</small>@endif</span></div>
        @endforeach
    </section>
@endif

@if(!$admin && $row)
    <section class="s3d-card" style="--c:#7c3aed">
        <h3>অফিসে জানান</h3>
        <div class="row g-3">
            <form method="POST" action="{{ route('subadmin.requests.store') }}" class="col-md-6">
                @csrf <input type="hidden" name="type" value="payout"><input type="hidden" name="month" value="{{ $month }}">
                <label class="form-label small fw-semibold" for="rq_amount">{{ $monthName($month) }}-এর টাকা চাই (৳)</label>
                <div class="d-flex flex-wrap gap-2"><input type="number" step="0.01" min="1" max="{{ max(0, $row['due_now']) }}" name="amount" id="rq_amount" class="form-control" style="max-width: 180px" value="{{ $row['due_now'] >= 1 ? $row['due_now'] : '' }}" @disabled($row['due_now'] < 1) required>
                    <button class="s3d-btn s3d-btn--green" @disabled($row['due_now'] < 1)>আবেদন করুন</button></div>
                @if($row['due_now'] < 1)<p class="small text-muted mb-0 mt-1">এই মাসে এখন কোনো পাওনা নেই।</p>@endif
            </form>
            <form method="POST" action="{{ route('subadmin.requests.store') }}" class="col-md-6">
                @csrf <input type="hidden" name="type" value="objection"><input type="hidden" name="month" value="{{ $month }}">
                <label class="form-label small fw-semibold" for="rq_message">হিসাবে ভুল মনে হলে লিখুন</label>
                <div class="d-flex flex-wrap gap-2"><input type="text" name="message" id="rq_message" class="form-control flex-grow-1" style="width: auto; min-width: 180px" maxlength="1000" value="{{ old('message') }}" required>
                    <button class="s3d-btn s3d-btn--amber">পাঠান</button></div>
            </form>
        </div>
    </section>
@endif

@if($requests->isNotEmpty())
    <section class="s3d-card" style="--c:#7c3aed">
        <h3>আবেদন ও আপত্তি</h3>
        @foreach($requests as $ask)
            @include('seller.partials.request-row', ['ask' => $ask, 'admin' => $admin])
        @endforeach
    </section>
@endif

<section class="s3d-card" id="payouts" style="--c:#d97706">
    <h3>পরিশোধের রেকর্ড ও রসিদ</h3>
    @if($admin && $payouts->total())<p><a class="btn btn-sm btn-outline-success rounded-pill" data-no-loading href="{{ route('admin.registrations.payouts-csv', $seller) }}">সব পরিশোধ CSV নামান</a></p>@endif
    @if($payouts->isEmpty())
        <p class="mb-0 small text-muted">এখনো কোনো পরিশোধ নেই।</p>
    @else
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0 sp-cards" data-no-wrap data-rsp="off">
                <thead><tr class="small"><th>রসিদ</th><th>মাস</th><th>তারিখ</th><th>মাধ্যম</th><th class="text-end">টাকা</th><th></th></tr></thead>
                <tbody>
                    @foreach($payouts as $p)
                        <tr @class(['text-muted' => $p->voided_at])>
                            <td data-label="রসিদ"><a class="fw-semibold" href="{{ $admin ? route('admin.registrations.receipt', [$seller, $p]) : route('subadmin.pay.receipt', $p) }}" target="_blank" rel="noopener">{{ $p->receipt_no }}</a></td>
                            <td data-label="মাস">{{ $monthName($p->month) }}</td>
                            <td data-label="তারিখ">{{ $date($p->paid_on) }}</td>
                            <td data-label="মাধ্যম">{{ SellerPayout::METHODS[$p->method] ?? $p->method }}@if($p->reference)<div class="small text-muted">{{ $p->reference }}</div>@endif</td>
                            <td class="text-end fw-bold" data-label="টাকা">@if($p->voided_at)<del>{{ $tk($p->amount) }}</del>@else{{ $tk($p->amount) }}@endif</td>
                            <td>
                                @if($p->voided_at)
                                    <span class="badge bg-danger">বাতিল</span> <span class="small">{{ $p->void_reason }}</span>
                                @elseif($admin)
                                    <details class="mb-1"><summary class="small">সংশোধন</summary>
                                        <form method="POST" action="{{ route('admin.registrations.payout-correct', [$seller, $p]) }}" class="d-grid gap-1 py-1" style="min-width: 200px">
                                            @csrf
                                            <select name="method" class="form-select form-select-sm" aria-label="মাধ্যম">@foreach(SellerPayout::METHODS as $k => $label)<option value="{{ $k }}" @selected($p->method === $k)>{{ $label }}</option>@endforeach</select>
                                            <input name="reference" value="{{ $p->reference }}" maxlength="100" class="form-control form-control-sm" placeholder="লেনদেন নম্বর" aria-label="লেনদেন নম্বর">
                                            <input type="date" name="paid_on" value="{{ $p->paid_on->toDateString() }}" min="{{ $p->month }}-01" max="{{ now()->toDateString() }}" class="form-control form-control-sm" aria-label="তারিখ" required>
                                            <input name="note" value="{{ $p->note }}" maxlength="500" class="form-control form-control-sm" placeholder="মন্তব্য" aria-label="মন্তব্য">
                                            <button class="btn btn-sm btn-primary">সংরক্ষণ</button><span class="small text-muted">টাকার অঙ্ক ভুল হলে রসিদ বাতিল করে নতুন করে লিখুন।</span>
                                        </form></details>
                                    <form method="POST" action="{{ route('admin.registrations.payout-void', [$seller, $p]) }}" class="d-flex gap-2" onsubmit="return confirm('রসিদটি বাতিল করবেন?')">
                                        @csrf
                                        <input type="text" name="void_reason" class="form-control form-control-sm" placeholder="বাতিলের কারণ" maxlength="255" required aria-label="বাতিলের কারণ">
                                        <button type="submit" class="s3d-btn s3d-btn--rose">বাতিল</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
            {{ $payouts->links('pagination::bootstrap-5') }}
    @endif
</section>

@if($admin)
<script>
(() => {
    const form = document.querySelector('[data-pay-form]');
    if (!form) return;
    const amount = form.elements.amount, method = form.elements.method, ref = form.elements.reference, ahead = form.elements.ahead;
    const need = () => { ref.required = method.value !== 'cash'; };
    const early = () => { if (ahead) ahead.required = Number(amount.value) > Number(ahead.dataset.now) + 0.004; };
    method.addEventListener('change', need); amount.addEventListener('input', early); need(); early();
    form.addEventListener('submit', (e) => {
        if (!confirm('৳' + amount.value + ' ' + method.selectedOptions[0].text + '-এ দেওয়া হয়েছে লিখবেন?')) { e.preventDefault(); return; }
        setTimeout(() => form.querySelectorAll('button').forEach(b => b.disabled = true), 0);
    });
})();
</script>
@endif
