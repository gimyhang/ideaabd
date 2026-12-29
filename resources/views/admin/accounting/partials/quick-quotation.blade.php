{{-- Quick quotation: live calculator, old-customer lookup, item suggestions by category and the printing cost calculator.
     Posts to the normal invoice store route (type = quotation). --}}
<link rel="stylesheet" href="{{ asset('css/quick-quotation.css') }}?v={{ @filemtime(public_path('css/quick-quotation.css')) ?: 1 }}">
<script src="{{ asset('js/quick-quotation.js') }}?v={{ @filemtime(public_path('js/quick-quotation.js')) ?: 1 }}" defer></script>

<div class="modal fade" id="quickQuotationModal" tabindex="-1" aria-labelledby="quickQuotationTitle" aria-hidden="true"
     data-customers="{{ route('admin.accounting.invoices.customer-search') }}"
     data-items="{{ route('admin.accounting.invoices.item-suggest') }}"
     data-number-url="{{ route('admin.accounting.invoices.next-number') }}"
     data-validity-days="{{ $invoiceSettings['quotation_default_validity_days'] ?? 30 }}">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form method="POST" action="{{ route('admin.accounting.invoices.store') }}" class="modal-content" id="quickQuotationForm" autocomplete="off">
            @csrf
            <input type="hidden" name="type" value="quotation">
            <input type="hidden" name="auto_number" id="qqAutoNumber" value="1">
            <input type="hidden" name="payment_method" value="Cash">
            <input type="hidden" name="tax" id="qqTax" value="0">
            <input type="hidden" name="customer_org" id="qqOrg">
            <input type="hidden" name="customer_email" id="qqEmail">
            <input type="hidden" name="customer_address" id="qqAddress">
            <input type="hidden" name="customer_designation" id="qqDesignation">

            <div class="modal-header">
                <h5 class="modal-title" id="quickQuotationTitle">কোটেশন</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>

            <div class="modal-body">
                <div class="row qq-grid">
                    <div class="col-md-4 col-6">
                        <label class="form-label" for="qqNo">নম্বর</label>
                        <input id="qqNo" name="invoice_no" class="form-control" value="{{ \App\Models\IdeaInvoice::nextNumber('quotation', 'books') }}" required maxlength="50">
                        <small class="text-danger" id="qqNumberError" role="status"></small>
                    </div>
                    <div class="col-md-4 col-6">
                        <label class="form-label" for="qqDate">তারিখ</label>
                        <input id="qqDate" type="date" name="invoice_date" class="form-control" value="{{ date('Y-m-d') }}" required>
                    </div>
                    <div class="col-md-4 col-12">
                        <label class="form-label" for="qqValid">সঠিক</label>
                        <input id="qqValid" type="date" name="valid_until" class="form-control" value="{{ date('Y-m-d', strtotime('+' . (int)($invoiceSettings['quotation_default_validity_days'] ?? 30) . ' days')) }}" required>
                    </div>

                    <div class="col-md-6 col-12 qq-host">
                        <label class="form-label" for="qqCustomer">গ্রাহক</label>
                        <input id="qqCustomer" name="customer_name" class="form-control" required maxlength="255" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="qqCustomerList">
                        <div class="qq-suggest" id="qqCustomerList" role="listbox" hidden></div>
                        <div class="qq-due" id="qqDue" hidden></div>
                    </div>
                    <div class="col-md-3 col-6">
                        <label class="form-label" for="qqPhone">ফোন</label>
                        <input id="qqPhone" type="tel" name="customer_phone" class="form-control" maxlength="50" inputmode="tel">
                    </div>
                    <div class="col-md-3 col-6">
                        <label class="form-label" for="qqCategory">বিভাগ</label>
                        <select id="qqCategory" name="sales_category" class="form-select">
                            <option value="books">বই</option>
                            <option value="stationery">স্টেশনারি</option>
                            <option value="printing_goods">ছাপা</option>
                            <option value="pvc_banner">পিভিসি বা ব্যানার</option>
                            <option value="other">অন্যান্য</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="qqSubject">বিষয়</label>
                        <input id="qqSubject" name="subject" class="form-control" value="{{ $invoiceSettings['quotation_default_subject'] ?? '' }}" required maxlength="255">
                    </div>
                </div>

                <div class="qq-items-head">
                    <h6 class="qq-h">পণ্য</h6>
                    <div class="qq-actions">
                        <button type="button" class="btn btn-outline-warning btn-sm" id="qqCalc">খরচ</button>
                        <button type="button" class="btn btn-outline-primary btn-sm" id="qqAdd">যোগ করুন</button>
                    </div>
                </div>
                <div class="qq-items" id="qqItems"></div>

                <div class="row qq-grid qq-foot">
                    <div class="col-md-7">
                        <div class="row">
                            <div class="col-6">
                                <label class="form-label" for="qqDiscount">ছাড়</label>
                                <input id="qqDiscount" type="number" name="discount" min="0" step="0.01" value="0" class="form-control text-end">
                            </div>
                            <div class="col-6">
                                <label class="form-label" for="qqTaxPct">কর</label>
                                <input id="qqTaxPct" type="number" min="0" max="100" step="0.01" value="0" class="form-control text-end">
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="qqNotes">নোট</label>
                                <textarea id="qqNotes" name="notes" class="form-control" rows="2" maxlength="1000">{{ $invoiceSettings['quotation_default_notes'] ?? '' }}</textarea>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="qqTerms">শর্ত</label>
                                <textarea id="qqTerms" name="terms_conditions" class="form-control" rows="3" maxlength="2000">{{ $invoiceSettings['quotation_default_terms'] ?? '' }}</textarea>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-5">
                        <dl class="qq-totals" aria-live="polite">
                            <div><dt>উপমোট</dt><dd id="qqSub">৳0.00</dd></div>
                            <div><dt>ছাড়</dt><dd id="qqDisc">−৳0.00</dd></div>
                            <div><dt>কর</dt><dd id="qqTaxAmt">৳0.00</dd></div>
                            <div class="is-grand"><dt>মোট</dt><dd id="qqGrand">৳0.00</dd></div>
                        </dl>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <a href="{{ route('admin.accounting.invoices.create', ['type' => 'quotation']) }}" class="btn btn-outline-secondary me-auto">পুরো</a>
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">বাতিল</button>
                <button type="submit" class="btn btn-primary">সংরক্ষণ</button>
            </div>
        </form>
    </div>
