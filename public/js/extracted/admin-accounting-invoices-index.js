// --- 1. Live Header Preview ---
function updateIndexLivePreview() {
    const name = document.getElementById('indexInputBusinessName')?.value || 'Idea Publication';
    const tag = document.getElementById('indexInputTagline')?.value || '';
    const addr = document.getElementById('indexInputAddress')?.value || '';
    const ph = document.getElementById('indexInputPhone')?.value || '';
    const em = document.getElementById('indexInputEmail')?.value || '';

    const titleEl = document.getElementById('indexPreviewHeaderTitle');
    const tagEl = document.getElementById('indexPreviewHeaderTagline');
    const metaEl = document.getElementById('indexPreviewHeaderMeta');

    if (titleEl) titleEl.textContent = name;
    if (tagEl) tagEl.textContent = tag;
    if (metaEl) metaEl.textContent = `${addr} · Phone: ${ph} · Email: ${em}`;
}

// --- 2. Live Toast Helper ---
function showLiveToast(message, isSuccess = true) {
    const toastEl = document.getElementById('liveActionToast');
    const textEl = document.getElementById('liveActionToastText');
    const bodyEl = document.getElementById('liveActionToastBody');
    if (!toastEl || !textEl) return;

    textEl.textContent = message;
    if (bodyEl) {
        const icon = bodyEl.querySelector('i');
        if (icon) {
            icon.className = isSuccess ? 'fa-solid fa-circle-check text-success fs-5' : 'fa-solid fa-circle-exclamation text-danger fs-5';
        }
    }
    const bsToast = new bootstrap.Toast(toastEl, { delay: 3500 });
    bsToast.show();
}

// --- 3. Copy Invoice Public Link ---
function copyInvoiceLink(url, invoiceNo) {
    navigator.clipboard.writeText(url).then(() => {
        showLiveToast(`Invoice #${invoiceNo} public link copied to clipboard!`, true);
    }).catch(() => {
        showLiveToast(`Could not copy link. URL: ${url}`, false);
    });
}

// --- 4. Bulk Selection & Floating Action Bar ---
const selectAllCheckbox = document.getElementById('selectAllDocsCheckbox');
const docCheckboxes = document.querySelectorAll('.doc-checkbox');
const bulkDock = document.getElementById('bulkActionDock');
const selectedCountEl = document.getElementById('selectedDocsCount');

function updateBulkDockState() {
    const checked = Array.from(docCheckboxes).filter(c => c.checked);
    const count = checked.length;
    if (selectedCountEl) selectedCountEl.textContent = count;

    if (count > 0) {
        bulkDock.classList.remove('d-none');
    } else {
        bulkDock.classList.add('d-none');
    }

    if (selectAllCheckbox) {
        selectAllCheckbox.checked = (count > 0 && count === docCheckboxes.length);
        selectAllCheckbox.indeterminate = (count > 0 && count < docCheckboxes.length);
    }
}

if (selectAllCheckbox) {
    selectAllCheckbox.addEventListener('change', function() {
        docCheckboxes.forEach(cb => cb.checked = this.checked);
        updateBulkDockState();
    });
}

docCheckboxes.forEach(cb => {
    cb.addEventListener('change', updateBulkDockState);
});

function deselectAllDocs() {
    docCheckboxes.forEach(cb => cb.checked = false);
    if (selectAllCheckbox) {
        selectAllCheckbox.checked = false;
        selectAllCheckbox.indeterminate = false;
    }
    updateBulkDockState();
}

function getSelectedDocIds() {
    return Array.from(docCheckboxes).filter(c => c.checked).map(c => c.value);
}

function confirmBulkDelete() {
    const ids = getSelectedDocIds();
    if (ids.length === 0) return;
    const countSpan = document.getElementById('bulkDeleteCountText');
    if (countSpan) countSpan.textContent = ids.length;
    const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('bulkDeleteConfirmModal'));
    modal.show();
}

