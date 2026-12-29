function openPayoutModal(affId, partnerName, balance) {
    document.getElementById('payoutForm').action = "/admin/affiliates/" + affId + "/payout";
    document.getElementById('payoutPartnerName').textContent = partnerName;
    document.getElementById('payoutAmount').value = balance;
    document.getElementById('payoutAmount').max = balance;

    bootstrap.Modal.getOrCreateInstance(document.getElementById('payoutModal')).show();
}
document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-aff-edit]');
    if (!b) return;
    var a = JSON.parse(b.getAttribute('data-aff-edit')), m = document.getElementById('affEdit'), f = m.querySelector('form');
    f.action = f.dataset.base + '/' + a.id;
    m.querySelector('.modal-title').textContent = a.name;
    f.elements.commission_rate.value = a.rate;
    f.elements.payout_method.value = a.method || 'bkash';
    f.elements.payout_details.value = a.details || '';
    f.elements.status.value = a.status === 'active' ? 'active' : 'inactive';
    bootstrap.Modal.getOrCreateInstance(m).show();
});
