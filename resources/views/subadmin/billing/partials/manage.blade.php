{{-- Under the printed bill: money received, books returned, who did what. Not printed. $bill, $locked, $noDelete --}}
@php
    use App\Support\Bn;
    use App\Http\Middleware\SellerDesk;
    use App\Support\SellerRules;
    $new = SellerRules::ready();   // false until the update has been run on this database
    $link = $new ? $bill->publicUrl() : null;
    $isAdmin = auth()->user()->isAdmin();
    $canReturn = $bill->isSale() && SellerDesk::open('subadmin.bills.return') && SellerRules::may(auth()->user(), 'returns') && ($isAdmin || !$locked) && collect($bill->items)->sum(fn ($i) => (int) ($i['qty'] ?? $i['quantity'] ?? 1)) > 0;
@endphp
<div class="d-print-none sb-manage">
    @if($link)
        @php
            $say = \App\Support\SiteSetting::name() . ': ' . ($bill->isSale() ? 'আপনার বিল ' : '') . $bill->bill_no . ', মোট ' . Bn::tk($bill->total) . ($bill->isSale() && $bill->due_amount > 0 ? ' (বাকি ' . Bn::tk($bill->due_amount) . ')' : '');
            $wa = preg_match('/^01[3-9]\d{8}$/', (string) $bill->customer_phone) ? '88' . $bill->customer_phone : '';
            $receipt = ['shop' => \App\Support\SiteSetting::name(), 'phone' => (string) $bill->seller?->phone, 'no' => $bill->bill_no, 'date' => Bn::date($bill->bill_date), 'customer' => (string) $bill->customer_name,
                'items' => collect($bill->items)->map(fn ($i) => [$i['title'] ?? 'বই', Bn::num($i['qty'] ?? $i['quantity'] ?? 1), Bn::tk($i['line_total'] ?? 0)])->filter(fn ($i) => $i[1] !== '০')->values()->all(),
                'sums' => array_merge([['মোট', Bn::tk($bill->total)]], $bill->isSale() ? [['দেওয়া হয়েছে', Bn::tk($bill->paid_amount)], ['বাকি', Bn::tk($bill->due_amount)]] : []), 'thanks' => 'ধন্যবাদ'];
            $commission = SellerDesk::open('subadmin.money') ? \App\Support\SellerCommission::ofBill($bill) : null;
        @endphp
        <section class="s3d-card" style="--c:#2563eb">
            <h3>ক্রেতাকে পাঠান</h3>
            <div class="d-flex flex-wrap gap-2 align-items-center">
                <a class="s3d-btn s3d-btn--green s3d-btn--sm" target="_blank" rel="noopener" href="https://wa.me/{{ $wa }}?text={{ rawurlencode($say . ' ' . $link) }}">WhatsApp</a>
                <button type="button" class="s3d-btn s3d-btn--slate s3d-btn--sm" data-copy="{{ $link }}">লিংক কপি</button>
                @if($wa && SellerDesk::open('subadmin.bills.sms') && SellerRules::get((int) $bill->seller_id, 'sms_on') && SellerRules::may(auth()->user(), 'sms'))<form method="POST" action="{{ route('subadmin.bills.sms', $bill) }}">@csrf<button class="s3d-btn s3d-btn--blue s3d-btn--sm">SMS</button></form>@endif
                <a class="s3d-btn s3d-btn--slate s3d-btn--sm" target="_blank" rel="noopener" href="{{ $link }}">ক্রেতা যা দেখবেন</a>
            </div>
            <details class="mt-2"><summary class="small">QR: স্ক্যান করলে বিল{{ $bill->isSale() && $bill->due_amount > 0 ? ' ও টাকা দেওয়ার নম্বর' : '' }}</summary><div class="mt-2">{!! \App\Services\BarcodeService::generateQrCodeSvg($link, 200) !!}</div></details>
            <details class="mt-2"><summary class="small">ব্লুটুথ প্রিন্টারে রসিদ</summary>
                <div class="d-flex flex-wrap gap-2 align-items-center mt-2"><select class="form-select form-select-sm" style="width: auto" data-bt-width aria-label="কাগজের মাপ"><option value="384">৫৮ মিমি</option><option value="576">৮০ মিমি</option></select><button type="button" class="s3d-btn s3d-btn--sm" data-bt-print="{{ json_encode($receipt, JSON_UNESCAPED_UNICODE) }}">প্রিন্ট</button><small class="text-muted" data-bt-say role="status"></small></div></details>
            @if($commission)<p class="small mb-0 mt-2">এই বিলের কমিশন: পাওয়া গেছে <b>{{ Bn::tk($commission['earned']) }}</b>@if($commission['waiting'] > 0), টাকা যাচাই ও আদায় হলে আরও <b>{{ Bn::tk($commission['waiting']) }}</b>@endif</p>@endif
        </section>
        @if($opinion = \App\Models\SellerFeedback::where('bill_id', $bill->id)->first())
            <section class="s3d-card" style="--c:#d97706"><h3>ক্রেতার মতামত: ৫-এ {{ Bn::num($opinion->rating) }}</h3><p class="small mb-0">{{ $opinion->comment ?: 'কিছু লেখেননি।' }}</p></section>
        @endif
    @endif

    @if($bill->isSale())
        <section class="s3d-card" style="--c:#059669">
            <h3>পরিশোধ</h3>
            @forelse($bill->collections as $row)
                <div class="sb-line">
                    <span><b>{{ $row->amount < 0 ? '−' : '' }}৳{{ number_format(abs($row->amount), 2) }}</b> · {{ \App\Models\SellerCollection::WORDS[$row->method ?: 'cash'] ?? $row->method_label }} · {{ Bn::date($row->paid_on) }}@if($row->note)<small class="text-muted d-block">{{ $row->note }}</small>@endif</span>
                    @if($row->confirmed_at)
                        <span class="badge bg-success">যাচাই করা</span>
                    @else
                        <span class="badge bg-warning text-dark">অপেক্ষায়</span>
                        @if(($isAdmin || $row->created_at?->isToday()) && SellerDesk::open('subadmin.bills.undo-payment'))
                            <form method="POST" action="{{ route('subadmin.bills.undo-payment', [$bill, $row]) }}" onsubmit="return confirm('৳{{ number_format($row->amount, 2) }} জমা ফেরাবেন?')">@csrf<button class="btn btn-sm btn-outline-danger rounded-pill">ফেরান</button></form>
                        @endif
                    @endif
                </div>
            @empty
                <p class="small text-muted mb-0">এখনো কিছু পাওয়া যায়নি।</p>
            @endforelse
            <p class="small text-muted mb-0 mt-2">যাচাই করা টাকায় কমিশন হয়। নগদ টাকা অফিসে জমা দিলে নিজে থেকেই যাচাই হয়; অন্য মাধ্যমের টাকা অ্যাডমিন মিলিয়ে দেখেন।</p>
        </section>
    @endif

    @if($canReturn)
        <section class="s3d-card" style="--c:#d97706">
            <details @if($errors->has('qty') || $errors->has('reason')) open @endif>
                <summary class="fw-bold">বই ফেরত এসেছে</summary>
                <form method="POST" action="{{ route('subadmin.bills.return', $bill) }}" class="mt-3" onsubmit="return confirm('ফেরত লিখবেন? বিলের অঙ্ক কমে যাবে।')">
                    @csrf
                    @foreach($bill->items as $i => $item)
                        @php $have = (int) ($item['qty'] ?? $item['quantity'] ?? 1); @endphp
                        @if($have > 0)
                            <div class="sb-line"><label for="ret{{ $i }}">{{ $item['title'] ?? 'বই' }} <small class="text-muted">(বিক্রি {{ \App\Support\Bn::num($have) }})</small></label>
                                <input type="number" id="ret{{ $i }}" name="qty[{{ $i }}]" min="0" max="{{ $have }}" value="{{ old('qty.' . $i, 0) }}" class="form-control form-control-sm" style="width: 90px" inputmode="numeric"></div>
                        @endif
                    @endforeach
                    <label class="form-label small fw-semibold mt-2 mb-1" for="retReason">কারণ</label>
                    <input type="text" id="retReason" name="reason" class="form-control form-control-sm" maxlength="255" value="{{ old('reason') }}" required>
                    <p class="small text-muted my-2">ক্রেতার বেশি দেওয়া টাকা উপরের পেমেন্ট থেকে, যে মাধ্যমে এসেছিল সেভাবেই, বাদ যায়।</p>
                    <button class="s3d-btn s3d-btn--amber s3d-btn--sm">ফেরত সংরক্ষণ</button>
                </form>
            </details>
        </section>
    @endif

    @if($canReturn && $new && !$locked && SellerDesk::open('subadmin.bills.exchange'))
        <section class="s3d-card" style="--c:#7c3aed">
            <details @if($errors->has('line') || $errors->has('book_id')) open @endif>
                <summary class="fw-bold">বই বদল</summary>
                <form method="POST" action="{{ route('subadmin.bills.exchange', $bill) }}" class="sb-form mt-3">
                    @csrf
                    {{-- the number of a line counts only lines that still have copies, as the controller does --}}
                    <label>ফেরত নিচ্ছি<select name="line" class="form-select">@foreach(collect($bill->items)->filter(fn ($i) => (int) ($i['qty'] ?? $i['quantity'] ?? 1) > 0)->values() as $n => $item)<option value="{{ $n }}" @selected((string) old('line') === (string) $n)>{{ $item['title'] ?? 'বই' }} ({{ Bn::num($item['qty'] ?? $item['quantity'] ?? 1) }})</option>@endforeach</select></label>
                    <label>কত কপি<input type="number" name="qty" min="1" value="{{ is_scalar(old('qty')) ? old('qty', 1) : 1 }}" class="form-control" required></label>
                    <label>নতুন বই<span class="d-block"><input type="hidden" name="book_id"><input type="text" class="form-control" data-book-pick="{{ route('subadmin.books.search') }}" placeholder="বইয়ের নাম" required></span></label>
                    <label>কত কপি<input type="number" name="new_qty" min="1" value="{{ old('new_qty', 1) }}" class="form-control" required></label>
                    <label class="wide">কারণ<input name="reason" class="form-control" maxlength="255"></label>
                    <button class="s3d-btn s3d-btn--sm">বদল সংরক্ষণ</button>
                </form>
            </details>
        </section>
    @endif

    @foreach($bill->returns as $back)
        <section class="s3d-card" style="--c:#d97706">
            <h3>ফেরতের তারিখ {{ $back->returned_on->format('d M Y') }}</h3>
            <p class="small mb-0">@foreach($back->items as $b){{ $b['title'] }} × {{ $b['qty'] }}@if(!$loop->last), @endif @endforeach<br>
                বিল কমেছে {{ Bn::tk($back->amount) }} · ক্রেতা ফেরত পেয়েছেন {{ Bn::tk($back->refund) }} · {{ $back->reason }}</p>
        </section>
    @endforeach

    @if($bill->logs->isNotEmpty())
        <section class="s3d-card" style="--c:#475569">
            <details>
                <summary class="fw-bold">ইতিহাস ({{ $bill->logs->count() }})</summary>
                <div class="mt-2">
                    @foreach($bill->logs as $log)
                        <div class="sb-line small"><span><b>{{ \App\Models\BillLog::ACTIONS[$log->action] ?? $log->action }}</b> · {{ $log->user?->name ?? 'মোছা অ্যাকাউন্ট' }} · {{ $log->created_at->format('d M Y, h:i A') }}<span class="d-block text-muted">{{ $log->detail }}</span></span></div>
                    @endforeach
                </div>
            </details>
        </section>
    @endif
</div>
@push('scripts')
<script src="{{ asset('js/seller-tools.js') }}?v={{ @filemtime(public_path('js/seller-tools.js')) ?: 1 }}"></script>
<script src="{{ asset('js/seller-print.js') }}?v={{ @filemtime(public_path('js/seller-print.js')) ?: 1 }}"></script>
@endpush
