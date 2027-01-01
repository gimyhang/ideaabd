{{-- One request of a seller. $ask: SellerRequest, $admin: bool (may answer) --}}
@php use App\Models\SellerRequest; use App\Support\Bn; @endphp
<div class="sb-line">
    <div class="flex-grow-1">
        @if($admin && $ask->relationLoaded('user'))<a class="fw-bold" href="{{ route('admin.registrations.pay', [$ask->user_id, 'month' => $ask->month]) }}">{{ $ask->user?->name ?? '#' . $ask->user_id }}</a> · @endif
        <b>{{ SellerRequest::TYPES[$ask->type] }}</b> · {{ Bn::digits(\Illuminate\Support\Carbon::createFromFormat('!Y-m', $ask->month)->locale('bn')->translatedFormat('F Y')) }}@if($ask->amount) · ৳{{ Bn::num($ask->amount, 2) }}@endif
        @if($detail = \App\Support\SellerAsk::detail($ask))<span class="d-block">{{ $detail }}@if($admin && $ask->type === 'pos_void' && !empty($ask->data['sale_id'])) · <a href="{{ route('admin.pos.receipt', $ask->data['sale_id']) }}" target="_blank" rel="noopener">রসিদ দেখুন</a>@endif</span>@endif
        @if($ask->message)<span class="d-block small">{{ $ask->message }}</span>@endif
        @if($ask->reply)<span class="d-block small text-muted">উত্তর: {{ $ask->reply }}</span>@endif
    </div>
    @if($admin && $ask->status === 'open')
        <form method="POST" action="{{ route('admin.seller-ledger.requests.answer', $ask) }}" class="d-flex flex-wrap gap-2">
            @csrf
            @if($ask->type === 'stock_need')
                @foreach((array) ($ask->data['items'] ?? []) as $n => $item)
                    <label class="small w-100">{{ $item['title'] }} — কত কপি দেবেন <input type="number" name="given[{{ $n }}]" value="{{ $item['qty'] }}" min="0" class="form-control form-control-sm d-inline-block" style="width: 90px" inputmode="numeric"></label>
                @endforeach
            @endif
            <input type="text" name="reply" class="form-control form-control-sm" style="width: 200px" maxlength="500" placeholder="উত্তর" aria-label="উত্তর">
            @if($ask->type === 'payout')<a href="{{ route('admin.registrations.pay', [$ask->user_id, 'month' => $ask->month, 'ask' => $ask->id]) }}#pay" class="s3d-btn s3d-btn--green s3d-btn--sm">টাকা দিন</a>
            @else<button name="status" value="done" class="s3d-btn s3d-btn--green s3d-btn--sm">{{ $ask->type === 'objection' ? 'সমাধান হয়েছে' : 'অনুমোদন' }}</button>@endif
            <button name="status" value="rejected" class="s3d-btn s3d-btn--rose s3d-btn--sm">গ্রহণ নয়</button>
        </form>
    @else
        <span class="badge {{ ['open' => 'bg-warning text-dark', 'done' => 'bg-success', 'rejected' => 'bg-danger'][$ask->status] }}">{{ SellerRequest::STATUSES[$ask->status] }}</span>
    @endif
</div>
