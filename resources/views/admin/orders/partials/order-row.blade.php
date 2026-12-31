{{--
    One row of the online-order list (admin/ecommerce-orders.blade.php). Also sent back by the status, payment
    and edit endpoints so public/js/admin-orders.js can swap the row in place.
--}}
@php

    $no        = $order->order_number ?? $order->id;
    $lines     = $order->lineItems();
    $copies    = array_sum(array_column($lines, 'qty'));
    $state     = \App\Support\OrderPayment::state($order);
    $paid      = $order->amountPaid();
    $due       = $order->amountDue();
    $next      = \App\Support\OrderPayment::NEXT[$order->status] ?? null;
    $methodWord = [
        'cod' => 'COD', 'bkash' => 'বিকাশ', 'nagad' => 'নগদ', 'rocket' => 'রকেট', 'cellfin' => 'সেলফিন',
        'upay' => 'উপায়', 'bank' => 'ব্যাংক', 'card' => 'কার্ড', 'sslcommerz' => 'কার্ড',
    ][$order->payment_method ?? 'cod'] ?? strtoupper((string) $order->payment_method);
    $area = ['dhaka' => 'ঢাকা সিটি', 'dhaka_sub' => 'ঢাকার আশপাশ', 'outside' => 'ঢাকার বাইরে'][$order->district] ?? $order->district;
    $unit = collect($lines)->every(fn ($l) => in_array($l['type'], ['book', null], true)) ? ' কপি' : 'টি';
    $taka = fn ($v) => '৳' . \App\Support\Bn::num(round((float) $v));

    $data = [
        'id' => $order->id, 'no' => $no, 'total' => (float) $order->total_amount, 'paid' => $paid, 'due' => $due,
        'method' => $order->payment_method ?: 'cod', 'trx' => (string) $order->transaction_id, 'payPhone' => (string) $order->payment_phone,
        'status' => $order->status, 'name' => $order->customer_name, 'phone' => $order->customer_phone, 'email' => (string) $order->customer_email,
        'address' => $order->customer_address, 'houseRoad' => $order->house_road, 'thana' => $order->thana, 'postCode' => $order->post_code,
        'district' => $order->district, 'courier' => $order->courier_name, 'tracking' => $order->tracking_code, 'notes' => $order->admin_notes,
        'payments' => $paid > 0 || $order->payment_status === 'refunded' ? $order->paymentLines()->map(fn ($l) => [
            'day' => \App\Support\Bn::num(\Carbon\Carbon::parse($l->paid_on)->format('d/m/Y')), 'amount' => (float) $l->amount,
            'word' => trim((\App\Support\OrderPayment::methods($l->method)[$l->method] ?? '') . ' ' . $l->transaction_id . ($l->note ? ' · ' . $l->note : '')),
        ])->all() : [],
        'urls' => [
            'status'  => route('admin.ecommerce-orders.status', $order),
            'payment' => route('admin.ecommerce-orders.payment', $order),
            'update'  => route('admin.ecommerce-orders.update', $order),
            'delete'  => route('admin.ecommerce-orders.destroy', $order),
        ],
    ];
