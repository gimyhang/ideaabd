{{-- Today's bills on the POS page; also sent back after every sale, void or sync (PosAdminController::live). --}}
@forelse($sales as $sale)
    @php
        $voided = $sale->isVoided();
        $copies = (int) array_sum(array_column((array) $sale->items_json, 'quantity'));
        $titles = collect((array) $sale->items_json)->pluck('title')->filter()->implode(', ');
    @endphp
    <tr class="ps-sale{{ $voided ? ' is-void' : '' }}" data-search="{{ mb_strtolower($sale->receipt_no . ' ' . $sale->customer_name . ' ' . $sale->customer_phone . ' ' . $sale->trx_id . ' ' . ($sale->seller?->name) . ' ' . $titles) }}">
        <td>
            <div class="ps-sale__no">{{ $sale->receipt_no }}</div>
            <div class="ps-sale__sub">{{ \App\Support\Bn::text($sale->created_at->format('h:i A')) }} · {{ $sale->cashier->name ?? '—' }}</div>
        </td>
        <td>
            <div class="ps-sale__name">{{ $sale->customer_name ?: 'Walk-in Customer' }}</div>
            @if($sale->customer_phone)<div class="ps-sale__sub font-monospace">{{ $sale->customer_phone }}</div>@endif
        </td>
        <td>
            @if(!$voided && ($sellers ?? []))
                <select class="ps-sale__seller" data-sale-seller="{{ $sale->id }}" aria-label="{{ $sale->receipt_no }} বিলের সেলার">
                    <option value="">অফিস</option>
                    @if($sale->seller_id && !isset($sellers[$sale->seller_id]))<option value="{{ $sale->seller_id }}" selected>{{ $sale->seller?->name }}</option>@endif
                    @foreach($sellers as $id => $name)<option value="{{ $id }}" @selected((int) $sale->seller_id === $id)>{{ $name }}</option>@endforeach
                </select>
            @else
                <span class="ps-sale__sub">{{ $sale->seller?->name ?? 'অফিস' }}</span>
            @endif
        </td>
        <td class="ps-sale__books" title="{{ $titles }}">@bn($copies) কপি<div class="ps-sale__sub text-truncate">{{ $titles }}</div></td>
        <td>
            <span class="ps-method ps-method--{{ $sale->payment_method }}">{{ \App\Support\PosTerminal::methodLabel($sale->payment_method) }}</span>
            @if($sale->trx_id)<div class="ps-sale__sub font-monospace">{{ $sale->trx_id }}</div>@endif
        </td>
        <td class="text-end">
            <div class="ps-sale__amt">৳@bn((float) $sale->total)</div>
            @if($voided)
                <div class="ps-sale__void" title="{{ $sale->void_reason }}">বাতিল</div>
            @elseif((float) $sale->discount > 0)
                <div class="ps-sale__sub">ছাড় ৳@bn((float) $sale->discount)</div>
            @endif
        </td>
        <td class="text-end text-nowrap">
            <a href="{{ route('admin.pos.receipt', $sale->id) }}" target="_blank" rel="noopener" class="ps-icon" title="রসিদ"><i class="fa-solid fa-print"></i></a>
            @unless($voided)
                <button type="button" class="ps-icon ps-icon--danger" data-action="void" data-id="{{ $sale->id }}" data-no="{{ $sale->receipt_no }}" title="বাতিল"><i class="fa-solid fa-rotate-left"></i></button>
            @endunless
        </td>
    </tr>
@empty
    <tr class="ps-empty-row"><td colspan="7">আজ এখনো কোনো বিল হয়নি।</td></tr>
@endforelse
