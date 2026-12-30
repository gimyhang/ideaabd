// Admin book list: live search, quick edit, bulk work, labels
// ── Live search ────────────────────────────────────────────────────────────
// Typing searches the WHOLE catalogue (not just the rows on screen) once typing pauses. Only the list, count,
// alphabet bar and filter badges are swapped in; the search box itself is never rewritten or reloaded, so Bangla
// typing (Avro, phonetic and IME tools that pause between letters) can't be interrupted mid-word any more.
// Filters, sort, chips, alphabet letters and pagination load the same way, and the address bar keeps the state.
(function () {
    const form  = document.getElementById('booksFilterForm');
    const input = document.getElementById('bookSearchInput');
    const clear = document.getElementById('bookSearchClear');
    const sort  = document.getElementById('fSort');
    const list  = document.querySelector('.bk-list');
    if (!form || !input) return;

    const SWAP = ['bkRows', 'bkFoot', 'bkChips', 'bkLetters', 'bkBadges'];
    let timer = null, ctrl = null, composing = false, lastUrl = location.href;

    function syncClear() { if (clear) clear.classList.toggle('d-none', !input.value); }

    // The form as a short URL: empty fields left out; the sort only when someone picked it, so a fresh
    // search is ordered by best match and a cleared one goes back to the page's default order.
    function formUrl() {
        const p = new URLSearchParams();
        new FormData(form).forEach((v, k) => {
            v = String(v).trim();
            if (!v) return;
            if (k === 'sort' && sort && sort.dataset.explicit !== '1') return;
            p.set(k, v);
        });
        const q = p.toString();
        return form.action + (q ? '?' + q : '');
    }

    function setBusy(on) {
        if (list) list.classList.toggle('is-loading', on);
        const c = document.getElementById('bkCount');
        if (on && c) c.textContent = 'খুঁজছি…';
    }

    async function load(url, opts = {}) {
        if (ctrl) ctrl.abort();
        ctrl = new AbortController();
        setBusy(true);
        try {
            const res = await fetch(url, { signal: ctrl.signal, headers: { 'Accept': 'text/html' }, credentials: 'same-origin' });
            if (!res.ok || res.redirected) throw new Error('HTTP ' + res.status);
            const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
            if (!doc.getElementById('bkRows')) throw new Error('no list');
            SWAP.forEach(id => {
                const now = document.getElementById(id), next = doc.getElementById(id);
                if (now && next) now.replaceWith(next);
            });
            // the controls follow what the server actually applied (e.g. the sort an alphabet tab chose)
            form.querySelectorAll('select').forEach(sel => {
                const twin = sel.id ? doc.getElementById(sel.id) : null;
                if (twin) { sel.innerHTML = twin.innerHTML; sel.value = twin.value; }
            });
            const nextSort = doc.getElementById('fSort');
            if (sort && nextSort) sort.dataset.explicit = nextSort.dataset.explicit;
            const letter = document.getElementById('fLetter'), nextLetter = doc.getElementById('fLetter');
            if (letter && nextLetter) letter.value = nextLetter.value;
            if (document.activeElement !== input && opts.fromLink) {
                input.value = doc.getElementById('bookSearchInput')?.value || ''; syncClear();
            }
            window.booksDataMap = {};               // quick edit reads the new rows' own data-book
            const all = document.getElementById('bkSelectAll');
            if (all) { all.checked = false; all.dispatchEvent(new Event('change')); }
            lastUrl = url;
            if (opts.push) history.pushState({ bk: 1 }, '', url); else history.replaceState({ bk: 1 }, '', url);
            if (opts.scroll && list) list.scrollIntoView({ behavior: 'smooth', block: 'start' });
        } catch (e) {
            if (e.name === 'AbortError') return;
            location.href = url;                    // anything odd: fall back to a normal page load
            return;
        } finally {
            setBusy(false);
        }
    }

    function run(now) {
        clearTimeout(timer);
        const go = () => { const url = formUrl(); if (url !== lastUrl) load(url); };
        if (now) go(); else timer = setTimeout(go, 450);
    }

    // typing
    input.addEventListener('compositionstart', () => { composing = true; });
    input.addEventListener('compositionend', () => { composing = false; run(); });
    input.addEventListener('input', (e) => {
        syncClear();
        if (composing || e.isComposing) return;
        const p = new URLSearchParams(location.search);
        if (p.has('letter') && input.value.trim()) {      // a new search looks through every letter
            const l = document.getElementById('fLetter'); if (l) l.value = '';
        }
        run();
    });
    input.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && !e.isComposing && e.keyCode !== 229) { e.preventDefault(); run(true); }
    });
    if (clear) clear.addEventListener('click', () => { input.value = ''; syncClear(); input.focus(); run(true); });
    document.addEventListener('keydown', (e) => {
        const t = e.target, typing = t && (/^(input|textarea|select)$/i.test(t.tagName) || t.isContentEditable);
        if (e.key === '/' && !typing && !e.ctrlKey && !e.metaKey) { e.preventDefault(); input.focus(); input.select(); }
        if (e.key === 'Escape' && document.activeElement === input && input.value) { input.value = ''; syncClear(); run(true); }
    });

    // the Search button, the selects and the switch
    form.addEventListener('submit', (e) => { e.preventDefault(); run(true); });
    window.submitFilterForm = () => run(true);

    // chips, alphabet, badges and pagination links load in place
    document.addEventListener('click', (e) => {
        const a = e.target.closest('#bkChips a, #bkLetters a, #bkBadges a, #bkFoot a, #bkRows a[href].js-bk-nav');
        if (!a || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return;
        const url = new URL(a.href, location.href);
        if (url.origin !== location.origin || url.pathname !== new URL(form.action).pathname) return;
        e.preventDefault();
        clearTimeout(timer);
        load(url.href, { push: true, fromLink: true, scroll: !!a.closest('#bkFoot') });
    });
    window.addEventListener('popstate', () => load(location.href, { fromLink: true }));

    // desktop: keep the cursor at the end of an existing search
    if (input.value && !/Mobi|Android/i.test(navigator.userAgent)) {
        input.focus(); input.setSelectionRange(input.value.length, input.value.length);
    }
})();
function onQeCoverTypeChange() {
    // the price table follows the binding radios by itself
}

function onQeStockQtyChange() {
    const qtyEl = document.getElementById('qeStockQuantity');
    const statusEl = document.getElementById('qeStockStatus');
    if (!qtyEl || !statusEl) return;
    const qty = parseInt(qtyEl.value, 10);
    if (!isNaN(qty)) {
        if (qty <= 0) {
            statusEl.value = 'out_of_stock';
        } else if (statusEl.value === 'out_of_stock') {
            statusEl.value = 'in_stock';
        }
    }
}

