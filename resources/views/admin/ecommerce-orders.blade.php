@extends('layouts.admin')

{{--
    Online orders. Data: AdminController::ecommerceOrders. Row: admin/orders/partials/order-row.blade.php.
    Look: public/css/admin-orders.css. Behaviour: public/js/admin-orders.js (status, payment and edit without reload).
--}}

@section('title', 'অনলাইন অর্ডার')
@section('heading', 'অনলাইন অর্ডার')

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">ড্যাশবোর্ড</a></li>
    <li class="breadcrumb-item active">অনলাইন অর্ডার</li>
@endsection

@section('actions')
    <a href="{{ route('admin.system-settings') }}#tab-invoice" class="btn btn-outline-secondary btn-sm rounded-pill px-3">ইনভয়েস সেটিংস</a>
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin-orders.css') }}?v={{ @filemtime(public_path('css/admin-orders.css')) }}">
@endpush

@php
    $taka = fn ($v) => '৳' . \App\Support\Bn::num(round((float) $v));
    $num = fn ($v) => \App\Support\Bn::num((int) $v);
    $link = fn (array $q) => route('admin.ecommerce-orders', array_filter(array_merge(request()->except('page'), $q), fn ($v) => $v !== null && $v !== ''));
    $tabs = ['all' => 'সব'] + \App\Support\OrderPayment::STATUS_WORDS;
@endphp

@section('content')
<div class="op">

    {{-- Summary --}}
    <div class="op-stats">
        <a class="op-stat" href="{{ $link(['status' => null, 'payment' => null]) }}">
            <span>মোট অর্ডার</span><strong>{{ $num($stats['total']) }}</strong>
        </a>
        <a class="op-stat {{ ($stats['counts']['pending'] ?? 0) ? 'is-warn' : '' }}" href="{{ $link(['status' => 'pending', 'payment' => null]) }}">
            <span>নতুন</span><strong>{{ $num($stats['counts']['pending'] ?? 0) }}</strong>
        </a>
        <a class="op-stat {{ $stats['verify'] ? 'is-warn' : '' }}" href="{{ $link(['payment' => 'verify', 'status' => null]) }}">
            <span>যাচাই বাকি</span><strong>{{ $num($stats['verify']) }}</strong>
        </a>
        <a class="op-stat" href="{{ $link(['payment' => 'due', 'status' => null]) }}">
            <span>বকেয়া</span><strong>{{ $taka($stats['due']) }}</strong>
        </a>
        <div class="op-stat">
            <span>আদায়</span><strong class="text-success">{{ $taka($stats['received']) }}</strong>
        </div>
    </div>

    <div class="op-card">
        {{-- Status tabs --}}
        <nav class="op-tabs" aria-label="অবস্থা">
            @foreach($tabs as $key => $word)
                @php $c = $key === 'all' ? $stats['total'] : ($stats['counts'][$key] ?? 0); @endphp
                @if($key === 'all' || $c > 0 || $status === $key)
                <a href="{{ $link(['status' => $key === 'all' ? null : $key]) }}" class="op-tab {{ $status === $key ? 'is-active' : '' }}" @if($status === $key) aria-current="page" @endif>
                    {{ $word }} <span>{{ $num($c) }}</span>
                </a>
                @endif
            @endforeach
        </nav>

        {{-- Search & filters --}}
        <form method="GET" action="{{ route('admin.ecommerce-orders') }}" class="op-filters" id="orderFilterForm">
            @if($status !== 'all')<input type="hidden" name="status" value="{{ $status }}">@endif
            <input type="search" name="search" value="{{ $search }}" class="form-control" placeholder="অর্ডার নম্বর, নাম, ফোন, TrxID, বই…" aria-label="খুঁজুন">
            <select name="payment" class="form-select" aria-label="পেমেন্ট" data-autosubmit>
                <option value="">সব পেমেন্ট</option>
                @foreach(\App\Support\OrderPayment::STATES as $key => $word)
                    <option value="{{ $key }}" @selected($payment === $key)>{{ $word }}</option>
                @endforeach
            </select>
            <select name="date_filter" class="form-select" aria-label="সময়" data-autosubmit>
                <option value="">সব সময়</option>
                <option value="today" @selected($dateFilter === 'today')>আজ</option>
                <option value="this_week" @selected($dateFilter === 'this_week')>এই সপ্তাহ</option>
                <option value="this_month" @selected($dateFilter === 'this_month')>এই মাস</option>
            </select>
            <button type="submit" class="btn btn-primary">খুঁজুন</button>
            @if($search || $payment || $dateFilter || $status !== 'all')
                <a href="{{ route('admin.ecommerce-orders') }}" class="btn btn-link text-decoration-none px-1">মুছুন</a>
            @endif
            <label class="op-sms form-check form-switch" title="অবস্থা বদলালে গ্রাহক SMS পাবেন (প্রতিটি ধাপে একবার)">
                <input class="form-check-input" type="checkbox" role="switch" id="notifyCustomerToggle" checked>
                <span class="form-check-label">গ্রাহককে SMS</span>
            </label>
        </form>

        {{-- List --}}
        <div class="table-responsive">
            <table class="op-table">
                <thead>
                    <tr>
                        <th>অর্ডার</th>
                        <th>গ্রাহক</th>
                        <th class="text-end">টাকা</th>
                        <th>পেমেন্ট</th>
                        <th>অবস্থা</th>
                        <th><span class="visually-hidden">কাজ</span></th>
                    </tr>
                </thead>
                <tbody id="orderRows">
                    @forelse($orders as $order)
                        @include('admin.orders.partials.order-row', ['order' => $order])
                    @empty
                        <tr class="op-empty"><td colspan="6">
                            <strong>কোনো অর্ডার পাওয়া যায়নি</strong>
                            @if($search || $payment || $dateFilter || $status !== 'all')
                                <a href="{{ route('admin.ecommerce-orders') }}">সব অর্ডার দেখুন</a>
                            @endif
                        </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($orders->hasPages())
            <div class="op-foot">
                <span>{{ $num($orders->firstItem()) }}–{{ $num($orders->lastItem()) }} / {{ $num($orders->total()) }}</span>
                {{ $orders->links('pagination::bootstrap-5') }}
            </div>
        @endif
    </div>
