/* Seller form: business boxes only for a business. Hidden boxes are disabled so they are not sent. */
(function () {
    function sync() {
        document.querySelectorAll('[data-seller-form]').forEach(function (form) {
            var checked = form.querySelector('input[name="seller_type"]:checked');
            var type = checked ? checked.value : null;
            var roleHidden = !!form.closest('#kycSellerFields.d-none, #sellerFieldsCard.d-none');
            form.querySelectorAll('[data-only]').forEach(function (box) {
                box.classList.toggle('d-none', !!type && box.dataset.only !== type);
            });
            form.querySelectorAll('input, select, textarea').forEach(function (field) {
                var only = field.closest('[data-only]');
                field.disabled = roleHidden || (!!only && only.classList.contains('d-none'));
            });
        });
        // the admin form keeps its own licence box outside the partial
        var admin = document.querySelector('#businessDetailsCard input[name="trade_license"]');
        var rep = document.querySelector('[data-seller-form] input[value="representative"]:checked');
        if (admin) admin.closest('.col-md-6').classList.toggle('d-none', !!rep);
    }
    document.addEventListener('change', function (e) {
        if (e.target.name === 'seller_type' || e.target.name === 'requested_role') sync();
    });
    window.syncSellerFields = sync;
    sync();
})();