function openQuickEditModal(bookId, focusTab = 'all') {
    let book = null;
    if (typeof window.booksDataMap !== 'undefined' && window.booksDataMap[bookId]) {
        book = window.booksDataMap[bookId];
    }
    if (!book) {
        const row = document.getElementById('bookRow_' + bookId);
        if (row && row.dataset.book) {
            try {
                book = typeof row.dataset.book === 'string' ? JSON.parse(row.dataset.book) : row.dataset.book;
            } catch (e) {
                console.error('Error parsing row data-book:', e);
            }
        }
    }
    if (!book) {
        console.error('Book not found for ID:', bookId);
        if (typeof showBookToast === 'function') {
            showBookToast('error', 'বইটির তথ্য লোড করা যায়নি।');
        }
        return;
    }

    const setVal = (id, val) => {
        const el = document.getElementById(id);
        if (el) el.value = val !== undefined && val !== null ? val : '';
    };

    setVal('qeBookId', book.id);
    setVal('qeTitle', book.title || '');
    setVal('qeEdition', book.edition || '');
    setVal('qePrice', book.price > 0 ? book.price : '');
    setVal('qeDiscountPrice', book.discount_price > 0 ? book.discount_price : '');
    setVal('qeCostPrice', book.cost_price > 0 ? book.cost_price : '');
    setVal('qeHardcoverPrice', book.hardcover_price > 0 ? book.hardcover_price : '');
    setVal('qeHardcoverDiscountPrice', book.hardcover_discount_price > 0 ? book.hardcover_discount_price : '');
    setVal('qeStockQuantity', book.stock_quantity !== undefined ? book.stock_quantity : 0);
    setVal('qeStockStatus', book.stock_status || (book.stock_quantity <= 0 ? 'out' : 'in_stock'));
    
    const activeSwitch = document.getElementById('qeIsActive');
    if (activeSwitch) {
        activeSwitch.checked = (book.is_active === 1 || book.is_active === true || book.is_active === '1');
    }

    const modSelect = document.getElementById('qeModStatus');
    if (modSelect) {
        modSelect.value = book.mod_status || 'approved';
    }

    const coverPreview = document.getElementById('qeCoverPreview');
    if (coverPreview) {
        coverPreview.src = book.cover_url || '/images/placeholder/cover.svg';
    }

    const coverInput = document.getElementById('qeCoverInput');
    if (coverInput) coverInput.value = '';

    const alertBox = document.getElementById('qeAlertBox');
    if (alertBox) alertBox.innerHTML = '';

    // Set Binding Cover Type
    let cType = book.cover_type || 'paperback';
    if (book.hardcover_price > 0 && book.price > 0) {
        cType = 'both';
    } else if (book.hardcover_price > 0 && (!book.price || book.price <= 0)) {
        cType = 'hardcover';
    }

    const radioBoth = document.getElementById('qeCoverType_both');
    const radioHard = document.getElementById('qeCoverType_hardcover');
    const radioPaper = document.getElementById('qeCoverType_paperback');

    if (cType === 'both' && radioBoth) {
        radioBoth.checked = true;
    } else if (cType === 'hardcover' && radioHard) {
        radioHard.checked = true;
    } else if (radioPaper) {
        radioPaper.checked = true;
    }
    onQeCoverTypeChange();

    // Calculate initial commission percentages
    recalcSaleCommissionFromPrice();
    recalcHardcoverSaleCommissionFromPrice();
    recalcBuyCommissionFromPrice();

    const modalEl = document.getElementById('quickBookEditModal');
    if (modalEl) {
        if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
            modal.show();
        } else if (window.jQuery && jQuery(modalEl).modal) {
            jQuery(modalEl).modal('show');
        }
    }

    // Autofocus specific inputs
    setTimeout(() => {
        if (focusTab === 'edition') {
            document.getElementById('qeEdition')?.focus();
        } else if (focusTab === 'pricing') {
            if (cType === 'hardcover') {
                document.getElementById('qeHardcoverPrice')?.focus();
            } else {
                document.getElementById('qePrice')?.focus();
            }
        } else if (focusTab === 'stock') {
            document.getElementById('qeStockQuantity')?.focus();
        } else if (focusTab === 'cover') {
            // Browsers (phones especially) ignore a file/camera picker opened by code after loading,
            // so point at the buttons instead: one tap on "ছবি তুলুন" opens the camera directly.
            const btns = document.getElementById('qeCoverButtons');
            if (btns) {
                btns.scrollIntoView({ block: 'center', behavior: 'smooth' });
                btns.animate([{ transform: 'scale(1)' }, { transform: 'scale(1.08)' }, { transform: 'scale(1)' }], { duration: 450, iterations: 2 });
                btns.querySelector('button')?.focus({ preventScroll: true });
            }
        }
    }, 400);
}

// Quick Edit pricing lives in the shared price table (public/js/book-price-grid.js). These names were the old
// per-box handlers; they now only hand over to the table so nothing writes into it behind its back.
function qeEditGrid() { return document.querySelector('#quickBookEditModal [data-bpg-grid]'); }
function qeGridLoad() {
    const g = qeEditGrid();
    if (!g || !window.BookPriceGrid) return;
    // The % boxes are not stored: clear what the last book left, the table works them out from the prices.
    ['qeSaleCommission', 'qeHardcoverSaleCommission', 'qeBuyCommission', 'qeHardcoverBuyCommission'].forEach(id => { const e = document.getElementById(id); if (e) e.value = ''; });
    // One cost per book: the hardcover row shows the same cost.
    const pbCost = document.getElementById('qeCostPrice'), hcCost = document.getElementById('qeHardcoverCostPrice');
    if (pbCost && hcCost) hcCost.value = pbCost.value;
    window.BookPriceGrid.load(g);
}
function recalcPricingFromMrp() {}
function recalcSalePriceFromCommission() {}
function recalcSaleCommissionFromPrice() {}
function recalcHardcoverPricingFromMrp() {}
function recalcHardcoverSalePriceFromCommission() {}
function recalcHardcoverSaleCommissionFromPrice() {}
function getEffectiveMrpForCost() { return parseFloat(document.getElementById('qePrice')?.value) || parseFloat(document.getElementById('qeHardcoverPrice')?.value) || 0; }
function recalcCostPriceFromCommission() {}
function recalcBuyCommissionFromPrice() { qeGridLoad(); }

function previewSelectedCover(input) {
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            document.getElementById('qeCoverPreview').src = e.target.result;
        };
        reader.readAsDataURL(input.files[0]);
    }
}

function handleQuickBookEditSubmit(e) {
    e.preventDefault();
    const btn = document.getElementById('qeSubmitBtn');
    const alertBox = document.getElementById('qeAlertBox');
    const form = document.getElementById('quickBookEditForm');
    const formData = new FormData(form);
    // The resized camera/gallery photo (older browsers cannot put it back into the file input).
    const qeCover = document.getElementById('qeCoverInput');
    if (qeCover && qeCover._ccBlob) {
        formData.set('cover_image_file', qeCover._ccBlob, qeCover._ccBlob.name || 'cover.jpg');
    }

    if (btn) {
        btn.disabled = true;
        btn.classList.add('is-busy');
        btn.textContent = 'Saving…';
    }

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    fetch(window.booksPage.booksQuickUpdate, {
        method: 'POST',
        headers: {
            'Accept': 'application/json',
            'X-CSRF-TOKEN': csrfToken
        },
        body: formData
    })
    .then(async (res) => {
        const data = await res.json().catch(() => ({ success: false, message: 'Server response error' }));
        if (res.ok && data.success) {
            if (alertBox) {
                alertBox.innerHTML = `<div class="alert alert-success p-2.5 small mb-3 rounded-3 shadow-xs">${admEsc(data.message || 'বইয়ের তথ্য সফলভাবে আপডেট হয়েছে!')}</div>`;
            }
            if (typeof window.SwalToast === 'function') {
                window.SwalToast('success', data.message || 'বইয়ের তথ্য সফলভাবে আপডেট হয়েছে!');
            } else if (typeof showBookToast === 'function') {
                showBookToast('success', data.message || 'বইয়ের তথ্য সফলভাবে আপডেট হয়েছে!');
            }
            setTimeout(() => {
                location.reload();
            }, 700);
        } else {
            let errorText = data.message || 'তথ্য আপডেট করতে ব্যর্থ হয়েছে।';
            if (data.errors) {
                const errorList = Object.values(data.errors).flat();
                errorText = errorList.join(' · ');
            }
            if (alertBox) {
                alertBox.innerHTML = `<div class="alert alert-danger p-2.5 small mb-3 rounded-3 shadow-xs">${admEsc(errorText)}</div>`;
            }
            if (btn) {
                btn.disabled = false;
                btn.classList.remove('is-busy');
                btn.textContent = 'সেভ করুন';
            }
        }
    })
    .catch(err => {
        console.error('Quick edit error:', err);
        if (alertBox) {
            alertBox.innerHTML = `<div class="alert alert-danger p-2.5 small mb-3 rounded-3 shadow-xs">সার্ভারের সাথে সংযোগ বিচ্ছিন্ন হয়েছে। অনুগ্রহ করে আবার চেষ্টা করুন।</div>`;
        }
        if (btn) {
            btn.disabled = false;
            btn.classList.remove('is-busy');
                btn.textContent = 'সেভ করুন';
        }
    });
}

