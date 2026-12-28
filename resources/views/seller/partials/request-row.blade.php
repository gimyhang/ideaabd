{{-- One request of a seller. $ask: SellerRequest, $admin: bool (may answer) --}}
@php use App\Models\SellerRequest; use App\Support\Bn; @endphp
<div class="sb-line">
    <div class="flex-grow-1">
        @if($admin && $ask->relationLoaded('user'))<a class="fw-bold" href="{{ route('admin.registrations.pay', [$ask->user_id, 'month' => $ask->month]) }}">{{ $ask->user?->name ?? '#' . $ask->user_id }}</a> · @endif
        <b>{{ SellerRequest::TYPES[$ask->type] }}</b> · {{ \Illuminate\Support\Carbon::createFromFormat('!Y-m', $ask->month)->locale('bn')->translatedFormat('F Y') }}@if($ask->amount) · ৳{{ Bn::num($ask->amount, 2) }}@endif
        @if($ask->message)<span class="d-block small">{{ $ask->message }}</span>@endif
        @if($ask->reply)<span class="d-block small text-muted">উত্তর: {{ $ask->reply }}</span>@endif
    </div>
    @if($admin && $ask->status === 'open')
        <form method="POST" action="{{ route('admin.seller-ledger.requests.answer', $ask) }}" class="d-flex flex-wrap gap-2">
            @csrf
            <input type="text" name="reply" class="form-control form-control-sm" style="width: 200px" maxlength="500" placeholder="উত্তর" aria-label="উত্তর">
            <button name="status" value="done" class="s3d-btn s3d-btn--green s3d-btn--sm">সমাধান হয়েছে</button>
            <button name="status" value="rejected" class="s3d-btn s3d-btn--rose s3d-btn--sm">গ্রহণ নয়</button>
        </form>
    @else
        <span class="badge {{ ['open' => 'bg-warning text-dark', 'done' => 'bg-success', 'rejected' => 'bg-danger'][$ask->status] }}">{{ SellerRequest::STATUSES[$ask->status] }}</span>
    @endif
</div>
