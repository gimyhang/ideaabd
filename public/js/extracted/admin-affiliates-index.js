function openPayoutModal(affId, partnerName, balance) {
    document.getElementById('payoutForm').action = "/admin/affiliates/" + affId + "/payout";
    document.getElementById('payoutPartnerName').textContent = partnerName;
    document.getElementById('payoutAmount').value = balance;
    document.getElementById('payoutAmount').max = balance;

    bootstrap.Modal.getOrCreateInstance(document.getElementById('payoutModal')).show();
}