function exportBooksToCSV(onlyIds) {
    // Built from each row's data, so the file has clean columns whatever the table layout is.
    // With onlyIds (the ticked books) only those rows are exported.
    const pick = Array.isArray(onlyIds) && onlyIds.length ? new Set(onlyIds.map(Number)) : null;
    const rows = [...document.querySelectorAll('#adminBooksTable tr.book-table-row[data-book]')]
        .filter(tr => !pick || pick.has(Number(tr.id.replace('bookRow_', ''))));
    if (!rows.length) return;
    const head = ['ID', 'Title', 'Serial', 'SKU', 'ISBN', 'Author', 'Publisher', 'Category', 'Edition', 'Binding',
        'Paper MRP', 'Paper Sale', 'Hard MRP', 'Hard Sale', 'Cost', 'Stock', 'Live', 'Review'];
    const cell = v => '"' + String(v == null ? '' : v).replace(/"/g, '""') + '"';
    const lines = [head.map(cell).join(',')];
    rows.forEach(tr => {
        let b;
        try { b = JSON.parse(tr.dataset.book || '{}'); } catch (e) { return; }
        const sale = (mrp, d) => (d > 0 && d < mrp ? d : mrp) || '';
        const live = document.getElementById('toggleBook-' + b.id);
        lines.push([b.id, b.title, b.serial, b.sku, b.isbn, b.author, b.publisher, b.category, b.edition, b.cover_type,
            b.price || '', sale(b.price, b.discount_price), b.hardcover_price || '', sale(b.hardcover_price, b.hardcover_discount_price),
            b.cost_price || '', b.stock_quantity, (live ? live.checked : b.is_active) ? 'Yes' : 'No', b.mod_status].map(cell).join(','));
    });
    const blob = new Blob(['\uFEFF' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8' });
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = `Idea_Prakashon_Books_${new Date().toISOString().slice(0, 10)}.csv`;
    document.body.appendChild(link);
    link.click();
    setTimeout(() => { URL.revokeObjectURL(link.href); link.remove(); }, 0);
}

function escapeHtml(text) {
    if (!text) return '';
    const map = {
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    };
    return text.toString().replace(/[&<>"']/g, function(m) { return map[m]; });
}

// Confirmation Dialog & Fast AJAX / Form Delete for Books
async function confirmDeleteBook(bookId) {
    let bookTitle = 'this book';
    const row = document.getElementById('bookRow_' + bookId);
    if (row) {
        const titleEl = row.querySelector('#bookTitleDisplay_' + bookId);
        if (titleEl && titleEl.textContent) {
            bookTitle = titleEl.textContent.trim();
        } else if (window.booksDataMap && window.booksDataMap[bookId]) {
            bookTitle = window.booksDataMap[bookId].title;
        }
    }

    let isConfirmed = false;
    if (typeof SwalConfirm === 'function') {
        const result = await SwalConfirm({
            title: 'এই বই মুছবেন?',
            html: `Are you sure you want to delete <strong>‘${escapeHtml(bookTitle)}’</strong>?<br><span class="text-danger small">It leaves the shop at once; an admin can restore it later.</span>`,
            icon: 'warning',
            confirmButtonText: 'Yes, Delete',
            confirmButtonColor: '#ef4444',
            cancelButtonText: 'Cancel'
        });
        isConfirmed = result.isConfirmed;
    } else if (typeof Swal !== 'undefined' && typeof Swal.fire === 'function') {
        const result = await Swal.fire({
            title: 'এই বই মুছবেন?',
            html: `Are you sure you want to delete <strong>‘${escapeHtml(bookTitle)}’</strong>?<br><span class="text-danger small">It leaves the shop at once; an admin can restore it later.</span>`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Yes, Delete',
            confirmButtonColor: '#ef4444',
            cancelButtonText: 'Cancel'
        });
        isConfirmed = result.isConfirmed;
    } else {
        isConfirmed = window.confirm(`“${bookTitle}” মুছবেন?`);
    }

    if (!isConfirmed) return;

    // Send AJAX DELETE request
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    try {
        const res = await fetch(`/admin/books/${bookId}`, {
            method: 'DELETE',
            headers: {
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json',
                'Content-Type': 'application/json'
            }
        });

        if (res.ok) {
            const data = await res.json().catch(() => ({ success: true }));
            if (data.success) {
                if (row) {
                    row.style.transition = 'all 0.35s ease';
                    row.style.opacity = '0';
                    row.style.transform = 'scale(0.95)';
                    setTimeout(() => row.remove(), 350);
                }
                if (typeof SwalToast === 'function') {
                    SwalToast('success', data.message || `‘${bookTitle}’ বইটি সফলভাবে মুছে ফেলা হয়েছে।`);
                } else if (typeof showBookToast === 'function') {
                    showBookToast('success', data.message || `‘${bookTitle}’ বইটি সফলভাবে মুছে ফেলা হয়েছে।`);
                }
                return;
            }
        }
    } catch (e) {
        console.warn('AJAX delete failed, falling back to form submit:', e);
    }

    // Fallback: Submit hidden form
    const form = document.getElementById(`deleteBookForm_${bookId}`);
    if (form) {
        form.submit();
    }
}

function scrollAdminBooksTable(dx) {
    const wrapper = document.getElementById('adminBooksTableWrapper');
    if (wrapper) {
        wrapper.scrollBy({ left: dx, behavior: 'smooth' });
    }
}

function syncTableScrollFromBar(bar) {
    const wrapper = document.getElementById('adminBooksTableWrapper');
    if (wrapper && bar) {
        wrapper.scrollLeft = bar.scrollLeft;
    }
}

function syncAdminBooksScrollBarWidth() {
    const wrapper = document.getElementById('adminBooksTableWrapper');
    const table = document.getElementById('adminBooksTable');
    const bar = document.getElementById('adminBooksScrollSyncBar');
    const inner = document.getElementById('adminBooksScrollSyncInner');
    if (!wrapper || !table || !bar || !inner) return;
    const needsScroll = table.scrollWidth > wrapper.clientWidth + 2;
    bar.style.display = needsScroll ? 'block' : 'none';
    inner.style.width = table.scrollWidth + 'px';
}

document.addEventListener('DOMContentLoaded', function () {
    const wrapper = document.getElementById('adminBooksTableWrapper');
    const bar = document.getElementById('adminBooksScrollSyncBar');
    if (wrapper && bar) {
        wrapper.addEventListener('scroll', () => { bar.scrollLeft = wrapper.scrollLeft; }, { passive: true });
        if (typeof ResizeObserver !== 'undefined') {
            new ResizeObserver(syncAdminBooksScrollBarWidth).observe(wrapper);
        }
        syncAdminBooksScrollBarWidth();
    }
});

// 1-Click Instant AJAX Book Approval
async function ajaxApproveBook(bookId) {
    let isConfirmed = false;
    if (typeof SwalConfirm === 'function') {
        const result = await SwalConfirm({
            title: 'Approve & Publish Book',
            text: 'বইটি অনুমোদন করে দোকানে দেখাবেন?',
            icon: 'question',
            confirmButtonText: 'Yes, Approve',
            confirmButtonColor: '#10b981',
            cancelButtonText: 'Cancel'
        });
        isConfirmed = result.isConfirmed;
    } else {
        isConfirmed = window.confirm('বইটি অনুমোদন করে দোকানে দেখাবেন?');
    }
    if (!isConfirmed) return;

    try {
        const res = await fetch(`/admin/books/${bookId}/approve`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                'Accept': 'application/json',
                'Content-Type': 'application/json'
            }
        });
        const data = await res.json();
        if (data.success) {
            // Update badge to approved dropdown
            const badgeEl = document.getElementById(`bookModBadge_${bookId}`);
            if (badgeEl) {
                badgeEl.innerHTML = renderReviewState(bookId, 'approved');
            }
            // Update live toggle switch
            const toggleEl = document.getElementById(`toggleBook-${bookId}`);
            if (toggleEl) {
                toggleEl.checked = true;
            }
            if (typeof SwalToast === 'function') {
                SwalToast('success', data.message || 'বইটি অনুমোদিত, এখন দোকানে আছে।');
            } else {
                showBookToast('success', data.message || 'বইটি অনুমোদিত, এখন দোকানে আছে।');
            }
        } else {
            if (typeof SwalToast === 'function') {
                SwalToast('error', data.message || 'অনুমোদন করা যায়নি।');
            } else {
                showBookToast('error', data.message || 'অনুমোদন করা যায়নি।');
            }
        }
    } catch (err) {
        console.error(err);
        if (typeof SwalToast === 'function') {
            SwalToast('error', 'সার্ভারে সংযোগ হয়নি।');
        } else {
            showBookToast('error', 'সার্ভারে সংযোগ হয়নি।');
        }
    }
}

// Mark Book as Pending via AJAX
async function ajaxSetBookPending(bookId) {
    try {
        const res = await fetch(`/admin/books/quick-update`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                'Accept': 'application/json',
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({ book_id: bookId, mod_status: 'pending', is_active: false })
        });
        const data = await res.json();
        if (data.success) {
            const badgeEl = document.getElementById(`bookModBadge_${bookId}`);
            if (badgeEl) {
                badgeEl.innerHTML = renderReviewState(bookId, 'pending');
            }
            const toggleEl = document.getElementById(`toggleBook-${bookId}`);
            if (toggleEl) toggleEl.checked = false;
            showBookToast('info', 'বইটি আবার যাচাইয়ের অপেক্ষায় রাখা হলো।');
        }
    } catch (err) {
        console.error(err);
        showBookToast('error', 'সার্ভারে সংযোগ হয়নি।');
    }
}

// Open Book Reject Modal
function openBookRejectModal(bookId) {
    let bookTitle = 'Book';
    const row = document.getElementById('bookRow_' + bookId);
    if (row) {
        const titleEl = row.querySelector('#bookTitleDisplay_' + bookId);
        if (titleEl && titleEl.textContent) {
            bookTitle = titleEl.textContent.trim();
        } else if (window.booksDataMap && window.booksDataMap[bookId]) {
            bookTitle = window.booksDataMap[bookId].title;
        }
    }

    document.getElementById('rejectBookId').value = bookId;
    document.getElementById('rejectBookTitle').textContent = bookTitle;
    document.getElementById('rejectBookReason').value = '';
    const modalEl = document.getElementById('rejectBookModal');
    if (modalEl) {
        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();
    }
}

// Submit Book Rejection via AJAX
async function ajaxRejectBookSubmit() {
    const bookId = document.getElementById('rejectBookId').value;
    const reason = document.getElementById('rejectBookReason').value.trim();
    if (!reason) {
        (window.adminNotice || alert)('Please provide a specific reason for rejection.');
        return;
    }

    try {
        const res = await fetch(`/admin/books/${bookId}/reject`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                'Accept': 'application/json',
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({ rejection_reason: reason })
        });
        const data = await res.json();
        if (data.success) {
            const modalEl = document.getElementById('rejectBookModal');
            if (modalEl) {
                bootstrap.Modal.getInstance(modalEl)?.hide();
            }
            // Update badge to rejected + approve button
            const badgeEl = document.getElementById(`bookModBadge_${bookId}`);
            if (badgeEl) {
                badgeEl.innerHTML = renderReviewState(bookId, 'rejected', reason);
            }
            // Update live toggle switch
            const toggleEl = document.getElementById(`toggleBook-${bookId}`);
            if (toggleEl) {
                toggleEl.checked = false;
            }
            showBookToast('warning', data.message || 'বইটি বাতিল করা হলো।');
        } else {
            showBookToast('error', data.message || 'বাতিল করা যায়নি।');
        }
    } catch (err) {
        console.error(err);
        showBookToast('error', 'সার্ভারে সংযোগ হয়নি।');
    }
}

// Toggle Book Live Store Status
async function toggleBookActive(bookId, switchEl) {
    try {
        const res = await fetch(`/admin/books/${bookId}/toggle-status`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                'Accept': 'application/json',
                'Content-Type': 'application/json'
            }
        });
        const data = await res.json();
        if (data.success) {
            switchEl.checked = data.is_active;
            switchEl.closest('tr')?.classList.toggle('is-draft', !data.is_active);   // draft rows are dimmed
            showBookToast('success', data.message);
        } else {
            switchEl.checked = !switchEl.checked;
            showBookToast('error', data.message || 'অবস্থা বদলানো যায়নি।');
        }
    } catch (err) {
        switchEl.checked = !switchEl.checked;
        showBookToast('error', 'সার্ভারে সংযোগ হয়নি।');
    }
}

