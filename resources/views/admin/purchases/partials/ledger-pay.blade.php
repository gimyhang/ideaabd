@php
    $again = session('pay_again') || collect(['party_name', 'amount', 'payment_date', 'payment_method', 'transaction_ref', 'allow_advance', 'due_date', 'attachment', 'purchase_id', 'note'])->contains(fn ($k) => $errors->has($k));
    $why = $again ? ($errors->first() ?: session('error')) : null;
@endphp
<div class="modal fade" id="slPay" tabindex="-1" aria-labelledby="slPayTitle" aria-hidden="true"
     data-party-url="{{ route('admin.purchases.ledger.party') }}" data-needs-ref="{{ implode(',', $needsRef) }}"
     @if($again) data-again data-key="{{ old('party') }}" data-bill="{{ old('purchase_id') }}" @endif>
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form method="POST" action="{{ route('admin.purchases.payments.store') }}" enctype="multipart/form-data" class="modal-content sl-modal">
            @csrf
            <input type="hidden" name="submit_key" value="{{ Str::uuid() }}">
            <input type="hidden" name="party" value="{{ $again ? old('party') : ($party['key'] ?? '') }}">
            <div class="modal-header"><h2 class="modal-title" id="slPayTitle">সরবরাহকারীকে পরিশোধ</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button></div>
            <div class="modal-body">
                @if($why)<p class="sl-error" role="alert">{{ $why }}</p>@endif
                <div data-sl-step="form">
                    <label class="form-label" for="slPayee">কাকে</label>
                    <input type="text" id="slPayee" name="party_name" class="form-control" required maxlength="255" autocomplete="off" @if($party) readonly @else list="slNames" @endif value="{{ $again ? old('party_name') : ($party['name'] ?? '') }}">
                    @unless($party)
                        <datalist id="slNames">@foreach($choices as $k => $n)<option value="{{ $n }}" data-key="{{ $k }}"></option>@endforeach</datalist>
                        <label class="form-check" data-sl-new hidden><input type="checkbox" class="form-check-input" name="new_party" value="1" @checked($again && old('new_party'))> <span>নতুন সরবরাহকারী, টাকা অগ্রিম থাকবে</span></label>
                    @endunless
                    <p class="sl-hint" data-sl-due aria-live="polite"></p>

                    <div data-sl-bills hidden>
                        <label class="form-label" for="slBill">কোন বিলের</label>
                        <select id="slBill" name="purchase_id" class="form-select"><option value="">পুরোনো বিল আগে শোধ হবে</option></select>
                    </div>
                    <div class="sl-two">
                        <div><label class="form-label" for="slAmount">টাকা</label><input type="number" id="slAmount" name="amount" class="form-control" required min="0.01" step="0.01" inputmode="decimal" value="{{ $again ? old('amount') : '' }}"></div>
                        <div><label class="form-label" for="slDate">তারিখ</label><input type="date" id="slDate" name="payment_date" class="form-control" required max="{{ now()->toDateString() }}" value="{{ $again ? old('payment_date', now()->toDateString()) : now()->toDateString() }}"></div>
                        <div><label class="form-label" for="slMethod">মাধ্যম</label><select id="slMethod" name="payment_method" class="form-select" required>@foreach($methods as $k => $v)<option value="{{ $k }}" @selected($again && old('payment_method') === $k)>{{ $v }}</option>@endforeach</select></div>
                        <div data-sl-ref hidden><label class="form-label" for="slRef">লেনদেন বা চেক নম্বর</label><input type="text" id="slRef" name="transaction_ref" class="form-control" maxlength="100" value="{{ $again ? old('transaction_ref') : '' }}"></div>
                    </div>
                    <p class="sl-hint" data-sl-after aria-live="polite"></p>
                    <label class="form-check" data-sl-over hidden><input type="checkbox" class="form-check-input" name="allow_advance" value="1" @checked($again && old('allow_advance'))> <span>বাড়তি টাকা অগ্রিম রাখুন</span></label>

                    <details class="sl-extra" @if($again && (old('note') || old('due_date'))) open @endif>
                        <summary>রসিদ, নোট, পরের তারিখ</summary>
                        <label class="form-label" for="slFile">রসিদ বা চেকের ছবি</label>
                        <input type="file" id="slFile" name="attachment" class="form-control" accept="image/jpeg,image/png,image/webp,application/pdf">
                        <label class="form-label" for="slNote">নোট</label>
                        <input type="text" id="slNote" name="note" class="form-control" maxlength="500" value="{{ $again ? old('note') : '' }}">
                        <label class="form-label" for="slNext">বাকি টাকা কবে দেবেন</label>
                        <input type="date" id="slNext" name="due_date" class="form-control" value="{{ $again ? old('due_date') : '' }}">
                        <p class="sl-hint">সবচেয়ে পুরোনো বাকি বিলে এই তারিখ বসবে। খালি রাখলে আগের তারিখ থাকবে।</p>
                    </details>
                </div>
                <dl class="sl-check" data-sl-step="check" hidden></dl>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal" data-sl-back>বাতিল</button>
                <button type="submit" class="btn btn-success" data-sl-go>এগিয়ে যান</button>
            </div>
        </form>
    </div>
</div>