</div>

<template id="qqRowTpl">
    <div class="qq-row">
        <div class="qq-title qq-host">
            <label class="form-label">পণ্য</label>
            <input class="form-control qq-in-title" maxlength="500" required role="combobox" aria-autocomplete="list" aria-expanded="false">
            <div class="qq-suggest" role="listbox" hidden></div>
            <input type="hidden" class="qq-full" name="items[__i__][title]">
            <input type="hidden" class="qq-unit" name="items[__i__][unit]">
            <input type="hidden" class="qq-type" name="items[__i__][item_type]">
            <input type="hidden" class="qq-reg" name="items[__i__][regular_price]">
            <input type="hidden" class="qq-book" name="items[__i__][book_id]">
            {{-- the cost calculator's working, so the line can be recalculated later --}}
            <input type="hidden" class="qq-calc" name="items[__i__][calc_data]">
        </div>
        <div><label class="form-label">সংখ্যা</label><input type="number" name="items[__i__][quantity]" min="0.01" step="any" value="1" class="form-control qq-in-qty text-end" required></div>
        <div><label class="form-label">দাম</label><input type="number" name="items[__i__][price]" min="0" step="0.01" class="form-control qq-in-price text-end" required></div>
        <div class="qq-line"><label class="form-label">লাইন</label><output class="qq-sum">৳0.00</output></div>
        <button type="button" class="btn btn-outline-danger btn-sm qq-del" aria-label="সরান">সরান</button>
        <div class="qq-detail"><label class="form-label">বিবরণ</label><textarea class="form-control qq-in-detail" rows="2" maxlength="1500"></textarea></div>
    </div>
</template>

{{-- Printing cost calculator (shared with the invoice create / edit forms) --}}
@include('admin.accounting.partials.print-cost-calculator')