// Small stacked notices at the top right. The text is set as text, never parsed as HTML.
function showBookToast(type, msg) {
    let stack = document.getElementById('bkToasts');
    if (!stack) {
        stack = document.createElement('div');
        stack.id = 'bkToasts';
        stack.className = 'bk-toasts';
        stack.setAttribute('aria-live', 'polite');
        document.body.appendChild(stack);
    }
    const tone = type === 'error' || type === 'danger' ? 'bad' : (type === 'warning' ? 'wait' : (type === 'info' ? 'info' : 'ok'));
    const toast = document.createElement('div');
    toast.className = 'bk-toast is-' + tone;
    toast.setAttribute('role', tone === 'bad' ? 'alert' : 'status');
    const dot = document.createElement('span');
    dot.className = 'bk-dot';
    const text = document.createElement('span');
    text.className = 'bk-toast__text';
    text.textContent = String(msg || '');
    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'bk-toast__x';
    close.setAttribute('aria-label', 'Close');
    close.textContent = '×';
    toast.append(dot, text, close);
    stack.appendChild(toast);
    const bye = () => { toast.classList.add('is-leaving'); setTimeout(() => toast.remove(), 220); };
    close.addEventListener('click', bye);
    setTimeout(bye, tone === 'bad' ? 6000 : 3600);
}

// Same markup as resources/views/admin/books/_review.blade.php.
function renderReviewState(bookId, status, reason) {
    const id = parseInt(bookId, 10);
    if (status === 'pending') {
        return `<span class="bk-state is-wait"><span class="bk-dot is-pulse" aria-hidden="true"></span>Pending</span>`
            + `<button type="button" class="bk-mini is-ok" onclick="ajaxApproveBook(${id})" title="অনুমোদন দিয়ে প্রকাশ">অনুমোদন</button>`
            + `<button type="button" class="bk-mini is-bad" onclick="openBookRejectModal(${id})" title="ফেরত বা সংশোধন চাওয়া">ফেরত</button>`;
    }
    if (status === 'rejected') {
        return `<span class="bk-state is-bad" title="${escapeHtml(reason || 'Rejected')}"><span class="bk-dot" aria-hidden="true"></span>Rejected</span>`
            + `<button type="button" class="bk-mini is-ok" onclick="ajaxApproveBook(${id})" title="অনুমোদন দিয়ে প্রকাশ">অনুমোদন</button>`;
    }
    return `<div class="dropdown">
        <button type="button" class="bk-state is-ok dropdown-toggle" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" title="Review: approved"><span class="bk-dot" aria-hidden="true"></span>Approved</button>
        <ul class="dropdown-menu dropdown-menu-end bk-dd">
            <li><button type="button" class="dropdown-item" onclick="ajaxApproveBook(${id})">Approve &amp; make live</button></li>
            <li><button type="button" class="dropdown-item" onclick="ajaxSetBookPending(${id})">Mark pending</button></li>
            <li><hr class="dropdown-divider"></li>
            <li><button type="button" class="dropdown-item text-danger" onclick="openBookRejectModal(${id})">Reject / ask for changes</button></li>
        </ul>
    </div>`;
}

// Brief "done" state on the button that was used, then its own label again.
function flashDone(btn, text) {
    if (!btn) return;
    if (btn.classList.contains('bk-ic')) {
        const tip = btn.dataset.tip || '';
        btn.classList.add('is-done');
        btn.dataset.tip = text || btn.dataset.done || 'Done';
        if (window.bkTip) window.bkTip.refresh(btn);
        clearTimeout(btn._doneTimer);
        btn._doneTimer = setTimeout(() => { btn.classList.remove('is-done'); btn.dataset.tip = tip; if (window.bkTip) window.bkTip.refresh(btn); }, 1600);
        return;
    }
    if (!btn.dataset.label) btn.dataset.label = btn.textContent.trim();
    btn.classList.add('is-done');
    btn.textContent = text || btn.dataset.done || 'Done';
    clearTimeout(btn._doneTimer);
    btn._doneTimer = setTimeout(() => { btn.classList.remove('is-done'); btn.textContent = btn.dataset.label; }, 1600);
}

// One floating label for the row icons (shown on hover and on keyboard focus). It lives on <body>, so the
// table's scroll box never clips it, and it flips below the icon when there is no room above.
window.bkTip = (function () {
    const tip = document.createElement('div');
    tip.className = 'bk-tip';
    tip.setAttribute('role', 'tooltip');
    tip.id = 'bkTip';
    document.body.appendChild(tip);
    let current = null;

    function place(el) {
        const r = el.getBoundingClientRect();
        tip.textContent = el.dataset.tip || '';
        tip.classList.toggle('is-ok', el.classList.contains('is-done'));
        tip.classList.add('is-on');
        const w = tip.offsetWidth, h = tip.offsetHeight;
        let top = r.top - h - 8, below = false;
        if (top < 6) { top = r.bottom + 8; below = true; }
        const left = Math.min(window.innerWidth - w - 6, Math.max(6, r.left + r.width / 2 - w / 2));
        tip.style.transform = `translate(${Math.round(left)}px, ${Math.round(top)}px)`;
        tip.classList.toggle('is-below', below);
    }
    function show(el) { current = el; el.setAttribute('aria-describedby', 'bkTip'); place(el); }
    function hide() { if (current) current.removeAttribute('aria-describedby'); current = null; tip.classList.remove('is-on'); }

    document.addEventListener('mouseover', (e) => { const el = e.target.closest('.bk-ic[data-tip]'); if (el && el !== current) show(el); else if (!el && current) hide(); });
    document.addEventListener('focusin', (e) => { const el = e.target.closest('.bk-ic[data-tip]'); if (el) show(el); });
    document.addEventListener('focusout', hide);
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') hide(); });
    window.addEventListener('scroll', hide, true);

    return { refresh(el) { if (el === current) place(el); } };
})();
function setBusy(btn, busy) {
    if (!btn) return;
    btn.classList.toggle('is-busy', !!busy);
    btn.disabled = !!busy;
    btn.setAttribute('aria-busy', busy ? 'true' : 'false');
}

