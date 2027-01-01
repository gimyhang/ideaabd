{{-- Bills on the POS page; also sent back after every sale, void or sync (PosAdminController::billsView). $asked: bills whose cancellation waits for the administrator. --}}
@php $asSeller = auth()->user()?->role === 'seller'; @endphp
@forelse($sales as $sale)
    @php
        $voided = $sale->isVoided();
        $copies = (int) array_sum(array_column((array) $sale->items_json, 'quantity'));
        $titles = collect((array) $sale->items_json)->pluck('title')->filter()->implode(', ');
    @endphp
    <tr class="ps-sale{{ $voided ? ' is-void' : '' }}" data-search="{{ mb_strtolower($sale->receipt_no . ' ' . $sale->customer_name . ' ' . $sale->customer_phone . ' ' . $sale->trx_id . ' ' . ($sale->seller?->name) . ' ' . $titles) }}">
        <td>
            <div class="ps-sale__no">{{ $sale->receipt_no }}</div>
            <div class="ps-sale__sub">{{ \App\Support\Bn::text($sale->created_at->format(($dated ?? false) ? 'd/m/Y h:i A' : 'h:i A')) }} · {{ $sale->cashier->name ?? '—' }}</div>
        </td>
        <td>
            <div class="ps-sale__name">{{ $sale->customer() ?? 'নাম নেই' }}</div>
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
        <td class="ps-sale__books" title="{{ $titles }}">@bn($copies) কপি@if($sale->is_preorder) <span class="ps-tag">{{ $sale->delivered_on ? 'প্রি-অর্ডার দেওয়া হয়েছে' : 'প্রি-অর্ডার' }}</span>@endif @if($sale->exchange_of)<span class="ps-tag">বদল</span>@endif<div class="ps-sale__sub text-truncate">{{ $titles }}</div>@if($sale->note())<div class="ps-sale__sub">নোট: {{ $sale->note() }}</div>@endif</td>
        <td>
            <span class="ps-method ps-method--{{ $sale->payment_method }}">{{ \App\Support\PosTerminal::methodLabel($sale->payment_method) }}</span>
            @if($sale->trx_id)<div class="ps-sale__sub font-monospace">{{ $sale->trx_id }}</div>@endif
        </td>
        <td class="text-end">
            <div class="ps-sale__amt">৳@bn((float) $sale->total)</div>
            @if($voided)
                <div class="ps-sale__void" title="{{ $sale->void_reason }}">বাতিল</div>
            @elseif(in_array($sale->id, $asked ?? [], true))
                <div class="ps-sale__sub">বাতিলের আবেদন গেছে</div>
            @elseif((float) $sale->discount > 0)
                <div class="ps-sale__sub">ছাড় ৳@bn((float) $sale->discount)</div>
            @endif
        </td>
        <td class="text-end text-nowrap">
            <a href="{{ route('admin.pos.receipt', $sale->id) }}" target="_blank" rel="noopener" class="ps-icon" title="রসিদ"><i class="fa-solid fa-print"></i></a>
            @unless($voided)
                @if($selling ?? false)
                    @if($sale->is_preorder && !$sale->delivered_on)<button type="button" class="ps-icon" data-action="deliver" data-id="{{ $sale->id }}" data-no="{{ $sale->receipt_no }}" title="প্রি-অর্ডারের বই দিলাম"><i class="fa-solid fa-box-open"></i></button>@endif
                    <button type="button" class="ps-icon" data-action="exchange" data-id="{{ $sale->id }}" title="বই বদল"><i class="fa-solid fa-right-left"></i></button>
                @endif
                @unless(in_array($sale->id, $asked ?? [], true) && $asSeller)
                    <button type="button" class="ps-icon ps-icon--danger" data-action="void" data-id="{{ $sale->id }}" data-no="{{ $sale->receipt_no }}" title="{{ $asSeller ? 'বাতিলের আবেদন' : 'বাতিল' }}"><i class="fa-solid fa-rotate-left"></i></button>
                @endunless
            @endunless
        </td>
    </tr>
@empty
    <tr class="ps-empty-row"><td colspan="7">কোনো বিল নেই।</td></tr>
@endforelse
