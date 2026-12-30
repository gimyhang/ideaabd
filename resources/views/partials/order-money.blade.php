{{-- What is paid, what is not, and how to pay it: order placed, payment result and tracking pages. $order. --}}
@php
    $omState = \App\Support\OrderPayment::state($order);
    $omDead = in_array($order->status, \App\Support\OrderEffects::DEAD, true);
    $omDue = $order->amountDue();
    $omTk = fn ($n) => '৳' . \App\Support\Bn::num(rtrim(rtrim(number_format((float) $n, 2), '0'), '.'));
    $omWays = $omDue > 0 ? \App\Support\CartPricing::payMethods() : [];
    $omMethod = $order->payment_method ?: 'cod';
    $omCall = \App\Support\SiteSetting::helplinePhone();
    $omWord = $omDead && $omState !== 'paid' && $omState !== 'refunded' ? ['is-off', 'টাকা দিতে হবে না']
        : ['paid' => ['is-paid', 'পরিশোধিত'], 'partial' => ['', 'আংশিক টাকা পেয়েছি'], 'refunded' => ['is-off', 'টাকা ফেরত দেওয়া হয়েছে'], 'verify' => ['', 'TrxID মিলিয়ে দেখছি'],
            'due' => $omMethod === 'cod' ? ['is-off', 'পণ্য হাতে পেয়ে দেবেন'] : ['', 'টাকা এখনো পাইনি']][$omState];
    $omGateway = $omDue > 0 && $omState !== 'verify'
        ? (($omMethod === 'card' && isset($omWays['card'])) ? ['sslcommerz.create', 'কার্ডে'] : (($omMethod === 'bkash' && \App\Http\Controllers\PaymentController::bkashReady()) ? ['bkash.create', 'বিকাশে'] : null))
        : null;
    $omWallet = \App\Support\CartPricing::wallets()[$omMethod] ?? null;
@endphp
<dl class="ct-rows op-money">
    <div><dt>যেভাবে দিচ্ছেন</dt><dd>{{ $order->payment_method_label }}</dd></div>
    @if($order->amountPaid() > 0)<div class="is-save"><dt>পেয়েছি</dt><dd>{{ $omTk($order->amountPaid()) }}</dd></div>@endif
    @if($omDue > 0 && $order->amountPaid() > 0)<div><dt>বাকি</dt><dd>{{ $omTk($omDue) }}</dd></div>@endif
    @if($order->transaction_id)<div><dt>TrxID</dt><dd class="font-monospace">{{ $order->transaction_id }}</dd></div>@endif
    <div><dt>অবস্থা</dt><dd><span class="op-state {{ $omWord[0] }}">{{ $omWord[1] }}</span></dd></div>
</dl>

@if($omGateway)
    <form method="post" action="{{ route($omGateway[0]) }}" class="mt-3">
        @csrf
        <input type="hidden" name="order_id" value="{{ $order->id }}">
        <button class="btn btn-primary ct-submit w-100">{{ $omGateway[1] }} {{ $omTk($omDue) }} দিন</button>
    </form>
@elseif($omDue > 0 && $omMethod === 'bank' && ! empty($omWays['bank']['account']))
    <div class="op-box op-paynow">
        <strong>এই হিসাবে {{ $omTk($omDue) }} জমা দিন</strong>
        <dl class="ct-rows mt-2">@foreach($omWays['bank']['account'] as $omK => $omV)<div><dt>{{ $omK }}</dt><dd>{{ $omV }}</dd></div>@endforeach</dl>
        <p class="ct-fine mb-0">জমার রেফারেন্স হিসেবে অর্ডার নম্বর {{ $order->order_number }} লিখুন।</p>
    </div>
@elseif($omDue > 0 && $omState === 'due' && $omWallet)
    <div class="op-box op-paynow">
        <strong>{{ $omWallet['label'] }} {{ $omWallet['number'] }} নম্বরে {{ $omTk($omDue) }} {{ $omWallet['how'] }} করুন</strong>
        <p class="ct-fine mb-0">টাকা পাঠানোর পর TrxID ট্র্যাকিং পাতায় লিখে দিন।</p>
    </div>
@elseif($omState === 'partial' && $omDue > 0)
    <p class="ct-fine mt-2 mb-0">বাকি টাকা পাঠালে বা কিছু জানতে চাইলে ফোন করুন: <a href="tel:{{ $omCall }}">{{ $omCall }}</a></p>
@endif