</div>

{{-- Payment --}}
<div class="modal fade" id="paymentModal" tabindex="-1" aria-labelledby="paymentModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down">
        <form class="modal-content op-modal" id="paymentForm" novalidate>
            <div class="modal-header">
                <h2 class="modal-title" id="paymentModalTitle">পেমেন্ট <span class="op-mono" data-f="no"></span></h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ"></button>
            </div>
            <div class="modal-body">
                <div class="op-paysum">
                    <div><span>মোট</span><strong data-f="total"></strong></div>
                    <div><span>পাওয়া</span><strong data-f="paid"></strong></div>
                    <div><span>বাকি</span><strong data-f="due"></strong></div>
                </div>

                <label class="op-label" for="payMethod">পদ্ধতি</label>
                <select id="payMethod" name="method" class="form-select">
                    @foreach($methods as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>

                <div class="op-mfs" data-mfs>
                    <div>
                        <label class="op-label" for="payTrx">TrxID</label>
                        <input id="payTrx" name="transaction_id" class="form-control op-mono text-uppercase" maxlength="100" autocomplete="off">
                    </div>
                    <div>
                        <label class="op-label" for="payPhone">যে নম্বর থেকে</label>
                        <input id="payPhone" name="payment_phone" class="form-control" inputmode="numeric" maxlength="30" autocomplete="off">
                    </div>
                </div>

                <label class="op-label" for="payAmount">পাওয়া টাকা</label>
                <div class="op-amount">
                    <input id="payAmount" name="amount" type="number" min="0" step="0.01" class="form-control" required>
                    <button type="button" class="btn btn-outline-success" data-pay="full">পুরো</button>
                    <button type="button" class="btn btn-outline-secondary" data-pay="none">০</button>
                </div>
                <p class="op-hint" data-f="result"></p>
                <div class="op-error" data-f="error" role="alert" hidden></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">বাতিল</button>
                <button type="submit" class="btn btn-primary px-4">সংরক্ষণ</button>
            </div>
        </form>
    </div>
</div>

{{-- Courier (moving an order to "shipped") --}}
<div class="modal fade" id="courierModal" tabindex="-1" aria-labelledby="courierModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <form class="modal-content op-modal" id="courierForm">
            <div class="modal-header">
                <h2 class="modal-title" id="courierModalTitle">কুরিয়ার <span class="op-mono" data-f="no"></span></h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ"></button>
            </div>
            <div class="modal-body">
                <label class="op-label" for="courierName">কুরিয়ার</label>
                <input id="courierName" name="courier_name" class="form-control" list="courierList" maxlength="100" placeholder="Steadfast, Pathao, Sundarban…">
                <datalist id="courierList"><option value="Steadfast"><option value="Pathao"><option value="RedX"><option value="Sundarban"><option value="SA Paribahan"></datalist>
                <label class="op-label mt-3" for="courierTracking">ট্র্যাকিং নম্বর</label>
                <input id="courierTracking" name="tracking_code" class="form-control op-mono" maxlength="100" placeholder="না থাকলে খালি রাখুন">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">বাতিল</button>
                <button type="submit" class="btn btn-primary px-4">পাঠানো হয়েছে</button>
            </div>
        </form>
    </div>
</div>

{{-- Edit: customer, delivery and notes (prices are changed on the invoice page: হালনাগাদ) --}}
<div class="modal fade" id="editModal" tabindex="-1" aria-labelledby="editModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-fullscreen-sm-down">
        <form class="modal-content op-modal" id="editForm">
            <div class="modal-header">
                <h2 class="modal-title" id="editModalTitle">সম্পাদনা <span class="op-mono" data-f="no"></span></h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-sm-6"><label class="op-label" for="eName">নাম</label><input id="eName" name="customer_name" class="form-control" maxlength="255" required></div>
                    <div class="col-sm-6"><label class="op-label" for="ePhone">মোবাইল</label><input id="ePhone" name="customer_phone" class="form-control" maxlength="20" required></div>
                    <div class="col-12"><label class="op-label" for="eAddress">ঠিকানা</label><input id="eAddress" name="customer_address" class="form-control" required></div>
                    <div class="col-sm-4"><label class="op-label" for="eHouse">বাসা / রোড</label><input id="eHouse" name="house_road" class="form-control" maxlength="255"></div>
                    <div class="col-6 col-sm-4"><label class="op-label" for="eThana">থানা</label><input id="eThana" name="thana" class="form-control" maxlength="100"></div>
                    <div class="col-6 col-sm-4"><label class="op-label" for="ePost">পোস্ট কোড</label><input id="ePost" name="post_code" class="form-control" maxlength="20"></div>
                    <div class="col-sm-4">
                        <label class="op-label" for="eDistrict">এলাকা</label>
                        <select id="eDistrict" name="district" class="form-select" required>
                            <option value="dhaka">ঢাকা সিটি</option>
                            <option value="dhaka_sub">ঢাকার আশপাশ</option>
                            <option value="outside">ঢাকার বাইরে</option>
                        </select>
                    </div>
                    <div class="col-6 col-sm-4"><label class="op-label" for="eCourier">কুরিয়ার</label><input id="eCourier" name="courier_name" class="form-control" list="courierList" maxlength="100"></div>
                    <div class="col-6 col-sm-4"><label class="op-label" for="eTracking">ট্র্যাকিং</label><input id="eTracking" name="tracking_code" class="form-control op-mono" maxlength="100"></div>
                    <div class="col-12"><label class="op-label" for="eNotes">নোট</label><textarea id="eNotes" name="admin_notes" class="form-control" rows="2"></textarea></div>
                </div>
                <p class="op-hint mt-3 mb-0">দাম বা পরিমাণ বদলাতে ইনভয়েস পেজের "হালনাগাদ" ব্যবহার করুন।</p>
                <div class="op-error" data-f="error" role="alert" hidden></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">বাতিল</button>
                <button type="submit" class="btn btn-primary px-4">সংরক্ষণ</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
    <script src="{{ asset('js/admin-orders.js') }}?v={{ @filemtime(public_path('js/admin-orders.js')) }}" defer></script>
@endpush
