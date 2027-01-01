@extends('layouts.app')

@php
    $settings = $invoiceSettings ?? \App\Http\Controllers\Admin\IdeaAccountingController::getInvoiceSettings();
    $bizLogo = $settings['logo'] ?? '/images/logo.png';
    $logoSrc = \App\Support\SiteSetting::billLogoUrl($bizLogo);

    $isChallan = ($bill->type === 'challan');
    $isQuotation = ($bill->type === 'quotation');
    $docTitle = $bill->type_label . ' #' . $bill->bill_no;

    $totalQty = 0;
    foreach($bill->items ?? [] as $it) {
        $totalQty += (int)($it['qty'] ?? $it['quantity'] ?? 1);
    }
@endphp

@section('title', $docTitle . ' — আইডিয়া প্রকাশন')

@section('content')
<div class="container-fluid py-4 px-md-4" style="max-width: 1440px;">

    {{-- Top Seller Header (Hidden on Print) --}}
    <div class="d-print-none">
        @include('seller.partials.header')
    </div>

    <div style="max-width: 960px;" class="mx-auto">
        <div class="d-print-none">@include('seller.partials.flash')</div>

        {{-- Top Action Toolbar (Hidden on Print) --}}
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4 d-print-none">
            <div class="d-flex align-items-center gap-2">
                <span class="badge {{ $bill->type_badge_class }} px-3 py-1.5 fs-6 rounded-pill">
                    <i class="fas {{ $isChallan ? 'fa-truck' : ($isQuotation ? 'fa-file-lines' : 'fa-receipt') }} me-1"></i>
                    {{ ['challan' => 'চালান', 'quotation' => 'কোটেশন'][$bill->type] ?? 'বিল' }}
                </span>
                <h4 class="fw-bold mb-0 text-dark font-monospace">#{{ $bill->bill_no }}</h4>
            </div>

            <div class="d-flex flex-wrap gap-2">
                <button class="btn btn-primary rounded-pill px-3.5 shadow-sm fw-semibold" onclick="window.print()">
                    <i class="fas fa-print me-1.5"></i> প্রিন্ট / PDF
                </button>
                <a href="{{ route('subadmin.bills.receipt', $bill) }}" target="_blank" rel="noopener" class="btn btn-outline-secondary rounded-pill px-3 fw-semibold">
                    <i class="fas fa-receipt me-1"></i> ছোট রসিদ
                </a>
                @if($bill->isSale() && $bill->due_amount > 0 && \App\Http\Middleware\SellerDesk::open('subadmin.bills.quick-pay'))
                    <button type="button" class="btn btn-success rounded-pill px-3 fw-semibold" data-pay-bill="{{ route('subadmin.bills.quick-pay', $bill) }}" data-no="{{ $bill->bill_no }}" data-due="{{ round((float) $bill->due_amount, 2) }}" data-method="{{ $bill->payment_method }}" data-since="{{ $bill->bill_date?->toDateString() }}">টাকা নিন</button>
                @endif
                @if(!$bill->isSale() && \App\Support\SellerRules::ready() && \App\Http\Middleware\SellerDesk::open('subadmin.bills.convert'))
                    <form method="POST" action="{{ route('subadmin.bills.convert', $bill) }}">@csrf<button class="btn btn-success rounded-pill px-3 fw-semibold">বিল বানান</button></form>
                @endif
                @if(\App\Http\Middleware\SellerDesk::open('subadmin.bills.create'))<a href="{{ route('subadmin.bills.create', ['copy' => $bill->id] + (auth()->user()->isAdmin() && $bill->seller_id ? ['seller_id' => $bill->seller_id] : [])) }}" class="btn btn-outline-primary rounded-pill px-3 fw-semibold">কপি করুন</a>@endif
                @if(!$locked && $bill->returns->isEmpty() && \App\Http\Middleware\SellerDesk::open('subadmin.bills.edit'))
                    <a href="{{ route('subadmin.bills.edit', $bill) }}" class="btn btn-warning text-dark rounded-pill px-3 fw-semibold">
                        <i class="fas fa-pen-to-square me-1"></i> সম্পাদনা
                    </a>
                @endif
                @if(!$noDelete && \App\Http\Middleware\SellerDesk::open('subadmin.bills.destroy'))
                    <form method="POST" action="{{ route('subadmin.bills.destroy', $bill) }}" onsubmit="return confirm('এই বিল মুছে ফেলবেন?')">@csrf @method('DELETE')<button class="btn btn-outline-danger rounded-pill px-3 fw-semibold">মুছুন</button></form>
                @endif
                <a href="{{ route('subadmin.bills.index', auth()->user()->isAdmin() && $bill->seller_id ? ['seller_id' => $bill->seller_id] : []) }}" class="btn btn-light border rounded-pill px-3">
                    <i class="fas fa-list me-1"></i> সব বিল
                </a>
            </div>
        </div>

        @if($locked)<p class="alert alert-secondary py-2 small d-print-none">{{ $locked }}</p>@endif

        {{-- ══ Printable Memo Card (Official Idea Publication Format) ══ --}}
        <div class="card border-0 shadow-sm rounded-4 bg-white overflow-hidden memo-printable-card mb-5">
            <div class="p-4 p-md-5">

                {{-- Official Memo Branding Header --}}
                <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-start gap-3 pb-4 mb-4 border-bottom border-2">
                    <div class="d-flex align-items-center gap-3">
                        <img src="{{ $logoSrc }}" alt="Logo" style="height: 65px; width: auto; max-width: 150px;" class="object-fit-contain" onerror="this.style.display='none'">
                        <div>
                            <h3 class="fw-bold text-dark mb-0 fs-4">{{ $settings['company_name'] ?? config('brand.name', 'আইডিয়া প্রকাশন') }}</h3>
                            <p class="text-muted small mb-0">{{ $settings['company_tagline'] ?? config('brand.tagline', 'বই হোক মননশীল জীবনের অংশ') }}</p>
                            <p class="text-muted small mb-0" style="font-size: 11.5px;">
                                <i class="fas fa-location-dot me-1 text-primary"></i>{{ $settings['office_address'] ?? 'বাংলাবাজার / ঢাকা' }} | 
                                <i class="fas fa-phone me-1 text-primary"></i>{{ $settings['office_phone'] ?? '01712-345678' }}
                            </p>
                            @if(!empty($settings['office_email']))
                                <p class="text-muted small mb-0" style="font-size: 11px;">
                                    <i class="fas fa-envelope me-1 text-primary"></i>{{ $settings['office_email'] }} | 
                                    <i class="fas fa-globe me-1 text-primary"></i>www.ideaabd.com
                                </p>
                            @endif
                        </div>
                    </div>

                    <div class="text-sm-end">
                        <div class="d-inline-block p-2 px-3 rounded-3 text-white fw-bold {{ $isChallan ? 'bg-info' : ($isQuotation ? 'bg-warning text-dark' : 'bg-primary') }} mb-2">
                            <span class="fs-6 text-uppercase">
                                @if($isChallan) Challan
                                @elseif($isQuotation) Quotation
                                @else Invoice @endif
                            </span>
                        </div>
                        <div class="font-monospace fw-bold text-dark fs-6">#{{ $bill->bill_no }}</div>
                        <div class="small text-muted">Date: <strong>{{ ($bill->bill_date ?? $bill->created_at)->format('d F, Y') }}</strong></div>
                        @if($bill->reference_no)
                            <div class="small text-muted">Ref: <strong>{{ $bill->reference_no }}</strong></div>
                        @endif
                    </div>
                </div>

                {{-- Subject Banner if provided --}}
                @if($bill->subject)
                    <div class="p-2.5 px-3 bg-light rounded-3 border mb-4">
                        <span class="fw-bold text-dark small"><i class="fas fa-bookmark text-primary me-1.5"></i>Subject:</span>
                        <span class="text-dark small fw-semibold">{{ $bill->subject }}</span>
                    </div>
                @endif

                {{-- Customer & Billing Meta Grid --}}
                <div class="row g-3 mb-4">
                    {{-- Bill To / Client --}}
                    <div class="col-12 col-sm-6">
                        <div class="p-3 bg-light rounded-3 border h-100">
                            <div class="small text-muted text-uppercase fw-bold mb-2 pb-1 border-bottom">
                                <i class="fas fa-user-check text-primary me-1"></i>Bill to:
                            </div>
                            <h6 class="fw-bold text-dark mb-1">{{ $bill->customer_name }}</h6>
                            @if($bill->customer_org)
                                <p class="text-dark small mb-1 fw-semibold"><i class="fas fa-building text-muted me-1"></i>{{ $bill->customer_org }}</p>
                            @endif
                            @if($bill->customer_designation)
                                <p class="text-muted small mb-1"><i class="fas fa-id-badge text-muted me-1"></i>{{ $bill->customer_designation }}</p>
                            @endif
                            @if($bill->customer_phone)
                                <p class="text-muted small mb-1"><i class="fas fa-phone text-muted me-1"></i>{{ $bill->customer_phone }}</p>
                            @endif
                            @if($bill->customer_email)
                                <p class="text-muted small mb-1"><i class="fas fa-envelope text-muted me-1"></i>{{ $bill->customer_email }}</p>
                            @endif
                            @if($bill->customer_address)
                                <p class="text-muted small mb-0"><i class="fas fa-map-marker-alt text-muted me-1"></i>{{ $bill->customer_address }}</p>
                            @endif
                        </div>
                    </div>

                    {{-- Billing Authority & Payment Status --}}
                    <div class="col-12 col-sm-6">
                        <div class="p-3 bg-light rounded-3 border h-100 text-sm-end">
                            <div class="small text-muted text-uppercase fw-bold mb-2 pb-1 border-bottom">
                                <i class="fas fa-circle-check text-success me-1"></i>Issued by:
                            </div>
                            <p class="text-dark small mb-1">
                                Seller: <strong>{{ $bill->seller->name ?? 'আইডিয়া সেলস পয়েন্ট' }}</strong>
                            </p>
                            <p class="text-muted small mb-2">
                                @if($bill->isSale())Payment: <strong>{{ $bill->collections->pluck('method_label')->unique()->implode(', ') ?: (\App\Models\SellerCollection::METHODS[$bill->payment_method] ?? $bill->payment_method) }}</strong>@endif
                            </p>
                            <div>
                                @if(!$bill->isSale())
                                @elseif($bill->payment_status === 'paid')
                                    <span class="badge bg-success text-white px-3 py-1.5 fs-7 rounded-pill">
                                        <i class="fas fa-check-circle me-1"></i>Paid
                                    </span>
                                @elseif($bill->payment_status === 'partial')
                                    <span class="badge bg-warning text-dark px-3 py-1.5 fs-7 rounded-pill">
                                        <i class="fas fa-clock me-1"></i>Partial
                                    </span>
                                @else
                                    <span class="badge bg-danger text-white px-3 py-1.5 fs-7 rounded-pill">
                                        <i class="fas fa-triangle-exclamation me-1"></i>Unpaid
                                    </span>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>

                {{-- ══ Itemized Table ══ --}}
                @if(!$isChallan)
                    {{-- the money columns lie off to the side on a phone --}}
                    <p class="d-sm-none d-print-none fw-bold mb-2">Total ৳{{ number_format($bill->total, 2) }}@if($bill->isSale() && $bill->due_amount > 0) · <span class="text-danger">Due ৳{{ number_format($bill->due_amount, 2) }}</span>@endif</p>
                @endif
                <div class="table-responsive mb-4">
                    <table class="table table-bordered align-middle mb-0 sp-cards" data-no-wrap data-rsp="off">
                        <thead class="table-light text-center small fw-bold text-dark">
                            <tr>
                                <th style="width: 45px;">#</th>
                                <th class="text-start">Item</th>
                                <th class="text-start" style="width: 160px;">Author</th>
                                <th style="width: 90px;">Qty</th>
                                @if(!$isChallan)
                                    <th class="text-end" style="width: 120px;">Rate</th>
                                    <th style="width: 90px;">Disc %</th>
                                    <th class="text-end" style="width: 130px;">Total</th>
                                @else
                                    <th style="width: 150px;">Note</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($bill->items ?? [] as $i => $item)
                            @php
                                $qty = (int)($item['qty'] ?? $item['quantity'] ?? 1);
                                $price = (float)($item['price'] ?? 0);
                                $discPct = (float)($item['discount_pct'] ?? 0);
                                $lineRaw = $qty * $price;
                                $lineDisc = $lineRaw * ($discPct / 100);
                                $lineTotal = (float)($item['line_total'] ?? ($lineRaw - $lineDisc));
                            @endphp
                            <tr>
                                <td class="text-center text-muted fw-bold d-none d-md-table-cell d-print-table-cell">@bn($i + 1)</td>
                                <td class="full">
                                    <div class="fw-bold text-dark">{{ $item['title'] ?? 'Item' }}</div>
                                    @if(!empty($item['returned']))<div class="small text-muted">{{ $item['returned'] }} returned</div>@endif
                                </td>
                                <td class="small text-muted full">{{ $item['author'] ?? '—' }}</td>
                                <td class="text-center fw-bold text-dark" data-label="Qty">@bn($qty)</td>
                                @if(!$isChallan)
                                    <td class="text-end font-monospace" data-label="Rate">৳{{ number_format($price, 2) }}</td>
                                    <td class="text-center" data-label="Disc">
                                        @if($discPct > 0)
                                            <span class="badge bg-success-subtle text-success border">@bn($discPct)%</span>
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                    <td class="text-end fw-bold text-dark font-monospace" data-label="Total">৳{{ number_format($lineTotal, 2) }}</td>
                                @else
                                    <td class="text-center small text-success fw-semibold"><i class="fas fa-check-circle me-1"></i>Good</td>
                                @endif
                            </tr>
                            @endforeach
                        </tbody>
                        <tfoot class="table-light">
                            @if(!$isChallan)
                                <tr class="sp-sum">
                                    <td colspan="3" class="text-end fw-semibold">Total qty</td>
                                    <td class="text-center fw-bold">@bn($totalQty) pcs</td>
                                    <td colspan="2" class="text-end fw-semibold">Subtotal</td>
                                    <td class="text-end fw-bold font-monospace">৳{{ number_format($bill->subtotal, 2) }}</td>
                                </tr>
                                @if($bill->discount > 0)
                                <tr class="sp-sum">
                                    <td colspan="6" class="text-end text-danger fw-semibold">Discount</td>
                                    <td class="text-end text-danger fw-bold font-monospace">- ৳{{ number_format($bill->discount, 2) }}</td>
                                </tr>
                                @endif
                                @if($bill->tax > 0)
                                <tr class="sp-sum">
                                    <td colspan="6" class="text-end fw-semibold">VAT</td>
                                    <td class="text-end fw-bold font-monospace">৳{{ number_format($bill->tax, 2) }}</td>
                                </tr>
                                @endif
                                <tr class="sp-sum table-active">
                                    <td colspan="6" class="text-end fw-bold fs-6 text-dark">Total</td>
                                    <td class="text-end fw-bold fs-5 text-primary font-monospace">৳{{ number_format($bill->total, 2) }}</td>
                                </tr>
                                @if($bill->isSale())
                                <tr class="sp-sum">
                                    <td colspan="6" class="text-end text-success fw-semibold">Paid</td>
                                    <td class="text-end text-success fw-bold font-monospace">৳{{ number_format($bill->paid_amount, 2) }}</td>
                                </tr>
                                @endif
                                @if($bill->isSale() && $bill->due_amount > 0)
                                <tr class="sp-sum bg-danger-subtle bg-opacity-25">
                                    <td colspan="6" class="text-end text-danger fw-bold fs-6">Due</td>
                                    <td class="text-end text-danger fw-bold fs-6 font-monospace">৳{{ number_format($bill->due_amount, 2) }}</td>
                                </tr>
                                @endif
                            @else
                                <tr class="sp-sum">
                                    <td colspan="3" class="text-end fw-bold">Delivered qty</td>
                                    <td class="text-center fw-bold fs-6 text-primary">@bn($totalQty) pcs</td>
                                    <td></td>
                                </tr>
                            @endif
                        </tfoot>
                    </table>
                </div>

                {{-- Amount in words (For Invoices/Quotations) --}}
                @if(!$isChallan)
                    <div class="p-3 bg-light rounded-3 border mb-4">
                        <div class="small text-muted fw-semibold">In words:</div>
                        <div class="fw-bold text-dark fs-6 text-capitalize">
                            @takaInWords($bill->total) (@takaInWordsEn($bill->total))
                        </div>
                    </div>
                @endif

                {{-- Notes & Terms --}}
                @if($bill->notes || $bill->terms_conditions)
                    <div class="row g-3 mb-4">
                        @if($bill->notes)
                            <div class="col-12 col-md-6">
                                <div class="p-3 bg-light rounded-3 border h-100">
                                    <div class="small fw-bold text-dark mb-1"><i class="fas fa-note-sticky text-primary me-1"></i>Notes:</div>
                                    <p class="small text-muted mb-0">{{ $bill->notes }}</p>
                                </div>
                            </div>
                        @endif
                        @if($bill->terms_conditions)
                            <div class="col-12 col-md-6">
                                <div class="p-3 bg-light rounded-3 border h-100">
                                    <div class="small fw-bold text-dark mb-1"><i class="fas fa-circle-info text-primary me-1"></i>Terms:</div>
                                    <p class="small text-muted mb-0">{{ $bill->terms_conditions }}</p>
                                </div>
                            </div>
                        @endif
                    </div>
                @endif

                {{-- Official Signature Blocks --}}
                <div class="row g-4 pt-5 mt-4 border-top">
                    <div class="col-4 text-center">
                        <div class="border-top border-dark pt-2 mx-auto" style="width: 140px;">
                            <p class="small fw-bold text-dark mb-0">{{ $bill->seller->name ?? 'বিক্রেতা' }}</p>
                            <p class="text-muted" style="font-size: 11px;">Prepared by</p>
                        </div>
                    </div>
                    <div class="col-4 text-center">
                        <div class="border-top border-dark pt-2 mx-auto" style="width: 140px;">
                            <p class="small fw-bold text-dark mb-0">{{ $bill->customer_name }}</p>
                            <p class="text-muted" style="font-size: 11px;">Received by</p>
                        </div>
                    </div>
                    <div class="col-4 text-center">
                        <div class="border-top border-dark pt-2 mx-auto" style="width: 140px;">
                            <p class="small fw-bold text-dark mb-0">{{ $settings['default_creator_name'] ?? 'Authority' }}</p>
                            <p class="text-muted" style="font-size: 11px;">Authorized by</p>
                        </div>
                    </div>
                </div>

            </div>
        </div>

        @include('subadmin.billing.partials.manage')
    </div>
    <div class="d-print-none">@include('seller.partials.pay-dialog')</div>
</div>

<style>
@media print {
    body {
        background-color: #fff !important;
    }
    .d-print-none {
        display: none !important;
    }
    .memo-printable-card {
        box-shadow: none !important;
        border: none !important;
        padding: 0 !important;
        margin: 0 !important;
    }
}
</style>
@endsection