function syncAllBookSerials(btn) {
    const text = 'যেসব বইয়ে SKU / সিরিয়াল নেই সেগুলোতে নতুন কোড বসবে, আর দুই বইয়ে একই কোড থাকলে নতুন বইটি নতুন কোড পাবে। ঠিক থাকা কোড বদলাবে না।';
    const go = () => executeSyncSerials(btn);
    if (typeof SwalConfirm === 'function') {
        SwalConfirm({ title: 'SKU ও সিরিয়াল সিঙ্ক', text, icon: 'info', confirmButtonText: 'হ্যাঁ, সিঙ্ক করুন', cancelButtonText: 'বাতিল' })
            .then(r => { if (r.isConfirmed) go(); });
    } else if (window.confirm(text)) {
        go();
    }
}

function executeSyncSerials(btn) {
    setBusy(btn, true);
    fetch(window.booksPage.booksSyncSerials, {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
            'Accept': 'application/json',
            'Content-Type': 'application/json'
        }
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            showBookToast('success', data.message || 'সিঙ্ক হয়েছে।');
            setTimeout(() => window.location.reload(), 1200);
        } else {
            setBusy(btn, false);
            showBookToast('error', data.message || 'সিঙ্ক করা যায়নি।');
        }
    })
    .catch(() => {
        setBusy(btn, false);
        showBookToast('error', 'সার্ভারের সাথে সংযোগ হয়নি।');
    });
}

// ── Tick books, then act on all of them at once ────────────────────────────
document.addEventListener('DOMContentLoaded', function () {
    const bar = document.getElementById('bkBulkBar');
    const all = document.getElementById('bkSelectAll');
    if (!bar || !all) return;
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const checks = () => [...document.querySelectorAll('.bk-row-check')];
    const picked = () => checks().filter(c => c.checked).map(c => parseInt(c.value, 10));
    let last = null;

    function refresh() {
        const list = checks();
        const n = list.filter(c => c.checked).length;
        document.getElementById('bkBulkCount').textContent = n;
        bar.hidden = n === 0;
        document.body.classList.toggle('bk-has-bulk', n > 0);
        all.checked = n > 0 && n === list.length;
        all.indeterminate = n > 0 && n < list.length;
        list.forEach(c => c.closest('tr')?.classList.toggle('is-picked', c.checked));
    }

    all.addEventListener('change', () => { checks().forEach(c => { c.checked = all.checked; }); refresh(); });
    document.addEventListener('click', (e) => {
        const c = e.target;
        if (!c.classList || !c.classList.contains('bk-row-check')) return;
        if (e.shiftKey && last && last !== c) {                     // shift-click ticks the whole range
            const list = checks();
            const [a, b] = [list.indexOf(last), list.indexOf(c)].sort((x, y) => x - y);
            list.slice(a, b + 1).forEach(x => { x.checked = c.checked; });
        }
        last = c;
        refresh();
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && !bar.hidden && !document.querySelector('.modal.show')) {
            checks().forEach(c => { c.checked = false; });
            refresh();
        }
    });

    bar.addEventListener('click', async (e) => {
        const btn = e.target.closest('[data-bulk]');
        if (!btn) return;
        const ids = picked();
        const act = btn.dataset.bulk;
        if (act === 'clear') { checks().forEach(c => { c.checked = false; }); refresh(); return; }
        if (!ids.length) return;
        if (act === 'labels') { window.open(`${window.booksPage.booksPrintLabels}?ids=${ids.join(',')}`, '_blank', 'noopener'); return; }
        if (act === 'export') { exportBooksToCSV(ids); flashDone(btn, 'Exported'); return; }

        const live = act === 'live';
        setBusy(btn, true);
        let ok = 0;
        for (const id of ids) {
            try {
                const res = await fetch(`${window.booksPage.booksQuickUpdate}`, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                    body: JSON.stringify({ book_id: id, is_active: live ? 1 : 0 })
                });
                const d = await res.json().catch(() => ({}));
                if (res.ok && d.success) {
                    ok++;
                    const sw = document.getElementById('toggleBook-' + id);
                    if (sw) { sw.checked = live; sw.closest('tr')?.classList.toggle('is-draft', !live); }
                }
            } catch (_) { /* counted as not done */ }
        }
        setBusy(btn, false);
        flashDone(btn, ok === ids.length ? 'Done' : `${ok}/${ids.length}`);
        showBookToast(ok === ids.length ? 'success' : 'warning', `${ok}/${ids.length}টি বই ${live ? 'এখন শপে দেখা যাচ্ছে' : 'শপ থেকে লুকানো হয়েছে'}`);
    });

    refresh();
});

const _bookCodeCache = {};

