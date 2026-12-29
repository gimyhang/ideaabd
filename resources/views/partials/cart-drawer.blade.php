@php
    // the same settings and wallet switches the cart page and the checkout use
    $drawerEcom = \App\Support\CartPricing::settings();
    $drawerMethods = \App\Support\CartPricing::payMethods($drawerEcom);
    $drawerFirst = isset($drawerMethods['cod']) || count($drawerMethods) === 1 ? array_key_first($drawerMethods) : null;
    $drawerSlots = \App\Support\CartPricing::grocerySlots($drawerEcom);
    $drawerCall = (string) \App\Support\SiteSetting::helplinePhone();
    $drawerAreas = [];
    $feeDhaka = (float) $drawerEcom['delivery_dhaka'];
    $feeSub = (float) $drawerEcom['delivery_sub'];
    $feeOutside = (float) $drawerEcom['delivery_outside'];
    $freeThreshold = (float) $drawerEcom['free_delivery_threshold'];
    $drawerAreas = ['dhaka' => ['ঢাকা সিটি', $feeDhaka], 'dhaka_sub' => ['ঢাকার আশপাশ (সাভার, গাজীপুর, কেরানীগঞ্জ)', $feeSub], 'outside' => ['ঢাকার বাইরে', $feeOutside]];
@endphp

