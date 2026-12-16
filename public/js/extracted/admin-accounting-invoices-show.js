function updateRecipientCount(textarea) {
        if (!textarea) return;
        const val = textarea.value.trim();
        const badge = document.getElementById('recipientCountBadge');
        const container = document.getElementById('emailPillsContainer');
        
        if (!val) {
            if (badge) badge.textContent = '0 Recipients';
            if (container) container.innerHTML = '';
            return;
        }

        const emails = val.split(/[\s,;]+/).filter(e => e.trim().length > 0);
        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        let validCount = 0;
        let pillsHtml = '';

        emails.forEach(em => {
            const isValid = emailRegex.test(em);
            if (isValid) validCount++;
            pillsHtml += `<span class="badge ${isValid ? 'bg-primary-subtle text-primary border-primary-subtle' : 'bg-danger-subtle text-danger border-danger-subtle'} border rounded-pill px-2 py-0.5" style="font-size: 10.5px;">
                <i class="fa-solid ${isValid ? 'fa-envelope' : 'fa-triangle-exclamation'} me-1"></i>${em}
            </span>`;
        });

        if (badge) {
            badge.textContent = `${validCount} ${validCount === 1 ? 'Recipient' : 'Recipients'}`;
            badge.className = `badge ${validCount > 0 ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-secondary-subtle text-secondary'} rounded-pill px-2 py-0.5`;
        }
        if (container) {
            container.innerHTML = pillsHtml;
        }
    }

    document.addEventListener('DOMContentLoaded', function() {
        const emailTextarea = document.getElementById('invoiceRecipientEmails');
        if (emailTextarea && emailTextarea.value) {
            updateRecipientCount(emailTextarea);
        }

        const emailForm = document.getElementById('sendInvoiceEmailForm');
        if (emailForm) {
            emailForm.addEventListener('submit', function() {
                const btn = document.getElementById('btnSendInvoiceEmail');
                if (btn) {
                    btn.disabled = true;
                    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1.5" role="status" aria-hidden="true"></span> Sending Email...';
                }
            });
        }
    });