async function fetchBookCodeData(bookId) {
    if (_bookCodeCache[bookId]) return _bookCodeCache[bookId];
    const res = await fetch(`/admin/books/${bookId}/barcode-data`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    const data = await res.json();
    if (!res.ok || !data.success) throw new Error('Failed to load code');
    _bookCodeCache[bookId] = data;
    return data;
}

function triggerBlobDownload(blob, filename) {
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

// The server sends the codes ready for the page: the QR comes wrapped in a <div>, and both use width="100%".
// A file (or an <img> drawn onto a canvas) needs a bare <svg> with real pixel sizes, so cut it out and size it here.
function standaloneSvg(markup, scale) {
    const m = String(markup || '').match(/<svg[\s\S]*<\/svg>/i);
    if (!m) throw new Error('No SVG in the code data');
    let svg = m[0];
    if (!/^<svg[^>]*\sxmlns=/i.test(svg)) svg = svg.replace(/^<svg/i, '<svg xmlns="http://www.w3.org/2000/svg"');
    const vb = svg.match(/viewBox="\s*[\d.\-]+[\s,]+[\d.\-]+[\s,]+([\d.]+)[\s,]+([\d.]+)\s*"/i);
    const w = vb ? Math.round(parseFloat(vb[1]) * (scale || 1)) : 300;
    const h = vb ? Math.round(parseFloat(vb[2]) * (scale || 1)) : 300;
    // only the opening tag is touched, so nothing inside the drawing changes
    return svg.replace(/^<svg[^>]*>/i, (open) => open
        .replace(/\s(width|height)="[^"]*"/gi, '')
        .replace(/\sstyle="[^"]*"/i, '')
        .replace(/^<svg/i, `<svg width="${w}" height="${h}"`));
}

function svgToPngBlob(svgMarkup, isQr) {
    return new Promise((resolve, reject) => {
        const clean = standaloneSvg(svgMarkup, 1);
        const svgBlob = new Blob([clean], { type: 'image/svg+xml;charset=utf-8' });
        const url = URL.createObjectURL(svgBlob);
        const img = new Image();
        img.onload = function () {
            const vb = clean.match(/viewBox="[\d.\-]+\s+[\d.\-]+\s+([\d.]+)\s+([\d.]+)"/i);
            const natW = vb ? parseFloat(vb[1]) : (img.naturalWidth || (isQr ? 300 : 420));
            const natH = vb ? parseFloat(vb[2]) : (img.naturalHeight || (isQr ? 300 : 160));
            const targetW = isQr ? 1024 : Math.max(960, Math.round(natW * 3));
            const targetH = Math.max(240, Math.round(targetW * (natH / Math.max(1, natW))));
            const pad = isQr ? 40 : 28;
            const canvas = document.createElement('canvas');
            canvas.width = targetW + pad * 2;
            canvas.height = targetH + pad * 2;
            const ctx = canvas.getContext('2d');
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            ctx.imageSmoothingEnabled = false;
            ctx.drawImage(img, pad, pad, targetW, targetH);
            URL.revokeObjectURL(url);
            canvas.toBlob((blob) => blob ? resolve(blob) : reject(new Error('PNG export failed')), 'image/png');
        };
        img.onerror = function () {
            URL.revokeObjectURL(url);
            reject(new Error('SVG render failed'));
        };
        img.src = url;
    });
}

async function copyBookShareLink(url, btn) {
    if (!url) return;
    try {
        if (navigator.clipboard && navigator.clipboard.writeText) {
            await navigator.clipboard.writeText(url);
        } else {
            const ta = document.createElement('textarea');
            ta.value = url;
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            document.execCommand('copy');
            ta.remove();
        }
        flashDone(btn, btn?.dataset.done || 'কপি হয়েছে');
        showBookToast('success', 'শেয়ার লিংক কপি হয়েছে');
    } catch (e) {
        showBookToast('error', 'লিংক কপি করা যায়নি');
    }
}

async function downloadBookShortcut(bookId, kind, format, btn) {
    const isQr = kind === 'qr';
    const fmt = format === 'svg' ? 'svg' : 'png';
    setBusy(btn, true);
    try {
        const data = await fetchBookCodeData(bookId);
        const raw = isQr ? data.qr_svg : data.barcode_svg;
        if (!raw) throw new Error('Code not available');
        const svg = standaloneSvg(raw, isQr ? 10 : 2);
        const safeCode = String(data.idea_serial_no || data.sku || data.id).replace(/[^a-zA-Z0-9\-_]/g, '');
        const name = isQr ? `book-${data.id}-qr.${fmt}` : `book-${data.id}-${safeCode}-barcode.${fmt}`;
        if (fmt === 'svg') {
            triggerBlobDownload(new Blob(['<' + '?xml version="1.0" encoding="UTF-8"?' + '>\n' + svg], { type: 'image/svg+xml;charset=utf-8' }), name);
        } else {
            triggerBlobDownload(await svgToPngBlob(svg, isQr), name);
        }
        setBusy(btn, false);
        flashDone(btn, btn?.dataset.done || 'Saved');
        showBookToast('success', isQr ? `QR কোড (${fmt.toUpperCase()}) ডাউনলোড হয়েছে` : `বারকোড (${fmt.toUpperCase()}) ডাউনলোড হয়েছে`);
    } catch (e) {
        setBusy(btn, false);
        delete _bookCodeCache[bookId];   // a failed answer is not kept: the next click asks again
        console.error('Code download failed', e);
        showBookToast('error', 'ডাউনলোড করা যায়নি, আবার চেষ্টা করুন');
    }
}

function openBarcodeModal(bookId) {
    const modalEl = document.getElementById('bookBarcodeModal');
    if (!modalEl) return;

    // Reset modal content to loading state
    document.getElementById('barcodeModalTitle').textContent = 'বারকোড আনা হচ্ছে…';
    document.getElementById('barcodeModalAuthor').textContent = '';
    document.getElementById('barcodeModalSku').textContent = '...';
    document.getElementById('barcodeModalPrice').textContent = '';
    document.getElementById('barcodeModalSvgBox').innerHTML = '<div class="spinner-border text-primary" role="status"></div>';
    document.getElementById('barcodeModalQrBox').innerHTML = '<div class="spinner-border text-primary" role="status"></div>';

    const bsModal = bootstrap.Modal.getOrCreateInstance(modalEl);
    bsModal.show();

    fetchBookCodeData(bookId)
        .then(data => {
            document.getElementById('barcodeModalTitle').textContent = data.title;
            document.getElementById('barcodeModalAuthor').textContent = (data.author || 'Author') + ' | ' + (data.publisher || 'IDEA');
            document.getElementById('barcodeModalSku').textContent = data.idea_serial_no || data.sku || '—';
            document.getElementById('barcodeModalPrice').textContent = '৳' + Math.round(data.effective_price || 0);

            document.getElementById('barcodeModalSvgBox').innerHTML = data.barcode_svg || '';
            document.getElementById('barcodeModalQrBox').innerHTML = data.qr_svg || '';

            // Setup print & one-click download buttons
            document.getElementById('barcodeModalPrint1x').href = `${window.booksPage.booksPrintLabels}?ids=${data.id}&copies=1`;
            document.getElementById('barcodeModalPrint5x').href = `${window.booksPage.booksPrintLabels}?ids=${data.id}&copies=5`;
            document.getElementById('barcodeModalStoreLink').href = data.store_url || `/books/${data.id}`;

            document.getElementById('barcodeModalCopyBtn').onclick = function() {
                const copyVal = data.idea_serial_no || data.sku || data.id;
                navigator.clipboard.writeText(copyVal);
                flashDone(this, 'কপি হয়েছে');
                showBookToast('success', `সিরিয়াল কোড '${copyVal}' কপি করা হয়েছে!`);
            };
            const dlB = document.getElementById('barcodeModalDlPng');
            const dlBs = document.getElementById('barcodeModalDlSvg');
            const dlQ = document.getElementById('qrModalDlPng');
            const dlQs = document.getElementById('qrModalDlSvg');
            const cpUrl = document.getElementById('qrModalCopyUrl');
            if (dlB) dlB.onclick = () => downloadBookShortcut(data.id, 'barcode', 'png', dlB);
            if (dlBs) dlBs.onclick = () => downloadBookShortcut(data.id, 'barcode', 'svg', dlBs);
            if (dlQ) dlQ.onclick = () => downloadBookShortcut(data.id, 'qr', 'png', dlQ);
            if (dlQs) dlQs.onclick = () => downloadBookShortcut(data.id, 'qr', 'svg', dlQs);
            if (cpUrl) cpUrl.onclick = () => copyBookShareLink(data.store_url || `${location.origin}/books/${data.id}`, cpUrl);
        })
        .catch(err => {
            document.getElementById('barcodeModalSvgBox').innerHTML = '<span class="text-danger">Failed to load barcode.</span>';
        });
}

document.addEventListener('DOMContentLoaded', function() {
    const wrapper = document.getElementById('adminBooksTableWrapper');
    const syncBar = document.getElementById('adminBooksScrollSyncBar');
    const table = document.getElementById('adminBooksTable');

    if (wrapper && syncBar && table) {
        const innerSpacer = syncBar.firstElementChild;
        if (innerSpacer) {
            innerSpacer.style.width = Math.max(table.scrollWidth, 1400) + 'px';
        }

        wrapper.addEventListener('scroll', function() {
            syncBar.scrollLeft = wrapper.scrollLeft;
        });
    }
});

/* ═════════════════════════════════════════════════════════════════════════
   FAST QUICK BOOK ADD (বই কুইক আপলোড) ENGINE & AUTO-COVER RENDERER
   ═════════════════════════════════════════════════════════════════════════ */
const QA_PALETTES = {
    indigo:  { from: '#1e1b4b', mid: '#312e81', to: '#4338ca', accent: '#38bdf8', sub: '#cbd5e1' },
    rose:    { from: '#4c0519', mid: '#881337', to: '#be123c', accent: '#f43f5e', sub: '#fecdd3' },
    emerald: { from: '#022c22', mid: '#064e3b', to: '#047857', accent: '#34d399', sub: '#a7f3d0' },
    amber:   { from: '#451a03', mid: '#78350f', to: '#b45309', accent: '#fbbf24', sub: '#fde68a' },
    purple:  { from: '#2e1065', mid: '#581c87', to: '#7e22ce', accent: '#c084fc', sub: '#e9d5ff' },
    dark:    { from: '#090d16', mid: '#1e293b', to: '#334155', accent: '#60a5fa', sub: '#94a3b8' }
};

let currentQaTheme = 'indigo';

function openQuickAddBookModal() {
    const form = document.getElementById('quickAddBookForm');
    if (form) form.reset();

    const authorInput = document.getElementById('qaAuthorName');
    if (authorInput) authorInput.value = '';

    const stockInput = document.getElementById('qaStockQuantity');
    if (stockInput) stockInput.value = '10';

    const coverTypeInput = document.getElementById('qaCoverType');
    if (coverTypeInput) coverTypeInput.value = 'hardcover';
    if (typeof qaPricingReset === 'function') qaPricingReset();   // no leftover discount / cost from the last book

    const alertBox = document.getElementById('qaAlertBox');
    if (alertBox) alertBox.innerHTML = '';

    // Dynamic pre-selection based on active page filter or URL query
    const urlParams = new URLSearchParams(window.location.search);
    const activeCatId = urlParams.get('category_id');
    const catSelect = document.getElementById('qaCategoryId');
    if (catSelect && activeCatId) {
        catSelect.value = activeCatId;
    }

    const activeAuthorId = urlParams.get('author_id');
    if (activeAuthorId && authorInput && !authorInput.value) {
        const authorFilterSelect = document.querySelector('select[name="author_id"]');
        if (authorFilterSelect && authorFilterSelect.value === activeAuthorId) {
            authorInput.value = authorFilterSelect.options[authorFilterSelect.selectedIndex]?.text.replace(/^.*?[-—]\s*/, '').trim() || '';
        }
    }

    const activePublisherId = urlParams.get('publisher_id');
    const pubSelect = document.getElementById('qaPublisherId');
    if (pubSelect && activePublisherId && activePublisherId !== 'registered' && activePublisherId !== 'idea') {
        pubSelect.value = activePublisherId;
    }

    const newCatWrap = document.getElementById('qaNewCatWrapper');
    if (newCatWrap) newCatWrap.classList.add('d-none');

    resetToQaAutoCover();
    selectQaCoverTheme('indigo');

    const modalEl = document.getElementById('quickAddBookModal');
    if (modalEl) {
        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();
    }

    setTimeout(() => {
        document.getElementById('qaTitle')?.focus();
    }, 350);
}

function onQaCategoryChange(select) {
    if (select.value === 'custom_new') {
        toggleQaNewCategory(true);
    } else {
        toggleQaNewCategory(false);
    }
    renderQaAutoCover();
}

function toggleQaNewCategory(forceShow = null) {
    const wrap = document.getElementById('qaNewCatWrapper');
    if (!wrap) return;
    const isShowing = forceShow !== null ? !forceShow : !wrap.classList.contains('d-none');
    if (isShowing) {
        wrap.classList.add('d-none');
    } else {
        wrap.classList.remove('d-none');
        setTimeout(() => document.getElementById('qaNewCatName')?.focus(), 80);
    }
}

function quickSaveNewCat() {
    const input = document.getElementById('qaNewCatName');
    const errDiv = document.getElementById('qaNewCatErr');
    const btn = document.getElementById('qaSaveNewCatBtn');
    const name = input ? input.value.trim() : '';

    if (!name) {
        if (errDiv) {
            errDiv.textContent = 'ক্যাটাগরির নাম লিখুন';
            errDiv.classList.remove('d-none');
        }
        return;
    }

    if (errDiv) errDiv.classList.add('d-none');
    if (btn) {
        btn.disabled = true;
        btn.textContent = '...';
    }

    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    fetch(window.booksPage.quickCategory, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': token
        },
        body: JSON.stringify({ name: name })
    })
    .then(res => res.json())
    .then(data => {
        if (btn) {
            btn.disabled = false;
            btn.textContent = 'Add';
        }
        if (data.success && data.item) {
            const select = document.getElementById('qaCategoryId');
            if (select) {
                const opt = document.createElement('option');
                opt.value = data.item.id;
                opt.textContent = data.item.name;
                opt.selected = true;
                select.insertBefore(opt, select.lastElementChild);
                select.value = data.item.id;
            }
            if (input) input.value = '';
            toggleQaNewCategory(false);
            renderQaAutoCover();
        } else {
            if (errDiv) {
                errDiv.textContent = data.message || 'ক্যাটাগরি সেভ হয়নি';
                errDiv.classList.remove('d-none');
            }
        }
    })
    .catch(err => {
        if (btn) {
            btn.disabled = false;
            btn.textContent = 'Add';
        }
        if (errDiv) {
            errDiv.textContent = 'সার্ভারে সংযোগ হয়নি';
            errDiv.classList.remove('d-none');
        }
    });
}

