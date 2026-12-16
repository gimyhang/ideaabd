function updateRequestStatus(id, newStatus, selectEl) {
    fetch(`/admin/book-requests/${id}`, {
        method: 'PATCH',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
            'Accept': 'application/json'
        },
        body: JSON.stringify({ status: newStatus })
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            selectEl.className = `form-select form-select-sm rounded-pill fw-semibold ${data.badge_class}`;
            showToast(data.message);
        } else {
            (window.adminNotice || alert)('Failed to update status.');
        }
    })
    .catch(() => (window.adminNotice || alert)('Server connection error.'));
}

function openNotesModal(id, currentNotes) {
    document.getElementById('notesReqId').value = id;
    document.getElementById('notesTextarea').value = currentNotes || '';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('notesModal')).show();
}

function saveAdminNotes(e) {
    e.preventDefault();
    const id = document.getElementById('notesReqId').value;
    const notes = document.getElementById('notesTextarea').value;

    fetch(`/admin/book-requests/${id}/notes`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
            'Accept': 'application/json'
        },
        body: JSON.stringify({ admin_notes: notes })
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            const noteEl = document.getElementById(`notesText-${id}`);
            if (noteEl) noteEl.textContent = notes || 'No notes';
            bootstrap.Modal.getInstance(document.getElementById('notesModal')).hide();
            showToast('Admin notes saved successfully!');
        }
    })
    .catch(() => (window.adminNotice || alert)('Failed to save notes.'));
}

function openViewModal(req) {
    document.getElementById('vReqId').textContent = req.id;
    document.getElementById('vBookTitle').textContent = req.book_title;
    document.getElementById('vAuthorName').textContent = req.author_name ? 'Author: ' + req.author_name : 'Author not specified';
    document.getElementById('vCustomerName').textContent = req.customer_name || 'Unnamed';
    document.getElementById('vCustomerPhone').textContent = req.customer_phone || '-';
    document.getElementById('vCustomerEmail').textContent = req.customer_email || '-';
    document.getElementById('vAdditionalInfo').textContent = req.additional_info || 'No additional information';
    document.getElementById('vAdminNotes').textContent = req.admin_notes || 'No internal notes';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('viewRequestModal')).show();
}

function toggleSelectAll(master) {
    document.querySelectorAll('.row-checkbox').forEach(cb => cb.checked = master.checked);
    onRowCheckboxChange();
}

function onRowCheckboxChange() {
    const checked = document.querySelectorAll('.row-checkbox:checked');
    const bulkBar = document.getElementById('bulkActionBar');
    const badge = document.getElementById('selectedCountBadge');

    if (checked.length > 0) {
        bulkBar.style.display = 'flex';
        badge.textContent = checked.length;
    } else {
        bulkBar.style.display = 'none';
        document.getElementById('selectAllCheckbox').checked = false;
    }
}

function handleBulkActionSubmit() {
    const checked = document.querySelectorAll('.row-checkbox:checked');
    if (checked.length === 0) {
        Swal.fire({ title: 'অনুরোধ নির্বাচন করুন', text: 'অনুগ্রহ করে অন্তত একটি অনুরোধ সিলেক্ট করুন।', icon: 'warning' });
        return;
    }
    const action = document.querySelector('select[name="bulk_action"]').value;
    if (!action) {
        Swal.fire({ title: 'অ্যাকশন নির্বাচন করুন', text: 'অনুগ্রহ করে একটি অ্যাকশন বেছে নিন।', icon: 'info' });
        return;
    }

    SwalConfirm({
        title: 'বাল্ক অ্যাকশন নিশ্চিতকরণ',
        text: `আপনি কি নিশ্চিত যে নির্বাচিত ${checked.length}টি অনুরোধে এই অ্যাকশন প্রয়োগ করতে চান?`,
        icon: 'question',
        confirmButtonText: '<i class="fa-solid fa-check me-1"></i> হ্যাঁ, প্রয়োগ করুন',
    }).then(function(result) {
        if (result.isConfirmed) {
            document.getElementById('bulkForm').submit();
        }
    });
}

function showToast(msg) {
    const alertDiv = document.createElement('div');
    alertDiv.className = 'position-fixed bottom-0 end-0 p-3 z-3';
    alertDiv.innerHTML = `
        <div class="toast show align-items-center text-white bg-dark border-0 shadow-lg rounded-3" role="alert">
            <div class="d-flex">
                <div class="toast-body small fw-semibold">
                    <i class="fa-solid fa-circle-check text-success me-1.5"></i> ${msg}
                </div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
            </div>
        </div>
    `;
    document.body.appendChild(alertDiv);
    setTimeout(() => alertDiv.remove(), 3500);
}