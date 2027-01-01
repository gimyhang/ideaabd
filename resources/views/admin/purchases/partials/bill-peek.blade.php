{{-- Quick look at one bill, loaded into the dialog of the list --}}
@php use App\Support\Bn; $methods = \App\Models\PublisherPayment::paymentMethods(); @endphp
<div class="sl" data-title="{{ $p->purchase_no }}">
    <p class="sl-contact"><strong>{{ $p->party_name }}</strong>@if($p->party_phone && $p->party_phone !== '—')<a href="tel:{{ $p->party_phone }}">{{ Bn::digits($p->party_phone) }}</a>@endif<span>{{ $p->purchase_date ? Bn::date($p->purchase_date) : '' }}</span>@if($p->publisher_memo_no)<span>মেমো {{ $p->publisher_memo_no }}</span>@endif</p>
    <div class="sl-card">
        <table class="sl-table">
            <thead><tr><th>কী কেনা</th><th class="n">পরিমাণ</th><th class="n">দর</th><th class="n">টাকা</th></tr></thead>
            <tbody>
                @foreach($p->items as $i)
                    @php [$qty, $unit] = $p->purchase_category === 'raw_materials' ? \App\Support\RawMaterialStock::lineQty($i) : [(float) $i->quantity, '']; @endphp
                    <tr>
                        <td class="sl-what">{{ $i->display_name }}@if($spec = trim(($i->size_spec ?? '') . ' ' . ($p->purchase_category === 'raw_materials' ? $i->quality_spec : '')))<small>{{ $spec }}</small>@endif</td>
                        <td class="n" data-label="পরিমাণ">{{ Bn::digits(rtrim(rtrim(number_format($qty, 3), '0'), '.')) }} {{ $unit }}</td>
                        <td class="n" data-label="দর">{{ Bn::tk($i->unit_cost_price) }}</td>
                        <td class="n" data-label="টাকা">{{ Bn::tk($i->subtotal) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                @if($p->discount_amount > 0)<tr><th colspan="3">ছাড়</th><td class="n">−{{ Bn::tk($p->discount_amount) }}</td></tr>@endif
                <tr><th colspan="3">মোট</th><td class="n">{{ Bn::tk($p->grand_total) }}</td></tr>
                @foreach($p->payments as $y)
                    <tr class="sl-light"><th colspan="3">{{ $y->payment_date ? Bn::date($y->payment_date) : '' }} দেওয়া, {{ $methods[$y->payment_method] ?? $y->payment_method }}<small>{{ $y->payment_no }}@if($y->transaction_ref), {{ $y->transaction_ref }}@endif</small></th><td class="n">{{ Bn::tk($y->amount) }}</td></tr>
                @endforeach
                <tr><th colspan="3">বাকি</th><td class="n">{{ Bn::tk($p->due_amount) }}</td></tr>
            </tfoot>
        </table>
    </div>
    @if($p->notes)<p class="sl-hint mt-2">নোট: {{ $p->notes }}</p>@endif
    <div class="sl-foot">
        <a class="btn btn-primary" href="{{ route('admin.purchases.show', $p->id) }}">পুরো বিল ও প্রিন্ট</a>
        @unless($p->fair_receipt_id || isset(\App\Http\Controllers\Admin\ItemPurchaseController::TYPES[$p->purchase_category]))<a class="btn btn-light" href="{{ route('admin.purchases.edit', $p->id) }}">সংশোধন</a>@endunless
    </div>
</div>
