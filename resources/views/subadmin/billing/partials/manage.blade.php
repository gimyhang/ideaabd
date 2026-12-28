{{-- Under the printed bill: money received, books returned, who did what. Not printed. $bill, $locked, $noDelete --}}
@php
    use App\Support\SellerLedger;
    $isAdmin = auth()->user()->isAdmin();
    $canReturn = $bill->isSale() && ($isAdmin || !$locked) && collect($bill->items)->sum(fn ($i) => (int) ($i['qty'] ?? $i['quantity'] ?? 1)) > 0;
@endphp
<div class="d-print-none sb-manage">
    @if($bill->isSale())
        <section class="s3d-card" style="--c:#059669">
            <h3>Payments</h3>
            @forelse($bill->collections as $row)
                <div class="sb-line">
                    <span><b>{{ $row->amount < 0 ? '−' : '' }}৳{{ number_format(abs($row->amount), 2) }}</b> · {{ $row->method_label }} · {{ $row->paid_on->format('d M Y') }}@if($row->note)<small class="text-muted d-block">{{ $row->note }}</small>@endif</span>
                    @if($row->confirmed_at)
                        <span class="badge bg-success">Verified</span>
                    @else
                        <span class="badge bg-warning text-dark">Waiting</span>
                        @if($isAdmin || $row->created_at?->isToday())
                            <form method="POST" action="{{ route('subadmin.bills.undo-payment', [$bill, $row]) }}" onsubmit="return confirm('Undo this payment of ৳{{ number_format($row->amount, 2) }}?')">@csrf<button class="btn btn-sm btn-outline-danger rounded-pill">Undo</button></form>
                        @endif
                    @endif
                </div>
            @empty
                <p class="small text-muted mb-0">Nothing received yet.</p>
            @endforelse
            <p class="small text-muted mb-0 mt-2">Commission counts verified money. Cash is verified by itself when it is handed over to the office; other payments when the admin has checked them.</p>
        </section>
    @endif

    @if($canReturn)
        <section class="s3d-card" style="--c:#d97706">
            <details @if($errors->has('qty') || $errors->has('reason')) open @endif>
                <summary class="fw-bold">Books came back</summary>
                <form method="POST" action="{{ route('subadmin.bills.return', $bill) }}" class="mt-3" onsubmit="return confirm('Save this return? The bill becomes smaller.')">
                    @csrf
                    @foreach($bill->items as $i => $item)
                        @php $have = (int) ($item['qty'] ?? $item['quantity'] ?? 1); @endphp
                        @if($have > 0)
                            <div class="sb-line"><label for="ret{{ $i }}">{{ $item['title'] ?? 'Item' }} <small class="text-muted">({{ $have }} sold)</small></label>
                                <input type="number" id="ret{{ $i }}" name="qty[{{ $i }}]" min="0" max="{{ $have }}" value="{{ old('qty.' . $i, 0) }}" class="form-control form-control-sm" style="width: 90px" inputmode="numeric"></div>
                        @endif
                    @endforeach
                    <label class="form-label small fw-semibold mt-2 mb-1" for="retReason">Reason</label>
                    <input type="text" id="retReason" name="reason" class="form-control form-control-sm" maxlength="255" value="{{ old('reason') }}" required>
                    <p class="small text-muted my-2">Money the customer has overpaid is taken off the payments above, by the way it came in.</p>
                    <button class="s3d-btn s3d-btn--amber s3d-btn--sm">Save return</button>
                </form>
            </details>
        </section>
    @endif

    @foreach($bill->returns as $back)
        <section class="s3d-card" style="--c:#d97706">
            <h3>Returned on {{ $back->returned_on->format('d M Y') }}</h3>
            <p class="small mb-0">@foreach($back->items as $b){{ $b['title'] }} × {{ $b['qty'] }}@if(!$loop->last), @endif @endforeach<br>
                Bill −৳{{ number_format($back->amount, 2) }} · Refund ৳{{ number_format($back->refund, 2) }} · {{ $back->reason }}</p>
        </section>
    @endforeach

    @if($bill->logs->isNotEmpty())
        <section class="s3d-card" style="--c:#475569">
            <details>
                <summary class="fw-bold">History ({{ $bill->logs->count() }})</summary>
                <div class="mt-2">
                    @foreach($bill->logs as $log)
                        <div class="sb-line small"><span><b>{{ \App\Models\BillLog::ACTIONS[$log->action] ?? $log->action }}</b> · {{ $log->user?->name ?? '—' }} · {{ $log->created_at->format('d M Y, h:i A') }}<span class="d-block text-muted">{{ $log->detail }}</span></span></div>
                    @endforeach
                </div>
            </details>
        </section>
    @endif
</div>