function selectQaCoverTheme(theme) {
    currentQaTheme = QA_PALETTES[theme] ? theme : 'indigo';
    const themeInput = document.getElementById('qaCoverTheme');
    if (themeInput) themeInput.value = currentQaTheme;

    document.querySelectorAll('.qa-theme-btn').forEach(btn => {
        if (btn.dataset.theme === currentQaTheme) {
            btn.classList.add('active');
            btn.style.outline = '2px solid #2563eb';
            btn.style.outlineOffset = '2px';
        } else {
            btn.classList.remove('active');
            btn.style.outline = 'none';
        }
    });

    renderQaAutoCover();
}

function renderQaAutoCover() {
    const canvas = document.getElementById('qaCoverCanvas');
    if (!canvas) return;
    const ctx = canvas.getContext('2d');
    if (!ctx) return;

    const pal = QA_PALETTES[currentQaTheme] || QA_PALETTES.indigo;
    const title = (document.getElementById('qaTitle')?.value || 'Book Title').trim();
    const author = (document.getElementById('qaAuthorName')?.value || '').trim();
    const firstLetter = title ? title.charAt(0) : 'B';

    const W = canvas.width;  // 300
    const H = canvas.height; // 440

    // 1. Background Gradient
    const bgGrad = ctx.createLinearGradient(0, 0, W, H);
    bgGrad.addColorStop(0, pal.from);
    bgGrad.addColorStop(0.5, pal.mid);
    bgGrad.addColorStop(1, pal.to);
    ctx.fillStyle = bgGrad;
    ctx.fillRect(0, 0, W, H);

    // 2. Pattern Overlay
    ctx.fillStyle = 'rgba(255, 255, 255, 0.05)';
    for (let x = 10; x < W; x += 20) {
        for (let y = 10; y < H; y += 20) {
            ctx.beginPath();
            ctx.arc(x, y, 1.2, 0, Math.PI * 2);
            ctx.fill();
        }
    }

    // 3. Ornate Golden/Accent Border
    ctx.strokeStyle = pal.accent;
    ctx.lineWidth = 1.5;
    ctx.globalAlpha = 0.4;
    ctx.strokeRect(12, 12, W - 24, H - 24);
    ctx.globalAlpha = 1.0;

    // 4. Header Brand Badge
    ctx.fillStyle = pal.accent;
    ctx.globalAlpha = 0.2;
    ctx.beginPath();
    ctx.roundRect(W / 2 - 75, 26, 150, 22, 11);
    ctx.fill();
    ctx.globalAlpha = 1.0;

    const pubSelect = document.getElementById('qaPublisherId');
    const pubNameText = (pubSelect && pubSelect.selectedIndex >= 0 ? pubSelect.options[pubSelect.selectedIndex].text : 'IDEA PUBLICATION').trim();

    ctx.fillStyle = pal.accent;
    ctx.font = 'bold 10px "Inter", "SolaimanLipi", sans-serif';
    ctx.textAlign = 'center';
    ctx.fillText(pubNameText.toUpperCase(), W / 2, 41);

    // 5. Stylized Central Letter Monogram
    ctx.fillStyle = 'rgba(0, 0, 0, 0.35)';
    ctx.beginPath();
    ctx.arc(W / 2, 140, 52, 0, Math.PI * 2);
    ctx.fill();

    ctx.strokeStyle = pal.accent;
    ctx.lineWidth = 2;
    ctx.globalAlpha = 0.6;
    ctx.beginPath();
    ctx.arc(W / 2, 140, 48, 0, Math.PI * 2);
    ctx.stroke();
    ctx.globalAlpha = 1.0;

    ctx.fillStyle = pal.accent;
    ctx.font = 'bold 56px "Noto Serif Bengali", "Kalpurush", serif';
    ctx.textBaseline = 'middle';
    ctx.fillText(firstLetter, W / 2, 142);
    ctx.textBaseline = 'alphabetic';

    // 6. Bengali Book Title with Word-Wrap
    ctx.fillStyle = '#ffffff';
    ctx.font = 'bold 18px "SolaimanLipi", "Hind Siliguri", sans-serif';
    const words = title.split(' ');
    let lines = [];
    let currentLine = '';

    words.forEach(word => {
        const testLine = currentLine ? currentLine + ' ' + word : word;
        const testWidth = ctx.measureText(testLine).width;
        if (testWidth > W - 50 && currentLine) {
            lines.push(currentLine);
            currentLine = word;
        } else {
            currentLine = testLine;
        }
    });
    if (currentLine) lines.push(currentLine);

    if (lines.length > 3) {
        lines = lines.slice(0, 3);
        lines[2] += '...';
    }

    let startY = 245;
    const lineHeight = 24;
    lines.forEach((line, idx) => {
        ctx.fillText(line, W / 2, startY + (idx * lineHeight));
    });

    const dividerY = startY + (lines.length * lineHeight) + 6;

    // 7. Divider Accent Line
    ctx.strokeStyle = pal.accent;
    ctx.lineWidth = 1.5;
    ctx.globalAlpha = 0.7;
    ctx.beginPath();
    ctx.moveTo(W / 2 - 40, dividerY);
    ctx.lineTo(W / 2 + 40, dividerY);
    ctx.stroke();
    ctx.globalAlpha = 1.0;

    // 8. Author Name
    ctx.fillStyle = pal.sub;
    ctx.font = '13px "SolaimanLipi", "Hind Siliguri", sans-serif';
    ctx.fillText(author, W / 2, dividerY + 26);

    // 9. Footer Watermark
    ctx.fillStyle = 'rgba(255, 255, 255, 0.45)';
    ctx.font = '9.5px "SolaimanLipi", sans-serif';
    ctx.fillText('আইডিয়া প্রকাশন • প্রিমিয়াম সংস্করণ', W / 2, H - 22);

    // Update base64 hidden field
    const base64Input = document.getElementById('qaAutoCoverBase64');
    if (base64Input) {
        base64Input.value = canvas.toDataURL('image/png', 0.92);
    }
}