function executeBulkAction(action) {
    const ids = getSelectedDocIds();
    if (ids.length === 0) {
        showLiveToast('Please select at least one document.', false);
        return;
    }

    const deleteModalEl = document.getElementById('bulkDeleteConfirmModal');
    const deleteModal = bootstrap.Modal.getInstance(deleteModalEl);
    if (deleteModal) deleteModal.hide();

    fetch(window.__INV_IDX_CFG__.bulkActionUrl, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
            'Accept': 'application/json'
        },
        body: JSON.stringify({
            action: action,
            invoice_ids: ids
        })
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            showLiveToast(data.message || 'Action executed successfully!', true);
            setTimeout(() => window.location.reload(), 800);
        } else {
            showLiveToast(data.message || 'Action failed.', false);
        }
    })
    .catch(err => {
        showLiveToast('Network error: ' + err.message, false);
    });
}

// --- 5. Quick Payment Modal Logic ---
function openQuickPaymentModal(invoiceId, invoiceNo, dueAmount, customerName) {
    document.getElementById('quickPayInvoiceId').value = invoiceId;
    document.getElementById('quickPayInvoiceNo').textContent = '#' + invoiceNo;
    document.getElementById('quickPayCustomerName').textContent = customerName || 'Customer';
    document.getElementById('quickPayDueDisplay').textContent = '৳' + parseFloat(dueAmount).toFixed(2);
    document.getElementById('quickPayAmountInput').value = parseFloat(dueAmount).toFixed(2);
    document.getElementById('quickPayRefInput').value = '';
    document.getElementById('quickPayNoteInput').value = `Payment for #${invoiceNo}`;

    const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('quickPaymentModal'));
    modal.show();
}

function submitQuickPayment(e) {
    e.preventDefault();
    const invoiceId = document.getElementById('quickPayInvoiceId').value;
    const amount = document.getElementById('quickPayAmountInput').value;
    const date = document.getElementById('quickPayDateInput').value;
    const method = document.getElementById('quickPayMethodInput').value;
    const ref = document.getElementById('quickPayRefInput').value;
    const note = document.getElementById('quickPayNoteInput').value;
    const submitBtn = document.getElementById('quickPaySubmitBtn');

    if (!invoiceId || !amount || amount <= 0) return;

    submitBtn.disabled = true;
    submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Processing...';

    const url = `/admin/accounting/invoices/${invoiceId}/quick-payment`;

    fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
            'Accept': 'application/json'
        },
        body: JSON.stringify({
            amount: amount,
            payment_date: date,
            payment_method: method,
            transaction_ref: ref,
            note: note
        })
    })
    .then(res => res.json())
    .then(data => {
        submitBtn.disabled = false;
        submitBtn.innerHTML = '<i class="fa-solid fa-check me-1"></i> Save Payment';

        if (data.success) {
            const modalEl = document.getElementById('quickPaymentModal');
            const modal = bootstrap.Modal.getInstance(modalEl);
            if (modal) modal.hide();

            showLiveToast(data.message, true);

            // Update row cells directly on screen
            const paidEl = document.getElementById(`paidAmount-${invoiceId}`);
            const dueEl = document.getElementById(`dueAmount-${invoiceId}`);
            const statusEl = document.getElementById(`statusBadge-${invoiceId}`);

            if (paidEl) paidEl.textContent = '৳' + parseFloat(data.paid_amount).toFixed(2);
            if (dueEl) {
                dueEl.textContent = '৳' + parseFloat(data.due_amount).toFixed(2);
                dueEl.className = `fw-bold font-monospace text-end ${data.due_amount > 0 ? 'text-danger' : 'text-muted'}`;
            }
            if (statusEl) {
                if (data.payment_status === 'paid') {
                    statusEl.innerHTML = '<span class="badge bg-success-subtle text-success border border-success-subtle px-2.5 py-1 rounded-pill"><i class="fa-solid fa-circle-check me-1"></i>Paid</span>';
                } else if (data.payment_status === 'partial') {
                    statusEl.innerHTML = '<span class="badge bg-warning-subtle text-dark border border-warning-subtle px-2.5 py-1 rounded-pill">Partial</span>';
                } else {
                    statusEl.innerHTML = '<span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2.5 py-1 rounded-pill">Due</span>';
                }
            }
        } else {
            showLiveToast(data.message || 'Payment submission failed.', false);
        }
    })
    .catch(err => {
        submitBtn.disabled = false;
        submitBtn.innerHTML = '<i class="fa-solid fa-check me-1"></i> Save Payment';
        showLiveToast('Network error: ' + err.message, false);
    });
}

