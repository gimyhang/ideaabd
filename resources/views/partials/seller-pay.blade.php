{{-- Month history, the chosen month's bills, and payments. $seller, $history, $month, $bills, $payouts, $admin: bool --}}
@php
    use App\Models\SellerPayPlan;
    use App\Models\SellerPayout;
    use App\Support\Bn;

    $monthName = fn (string $m) => \Illuminate\Support\Carbon::createFromFormat('!Y-m', $m)->locale('bn')->translatedFormat('F Y');
    $pageUrl = fn (string $m) => $admin ? route('admin.registrations.pay', [$seller, 'month' => $m]) : route('subadmin.pay', ['month' => $m]);
    $row = $history[$month] ?? null;
@endphp
<link rel="stylesheet" href="{{ asset('css/seller-3d.css') }}?v={{ @filemtime(public_path('css/seller-3d.css')) ?: 1 }}">


<section class="s3d-card" style="--c:#8b5cf6">
    <h3>মাসভিত্তিক হিসাব</h3>
    @if(!$history)
        <p class="mb-0 small text-muted">বেতন / কমিশন এখনো ঠিক করা হয়নি।</p>
    @else
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead><tr class="small"><th>মাস</th><th class="text-end">যাচাই করা ভিত্তি</th><th class="text-end">টার্গেট</th><th class="text-end">বেতন</th><th class="text-end">কমিশন</th><th class="text-end">বোনাস</th><th class="text-end">মোট</th><th class="text-end">সমন্বয়</th><th class="text-end">পরিশোধ</th><th class="text-end">বাকি</th></tr></thead>
                <tbody>
                    @foreach($history as $m => $h)
                        <tr @class(['table-active' => $m === $month])>
                            <td><a href="{{ $pageUrl($m) }}" class="fw-bold">{{ $monthName($m) }}</a></td>
                            <td class="text-end">৳{{ Bn::num($h['base']) }}@if($h['pending'] > 0)<div class="small text-warning-emphasis">যাচাই বাকি ৳{{ Bn::num($h['pending']) }}</div>@endif</td>
                            <td class="text-end">@if($h['target'] > 0){{ Bn::num($h['progress']) }}% {{ $h['met'] ? '✓' : '' }}<div class="small text-muted">৳{{ Bn::num($h['target']) }}</div>@else—@endif</td>
                            <td class="text-end">৳{{ Bn::num($h['salary']) }}</td>
                            <td class="text-end">৳{{ Bn::num($h['commission']) }}</td>
                            <td class="text-end">৳{{ Bn::num($h['bonus']) }}</td>
                            <td class="text-end fw-bold">৳{{ Bn::num($h['total']) }}</td>
                            <td class="text-end" title="খরচ ফেরত − অগ্রিম − কর্তন">{{ $h['net'] < 0 ? '−৳' . Bn::num(-$h['net']) : ($h['net'] > 0 ? '+৳' . Bn::num($h['net']) : '—') }}</td>
                            <td class="text-end text-success">৳{{ Bn::num($h['paid']) }}</td>
                            <td class="text-end fw-bold {{ $h['due'] > 0 ? 'text-danger' : 'text-muted' }}">{{ $h['due'] < 0 ? 'অতিরিক্ত ৳' . Bn::num(-$h['due']) : '৳' . Bn::num($h['due']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>

@if($admin && $row && $row['due'] > 0)
    <section class="s3d-card" style="--c:#059669">
        <h3>পরিশোধ লিখুন — {{ $monthName($month) }}</h3>
        <form method="POST" action="{{ route('admin.registrations.payout', $seller) }}" class="row g-3" onsubmit="return confirm('এই পরিশোধ রেকর্ডে যোগ হবে। নিশ্চিত?')">
            @csrf
            <input type="hidden" name="month" value="{{ $month }}">
            <div class="col-md-3"><label class="form-label small fw-semibold" for="po_amount">টাকা (৳)</label>
                <input type="number" step="0.01" min="1" max="{{ $row['due'] }}" name="amount" id="po_amount" class="form-control" value="{{ old('amount', $row['due']) }}" required></div>
            <div class="col-md-3"><label class="form-label small fw-semibold" for="po_method">মাধ্যম</label>
                <select name="method" id="po_method" class="form-select">@foreach(SellerPayout::METHODS as $k => $label)<option value="{{ $k }}" @selected(old('method') === $k)>{{ $label }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label small fw-semibold" for="po_date">তারিখ</label>
                <input type="date" name="paid_on" id="po_date" class="form-control" max="{{ now()->toDateString() }}" value="{{ old('paid_on', now()->toDateString()) }}" required></div>
            <div class="col-md-3"><label class="form-label small fw-semibold" for="po_ref">লেনদেন নম্বর</label>
                <input type="text" name="reference" id="po_ref" class="form-control" maxlength="100" value="{{ old('reference') }}"></div>
            <div class="col-12"><label class="form-label small fw-semibold" for="po_note">মন্তব্য</label>
                <input type="text" name="note" id="po_note" class="form-control" maxlength="500" value="{{ old('note') }}"></div>
            <div class="col-12"><button type="submit" class="s3d-btn s3d-btn--green">পরিশোধ সংরক্ষণ করুন</button></div>
        </form>
    </section>
@endif

<section class="s3d-card" style="--c:#0ea5e9">
    <h3>{{ $monthName($month) }} — ইনভয়েস ও যাচাই</h3>
    @if($bills->isEmpty())
        <p class="mb-0 small text-muted">এ মাসে কোনো ইনভয়েস নেই।</p>
    @else
        <form method="POST" action="{{ $admin ? route('admin.registrations.verify-bills', $seller) : '#' }}">
            @csrf
            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead><tr class="small">@if($admin)<th><input type="checkbox" class="form-check-input" aria-label="সব বাছুন" onclick="this.closest('table').querySelectorAll('tbody input').forEach(c => c.checked = this.checked)"></th>@endif<th>বিল</th><th>গ্রাহক</th><th class="text-end">মোট</th><th class="text-end">আদায়</th><th>যাচাই</th></tr></thead>
                    <tbody>
                        @foreach($bills as $bill)
                            @php
                                $changed = $bill->verified_at && (abs($bill->total - $bill->verified_total) > 0.001 || abs($bill->paid_amount - $bill->verified_paid) > 0.001);
                            @endphp
                            <tr>
                                @if($admin)<td><input type="checkbox" class="form-check-input" name="bill_ids[]" value="{{ $bill->id }}" aria-label="{{ $bill->bill_no }}"></td>@endif
                                <td><a href="{{ route('subadmin.bills.show', $bill) }}" class="fw-semibold">{{ $bill->bill_no }}</a><div class="small text-muted">{{ $bill->created_at->format('d M Y') }}</div></td>
                                <td>{{ $bill->customer_name }}</td>
                                <td class="text-end">৳{{ Bn::num($bill->total) }}</td>
                                <td class="text-end">৳{{ Bn::num($bill->paid_amount) }}</td>
                                <td>
                                    @if(!$bill->verified_at)<span class="badge bg-secondary">বাকি</span>
                                    @elseif($changed)<span class="badge bg-warning text-dark">যাচাইয়ের পর বদলেছে</span>
                                    @else<span class="badge bg-success">যাচাই করা</span>@endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($admin)
                <button type="submit" name="action" value="verify" class="s3d-btn s3d-btn--blue">বাছাই করা বিল যাচাই করুন</button>
                <button type="submit" name="action" value="unverify" class="s3d-btn s3d-btn--slate">যাচাই বাতিল</button>
            @endif
        </form>
    @endif
</section>

<section class="s3d-card" style="--c:#d97706">
    <h3>পরিশোধের রেকর্ড ও রসিদ</h3>
    @if($payouts->isEmpty())
        <p class="mb-0 small text-muted">এখনো কোনো পরিশোধ নেই।</p>
    @else
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead><tr class="small"><th>রসিদ</th><th>মাস</th><th>তারিখ</th><th>মাধ্যম</th><th class="text-end">টাকা</th><th></th></tr></thead>
                <tbody>
                    @foreach($payouts as $p)
                        <tr @class(['text-muted' => $p->voided_at])>
                            <td><a class="fw-semibold" href="{{ $admin ? route('admin.registrations.receipt', [$seller, $p]) : route('subadmin.pay.receipt', $p) }}" target="_blank" rel="noopener">{{ $p->receipt_no }}</a></td>
                            <td>{{ $monthName($p->month) }}</td>
                            <td>{{ $p->paid_on->format('d M Y') }}</td>
                            <td>{{ SellerPayout::METHODS[$p->method] ?? $p->method }}@if($p->reference)<div class="small text-muted">{{ $p->reference }}</div>@endif</td>
                            <td class="text-end fw-bold">@if($p->voided_at)<del>৳{{ Bn::num($p->amount) }}</del>@else৳{{ Bn::num($p->amount) }}@endif</td>
                            <td>
                                @if($p->voided_at)
                                    <span class="badge bg-danger">বাতিল</span> <span class="small">{{ $p->void_reason }}</span>
                                @elseif($admin)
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
    @endif
</section>
