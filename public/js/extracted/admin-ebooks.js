// 1-Click Instant AJAX Ebook Approval
async function ajaxApproveEbook(id) {
    const result = await SwalConfirm({
        title: 'Approve',
        text: 'ই-বুকটি প্রকাশ করবেন?',
        icon: 'question',
        confirmButtonText: '<i class="fa-solid fa-circle-check me-1"></i> Approve',
        confirmButtonColor: '#10b981',
        cancelButtonText: 'Cancel'
    });
    if (!result.isConfirmed) return;

    try {
        const res = await fetch('/admin/ebooks/' + id + '/approve', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                'Accept': 'application/json'
            }
        });
        const data = await res.json();
        if (data.success) {
            // a book whose files or waiting change were on this page: show the new state
            if (document.getElementById('checkModal' + id)) { showEbookToast('success', data.message || 'Approved'); setTimeout(() => location.reload(), 900); return; }
            // Update toggle switch
            const toggleEl = document.getElementById('toggle-' + id);
            if (toggleEl) toggleEl.checked = true;

            // Update row badge
            const row = document.getElementById('ebook-row-' + id);
            if (row) {
                const badgeTd = row.children[6];
                if (badgeTd) {
                    badgeTd.innerHTML = `<span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2.5 py-1"><i class="fa-solid fa-circle-check me-1"></i> Approved</span>`;
                }
            }

            // Remove approve button
            const actionsEl = document.getElementById('ebookActionBtns_' + id);
            if (actionsEl) {
                const approveBtn = actionsEl.querySelector('.btn-success, .btn-outline-success');
                if (approveBtn) approveBtn.remove();
                const rejectBtn = actionsEl.querySelector('.btn-outline-danger');
                if (rejectBtn) rejectBtn.remove();
            }

            showEbookToast('success', data.message || 'Approved');
        } else {
            showEbookToast('error', data.message || 'Failed');
        }
    } catch (err) {
        console.error(err);
        showEbookToast('error', 'Failed');
    }
}

// AJAX Toggle Active State
function toggleEbookActive(id) {
    fetch('/admin/ebooks/' + id + '/toggle-status', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
            'Accept': 'application/json'
        }
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            showEbookToast('success', data.message);
        } else {
            const t = document.getElementById('toggle-' + id);
            if (t) t.checked = !t.checked;
            showEbookToast('error', data.message || 'Failed');
        }
    })
    .catch(err => {
        console.error('Error updating status:', err);
        showEbookToast('error', 'Failed');
    });
}

function showEbookToast(type, msg) {
    const alertDiv = document.createElement('div');
    alertDiv.className = `alert alert-${type === 'error' ? 'danger' : type} alert-dismissible fade show position-fixed top-0 end-0 m-3 shadow-lg rounded-4`;
    alertDiv.style.zIndex = '99999';
    alertDiv.innerHTML = `
        <div class="d-flex align-items-center gap-2">
            <i class="fas ${type === 'success' ? 'fa-circle-check text-success' : (type === 'warning' ? 'fa-triangle-exclamation text-warning' : 'fa-circle-xmark text-danger')} fs-5"></i>
            <div class="small fw-semibold">${msg}</div>
            <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
        </div>
    `;
    document.body.appendChild(alertDiv);
    setTimeout(() => { alertDiv.remove(); }, 4000);
}

// CSV Export
function exportEbooksToCSV() {
    const table = document.getElementById('adminEbooksTable');
    let csv = [];
    const rows = table.querySelectorAll('tr');
    
    for (let i = 0; i < rows.length; i++) {
        let row = [], cols = rows[i].querySelectorAll('td, th');
        for (let j = 0; j < cols.length - 1; j++) {
            let data = cols[j].innerText.replace(/(\r\n|\n|\r)/gm, '').replace(/(\s\s+)/gm, ' ');
            data = data.replace(/"/g, '""');
            row.push('"' + data + '"');
        }
        csv.push(row.join(','));
    }
    
    const csvFile = new Blob(["\uFEFF" + csv.join('\n')], { type: "text/csv;charset=utf-8;" });
    const downloadLink = document.createElement("a");
    downloadLink.download = "Idea_Ebooks_Export_" + new Date().toISOString().slice(0, 10) + ".csv";
    downloadLink.href = window.URL.createObjectURL(csvFile);
    downloadLink.style.display = "none";
    document.body.appendChild(downloadLink);
    downloadLink.click();
    document.body.removeChild(downloadLink);
}