@endphp
<tr class="op-row" id="order-{{ $order->id }}" data-order="{{ json_encode($data, JSON_UNESCAPED_UNICODE) }}">
    <td class="op-tick"><input type="checkbox" class="form-check-input" data-tick value="{{ $order->id }}" aria-label="অর্ডার {{ $no }} বাছুন"></td>
    <td data-label="অর্ডার">
        <a href="{{ route('admin.ecommerce-orders.invoice', $order) }}" target="_blank" rel="noopener" class="op-no">#{{ $no }}</a>
        <div class="op-sub">@bn($order->created_at?->format('d/m/Y, h:i A'))</div>
        @if($lines)
            <div class="op-items" title="{{ collect($lines)->map(fn ($l) => $l['title'] . ' ×' . $l['qty'] . (empty($l['arrives']) ? '' : ' (আসবে ' . $l['arrives'] . ')'))->implode("\n") }}">
                <span class="op-items__first">{{ $lines[0]['title'] }}</span>
                @if($comes = \App\Support\PreOrders::tag($order) ?? (($day = collect($lines)->pluck('arrives')->filter()->first()) ? "প্রি-অর্ডার, আসবে {$day}" : null))<small class="op-come">{{ $comes }}</small>@endif
                @if(count($lines) > 1)<span class="op-more">+{{ \App\Support\Bn::num(count($lines) - 1) }}</span>@endif
                <span class="op-sub">· {{ \App\Support\Bn::num($copies) }}{{ $unit }}</span>
            </div>
        @endif
        @if($order->is_gift)<span class="op-tag">উপহার</span>@endif
        @if($order->coupon_code)<span class="op-tag">কুপন {{ $order->coupon_code }}</span>@endif
        @if($order->substitute)<div class="op-sub">না থাকলে: {{ \App\Models\Order::SUBSTITUTE[$order->substitute] ?? '' }}</div>@endif
        @if($order->delivery_slot)<div class="op-sub">সময়: {{ $order->delivery_slot }}</div>@endif
    </td>

    <td data-label="গ্রাহক">
        <div class="op-name">{{ $order->customer_name }}</div>
        <a href="tel:{{ $order->customer_phone }}" class="op-phone">{{ $order->customer_phone }}</a>
        <div class="op-sub op-addr" title="{{ $order->full_address }}">{{ $area }}@if($order->customer_address) · {{ \Illuminate\Support\Str::limit($order->customer_address, 38) }}@endif</div>
    </td>

    <td data-label="টাকা" class="op-money">
        <strong>{{ \App\Support\Bn::text($taka($order->total_amount)) }}</strong>
        @if($state === 'partial')<div class="op-sub op-due">বাকি {{ $taka($due) }}</div>@endif
    </td>

    <td data-label="পেমেন্ট">
        <button type="button" class="op-pay op-pay--{{ $state }}" data-action="payment" title="পেমেন্ট দেখুন / বদলান">
            <span class="op-pay__state">{{ \App\Support\OrderPayment::STATES[$state] }}</span>
            <span class="op-pay__method">{{ $methodWord }}</span>
        </button>
        @if($order->transaction_id)
            <div class="op-trx" title="TrxID{{ $order->payment_phone ? ' · ' . $order->payment_phone : '' }}">{{ $order->transaction_id }}</div>
        @endif
    </td>

    <td data-label="অবস্থা">
        <div class="op-status">
            <select class="op-select op-select--{{ $order->status }}" data-action="status" aria-label="অর্ডারের অবস্থা">
                @foreach(\App\Support\OrderPayment::STATUS_WORDS as $key => $word)
                    <option value="{{ $key }}" @selected($order->status === $key)>{{ $word }}</option>
                @endforeach
            </select>
            @if($next)
                <button type="button" class="op-next" data-action="next" data-next="{{ $next[0] }}">{{ $next[1] }}</button>
            @endif
        </div>
        @if($order->courier_name || $order->tracking_code)
            <div class="op-sub">{{ $order->courier_name }}@if($order->tracking_code) · <span class="op-mono">{{ $order->tracking_code }}</span>@endif</div>
        @endif
        @if($order->status === 'cancelled' && $order->cancel_reason)<div class="op-sub">{{ $order->cancel_reason }}</div>@endif
        @if(in_array($order->return_status, ['asked', 'approved'], true) && $order->status !== 'returned')
            <div class="op-return">
                <b>{{ $order->return_status === 'asked' ? 'ফেরত দিতে চান' : 'পণ্য আসার অপেক্ষা' }}</b> {{ $order->return_reason }}
                <form method="POST" action="{{ route('admin.ecommerce-orders.return', $order) }}">@csrf
                    @if($order->return_status === 'asked')
                        <button name="answer" value="approved" class="btn btn-sm btn-success">মেনে নিন</button>
                        <button name="answer" value="refused" class="btn btn-sm btn-danger">না</button>
                    @else
                        <button name="answer" value="received" class="btn btn-sm btn-success">ফেরত পেয়েছি</button>
                    @endif
                </form>
            </div>
        @endif
    </td>

    <td class="op-actions">
        <a href="{{ route('admin.ecommerce-orders.invoice', $order) }}" target="_blank" rel="noopener" class="op-icon" title="ইনভয়েস ছাপুন" aria-label="ইনভয়েস #{{ $no }}">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 14h12v7H6z"/></svg>
        </a>
        <div class="dropdown">
            <button type="button" class="op-icon" data-bs-toggle="dropdown" aria-expanded="false" aria-label="আরও">
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="19" cy="12" r="1.6"/></svg>
            </button>
            <ul class="dropdown-menu dropdown-menu-end op-menu">
                <li><button type="button" class="dropdown-item" data-action="edit">সম্পাদনা</button></li>
                <li><a class="dropdown-item" href="{{ route('admin.ecommerce-orders.paper', $order) }}" target="_blank" rel="noopener">বিল, চালান ও ডুপ্লিকেট</a></li>
                <li><a class="dropdown-item" href="{{ route('admin.ecommerce-orders.slip', $order) }}" target="_blank" rel="noopener">স্লিপ</a></li>
                <li><hr class="dropdown-divider"></li>
                <li><button type="button" class="dropdown-item text-danger" data-action="delete">মুছুন</button></li>
            </ul>
        </div>
    </td>
</tr>
