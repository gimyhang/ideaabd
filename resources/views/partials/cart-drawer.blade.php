{{--
    The cart that slides in from the side, on every page. Look: public/css/cart-drawer.css. Behaviour:
    public/js/cart-drawer.js. Prices, fees and ways of paying are the ones the cart page and the checkout use.
--}}
@php
    $drawerEcom = \App\Support\CartPricing::settings();
    $drawerMethods = \App\Support\CartPricing::payMethods($drawerEcom);
    $drawerFirst = \App\Support\CartPricing::firstMethod($drawerMethods);
    $drawerSlots = \App\Support\CartPricing::grocerySlots($drawerEcom);
    $drawerNotice = \App\Support\CartPricing::notice();
    $drawerCall = (string) \App\Support\SiteSetting::helplinePhone();
    $drawerUser = auth()->user();
    $drawerFees = array_map(fn ($k) => (float) $drawerEcom[$k], \App\Support\CartPricing::AREAS);
    $drawerAreaWords = ['dhaka_sub' => 'ঢাকার আশপাশ (সাভার, গাজীপুর, কেরানীগঞ্জ)'] + \App\Support\OrderFilters::AREAS;
@endphp

<div class="offcanvas offcanvas-end cd" tabindex="-1" id="siteCartDrawer" aria-labelledby="siteCartDrawerLabel">
    <div class="cd-head">
        <div>
            <h2 id="siteCartDrawerLabel">আমার কার্ট</h2>
            <span id="drawerItemCountText"></span>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="কার্ট বন্ধ করুন"></button>
    </div>

    <div class="cd-body" id="drawerCartContent">
        <div id="drawerEmptyState" class="cd-empty">
            <h3>কার্ট খালি</h3>
            <p>কোথা থেকে দেখা শুরু করবেন?</p>
            <div class="cd-shops">
                <a href="{{ route('book.index') }}">বই</a>
                <a href="{{ route('products.grocery') }}">গ্রোসারি</a>
                <a href="{{ route('products.stationery') }}">স্টেশনারি</a>
                <a href="{{ route('products.electronics') }}">গ্যাজেট</a>
            </div>
            @auth<a class="cd-more" href="{{ route('my-account', ['tab' => 'orders']) }}">আগের অর্ডার দেখুন</a>@else<a class="cd-more" href="{{ route('order.track') }}">আগের অর্ডার কোথায় দেখুন</a>@endauth
        </div>

        <ul id="drawerItemList" class="cd-items" aria-label="কার্টের পণ্য"></ul>

        <div id="drawerFooterPanel" class="d-none">
            <div id="drawerFree" class="cd-free" hidden><span data-text></span><div class="cd-bar"><i></i></div></div>

            <div id="drawerStockNote" class="alert alert-danger small py-2 px-3 mb-2 d-none" role="alert"><span data-text></span>
                <button type="button" class="btn btn-sm btn-danger w-100 mt-2 d-none" id="drawerDropBad">এগুলো সরিয়ে বাকিটা অর্ডার করুন</button></div>
            <p id="drawerOffline" class="cd-offline" role="status" hidden>ইন্টারনেট ধীর, তাই দাম মিলিয়ে দেখা যায়নি। <button type="button">আবার দেখুন</button></p>

            {{-- An e-book opens in the buyer's account: guests sign in first, the cart waits for them --}}
            <div id="drawerEbookLogin" class="alert alert-info small mb-3 d-none" role="status">
                <div class="fw-bold mb-2">ই-বুক কিনতে লগইন করুন। বইটি আপনার অ্যাকাউন্টে থাকবে, কার্টও থেকে যাবে।</div>
                <a href="{{ route('login') }}" id="drawerEbookLoginLink" class="btn btn-primary w-100">লগইন / নতুন অ্যাকাউন্ট</a>
                <button type="button" class="btn btn-outline-primary w-100 mt-2 d-none" data-drop-ebooks>ই-বুক সরিয়ে বাকিটা লগইন ছাড়াই অর্ডার করুন</button>
            </div>

            <div id="drawerInlineCheckoutForm" class="d-none">
                <form id="drawerOrderForm" onsubmit="submitDrawerOrder(event)">
                    @csrf
                    <input type="hidden" name="cart_items" id="drawerCartItemsInput">
                    <h3 class="cd-h"><b>১</b> কোথায় পাঠাব</h3>
                    <p id="drawerKnown" class="cd-known" hidden>আগের বারের নাম-ঠিকানা বসানো আছে। <button type="button">মুছে নতুন দিন</button></p>

                    <div class="cd-field">
                        <label for="drawerName">নাম <i>*</i></label>
                        <input type="text" id="drawerName" name="customer_name" class="form-control" autocomplete="name" maxlength="255"
                               value="{{ $drawerUser?->name ?? '' }}" placeholder="আপনার নাম" required>
                    </div>
                    <div class="cd-field">
                        <label for="drawerPhone">মোবাইল <i>*</i></label>
                        <input type="tel" id="drawerPhone" name="customer_phone" class="form-control" inputmode="numeric" autocomplete="tel" maxlength="20"
                               value="{{ $drawerUser?->phone ?? '' }}" placeholder="01XXXXXXXXX" required>
                    </div>
                    <div class="cd-field" data-needs-delivery>
                        <label for="drawerAddress">ঠিকানা <i>*</i></label>
                        <textarea id="drawerAddress" name="customer_address" class="form-control" autocomplete="street-address" rows="2" maxlength="1000"
                                  placeholder="বাসা/গ্রাম, থানা, জেলা" required>{{ $drawerUser?->address ?? '' }}</textarea>
                    </div>
                    <div class="cd-field" data-needs-delivery>
                        <label for="drawerDeliveryAreaSelect">এলাকা <i>*</i></label>
                        <select class="form-select" id="drawerDeliveryAreaSelect" name="district" required>
                            <option value="">এলাকা বাছুন</option>
                            @foreach($drawerFees as $aKey => $aFee)<option value="{{ $aKey }}" data-fee="{{ $aFee }}" data-word="{{ \App\Support\OrderFilters::AREAS[$aKey] }}">{{ $drawerAreaWords[$aKey] }} · ৳@bn(round($aFee))</option>@endforeach
                        </select>
                        <div id="drawerAreaHint" class="small mt-1 d-none" role="status"></div>
                    </div>

                    @if($drawerSlots)
                    <div class="cd-field d-none" data-drawer-grocery>
                        <label for="drawerSlot">গ্রোসারি কখন চান</label>
                        <select id="drawerSlot" name="delivery_slot" class="form-select" disabled><option value="">যেকোনো সময়</option>@foreach($drawerSlots as $slot)<option value="{{ $slot }}">{{ $slot }}</option>@endforeach</select>
                    </div>
                    @endif
                    <div class="cd-field d-none" data-drawer-grocery>
                        <label for="drawerSub">বাজারের কোনোটি না থাকলে</label>
                        <select id="drawerSub" name="substitute" class="form-select" disabled>@foreach(\App\Models\Order::SUBSTITUTE as $k => $w)<option value="{{ $k }}">{{ $w }}</option>@endforeach</select>
                    </div>

                    {{-- Only what is switched on in Admin → পেমেন্ট. Nothing is sent that the buyer cannot see. --}}
                    <fieldset id="drawerPay">
                        <legend class="cd-h"><b>২</b> টাকা যেভাবে দেবেন</legend>
                        <div class="cd-pays">
                        @forelse($drawerMethods as $mKey => $m)
                            <label class="cd-pay" data-pay-row="{{ $mKey }}" style="--brand: {{ $m['color'] }}">
                                <input type="radio" name="payment_method" value="{{ $mKey }}" required @checked($mKey === $drawerFirst)>
                                <span>{{ $m['label'] }}<small>{{ $m['note'] }}</small></span>
                            </label>
                        @empty
                            <p class="small text-danger mb-0">এখন অনলাইনে অর্ডার নেওয়া বন্ধ। অর্ডার করতে <a href="tel:{{ $drawerCall }}">{{ $drawerCall }}</a> নম্বরে ফোন করুন।</p>
                        @endforelse
                        </div>
                        @include('partials.pay-box', ['box' => 'drawerTrxInputBox', 'trxId' => 'drawerTrx', 'phoneId' => 'drawerPayPhone'])
                    </fieldset>

                    @if(\App\Support\CartPricing::couponsOn($drawerEcom))
                    <details class="cd-coupon" id="drawerCoupon">
                        <summary>কুপন আছে?</summary>
                        <div class="input-group mt-2"><input type="text" id="drawerCouponInput" class="form-control text-uppercase" maxlength="50" placeholder="কুপন কোড" aria-label="কুপন কোড" autocomplete="off"><button type="button" class="btn btn-outline-primary" id="drawerCouponBtn">প্রয়োগ</button></div>
                        <div id="drawerCouponSay" class="mt-1" role="status"></div>
                        <button type="button" class="btn btn-sm btn-link p-0 d-none" id="drawerCouponOff">কুপন বাদ দিন</button>
                        <input type="hidden" name="coupon_code" id="drawerCouponCode">
                    </details>
                    @endif
                    <p class="cd-fine">উপহার, পয়েন্ট বা ই-মেইল দিতে চাইলে <a href="{{ route('cart') }}">কার্ট পাতায়</a> অর্ডার করুন।@if($drawerNotice) {{ $drawerNotice }}@endif</p>
                </form>
            </div>

            <dl class="cd-sum">
                <div><dt>পণ্য</dt><dd id="drawerSubtotalDisplay">৳০</dd></div>
                <div class="is-save d-none" id="drawerDiscountRow"><dt>ছাড়</dt><dd id="drawerDiscountDisplay"></dd></div>
                <div data-needs-delivery><dt>ডেলিভারি</dt><dd id="drawerDeliveryFeeDisplay">এলাকা বাছলে দেখাবে</dd></div>
            </dl>
        </div>
    </div>

    {{-- Always in sight: the total and the one button to press --}}
    <div class="cd-foot d-none" id="drawerOrderActions">
        <div id="drawerOrderError" class="cd-error d-none" role="alert" aria-live="assertive"></div>
        <div class="cd-foot__row">
            <div class="cd-total"><span>মোট</span><strong id="drawerTotalDisplay" aria-live="polite">৳০</strong></div>
            <button type="button" id="drawerOpenForm" class="cd-go" onclick="toggleDrawerCheckoutForm()" aria-expanded="false" aria-controls="drawerInlineCheckoutForm" @disabled(!$drawerMethods)>অর্ডার করুন</button>
            <button type="submit" form="drawerOrderForm" id="drawerSubmitOrderBtn" class="cd-go is-final d-none" @disabled(!$drawerMethods)>অর্ডার নিশ্চিত করুন</button>
        </div>
        <a href="{{ route('cart') }}" class="cd-full">পুরো কার্ট পাতা</a>
    </div>
</div>

<script>window.IDEA_CART = {!! json_encode(['pay' => \App\Support\CartPricing::forBrowser($drawerMethods), 'fees' => $drawerFees, 'freeThreshold' => (float) $drawerEcom['free_delivery_threshold'], 'checkout' => route('cart.checkout'), 'home' => route('home'), 'account' => route('my-account'), 'cart' => route('cart'), 'login' => route('login'), 'signedIn' => auth()->check(), 'phone' => $drawerCall], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!};</script>
@auth<meta name="cart-user" content="{{ auth()->id() }}">@endauth
<script src="{{ \App\Support\AssetBundle::versioned('js/cart-sync.js') }}" defer></script>
<script src="{{ \App\Support\AssetBundle::versioned('js/cart-drawer.js') }}" defer></script>