// --- 6. Quick SMS Modal Logic ---
let currentSmsInvoiceId = null;
function openQuickSmsModal(invoiceId, invoiceNo, phone, customerName, total, due, publicUrl) {
    currentSmsInvoiceId = invoiceId;
    document.getElementById('quickSmsPhoneInput').value = phone || '';

    const name = customerName || 'Customer';
    const preview = `Idea Publication: Dear ${name}, your invoice #${invoiceNo} (Total: BDT ${parseFloat(total).toFixed(2)}, Due: BDT ${parseFloat(due).toFixed(2)}) is ready. View: ${publicUrl}`;
    document.getElementById('quickSmsPreviewText').textContent = preview;

    const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('quickSmsModal'));
    modal.show();
}

function submitQuickSms() {
    if (!currentSmsInvoiceId) return;
    const phone = document.getElementById('quickSmsPhoneInput').value;
    const sendBtn = document.getElementById('quickSmsSendBtn');

    if (!phone) {
        showLiveToast('Please enter a valid mobile number.', false);
        return;
    }

    sendBtn.disabled = true;
    sendBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Sending...';

    fetch(`/admin/accounting/invoices/${currentSmsInvoiceId}/quick-sms`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
            'Accept': 'application/json'
        },
        body: JSON.stringify({ phone: phone })
    })
    .then(res => res.json())
    .then(data => {
        sendBtn.disabled = false;
        sendBtn.innerHTML = '<i class="fa-solid fa-paper-plane me-1"></i> Send SMS Now';

        if (data.success) {
            const modalEl = document.getElementById('quickSmsModal');
            const modal = bootstrap.Modal.getInstance(modalEl);
            if (modal) modal.hide();

            showLiveToast(data.message, true);
        } else {
            showLiveToast(data.message || 'SMS delivery failed.', false);
        }
    })
    .catch(err => {
        sendBtn.disabled = false;
        sendBtn.innerHTML = '<i class="fa-solid fa-paper-plane me-1"></i> Send SMS Now';
        showLiveToast('Network error: ' + err.message, false);
    });
}

// --- 7. Real-Time Client Search Filter & Keyboard Shortcuts ---
const liveSearchInput = document.getElementById('liveSearchInput');
if (liveSearchInput) {
    liveSearchInput.addEventListener('input', function() {
        const query = this.value.toLowerCase().trim();
        const rows = document.querySelectorAll('.doc-row');
        rows.forEach(row => {
            const text = row.innerText.toLowerCase();
            row.style.display = (text.includes(query)) ? '' : 'none';
        });
    });
}

document.addEventListener('keydown', function(e) {
    // Press '/' to focus search
    if (e.key === '/' && document.activeElement.tagName !== 'INPUT' && document.activeElement.tagName !== 'TEXTAREA') {
        e.preventDefault();
        liveSearchInput?.focus();
    }
});

// --- 8. 2:1 Aspect Ratio Canvas Cropper Logic for Index ---
let indexRawImage = new Image();
let indexImageLoaded = false;
let indexCropX = 0, indexCropY = 0;
let indexCropScale = 1;
let indexIsDragging = false;
let indexDragStartX = 0, indexDragStartY = 0;

const idxFileInput = document.getElementById('indexLogoFileInput');
const idxCropperBox = document.getElementById('indexCropperContainer');
const idxCanvas = document.getElementById('indexCropCanvas');
const idxCtx = idxCanvas?.getContext('2d');
const idxZoomSlider = document.getElementById('indexCropZoomSlider');
const idxBase64Input = document.getElementById('indexLogoCroppedBase64');
const idxResultThumb = document.getElementById('indexCroppedResultThumb');
const idxHeaderPreviewImg = document.getElementById('indexPreviewHeaderLogo');
const idxDragArea = document.getElementById('indexCropDragArea');

