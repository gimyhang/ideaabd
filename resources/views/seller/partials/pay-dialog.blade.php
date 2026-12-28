{{-- One payment window for the whole page. A button opens it:
     data-pay-bill="action url" data-no data-due data-method data-since --}}
<dialog class="sb-dialog" id="payDialog" aria-labelledby="payTitle">
    <form method="POST" action="" id="payForm">
        @csrf
        <h2 id="payTitle">Receive payment</h2>
        <p class="small text-muted mb-3"><span data-f="no"></span> · Due <b class="text-danger">৳<span data-f="due"></span></b></p>
        <div class="sb-dialog-grid">
            <label>Amount (৳)<input type="number" name="amount" step="0.01" min="0.01" class="form-control" inputmode="decimal" required></label>
            <label>Method<select name="method" class="form-select">@foreach(\App\Models\SellerCollection::METHODS as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></label>
            <label>Date<input type="date" name="paid_on" class="form-control" max="{{ now()->toDateString() }}" value="{{ now()->toDateString() }}" required></label>
            <label>Note<input type="text" name="note" class="form-control" maxlength="255" placeholder="Transaction no."></label>
        </div>
        <div class="d-flex justify-content-end gap-2 mt-3">
            <button type="button" class="s3d-btn s3d-btn--slate" data-close>Cancel</button>
            <button type="submit" class="s3d-btn s3d-btn--green">Save payment</button>
        </div>
    </form>
</dialog>
<script>
(function () {
    var box = document.getElementById('payDialog'), form = document.getElementById('payForm');
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-pay-bill]');
        if (!b) return;
        e.preventDefault();
        form.reset();
        form.action = b.dataset.payBill;
        box.querySelector('[data-f=no]').textContent = b.dataset.no;
        box.querySelector('[data-f=due]').textContent = Number(b.dataset.due).toLocaleString('en-US', { minimumFractionDigits: 2 });
        form.amount.value = form.amount.max = b.dataset.due;
        form.elements.method.value = b.dataset.method || 'cash';
        form.paid_on.min = b.dataset.since || '';
        form.querySelector('[type=submit]').disabled = false;
        box.showModal();
        form.amount.select();
    });
    box.addEventListener('click', function (e) { if (e.target === box || e.target.closest('[data-close]')) box.close(); });
    form.addEventListener('submit', function () { setTimeout(function () { form.querySelector('[type=submit]').disabled = true; }); });
})();
</script>