function previewQaSelectedCover(input) {
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            const previewImg = document.getElementById('qaCoverFilePreview');
            const canvas = document.getElementById('qaCoverCanvas');
            const resetBtn = document.getElementById('qaResetAutoCoverBtn');

            if (previewImg) {
                previewImg.src = e.target.result;
                previewImg.classList.remove('d-none');
            }
            if (canvas) canvas.classList.add('d-none');
            if (resetBtn) resetBtn.classList.remove('d-none');

            const base64Input = document.getElementById('qaAutoCoverBase64');
            if (base64Input) base64Input.value = '';
        };
        reader.readAsDataURL(input.files[0]);
    }
}

function resetToQaAutoCover() {
    const input = document.getElementById('qaCoverInput');
    const previewImg = document.getElementById('qaCoverFilePreview');
    const canvas = document.getElementById('qaCoverCanvas');
    const resetBtn = document.getElementById('qaResetAutoCoverBtn');

    if (input) input.value = '';
    if (previewImg) {
        previewImg.src = '';
        previewImg.classList.add('d-none');
    }
    if (canvas) canvas.classList.remove('d-none');
    if (resetBtn) resetBtn.classList.add('d-none');

    renderQaAutoCover();
}

// ── Quick Add pricing: the shared price table (public/js/book-price-grid.js) does all of it ──
function qaPriceGrid() { return document.querySelector('#quickAddBookModal [data-bpg-grid]'); }
function qaPricingReset() {
    const g = qaPriceGrid();
    if (g && window.BookPriceGrid) window.BookPriceGrid.reset(g);
}
// Older inline handlers point here; the table recalculates by itself.
function qaPricing() {}
function recalcQaPricingFromMrp() {}
function recalcQaSalePriceFromCommission() {}
function recalcQaSaleCommissionFromPrice() {}
function recalcQaCostPriceFromCommission() {}
function recalcQaBuyCommissionFromPrice() {}
window.qaPricing = qaPricing;


// ── 1-Click Fast Submit Handler ──
function handleQuickAddBookSubmit(e) {
    e.preventDefault();
    const btn = document.getElementById('qaSubmitBtn');
    const alertBox = document.getElementById('qaAlertBox');
    const form = document.getElementById('quickAddBookForm');
    const formData = new FormData(form);

    const fileInput = document.getElementById('qaCoverInput');
    if (fileInput && fileInput._ccBlob) {
        formData.set('cover_image_file', fileInput._ccBlob, fileInput._ccBlob.name || 'cover.jpg');
    }
    if (!fileInput || ((!fileInput.files || fileInput.files.length === 0) && !fileInput._ccBlob)) {
        const canvas = document.getElementById('qaCoverCanvas');
        if (canvas) {
            formData.set('auto_cover_base64', canvas.toDataURL('image/png', 0.92));
        }
    }

    if (btn) {
        btn.disabled = true;
        btn.classList.add('is-busy');
        btn.textContent = 'প্রকাশ হচ্ছে…';
    }

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    fetch(window.booksPage.booksQuickStore, {
        method: 'POST',
        headers: {
            'Accept': 'application/json',
            'X-CSRF-TOKEN': csrfToken
        },
        body: formData
    })
    .then(async (res) => {
        const data = await res.json().catch(() => ({ success: false, message: 'Server response error' }));
        if (res.ok && data.success) {
            if (alertBox) {
                alertBox.innerHTML = `<div class="alert alert-success p-2.5 small mb-3 rounded-3 shadow-xs">${admEsc(data.message || 'বইটি সফলভাবে ক্যাটালগে যুক্ত হয়েছে!')}</div>`;
            }
            if (typeof window.SwalToast === 'function') {
                window.SwalToast('success', data.message || 'বইটি সফলভাবে ক্যাটালগে যুক্ত হয়েছে!');
            } else if (typeof showBookToast === 'function') {
                showBookToast('success', data.message || 'বইটি সফলভাবে ক্যাটালগে যুক্ত হয়েছে!');
            }
            setTimeout(() => {
                location.reload();
            }, 750);
        } else {
            let errorText = data.message || 'বই যুক্ত করতে ব্যর্থ হয়েছে।';
            if (data.errors) {
                const errorList = Object.values(data.errors).flat();
                errorText = errorList.join(' · ');
            }
            if (alertBox) {
                alertBox.innerHTML = `<div class="alert alert-danger p-2.5 small mb-3 rounded-3 shadow-xs">${admEsc(errorText)}</div>`;
            }
            if (btn) {
                btn.disabled = false;
                btn.classList.remove('is-busy');
                btn.textContent = 'Publish';
            }
        }
    })
    .catch(err => {
        console.error('Quick book add error:', err);
        if (alertBox) {
            alertBox.innerHTML = `<div class="alert alert-danger p-2.5 small mb-3 rounded-3 shadow-xs">সার্ভারের সাথে সংযোগ বিচ্ছিন্ন হয়েছে। অনুগ্রহ করে আবার চেষ্টা করুন।</div>`;
        }
        if (btn) {
            btn.disabled = false;
            btn.classList.remove('is-busy');
                btn.textContent = 'Publish';
        }
    });
}

/* ── Global Window Exports for Books Management ── */
window.openQuickAddBookModal = openQuickAddBookModal;
window.handleQuickAddBookSubmit = handleQuickAddBookSubmit;
window.selectQaCoverTheme = selectQaCoverTheme;
window.renderQaAutoCover = renderQaAutoCover;
window.previewQaSelectedCover = previewQaSelectedCover;
window.resetToQaAutoCover = resetToQaAutoCover;
window.recalcQaPricingFromMrp = recalcQaPricingFromMrp;
window.recalcQaSalePriceFromCommission = recalcQaSalePriceFromCommission;
window.recalcQaSaleCommissionFromPrice = recalcQaSaleCommissionFromPrice;
window.recalcQaCostPriceFromCommission = recalcQaCostPriceFromCommission;
window.recalcQaBuyCommissionFromPrice = recalcQaBuyCommissionFromPrice;
window.onQaCategoryChange = onQaCategoryChange;
window.toggleQaNewCategory = toggleQaNewCategory;
window.quickSaveNewCat = quickSaveNewCat;
window.openQuickEditModal = openQuickEditModal;
window.handleQuickBookEditSubmit = handleQuickBookEditSubmit;
window.onQeCoverTypeChange = onQeCoverTypeChange;
window.onQeStockQtyChange = onQeStockQtyChange;
window.recalcPricingFromMrp = recalcPricingFromMrp;
window.recalcSalePriceFromCommission = recalcSalePriceFromCommission;
window.recalcSaleCommissionFromPrice = recalcSaleCommissionFromPrice;
window.recalcHardcoverPricingFromMrp = recalcHardcoverPricingFromMrp;
window.recalcHardcoverSalePriceFromCommission = recalcHardcoverSalePriceFromCommission;
window.recalcHardcoverSaleCommissionFromPrice = recalcHardcoverSaleCommissionFromPrice;
window.recalcCostPriceFromCommission = recalcCostPriceFromCommission;
window.recalcBuyCommissionFromPrice = recalcBuyCommissionFromPrice;
window.previewSelectedCover = previewSelectedCover;
window.openBarcodeModal = openBarcodeModal;
window.copyBookShareLink = copyBookShareLink;
window.downloadBookShortcut = downloadBookShortcut;
window.ajaxApproveBook = ajaxApproveBook;
window.openBookRejectModal = openBookRejectModal;
window.ajaxRejectBookSubmit = ajaxRejectBookSubmit;
window.ajaxSetBookPending = ajaxSetBookPending;
window.toggleBookActive = toggleBookActive;
window.confirmDeleteBook = confirmDeleteBook;
window.syncAllBookSerials = syncAllBookSerials;
window.exportBooksToCSV = exportBooksToCSV;
window.showBookToast = showBookToast;