if (idxFileInput) {
    idxFileInput.addEventListener('change', function(e) {
        const file = e.target.files[0];
        if (!file) return;

        const reader = new FileReader();
        reader.onload = function(evt) {
            indexRawImage = new Image();
            indexRawImage.onload = function() {
                indexImageLoaded = true;
                idxCropperBox.classList.remove('d-none');
                
                const scaleW = idxCanvas.width / indexRawImage.width;
                const scaleH = idxCanvas.height / indexRawImage.height;
                indexCropScale = Math.max(scaleW, scaleH);
                
                idxZoomSlider.min = (indexCropScale * 0.4).toFixed(2);
                idxZoomSlider.max = (indexCropScale * 3.5).toFixed(2);
                idxZoomSlider.value = indexCropScale.toFixed(2);
                
                indexCropX = (idxCanvas.width - indexRawImage.width * indexCropScale) / 2;
                indexCropY = (idxCanvas.height - indexRawImage.height * indexCropScale) / 2;

                renderIndexCrop();
            };
            indexRawImage.src = evt.target.result;
        };
        reader.readAsDataURL(file);
    });
}

function renderIndexCrop() {
    if (!indexImageLoaded || !idxCtx) return;
    
    idxCtx.clearRect(0, 0, idxCanvas.width, idxCanvas.height);
    idxCtx.fillStyle = '#ffffff';
    idxCtx.fillRect(0, 0, idxCanvas.width, idxCanvas.height);
    
    const drawW = indexRawImage.width * indexCropScale;
    const drawH = indexRawImage.height * indexCropScale;
    
    idxCtx.drawImage(indexRawImage, indexCropX, indexCropY, drawW, drawH);
    
    const dataUrl = idxCanvas.toDataURL('image/png', 0.95);
    if (idxBase64Input) idxBase64Input.value = dataUrl;
    if (idxResultThumb) idxResultThumb.src = dataUrl;
    if (idxHeaderPreviewImg) idxHeaderPreviewImg.src = dataUrl;
}

if (idxZoomSlider) {
    idxZoomSlider.addEventListener('input', function() {
        const prevScale = indexCropScale;
        indexCropScale = parseFloat(this.value);
        
        const centerX = idxCanvas.width / 2;
        const centerY = idxCanvas.height / 2;
        indexCropX = centerX - ((centerX - indexCropX) / prevScale) * indexCropScale;
        indexCropY = centerY - ((centerY - indexCropY) / prevScale) * indexCropScale;
        
        renderIndexCrop();
    });
}

if (idxDragArea) {
    idxDragArea.addEventListener('mousedown', function(e) {
        indexIsDragging = true;
        indexDragStartX = e.clientX - indexCropX;
        indexDragStartY = e.clientY - indexCropY;
        idxDragArea.style.cursor = 'grabbing';
    });

    window.addEventListener('mousemove', function(e) {
        if (!indexIsDragging) return;
        indexCropX = e.clientX - indexDragStartX;
        indexCropY = e.clientY - indexCropY;
        renderIndexCrop();
    });

    window.addEventListener('mouseup', function() {
        if (indexIsDragging) {
            indexIsDragging = false;
            idxDragArea.style.cursor = 'grab';
        }
    });

    idxDragArea.addEventListener('touchstart', function(e) {
        if (e.touches.length === 1) {
            indexIsDragging = true;
            indexDragStartX = e.touches[0].clientX - indexCropX;
            indexDragStartY = e.touches[0].clientY - indexCropY;
        }
    }, {passive: true});

    idxDragArea.addEventListener('touchmove', function(e) {
        if (!indexIsDragging || e.touches.length !== 1) return;
        indexCropX = e.touches[0].clientX - indexDragStartX;
        indexCropY = e.touches[0].clientY - indexCropY;
        renderIndexCrop();
    }, {passive: true});

    window.addEventListener('touchend', function() {
        indexIsDragging = false;
    });
}

function indexResetCrop() {
    if (!indexImageLoaded) return;
    const scaleW = idxCanvas.width / indexRawImage.width;
    const scaleH = idxCanvas.height / indexRawImage.height;
    indexCropScale = Math.max(scaleW, scaleH);
    idxZoomSlider.value = indexCropScale.toFixed(2);
    indexCropX = (idxCanvas.width - indexRawImage.width * indexCropScale) / 2;
    indexCropY = (idxCanvas.height - indexRawImage.height * indexCropScale) / 2;
    renderIndexCrop();
}