<!-- Global Interactive Cart Drawer (Offcanvas) -->
<div class="offcanvas offcanvas-end shadow-lg border-0" tabindex="-1" id="siteCartDrawer" aria-labelledby="siteCartDrawerLabel" style="width: 100%; max-width: 440px; z-index: 2600 !important; height: 100dvh; max-height: 100dvh;">
    
    <!-- Drawer Header -->
    <div class="offcanvas-header bg-light border-bottom p-3.5 d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center gap-2">
            <div class="rounded-3 p-2 bg-primary text-white d-flex align-items-center justify-content-center shadow-xs" style="width: 36px; height: 36px;">
                <i class="fa-solid fa-cart-shopping"></i>
            </div>
            <div>
                <h6 class="offcanvas-title fw-bold text-dark mb-0" id="siteCartDrawerLabel">আমার শপিং কার্ট</h6>
                <span class="text-muted small" id="drawerItemCountText">০ টি পণ্য</span>
            </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>

    <!-- Drawer Body -->
    <div class="offcanvas-body p-0 d-flex flex-column justify-content-between" style="overflow-y: auto;">
        
        <!-- Cart Items List Container -->
        <div class="p-3" id="drawerCartContent">
            
            <!-- Empty State (Hidden when items exist) -->
            <div id="drawerEmptyState" class="text-center py-5">
                <div class="rounded-circle bg-light text-muted mx-auto d-flex align-items-center justify-content-center mb-3" style="width: 80px; height: 80px; font-size: 2rem;">
                    <i class="fa-solid fa-bag-shopping opacity-50"></i>
                </div>
                <h6 class="fw-bold text-dark mb-1">আপনার কার্ট খালি আছে</h6>
                <p class="text-muted small mb-4">পছন্দের বই বা গ্যাজেট খুঁজে নিয়ে কার্টে যুক্ত করুন।</p>
                <div class="d-flex align-items-center justify-content-center gap-2">
                    <a href="{{ route('book.index') }}" class="btn btn-outline-primary btn-sm rounded-pill px-3 py-1.5 fw-semibold shadow-2xs" data-bs-dismiss="offcanvas">
                        <i class="fa-solid fa-book-open me-1"></i> বইসমূহ
                    </a>
                    <a href="{{ route('products.electronics') }}" class="btn btn-primary btn-sm rounded-pill px-3 py-1.5 fw-semibold shadow-xs" data-bs-dismiss="offcanvas">
                        <i class="fa-solid fa-laptop me-1"></i> গ্যাজেট শপ
                    </a>
                </div>
            </div>

            <!-- Items List -->
            <div id="drawerItemList" class="d-flex flex-column gap-2.5">
                <!-- Dynamically populated by JS -->
            </div>

        </div>

        <!-- Drawer Footer & Checkout Panel (Shown only when cart has items) -->
        <div id="drawerFooterPanel" class="border-top bg-light p-3 d-none">
            
            <div id="drawerStockNote" class="alert alert-danger small py-2 px-3 mb-2 d-none" role="alert"><span data-text></span>
                <button type="button" class="btn btn-sm btn-danger w-100 mt-2 d-none" id="drawerDropBad">এগুলো সরিয়ে বাকিটা অর্ডার করুন</button></div>
            <!-- Calculations Breakdown -->
            <div class="bg-white rounded-3 p-3 border shadow-2xs mb-3">
                <div class="d-flex justify-content-between align-items-center mb-2 small text-muted">
                    <span>পণ্যের মোট মূল্য (Subtotal):</span>
                    <span class="fw-bold text-dark fs-6" id="drawerSubtotalDisplay">৳০</span>
                </div>
                
                <div class="mb-2" data-needs-delivery>
                    <label class="form-label text-muted small fw-semibold mb-1" for="drawerDeliveryAreaSelect">ডেলিভারি এলাকা:</label>
                    <select class="form-select form-select-sm rounded-3" id="drawerDeliveryAreaSelect" >
                        <option value="">এলাকা বাছুন</option>
                        @foreach($drawerAreas as $aKey => [$aName, $aFee])<option value="{{ $aKey }}" data-fee="{{ $aFee }}">{{ $aName }} (৳@bn(round($aFee)))</option>@endforeach
                    </select>
                    <div id="drawerAreaHint" class="small mt-1 d-none" role="status"></div>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-2 small text-muted">
                    <span>ডেলিভারি চার্জ:</span>
                    <span class="fw-bold text-dark" id="drawerDeliveryFeeDisplay">এলাকা বাছলে দেখাবে</span>
                </div>
                <div class="d-flex justify-content-between align-items-center mb-2 small text-success d-none" id="drawerDiscountRow">
                    <span>ছাড়:</span><span class="fw-bold" id="drawerDiscountDisplay"></span>
                </div>

                <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                    <span class="fw-bold text-dark">সর্বমোট বিল:</span>
                    <span class="fw-bold text-primary fs-5" id="drawerTotalDisplay">৳০</span>
                </div>
            </div>

            {{-- An e-book opens in the buyer's account: guests sign in first, the cart waits for them --}}
            <div id="drawerEbookLogin" class="alert alert-info small mb-3 d-none" role="status">
                <div class="fw-bold mb-2">ই-বুক কিনতে লগইন করুন। বইটি আপনার অ্যাকাউন্টে থাকবে, কার্টও থেকে যাবে।</div>
                <a href="{{ route('login') }}" id="drawerEbookLoginLink" class="btn btn-primary w-100"><i class="fa-solid fa-right-to-bracket me-1"></i> লগইন / নতুন অ্যাকাউন্ট</a>
                <button type="button" class="btn btn-outline-primary w-100 mt-2 d-none" data-drop-ebooks>ই-বুক সরিয়ে বাকিটা লগইন ছাড়াই অর্ডার করুন</button>
            </div>
            <!-- Quick Checkout Trigger Accordion / Button -->
            <div class="d-grid gap-2" id="drawerOrderActions">
                <button type="button" class="btn btn-primary rounded-pill py-2.5 fw-bold shadow-sm d-flex align-items-center justify-content-center gap-2" onclick="toggleDrawerCheckoutForm()">
                    <i class="fa-solid fa-bolt"></i>
                    <span>দ্রুত অর্ডার সম্পন্ন করুন</span>
                    <i class="fa-solid fa-chevron-down small" id="drawerCheckoutChevron"></i>
                </button>
                
                <a href="{{ route('cart') }}" class="btn btn-outline-secondary btn-sm rounded-pill py-1.5 fw-semibold text-center">
                    বিস্তারিত কার্ট পেজ দেখুন →
                </a>
            </div>

            <!-- Inline Checkout Form (Toggled) -->
            <div id="drawerInlineCheckoutForm" class="d-none mt-3 pt-3 border-top">
                <form id="drawerOrderForm" onsubmit="submitDrawerOrder(event)">
                    @csrf
                    <input type="hidden" name="cart_items" id="drawerCartItemsInput">
                    <input type="hidden" name="district" id="drawerOrderDistrict">

                    <div class="mb-2">
                        <label class="form-label text-dark small fw-bold mb-1" for="drawerName">আপনার নাম <span class="text-danger">*</span></label>
                        <input type="text" id="drawerName" name="customer_name" class="form-control rounded-3" autocomplete="name"
                               value="{{ auth()->user()?->name ?? '' }}" placeholder="আপনার নাম" required>
                    </div>

                    <div class="mb-2">
                        <label class="form-label text-dark small fw-bold mb-1" for="drawerPhone">মোবাইল নম্বর <span class="text-danger">*</span></label>
                        <input type="tel" id="drawerPhone" name="customer_phone" class="form-control rounded-3" inputmode="numeric" autocomplete="tel" maxlength="20"
                               value="{{ auth()->user()?->phone ?? '' }}" placeholder="01XXXXXXXXX" required>
                    </div>

                    <div class="mb-2" data-needs-delivery>
                        <label class="form-label text-dark small fw-bold mb-1" for="drawerAddress">ডেলিভারি ঠিকানা <span class="text-danger">*</span></label>
                        <textarea id="drawerAddress" name="customer_address" class="form-control rounded-3" autocomplete="street-address" rows="2"
                                  placeholder="বাসা/গ্রাম, থানা, জেলা" required>{{ auth()->user()?->address ?? '' }}</textarea>
                    </div>

                    @if($drawerSlots)
                    <div class="mb-2 d-none" data-drawer-grocery>
                        <label class="form-label text-dark small fw-bold mb-1" for="drawerSlot">গ্রোসারি কখন চান</label>
                        <select id="drawerSlot" name="delivery_slot" class="form-select" disabled><option value="">যেকোনো সময়</option>@foreach($drawerSlots as $slot)<option value="{{ $slot }}">{{ $slot }}</option>@endforeach</select>
                    </div>
                    @endif
                    <div class="mb-2 d-none" data-drawer-grocery>
                        <label class="form-label text-dark small fw-bold mb-1" for="drawerSub">বাজারের কোনোটি না থাকলে</label>
                        <select id="drawerSub" name="substitute" class="form-select" disabled>@foreach(\App\Models\Order::SUBSTITUTE as $k => $w)<option value="{{ $k }}">{{ $w }}</option>@endforeach</select>
                    </div>

                    {{-- Only what is switched on in Admin → পেমেন্ট. Nothing is sent that the buyer cannot see. --}}
                    <fieldset class="mb-3" id="drawerPay">
                        <legend class="form-label text-dark small fw-bold mb-1">টাকা যেভাবে দেবেন <span class="text-danger">*</span></legend>
                        @forelse($drawerMethods as $mKey => $m)
                            <label class="d-flex align-items-center gap-2 p-2 mb-1 border rounded-3 bg-white" data-pay-row="{{ $mKey }}">
                                <input class="form-check-input m-0" type="radio" name="payment_method" value="{{ $mKey }}" required @checked($mKey === $drawerFirst)>
                                <span class="fw-semibold text-dark">{{ $m['label'] }} <small class="fw-normal text-muted">{{ $m['note'] }}</small></span>
                            </label>
                        @empty
                            <p class="small text-danger mb-0">এখন অনলাইনে অর্ডার নেওয়া বন্ধ। অর্ডার করতে <a href="tel:{{ $drawerCall }}">{{ $drawerCall }}</a> নম্বরে ফোন করুন।</p>
                        @endforelse
                        <div id="drawerTrxInputBox" class="d-none mt-2 p-2 bg-light rounded-3 border small">
                            <ol class="ps-3 mb-2">
                                <li>এই নম্বরে <b id="drawerMfsAmount"></b> সেন্ড মানি করুন: <b id="drawerMfsNumber" class="text-nowrap"></b> <button type="button" class="btn btn-sm btn-outline-secondary py-0" id="drawerMfsCopy">কপি</button></li>
                                <li>টাকা পাঠানোর মেসেজে যে TrxID আসবে, নিচে লিখুন।</li>
                            </ol>
                            <label class="form-label fw-bold mb-1" for="drawerTrx">TrxID <span class="text-danger">*</span></label>
                            <input type="text" id="drawerTrx" name="transaction_id" class="form-control rounded-3 mb-2 text-uppercase" maxlength="40" autocomplete="off" placeholder="যেমন 9J3K8L2M">
                            <label class="form-label fw-bold mb-1" for="drawerPayPhone">যে নম্বর থেকে পাঠিয়েছেন</label>
                            <input type="text" id="drawerPayPhone" name="payment_phone" class="form-control rounded-3" inputmode="numeric" maxlength="20" placeholder="01XXXXXXXXX">
                        </div>
                    </fieldset>
                    @if(\App\Support\CartPricing::couponsOn($drawerEcom))
                    <details class="mb-3 small" id="drawerCoupon">
                        <summary class="text-primary fw-semibold" style="cursor: pointer;">কুপন আছে?</summary>
                        <div class="input-group mt-2"><input type="text" id="drawerCouponInput" class="form-control text-uppercase" maxlength="50" placeholder="কুপন কোড" aria-label="কুপন কোড" autocomplete="off"><button type="button" class="btn btn-outline-primary" id="drawerCouponBtn">প্রয়োগ</button></div>
                        <div id="drawerCouponSay" class="mt-1" role="status"></div>
                        <input type="hidden" name="coupon_code" id="drawerCouponCode">
                    </details>
                    @endif
                    <div id="drawerOrderError" class="alert alert-danger small py-2 px-3 mb-2 d-none" role="alert" aria-live="assertive"></div>

                    <button type="submit" id="drawerSubmitOrderBtn" @disabled(!$drawerMethods) class="btn btn-success btn-lg w-100 rounded-pill fw-bold shadow-sm py-2.5 d-flex align-items-center justify-content-center gap-2">
                        <i class="fa-solid fa-circle-check"></i>
                        <span>অর্ডার নিশ্চিত করুন</span>
                    </button>
                </form>
            </div>

        </div>

    </div>
</div>

<script>window.IDEA_CART = {!! json_encode(['wallets' => array_map(fn ($m) => (string) $m['number'], array_filter($drawerMethods, fn ($m) => isset($m['number']))), 'feeDhaka' => (float) $feeDhaka, 'feeSub' => (float) $feeSub, 'feeOutside' => (float) $feeOutside, 'freeThreshold' => (float) $freeThreshold, 'checkout' => route('cart.checkout'), 'home' => route('home'), 'account' => url('/my-account'), 'cart' => route('cart'), 'login' => route('login'), 'signedIn' => auth()->check(), 'phone' => (string) \App\Support\SiteSetting::helplinePhone()], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!};</script>
@auth<meta name="cart-user" content="{{ auth()->id() }}">@endauth
<script src="{{ \App\Support\AssetBundle::versioned('js/cart-sync.js') }}" defer></script>
<script src="{{ \App\Support\AssetBundle::versioned('js/cart-drawer.js') }}" defer></script>
