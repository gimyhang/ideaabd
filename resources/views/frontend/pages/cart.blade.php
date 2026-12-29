@extends('layouts.app')

{{--
    Cart + checkout. Data: CartController::index ($settings, $areas, $methods, $firstMethod, $cartConfig).
    Look: public/css/cart-page.css. Behaviour: public/js/cart-page.js (items from localStorage, live total).
    The checkout (CartController::checkout) prices everything again from the database.
--}}

@section('title', 'শপিং কার্ট')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/cart-page.css') }}?v={{ @filemtime(public_path('css/cart-page.css')) }}">
@endpush

@php
    $freeThreshold = (float) $settings['free_delivery_threshold'];
    $offerTitle    = !empty($settings['threshold_offer_enabled']) ? trim((string) $settings['threshold_offer_title']) : '';
    $giftFee       = (float) $settings['gift_wrap_fee'];
    $area          = in_array(old('district'), array_column($areas, 'value'), true) && old('cart_items') ? old('district') : '';   // no area until the address or the buyer says which
    $payMethod     = array_key_exists((string) old('payment_method'), $methods) ? old('payment_method') : $firstMethod;
    $isGift        = (bool) old('is_gift');
@endphp

@section('content')
<div class="container ct py-4 py-md-5">

    <header class="ct-head">
        <h1>শপিং কার্ট<span class="ct-head__count" id="headerCartCountBadge"></span></h1>
        <a href="{{ route('book.index') }}" class="ct-link">← আরও বই দেখুন</a>
    </header>

    <div id="fullCartEmptyState" class="ct-box ct-empty d-none">
        <h2>কার্ট খালি</h2>
        <p>পছন্দের বই বা পণ্য কার্টে যোগ করলে এখানে দেখাবে।</p>
        <a href="{{ route('book.index') }}" class="btn btn-primary rounded-3 px-4 fw-semibold">বই দেখুন</a>
    </div>

    <div id="fullCartContentGrid" class="ct-grid d-none">

        {{-- Left: free delivery + items --}}
        <div>
            @if($freeThreshold > 0)
            <div id="cartOfferBannerContainer" class="ct-box ct-free d-none">
                <div id="freeDeliveryMessage">&nbsp;</div>
                <div class="ct-free__bar" role="progressbar" aria-label="ফ্রি ডেলিভারি" aria-valuemin="0" aria-valuemax="100"><span id="freeDeliveryProgressBar"></span></div>
                @if($offerTitle)
                    <div class="ct-free__offer">{{ $offerTitle }}</div>
                @endif
            </div>
            @endif

            <div class="ct-box">
                <ul class="ct-items" id="fullCartItemsTable" aria-live="polite"></ul>
                <div class="ct-items-foot">
                    <span class="text-body-secondary small" id="fullCartCountSummary"></span>
                    <button type="button" class="ct-clear" id="btnClearCart">কার্ট খালি করুন</button>
                </div>
            </div>
        </div>

        {{-- Right: delivery, payment and total --}}
        <aside class="ct-side">
            <form id="fullCartCheckoutForm" @if(array_key_exists((string) old('payment_method'), $methods)) data-pay-picked @endif method="POST" action="{{ route('cart.checkout') }}" class="ct-box ct-pad">
                @csrf
                <input type="hidden" name="cart_items" id="fullCartItemsHidden">
                <input type="hidden" name="district" id="fullCartDistrictHidden" value="{{ $area }}">
                <input type="hidden" name="coupon_code" id="fullCartCouponHidden" value="">
                <input type="hidden" name="prices_shown" value="1">

                <div id="ctEbookLogin" class="alert alert-info small mb-3 d-none" role="status">
                    <div class="fw-bold mb-2">ই-বুক কিনতে লগইন করুন। বইটি আপনার অ্যাকাউন্টে থাকবে, কার্টও থেকে যাবে।</div>
                    <a href="{{ route('login', ['redirect_to' => route('cart')]) }}" class="btn btn-primary w-100">লগইন / নতুন অ্যাকাউন্ট</a>
                    <button type="button" class="btn btn-outline-primary w-100 mt-2 d-none" id="ctDropEbooks">ই-বুক সরিয়ে বাকিটা লগইন ছাড়াই অর্ডার করুন</button>
                </div>
                <div id="ctBad" class="alert alert-danger small mb-3 d-none" role="alert"><div class="mb-2">কার্টের কিছু জিনিস এখন অর্ডার করা যাচ্ছে না।</div>
                    <button type="button" class="btn btn-danger btn-sm w-100" id="ctDropBad">এগুলো সরিয়ে বাকিটা অর্ডার করুন</button></div>
                @if($better = session('area_better'))<div class="alert alert-warning small mb-3" id="ctAreaBetter"><button type="button" class="btn btn-warning btn-sm w-100 fw-bold" data-area-better="{{ $better[0] }}">এলাকা “{{ $better[1] }}” করে দিন</button></div>@endif

                @if($errors->any())
                    <div class="alert alert-danger small py-2 px-3 mb-3" role="alert">
                        @foreach($errors->all() as $message)<div>{{ $message }}</div>@endforeach
                    </div>
                @endif

                <section class="ct-section">
                    <h2 class="ct-h" id="ctWhoTitle">ডেলিভারি</h2>
                    <div class="ct-field">
                        <label class="ct-label" for="ctName">নাম</label>
                        <input type="text" id="ctName" name="customer_name" class="form-control" autocomplete="name" maxlength="255"
                               value="{{ old('customer_name', auth()->user()?->name) }}" required>
                    </div>
                    <div class="ct-field">
                        <label class="ct-label" for="ctPhone">মোবাইল</label>
                        <input type="tel" id="ctPhone" name="customer_phone" class="form-control" inputmode="numeric" autocomplete="tel" maxlength="20"
                               value="{{ old('customer_phone', auth()->user()?->phone) }}" placeholder="01XXXXXXXXX" required>
                    </div>
                    <div class="ct-field">
                        <label class="ct-label" for="ctEmail">ই-মেইল <span class="fw-normal text-body-secondary">(দিলে অর্ডারের বিবরণ পাঠাব)</span></label>
                        <input type="email" id="ctEmail" name="customer_email" class="form-control" autocomplete="email" maxlength="255"
                               value="{{ old('customer_email', $buyerEmail) }}">
                    </div>
                    <div class="ct-field" data-needs-delivery>
                        <label class="ct-label" for="ctAddress">ঠিকানা</label>
                        <textarea id="ctAddress" name="customer_address" class="form-control" rows="2" autocomplete="street-address" maxlength="1000"
                                  placeholder="বাসা, রোড, এলাকা, থানা, জেলা" required>{{ old('customer_address', auth()->user()?->address) }}</textarea>
                    </div>
                    <fieldset class="ct-field" data-needs-delivery>
                        <legend class="ct-label">এলাকা</legend>
                        <div class="ct-options">
                            @foreach($areas as $a)
                            <label class="ct-opt">
                                <input type="radio" name="area_radio" value="{{ $a['value'] }}" data-fee="{{ $a['fee'] }}" data-area-required required @checked($a['value'] === $area)>
                                <span class="ct-opt__dot"></span>
                                <span class="ct-opt__text">{{ $a['label'] }}@if($a['note'])<small>{{ $a['note'] }}</small>@endif</span>
                                <span class="ct-opt__end">৳@bn(round($a['fee']))</span>
                            </label>
                            @endforeach
                        </div>
                        <div id="ctAreaHint" class="small mt-2 d-none" role="status"></div>
                    </fieldset>
                    <div class="ct-field d-none" data-needs-grocery>
                        <label class="ct-label" for="ctSub">বাজারের কোনোটি না থাকলে</label>
                        <select id="ctSub" name="substitute" class="form-select">
                            @foreach(\App\Models\Order::SUBSTITUTE as $k => $w)<option value="{{ $k }}" @selected(old('substitute') === $k)>{{ $w }}</option>@endforeach
                        </select>
                    </div>
                    @if($slots)
                    <div class="ct-field d-none" data-needs-grocery>
                        <label class="ct-label" for="ctSlot">গ্রোসারি কখন চান</label>
                        <select id="ctSlot" name="delivery_slot" class="form-select">
                            <option value="">যেকোনো সময়</option>
                            @foreach($slots as $slot)<option value="{{ $slot }}" @selected(old('delivery_slot') === $slot)>{{ $slot }}</option>@endforeach
                        </select>
                    </div>
                    @endif
                    <div class="ct-field" data-needs-delivery>
                        <div class="ct-gift form-check form-switch p-0">
                            <label class="ct-label mb-0" for="fullCartGiftToggle">উপহার হিসেবে পাঠান <span class="fw-normal text-body-secondary">(+৳@bn(round($giftFee)))</span></label>
                            <input class="form-check-input" type="checkbox" role="switch" name="is_gift" value="1" id="fullCartGiftToggle" @checked($isGift)>
                        </div>
                        <div id="fullCartGiftFields" class="mt-2 {{ $isGift ? '' : 'd-none' }}">
                            <div class="ct-field"><input type="text" name="gift_recipient_name" class="form-control" maxlength="255" placeholder="প্রাপকের নাম" aria-label="প্রাপকের নাম" value="{{ old('gift_recipient_name') }}" data-gift-required></div>
                            <div class="ct-field"><input type="tel" name="gift_recipient_phone" class="form-control" maxlength="20" inputmode="numeric" placeholder="প্রাপকের মোবাইল" aria-label="প্রাপকের মোবাইল" value="{{ old('gift_recipient_phone') }}" data-gift-required></div>
                            <div class="ct-field"><textarea name="gift_recipient_address" class="form-control" rows="2" placeholder="প্রাপকের ঠিকানা" aria-label="প্রাপকের ঠিকানা" data-gift-required>{{ old('gift_recipient_address') }}</textarea></div>
                            <div class="ct-field"><textarea name="gift_message" class="form-control" rows="2" placeholder="শুভেচ্ছাবার্তা (ঐচ্ছিক)" aria-label="শুভেচ্ছাবার্তা">{{ old('gift_message') }}</textarea></div>
                        </div>
                    </div>
                </section>

                <section class="ct-section">
                    <h2 class="ct-h">পেমেন্ট</h2>
                    @if(!$methods)<p class="text-danger mb-2">এখন অনলাইনে অর্ডার নেওয়া বন্ধ। অর্ডার করতে <a href="tel:{{ \App\Support\SiteSetting::helplinePhone() }}">{{ \App\Support\SiteSetting::helplinePhone() }}</a> নম্বরে ফোন করুন।</p>@endif
                    <div class="ct-options {{ count($methods) > 1 ? 'ct-options--two' : '' }}" role="radiogroup" aria-label="পেমেন্ট">
                        @foreach($methods as $key => $m)
                        <label class="ct-opt {{ $key === 'cod' && count($methods) % 2 === 1 ? 'ct-opt--wide' : '' }}">
                            <input type="radio" name="payment_method" value="{{ $key }}" required @checked($key === $payMethod)>
                            <span class="ct-opt__dot"></span>
                            <span class="ct-opt__text">{{ $m['label'] }}<small>{{ $m['note'] }}</small></span>
                            <span class="ct-opt__brand" style="--brand: {{ $m['color'] }}"></span>
                        </label>
                        @endforeach
                    </div>

                    <div id="fullCartTrxBox" class="ct-pay d-none">
                        <div class="ct-pay__num">
                            <span id="fullCartMfsTitle">পেমেন্ট নম্বর</span>
                            <span class="d-inline-flex align-items-center gap-2">
                                <strong id="fullCartMfsNumber"></strong>
                                <button type="button" class="ct-mini-btn" id="btnCopyMfs">কপি</button>
                            </span>
                        </div>
                        <p class="ct-pay__hint">এই নম্বরে <b id="fullCartMfsAmount">মোট টাকা</b> সেন্ড মানি করুন। তারপর মেসেজে পাওয়া TrxID নিচে লিখুন, এটি ছাড়া অর্ডার হয় না।</p>
                        <div class="row g-2">
                            <div class="col-6">
                                <label class="ct-label" for="fullCartPaymentPhone">যে নম্বর থেকে</label>
                                <input type="tel" name="payment_phone" id="fullCartPaymentPhone" class="form-control" inputmode="numeric" maxlength="20" placeholder="01XXXXXXXXX" value="{{ old('payment_phone') }}">
                            </div>
                            <div class="col-6">
                                <label class="ct-label" for="fullCartTrxId">TrxID <span class="text-danger">*</span></label>
                                <input type="text" name="transaction_id" id="fullCartTrxId" class="form-control text-uppercase" maxlength="40" autocomplete="off" placeholder="BL8X9Y2Z" value="{{ old('transaction_id') }}">
                            </div>
                        </div>
                    </div>
                </section>

                <section class="ct-section">
                    <h2 class="ct-h">হিসাব</h2>

                    @if($pointsWorth > 0)
                    <label class="ct-points mb-3">
                        <input type="checkbox" class="form-check-input" id="ctUsePoints" name="use_points" value="1" @checked(old('use_points'))>
                        আমার @bn($points) পয়েন্ট খরচ করুন <span class="text-body-secondary">(৳@bn(rtrim(rtrim(number_format($pointsWorth, 2, '.', ''), '0'), '.')) ছাড়)</span>
                    </label>
                    @endif
                    @if($couponsOn)
                    <div class="mb-3">
                        <div id="couponInputContainer">
                            <div class="ct-coupon">
                                <input type="text" id="couponCodeInput" class="form-control" maxlength="50" placeholder="কুপন কোড" aria-label="কুপন কোড" autocomplete="off">
                                <button type="button" class="btn btn-outline-primary" id="btnApplyCoupon">প্রয়োগ</button>
                            </div>
                            <div id="couponFeedbackMessage" class="ct-feedback d-none" role="alert"></div>
                        </div>
                        <div id="couponAppliedContainer" class="ct-coupon-ok d-none">
                            <span><strong id="appliedCouponCodeText"></strong> · <span id="appliedCouponDiscountBadge"></span></span>
                            <button type="button" class="ct-mini-btn" id="btnRemoveCoupon">বাতিল</button>
                        </div>
                    </div>
                    @endif

                    <dl class="ct-rows">
                        <div><dt>পণ্য <span id="fullCartSummaryItemCount"></span></dt><dd id="fullCartSubtotal">৳০</dd></div>
                        <div><dt>ডেলিভারি</dt><dd id="fullCartDeliveryFee"></dd></div>
                        <div class="d-none" id="fullCartGiftWrapRow"><dt>উপহার র‍্যাপিং</dt><dd>৳@bn(round($giftFee))</dd></div>
                        <div class="is-save d-none" id="fullCartCouponDiscountRow"><dt>কুপন (<span id="couponDiscountRateLabel"></span>)</dt><dd id="fullCartCouponDiscountValue"></dd></div>
                        <div class="is-save d-none" id="fullCartPointsRow"><dt>পয়েন্টের ছাড়</dt><dd id="fullCartPointsValue"></dd></div>
                        <div class="is-save d-none" id="fullCartThresholdDiscountRow"><dt>অফার ছাড়</dt><dd id="fullCartThresholdDiscountValue"></dd></div>
                    </dl>
                    <div class="ct-total" aria-live="polite">
                        <span>মোট</span>
                        <strong id="fullCartTotal">৳০</strong>
                    </div>

                    <button type="submit" id="fullCartSubmitBtn" @disabled(!$methods) class="btn btn-primary ct-submit">অর্ডার নিশ্চিত করুন</button>
                    <p class="ct-fine">অর্ডারের পর এসএমএসে অর্ডার নম্বর পাবেন।</p>
                </section>
            </form>
        </aside>
    </div>
</div>

<script type="application/json" id="cartConfig">@json($cartConfig)</script>
@endsection

@push('scripts')
    <script src="{{ asset('js/cart-page.js') }}?v={{ @filemtime(public_path('js/cart-page.js')) }}" defer></script>
@endpush
