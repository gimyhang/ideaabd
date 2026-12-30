// Admin dashboard: charts and quick buttons
document.addEventListener('DOMContentLoaded', function () {

    if (typeof Chart === 'undefined') {
        document.querySelectorAll('#salesAnalyticsChart, #paymentSplitChart, #visitorAnalyticsChart, #deptDistributionChart').forEach(canvas => {
            const message = document.createElement('p');
            message.className = 'text-muted small text-center my-4';
            message.textContent = 'চার্ট লোড করা যায়নি। আবার দেখতে পেজটি রিফ্রেশ করুন।';
            canvas.replaceWith(message);
        });
        return;
    }

    // 1. Sales Analytics Trend Chart
    const salesCtx = document.getElementById('salesAnalyticsChart');
    if (salesCtx) {
        new Chart(salesCtx, {
            type: 'line',
            data: {
                labels: window.dashboardData.salesChartLabels,
                datasets: [
                    {
                        label: 'বিক্রি (৳)',
                        data: window.dashboardData.salesChartRevenue,
                        borderColor: '#0066cc',
                        backgroundColor: 'rgba(0, 102, 204, 0.08)',
                        fill: true,
                        tension: 0.35,
                        yAxisID: 'y',
                    },
                    {
                        label: 'অর্ডার ও বিল',
                        data: window.dashboardData.salesChartOrders,
                        borderColor: '#ff6b35',
                        backgroundColor: 'transparent',
                        borderDash: [5, 5],
                        tension: 0.35,
                        yAxisID: 'y1',
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                scales: {
                    // Sales and order counts are never negative: start both axes at 0 (an all-zero series
                    // otherwise drew ৳-1 … ৳1).
                    y: {
                        type: 'linear',
                        display: true,
                        position: 'left',
                        beginAtZero: true,
                        min: 0,
                        suggestedMax: 100,
                        ticks: { callback: val => '৳' + val.toLocaleString('en-US') }
                    },
                    y1: {
                        type: 'linear',
                        display: true,
                        position: 'right',
                        beginAtZero: true,
                        min: 0,
                        suggestedMax: 5,
                        grid: { drawOnChartArea: false },
                        ticks: { stepSize: 1, precision: 0 }
                    }
                }
            }
        });
    }

    // 2. Payment Split Doughnut Chart
    const payCtx = document.getElementById('paymentSplitChart');
    if (payCtx) {
        new Chart(payCtx, {
            type: 'doughnut',
            data: {
                labels: window.dashboardData.payWays,
                datasets: [{
                    data: window.dashboardData.payFigures,
                    backgroundColor: window.dashboardData.payWaysColors,
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false }
                },
                cutout: '65%'
            }
        });
    }

    // 3. Visitor Traffic Analytics Chart
    const visitorCtx = document.getElementById('visitorAnalyticsChart');
    if (visitorCtx) {
        new Chart(visitorCtx, {
            type: 'bar',
            data: {
                labels: window.dashboardData.visitorChartLabels,
                datasets: [
                    {
                        label: 'মোট পাতা দেখা',
                        data: window.dashboardData.visitorChartViews,
                        backgroundColor: 'rgba(0, 153, 255, 0.65)',
                        borderRadius: 6,
                    },
                    {
                        label: 'আলাদা দর্শক',
                        data: window.dashboardData.visitorChartUniques,
                        backgroundColor: 'rgba(42, 157, 143, 0.85)',
                        borderRadius: 6,
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: { beginAtZero: true, ticks: { stepSize: 1 } }
                }
            }
        });
    }

    // 4. CEO Executive Department Distribution Chart (Interactive Doughnut)
    const deptCtx = document.getElementById('deptDistributionChart');
    if (deptCtx) {
        const deptLabels = window.dashboardData.chartDataLabels;
        const deptCounts = window.dashboardData.chartDataCounts;
        const deptPayrolls = window.dashboardData.chartDataPayrolls;
        const deptColors = window.dashboardData.chartDataColors;

        window.deptChartInstance = new Chart(deptCtx, {
            type: 'doughnut',
            data: {
                labels: deptLabels,
                datasets: [{
                    label: 'Headcount',
                    data: deptCounts,
                    backgroundColor: deptColors,
                    borderWidth: 2,
                    hoverOffset: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            boxWidth: 12,
                            font: { size: 11 }
                        }
                    },
                    tooltip: {
                        callbacks: {
                            label: function(ctx) {
                                const isPayroll = window.currentDeptMetric === 'payroll';
                                const val = ctx.raw || 0;
                                return isPayroll ? ` Payroll: ৳${Number(val).toLocaleString('en-US')}` : ` Headcount: ${val}`;
                            }
                        }
                    }
                },
                cutout: '62%'
            }
        });

        window.switchDeptChartMetric = function(metric) {
            window.currentDeptMetric = metric;
            const btnHead = document.getElementById('btnDeptHeadcount');
            const btnPay = document.getElementById('btnDeptPayroll');
            if (metric === 'payroll') {
                btnPay.className = 'btn btn-sm btn-primary rounded-pill px-2.5 py-0.5 fw-semibold';
                btnHead.className = 'btn btn-sm btn-light rounded-pill px-2.5 py-0.5 fw-semibold';
                window.deptChartInstance.data.datasets[0].data = deptPayrolls;
                window.deptChartInstance.data.datasets[0].label = 'Payroll (৳)';
            } else {
                btnHead.className = 'btn btn-sm btn-primary rounded-pill px-2.5 py-0.5 fw-semibold';
                btnPay.className = 'btn btn-sm btn-light rounded-pill px-2.5 py-0.5 fw-semibold';
                window.deptChartInstance.data.datasets[0].data = deptCounts;
                window.deptChartInstance.data.datasets[0].label = 'Headcount';
            }
            window.deptChartInstance.update();
        };
    }
});

// Live Department Filter for Staff Table
function filterDashboardStaffTable(filterKey) {
    document.querySelectorAll('.staff-filter-btn').forEach(btn => {
        if (btn.getAttribute('data-filter') === filterKey) {
            btn.className = 'btn btn-sm rounded-pill px-3.5 py-1.5 fw-bold btn-dark text-white staff-filter-btn';
        } else {
            btn.className = 'btn btn-sm rounded-pill px-3.5 py-1.5 fw-semibold btn-light bg-white border text-dark staff-filter-btn';
        }
    });

    const rows = document.querySelectorAll('#dashboardStaffTableBody .staff-row');
    let visibleCount = 0;

    rows.forEach(row => {
        const bucket = row.getAttribute('data-bucket');
        if (filterKey === 'all' || bucket === filterKey) {
            row.style.display = '';
            visibleCount++;
        } else {
            row.style.display = 'none';
        }
    });

    const noRow = document.getElementById('noStaffFoundRow');
    if (noRow) {
        noRow.style.display = visibleCount === 0 ? '' : 'none';
    }
}

// "Live" visitors: the real number from the visit log, refreshed every 30 seconds while this tab is visible.
(function liveVisitorCounter() {
    const el = document.getElementById('liveTrafficCounter');
    if (!el || !el.dataset.url) return;

    let busy = false;
    async function refresh() {
        if (busy || document.hidden) return;
        busy = true;
        try {
            const res = await fetch(el.dataset.url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
            if (!res.ok) return;
            const data = await res.json();
            el.textContent = (data.count === null || data.count === undefined) ? '—' : Number(data.count).toLocaleString();
        } catch (e) { /* keep the last real value */ }
        finally { busy = false; }
    }
    setInterval(refresh, 30000);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) refresh(); });
})();

// Live Search for Staff Table
function searchDashboardStaffTable() {
    const term = (document.getElementById('dashboardStaffSearchInput').value || '').trim().toLowerCase();
    const rows = document.querySelectorAll('#dashboardStaffTableBody .staff-row');
    let visibleCount = 0;

    rows.forEach(row => {
        const searchContent = row.getAttribute('data-search') || '';
        if (!term || searchContent.includes(term)) {
            row.style.display = '';
            visibleCount++;
        } else {
            row.style.display = 'none';
        }
    });

    const noRow = document.getElementById('noStaffFoundRow');
    if (noRow) {
        noRow.style.display = visibleCount === 0 ? '' : 'none';
    }
}

// Apply Preset in Dashboard Quick Add Modal
function applyDashEmployeePreset(jsonStr) {
    if (!jsonStr) return;
    try {
        const item = JSON.parse(jsonStr);
        if (item.desig) document.getElementById('dash_emp_designation').value = item.desig;
        if (item.dept) document.getElementById('dash_emp_department').value = item.dept;
        if (item.skill) document.getElementById('dash_emp_skill').value = item.skill;
        if (item.type) document.getElementById('dash_emp_type').value = item.type;
        if (item.rate_type) document.getElementById('dash_emp_rate_type').value = item.rate_type;
        if (item.unit) document.getElementById('dash_emp_unit').value = item.unit;
        if (item.rate !== undefined) document.getElementById('dash_emp_basic_salary').value = item.rate;
        if (item.schedule) document.getElementById('dash_emp_schedule').value = item.schedule;
    } catch (e) {
        console.error('Error loading preset', e);
    }
}

// Quick Toggle Staff Status via AJAX
function quickToggleStaffStatus(employeeId, newStatus) {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    const cell = document.getElementById(`staff-status-cell-${employeeId}`);
    
    fetch(window.dashboardData.accountingEmployeesQuickStatus, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': csrfToken
        },
        body: JSON.stringify({ id: employeeId, status: newStatus })
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            if (cell) {
                let statusLabel = '';
                if (newStatus === 'active') {
                    statusLabel = '<span class="text-success"><i class="fa-solid fa-circle-check me-1"></i>সক্রিয়</span>';
                } else if (newStatus === 'on_leave') {
                    statusLabel = '<span class="text-warning"><i class="fa-solid fa-clock me-1"></i>ছুটিতে</span>';
                } else {
                    statusLabel = '<span class="text-secondary"><i class="fa-solid fa-circle-xmark me-1"></i>নিষ্ক্রিয়</span>';
                }
                const btn = cell.querySelector(`.status-toggle-btn-${employeeId}`);
                if (btn) btn.innerHTML = statusLabel;
            }
            if (typeof showDashboardToast === 'function') {
                showDashboardToast(data.message, 'success');
            } else if (typeof Swal !== 'undefined') {
                Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: data.message, showConfirmButton: false, timer: 2000 });
            }
        }
    })
    .catch(err => {
        console.error('Error toggling staff status:', err);
    });
}

// Quick View Staff Details Modal
function openQuickStaffDetails(employeeId) {
    const modalEl = document.getElementById('quickStaffDetailsModal');
    const bodyEl = document.getElementById('quickStaffDetailsModalBody');
    const ledgerLink = document.getElementById('quickStaffLedgerLink');
    
    bodyEl.innerHTML = `
        <div class="text-center py-4">
            <i class="fa-solid fa-spinner fa-spin fs-3 text-primary"></i>
            <p class="small text-muted mt-2">তথ্য আনা হচ্ছে…</p>
        </div>
    `;
    
    ledgerLink.href = `/admin/accounting/employees/${employeeId}/ledger`;
    const bsModal = bootstrap.Modal.getOrCreateInstance(modalEl);
    bsModal.show();

    fetch(`/admin/accounting/employees/${employeeId}/quick-details`, {
        headers: { 'Accept': 'application/json' }
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            const emp = data.employee;
            const cfg = data.category_cfg || { icon: 'fa-solid fa-user', bg_color: '#eff6ff', text_color: '#1d4ed8', border_color: '#bfdbfe' };
            const earned = bnNum(Number(data.total_earned || 0).toLocaleString('en-US', {minimumFractionDigits: 2}));
            const paid = bnNum(Number(data.total_paid || 0).toLocaleString('en-US', {minimumFractionDigits: 2}));
            const due = bnNum(Number(data.balance_due || 0).toLocaleString('en-US', {minimumFractionDigits: 2}));
            const statusClass = emp.status === 'active' ? 'text-success bg-success-subtle' : (emp.status === 'on_leave' ? 'text-warning bg-warning-subtle' : 'text-secondary bg-light');

            bodyEl.innerHTML = `
                <div class="d-flex align-items-center gap-3 mb-3 p-3 rounded-3" style="background-color: ${cfg.bg_color}; border: 1px solid ${cfg.border_color};">
                    <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0" 
                         style="width: 50px; height: 50px; background: #ffffff; color: ${cfg.text_color}; font-size: 20px; border: 1px solid ${cfg.border_color};">
                        <i class="${cfg.icon}"></i>
                    </div>
                    <div class="flex-grow-1">
                        <h6 class="fw-bold mb-0 text-dark">${emp.name}</h6>
                        <span class="small fw-semibold text-muted">${emp.designation}</span>
                        <div><span class="badge rounded-pill px-2 py-0.5 mt-1 small font-monospace ${statusClass}">${emp.status.toUpperCase()}</span></div>
                    </div>
                </div>

                <div class="row g-2 mb-3 small">
                    <div class="col-6">
                        <div class="p-2.5 bg-light rounded-3 border">
                            <span class="text-muted d-block" style="font-size: 12px;">বিভাগ</span>
                            <strong class="text-dark">${emp.department}</strong>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="p-2.5 bg-light rounded-3 border">
                            <span class="text-muted d-block" style="font-size: 12px;">নিয়োগের ধরন</span>
                            <strong class="text-dark">${(emp.employment_type || 'monthly').toUpperCase()}</strong>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="p-2.5 bg-light rounded-3 border">
                            <span class="text-muted d-block" style="font-size: 12px;">বেতন / হার</span>
                            <strong class="text-primary font-monospace">${data.formatted_rate}</strong>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="p-2.5 bg-light rounded-3 border">
                            <span class="text-muted d-block" style="font-size: 12px;">পরিশোধের সময়</span>
                            <strong class="text-dark">${(emp.payment_schedule || 'monthly').toUpperCase()}</strong>
                        </div>
                    </div>
                </div>

                <div class="p-3 rounded-3 border mb-3" style="background: linear-gradient(135deg, #f8fafc 0%, #ffffff 100%);">
                    <div class="row g-2 text-center small font-monospace">
                        <div class="col-4">
                            <span class="text-muted d-block" style="font-size: 12px;">মোট প্রাপ্য</span>
                            <strong class="text-dark">৳${earned}</strong>
                        </div>
                        <div class="col-4 border-start">
                            <span class="text-muted d-block" style="font-size: 12px;">মোট আদায়</span>
                            <strong class="text-success">৳${paid}</strong>
                        </div>
                        <div class="col-4 border-start">
                            <span class="text-muted d-block" style="font-size: 12px;">বাকি</span>
                            <strong class="text-danger">৳${due}</strong>
                        </div>
                    </div>
                </div>

                <div class="small">
                    <div class="d-flex justify-content-between py-1 border-bottom">
                        <span class="text-muted"><i class="fa-solid fa-phone me-1.5 text-success"></i>ফোন</span>
                        <span class="fw-semibold font-monospace text-dark">${emp.phone || '—'}</span>
                    </div>
                    <div class="d-flex justify-content-between py-1 border-bottom">
                        <span class="text-muted"><i class="fa-solid fa-envelope me-1.5 text-primary"></i>ইমেইল</span>
                        <span class="fw-semibold text-dark">${emp.email || '—'}</span>
                    </div>
                    <div class="d-flex justify-content-between py-1">
                        <span class="text-muted"><i class="fa-solid fa-calendar-check me-1.5 text-info"></i>যোগদান</span>
                        <span class="fw-semibold text-dark">${emp.joining_date ? new Date(emp.joining_date).toLocaleDateString('en-GB') : '—'}</span>
                    </div>
                </div>
            `;
        }
    })
    .catch(err => {
        bodyEl.innerHTML = `<div class="alert alert-danger mb-0">কর্মীর তথ্য আনা যায়নি।</div>`;
    });
}

// Quick Stock Modal
function openQuickStockModal(bookId, title, currentStock) {
    document.getElementById('quickStockBookId').value = bookId;
    document.getElementById('quickStockBookTitle').textContent = title;
    document.getElementById('quickStockQty').value = currentStock;
    document.getElementById('quickStockAlert').innerHTML = '';

    const modalEl = document.getElementById('quickStockModal');
    bootstrap.Modal.getOrCreateInstance(modalEl).show();
}

function handleQuickStockSubmit(e) {
    e.preventDefault();
    const btn = document.getElementById('quickStockBtn');
    const alertBox = document.getElementById('quickStockAlert');
    const bookId = document.getElementById('quickStockBookId').value;
    const qty = document.getElementById('quickStockQty').value;

    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i> সংরক্ষণ হচ্ছে…';

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

    fetch(window.dashboardData.booksQuickStock, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': csrfToken
        },
        body: JSON.stringify({ book_id: bookId, quantity: qty })
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            showDashboardToast(data.message || 'মজুদ হালনাগাদ হয়েছে।', 'success');
            setTimeout(() => location.reload(), 600);
        } else {
            alertBox.innerHTML = `<div class="alert alert-danger p-2 small mb-2">${admEsc(data.message || 'সমস্যা হয়েছে')}</div>`;
        }
    })
    .catch(err => {
        alertBox.innerHTML = `<div class="alert alert-danger p-2 small mb-2">সার্ভারে সমস্যা হয়েছে।</div>`;
    })
    .finally(() => {
        btn.disabled = false;
        btn.innerHTML = '<i class="fa-solid fa-circle-check me-1"></i> Save Stock';
    });
}

// ==========================================
// PENDING ACTION CENTER & LIVE AJAX WORKFLOW
// ==========================================

function openPendingCenterTab(tabName) {
    const modalEl = document.getElementById('pendingActionCenterModal');
    if (!modalEl) return;
    const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    modal.show();

    if (tabName) {
        const tabTriggerEl = document.querySelector(`#pendingActionCenterModal button[data-bs-target="#pane-pending-${tabName}"]`) ||
                             document.querySelector(`#pendingActionCenterModal button[data-bs-target="#tab-pending-${tabName}"]`) ||
                             document.getElementById(`tab-${tabName}-btn`);
        if (tabTriggerEl) {
            const tab = bootstrap.Tab.getOrCreateInstance(tabTriggerEl);
            tab.show();
        }
    }
}

function showDashboardToast(message, type = 'success') {
    if (typeof window.SwalToast === 'function') {
        window.SwalToast(type === 'danger' ? 'error' : (type === 'warning' ? 'warning' : 'success'), message);
        return;
    }
    
    const container = document.getElementById('dashboardActionToastContainer');
    if (!container) return;
    
    const toastId = 'toast_' + Date.now();
    const bgClass = type === 'success' ? 'bg-success text-white' : (type === 'danger' ? 'bg-danger text-white' : (type === 'warning' ? 'bg-warning text-dark' : 'bg-primary text-white'));
    const icon = type === 'success' ? 'fa-circle-check' : (type === 'danger' ? 'fa-triangle-exclamation' : (type === 'warning' ? 'fa-triangle-exclamation' : 'fa-circle-info'));
    
    const toastHtml = `
        <div id="${toastId}" class="toast align-items-center ${bgClass} border-0 shadow-lg mb-2 rounded-3" role="alert" aria-live="assertive" aria-atomic="true">
            <div class="d-flex align-items-center">
                <div class="toast-body d-flex align-items-center gap-2 py-2.5 px-3">
                    <i class="fa-solid ${icon} fs-5"></i>
                    <div class="fw-semibold small">${dashEsc(message)}</div>
                </div>
                <button type="button" class="btn-close ${type === 'warning' ? '' : 'btn-close-white'} me-3 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
            </div>
        </div>
    `;
    container.insertAdjacentHTML('beforeend', toastHtml);
    const toastEl = document.getElementById(toastId);
    if (toastEl && typeof bootstrap !== 'undefined') {
        const bsToast = new bootstrap.Toast(toastEl, { delay: 4000 });
        bsToast.show();
        toastEl.addEventListener('hidden.bs.toast', () => toastEl.remove());
    }
}

// Text sent in by customers and authors is shown as text, never as HTML.
function dashEsc(value) {
    const el = document.createElement('div');
    el.textContent = value ?? '';
    return el.innerHTML.replace(/"/g, '&quot;');
}

async function dashConfirm(title, text, okLabel, danger = false) {
    if (typeof window.SwalConfirm === 'function') {
        const answer = await window.SwalConfirm({ title: title, text: text, icon: danger ? 'warning' : 'question', isDanger: danger, confirmButtonText: okLabel, cancelButtonText: 'না' });
        return !!(answer && answer.isConfirmed);
    }
    return window.confirm(title + '\n' + text);
}

async function executeDashboardQuickAction(type, id, action, reason = '', buttonEl = null) {
    // Orders have their own handler (public/js/admin-dashboard-orders.js): it sends the status the row shows,
    // so a stale or repeated click is refused instead of moving the order one step too far.
    if (type === 'order' && window.DashOrders) {
        return window.DashOrders.run(id, action, reason, buttonEl);
    }
    if (typeof reason !== 'string') {
        reason = '';
    }

    const itemName = (document.querySelector(`#pendingRow-${type}-${id} h6`)?.textContent || '').trim() || 'এই আবেদন';
    if (action === 'delete' && !await dashConfirm('মুছে ফেলবেন?', type === 'user'
            ? `“${itemName}” — আবেদন ও অ্যাকাউন্ট স্থায়ীভাবে মুছে যাবে, ফেরানো যাবে না।`
            : `“${itemName}” তালিকা থেকে মুছে যাবে।`, 'হ্যাঁ, মুছুন', true)) {
        return;
    }
    if (action === 'approve' && !await dashConfirm(type === 'book_request' ? 'সংগ্রহ শুরু করবেন?' : 'অনুমোদন দেবেন?', type === 'user'
            ? `“${itemName}” এর অ্যাকাউন্ট চালু হবে এবং তাঁকে SMS ও ইমেইলে জানানো হবে।`
            : `“${itemName}”`, 'হ্যাঁ, দিন')) {
        return;
    }

    let originalBtnHtml = '';
    if (buttonEl) {
        buttonEl.disabled = true;
        originalBtnHtml = buttonEl.innerHTML;
        buttonEl.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>';
    }

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    fetch(window.dashboardData.dashboardQuickAction, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': csrfToken
        },
        body: JSON.stringify({
            type: type,
            id: id,
            action: action,
            reason: reason
        })
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            showDashboardToast(data.message || 'কাজটি সম্পন্ন হয়েছে।', 'success');
            
            // Animate and remove matching rows in both modal & alert widget
            const rowEls = document.querySelectorAll(`.pending-row-${type}-${id}, #pendingRow-${type}-${id}`);
            rowEls.forEach(row => {
                row.classList.add('item-removing');
                row.style.transition = 'all 0.35s ease';
                row.style.opacity = '0';
                row.style.transform = 'scale(0.95)';
                setTimeout(() => {
                    const parentContainer = row.parentElement;
                    row.remove();
                    if (parentContainer && parentContainer.querySelectorAll('.pending-row-item').length === 0) {
                        parentContainer.innerHTML = `
                            <div class="p-4 text-center text-muted bg-white rounded-3 border">
                                <i class="fa-solid fa-circle-check text-success fs-3 mb-2 d-block"></i>
                                এই তালিকায় আর কিছু নেই।
                            </div>
                        `;
                    }
                }, 350);
            });

            // Update live alert counts
            if (data.newAlerts) {
                updateDashboardAlertCounts(data.newAlerts);
            }
        } else if (data.redirect) {
            dashConfirm('নিয়োগ পাতা থেকে অনুমোদন দিন', data.message, 'নিয়োগ পাতায় যান').then(ok => { if (ok) location.href = data.redirect; });
        } else {
            showDashboardToast(data.message || 'কাজটি সম্পন্ন হয়নি।', 'danger');
        }
    })
    .catch(err => {
        console.error(err);
        showDashboardToast('সার্ভারে পৌঁছানো যায়নি।', 'danger');
    })
    .finally(() => {
        if (buttonEl) {
            buttonEl.disabled = false;
            buttonEl.innerHTML = originalBtnHtml;
        }
    });
}

function updateDashboardAlertCounts(alerts) {
    const totalCount = alerts.total_count ?? 0;
    
    // Update main header count
    const totalBadges = document.querySelectorAll('#totalPendingCountBadge, #actionPanelCountBadge');
    totalBadges.forEach(b => b.textContent = totalCount);

    // Update individual tabs and card badges
    const regCount = alerts.registrations ?? 0;
    const orderCount = alerts.orders ?? 0;
    const blogCount = alerts.blogs ?? 0;
    const bookCount = alerts.books ?? 0;
    const ebookCount = alerts.ebooks ?? 0;
    const reqCount = alerts.book_requests ?? 0;
    const subCount = (alerts.submissions ?? 0) + (alerts.author_updates ?? 0);

    const typeCountMap = {
        'users': regCount,
        'user': regCount,
        'orders': orderCount,
        'order': orderCount,
        'blogs': blogCount,
        'blog': blogCount,
        'books': bookCount,
        'book': bookCount,
        'ebooks': ebookCount,
        'ebook': ebookCount,
        'requests': reqCount,
        'book_request': reqCount,
        'submissions': subCount,
        'submission': subCount,
        'author_update': subCount,
    };

    for (const [t, cnt] of Object.entries(typeCountMap)) {
        const tabBadge = document.getElementById(`tabBadge-${t}`);
        if (tabBadge) {
            const tabCnt = (t === 'books' || t === 'book') ? (bookCount + ebookCount) : cnt;
            tabBadge.textContent = tabCnt;
            tabBadge.className = tabCnt > 0 ? 'badge bg-danger rounded-pill px-2 ms-1' : 'badge bg-secondary opacity-50 rounded-pill px-2 ms-1';
        }
        const cardBadge = document.getElementById(`pendingCardCount-${t}`);
        if (cardBadge) {
            cardBadge.textContent = `${cnt}টি অপেক্ষমাণ`;
        }
        const summaryCard = document.getElementById(`pendingSummaryCard-${t}`);
        if (summaryCard) {
            summaryCard.style.display = cnt > 0 ? '' : 'none';
        }
    }

    // Toggle Summary Grid vs Empty State
    const gridEl = document.getElementById('pendingSummaryCardsGrid');
    const emptyEl = document.getElementById('pendingEmptyState');
    const hub = document.getElementById('dashboardPendingAlertsHub');

    if (totalCount === 0) {
        if (gridEl) gridEl.style.display = 'none';
        if (emptyEl) emptyEl.style.display = 'block';
        if (hub) {
            hub.classList.remove('border-warning');
            hub.classList.add('border-success');
        }
    } else {
        if (gridEl) gridEl.style.display = 'block';
        if (emptyEl) emptyEl.style.display = 'none';
        if (hub) {
            hub.classList.remove('border-success');
            hub.classList.add('border-warning');
        }
    }
}

function promptRejectReason(type, id, title) {
    const typeEl = document.getElementById('rejectItemType');
    const idEl = document.getElementById('rejectItemId');
    const nameEl = document.getElementById('rejectItemName');
    const reasonEl = document.getElementById('rejectReasonText');

    if (typeEl) typeEl.value = type;
    if (idEl) idEl.value = id;
    if (nameEl) nameEl.textContent = title || 'এই আবেদন';
    if (reasonEl) reasonEl.value = '';

    const modalEl = document.getElementById('pendingRejectReasonModal');
    if (modalEl && typeof bootstrap !== 'undefined') {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
}

function setRejectPresetReason(reasonText) {
    const reasonEl = document.getElementById('rejectReasonText');
    if (reasonEl) {
        reasonEl.value = reasonText;
        reasonEl.focus();
    }
}

function submitRejectWithReason(e) {
    e.preventDefault();
    const type = document.getElementById('rejectItemType')?.value;
    const id = document.getElementById('rejectItemId')?.value;
    const reason = document.getElementById('rejectReasonText')?.value || '';
    const btn = document.getElementById('rejectSubmitBtn');

    if (!type || !id) return;

    executeDashboardQuickAction(type, id, 'reject', reason, btn);

    const modalEl = document.getElementById('pendingRejectReasonModal');
    if (modalEl && typeof bootstrap !== 'undefined') {
        bootstrap.Modal.getInstance(modalEl)?.hide();
    }
}

function viewPendingUserDetails(userId) {
    const modalEl = document.getElementById('pendingUserDetailModal');
    const bodyEl = document.getElementById('pendingUserDetailModalBody');
    const footerEl = document.getElementById('pendingUserDetailModalFooter');
    
    if (!modalEl || !bodyEl) return;
    modalEl.dataset.applicant = String(userId);
    footerEl?.replaceChildren();
    
    const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    modal.show();

    bodyEl.innerHTML = `
        <div class="text-center py-4">
            <div class="spinner-border text-primary" role="status"></div>
            <div class="mt-2 text-muted small">তথ্য আনা হচ্ছে…</div>
        </div>
    `;

    fetch(`${window.dashboardData.registrations}/${userId}/details`, {
        headers: { 'Accept': 'application/json' }
    })
    .then(res => res.json())
    .then(data => {
        if (modalEl.dataset.applicant !== String(userId)) return;
        if (!data.success || !data.user) {
            bodyEl.innerHTML = `<div class="alert alert-danger mb-0">তথ্য আনা যায়নি।</div>`;
            return;
        }

        const u = data.user;
        bodyEl.innerHTML = data.summary_html;

        if (footerEl) {
            footerEl.innerHTML = `
                <div class="d-flex align-items-center justify-content-between w-100 flex-wrap gap-2">
                    <a href="${window.dashboardData.registrations}/${u.id}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary rounded-pill px-3">
                        <i class="fa-solid fa-up-right-from-square me-1"></i> পূর্ণ তথ্য
                    </a>
                    <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn btn-sm btn-outline-warning text-dark rounded-pill px-3" data-reject-registration>
                            <i class="fa-solid fa-ban me-1"></i> বাতিল
                        </button>
                        <button type="button" class="btn btn-sm btn-success rounded-pill px-4 fw-bold shadow-xs" onclick="bootstrap.Modal.getInstance(document.getElementById('pendingUserDetailModal'))?.hide(); executeDashboardQuickAction('user', ${u.id}, 'approve', '', this)">
                            অনুমোদন
                        </button>
                    </div>
                </div>
            `;
            footerEl.insertAdjacentHTML('afterbegin', data.actions_html);
            footerEl.querySelector('[data-reject-registration]').addEventListener('click', () => {
                modal.hide();
                promptRejectReason('user', u.id, u.name);
            });
        }
    })
    .catch(err => {
        if (modalEl.dataset.applicant !== String(userId)) return;
        bodyEl.innerHTML = `<div class="alert alert-danger mb-0">তথ্য আনা যায়নি।</div>`;
    });
}

function previewBookRequestModal(id, title, author, customer, phone, notes, date) {
    window.dashPreviewTitle = title;
    [title, author, customer, phone, notes, date] = [title, author, customer, phone, notes, date].map(dashEsc);
    const modalEl = document.getElementById('pendingItemPreviewModal');
    const titleEl = document.getElementById('pendingItemPreviewModalTitle');
    const bodyEl = document.getElementById('pendingItemPreviewModalBody');
    const footerEl = document.getElementById('pendingItemPreviewModalFooter');
    if (!modalEl || !bodyEl) return;

    titleEl.innerHTML = `<i class="fa-solid fa-book-bookmark text-info me-2"></i>বইয়ের অনুরোধ`;
    bodyEl.innerHTML = `
        <div class="p-3 bg-light rounded-3 mb-3 border">
            <div class="small text-muted mb-1">যে বই চেয়েছেন</div>
            <h5 class="fw-bold text-dark mb-1">${title}</h5>
            <div class="small text-muted">লেখক: <strong>${author || 'উল্লেখ নেই'}</strong></div>
        </div>
        <div class="row g-3">
            <div class="col-sm-6">
                <div class="p-2.5 bg-light rounded-3">
                    <div class="small text-muted mb-0.5"><i class="fa-solid fa-user me-1 text-secondary"></i>ক্রেতার নাম</div>
                    <div class="fw-semibold text-dark">${customer || '—'}</div>
                </div>
            </div>
            <div class="col-sm-6">
                <div class="p-2.5 bg-light rounded-3">
                    <div class="small text-muted mb-0.5"><i class="fa-solid fa-phone me-1 text-secondary"></i>ফোন নম্বর</div>
                    <div class="fw-semibold text-dark">${phone || '—'}</div>
                </div>
            </div>
            <div class="col-sm-6">
                <div class="p-2.5 bg-light rounded-3">
                    <div class="small text-muted mb-0.5"><i class="fa-solid fa-calendar me-1 text-secondary"></i>অনুরোধের তারিখ</div>
                    <div class="fw-semibold text-dark">${date || '—'}</div>
                </div>
            </div>
            <div class="col-sm-6">
                <div class="p-2.5 bg-light rounded-3">
                    <div class="small text-muted mb-0.5"><i class="fa-solid fa-info-circle me-1 text-secondary"></i>অবস্থা</div>
                    <span class="badge bg-warning text-dark">অপেক্ষমাণ</span>
                </div>
            </div>
            ${notes ? `
            <div class="col-12">
                <div class="p-3 bg-light rounded-3">
                    <div class="small text-muted mb-1"><i class="fa-solid fa-note-sticky me-1 text-secondary"></i>ক্রেতার মন্তব্য</div>
                    <div class="small text-dark lh-base">${notes}</div>
                </div>
            </div>` : ''}
        </div>
    `;

    footerEl.innerHTML = `
        <div class="d-flex align-items-center justify-content-between w-100 flex-wrap gap-2">
            <button type="button" class="btn btn-sm btn-secondary rounded-pill px-3" data-bs-dismiss="modal">বন্ধ করুন</button>
            <div class="d-flex align-items-center gap-2">
                <button type="button" class="btn btn-sm btn-outline-warning text-dark rounded-pill px-3" onclick="bootstrap.Modal.getInstance(document.getElementById('pendingItemPreviewModal'))?.hide(); promptRejectReason('book_request', ${id}, window.dashPreviewTitle)">
                    <i class="fa-solid fa-ban me-1"></i> বাতিল
                </button>
                <button type="button" class="btn btn-sm btn-success rounded-pill px-4 fw-bold shadow-xs" onclick="bootstrap.Modal.getInstance(document.getElementById('pendingItemPreviewModal'))?.hide(); executeDashboardQuickAction('book_request', ${id}, 'approve', '', this)">
                    সংগ্রহ শুরু
                </button>
            </div>
        </div>
    `;

    bootstrap.Modal.getOrCreateInstance(modalEl).show();
}

function previewSubmissionModal(id, title, author, phone, category, excerpt, fileUrl, date) {
    window.dashPreviewTitle = title;
    [title, author, phone, category, excerpt, fileUrl, date] = [title, author, phone, category, excerpt, fileUrl, date].map(dashEsc);
    const modalEl = document.getElementById('pendingItemPreviewModal');
    const titleEl = document.getElementById('pendingItemPreviewModalTitle');
    const bodyEl = document.getElementById('pendingItemPreviewModalBody');
    const footerEl = document.getElementById('pendingItemPreviewModalFooter');
    if (!modalEl || !bodyEl) return;

    titleEl.innerHTML = `<i class="fa-solid fa-file-signature text-primary me-2"></i>জমা দেওয়া পাণ্ডুলিপি`;
    bodyEl.innerHTML = `
        <div class="p-3 bg-light rounded-3 mb-3 border">
            <div class="d-flex align-items-center justify-content-between mb-1">
                <span class="badge bg-dark text-white rounded-pill px-2.5 py-1">পাণ্ডুলিপি</span>
                ${category ? `<span class="badge bg-light text-primary border rounded-pill">${category}</span>` : ''}
            </div>
            <h5 class="fw-bold text-dark mb-1">${title}</h5>
            <div class="small text-muted">লেখক: <strong>${author || '—'}</strong> ${phone ? `(${phone})` : ''}</div>
        </div>
        <div class="row g-3 mb-3">
            <div class="col-sm-6">
                <div class="p-2.5 bg-light rounded-3">
                    <div class="small text-muted mb-0.5"><i class="fa-solid fa-calendar me-1 text-secondary"></i>জমার তারিখ</div>
                    <div class="fw-semibold text-dark">${date || '—'}</div>
                </div>
            </div>
            <div class="col-sm-6">
                <div class="p-2.5 bg-light rounded-3">
                    <div class="small text-muted mb-0.5"><i class="fa-solid fa-file-arrow-down me-1 text-secondary"></i>ফাইল</div>
                    ${fileUrl ? `<a href="${fileUrl}" target="_blank" rel="noopener" class="btn btn-xs btn-primary rounded-pill px-2.5 py-0.5 small fw-semibold"><i class="fa-solid fa-download me-1"></i> ডাউনলোড</a>` : '<span class="text-muted small">ফাইল নেই</span>'}
                </div>
            </div>
        </div>
        ${excerpt ? `
        <div class="p-3 bg-light rounded-3 border">
            <div class="small fw-bold text-dark mb-1.5"><i class="fa-solid fa-align-left me-1 text-secondary"></i>সারসংক্ষেপ</div>
            <div class="small text-secondary lh-base" style="white-space: pre-line;">${excerpt}</div>
        </div>` : ''}
    `;

    footerEl.innerHTML = `
        <div class="d-flex align-items-center justify-content-between w-100 flex-wrap gap-2">
            <button type="button" class="btn btn-sm btn-secondary rounded-pill px-3" data-bs-dismiss="modal">বন্ধ করুন</button>
            <div class="d-flex align-items-center gap-2">
                <button type="button" class="btn btn-sm btn-outline-warning text-dark rounded-pill px-3" onclick="bootstrap.Modal.getInstance(document.getElementById('pendingItemPreviewModal'))?.hide(); promptRejectReason('submission', ${id}, window.dashPreviewTitle)">
                    <i class="fa-solid fa-ban me-1"></i> বাতিল
                </button>
                <button type="button" class="btn btn-sm btn-success rounded-pill px-4 fw-bold shadow-xs" onclick="bootstrap.Modal.getInstance(document.getElementById('pendingItemPreviewModal'))?.hide(); executeDashboardQuickAction('submission', ${id}, 'approve', '', this)">
                    অনুমোদন
                </button>
            </div>
        </div>
    `;

    bootstrap.Modal.getOrCreateInstance(modalEl).show();
}

function reloadPendingData() {
    const refreshBtns = document.querySelectorAll('button[onclick="reloadPendingData()"]');
    refreshBtns.forEach(btn => {
        const icon = btn.querySelector('i');
        if (icon) icon.classList.add('fa-spin');
    });

    fetch(window.dashboardData.dashboardPendingData)
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                showDashboardToast('তালিকা হালনাগাদ হয়েছে।', 'info');
                if (data.alerts) {
                    updateDashboardAlertCounts(data.alerts);
                }
                if (data.orders_html != null && window.DashOrders) {
                    window.DashOrders.fill(data.orders_html);
                }
            } else {
                showDashboardToast('তালিকা আনা যায়নি।', 'danger');
            }
        })
        .catch(err => {
            console.error('Failed to reload pending data', err);
            showDashboardToast('সার্ভারে পৌঁছানো যায়নি।', 'danger');
        })
        .finally(() => {
            refreshBtns.forEach(btn => {
                const icon = btn.querySelector('i');
                if (icon) icon.classList.remove('fa-spin');
            });
        });
}

async function toggleVerificationSetting(type, isChecked, toggleEl) {
    if (!isChecked && !await dashConfirm(type === 'phone' ? 'মোবাইল OTP যাচাই বন্ধ করবেন?' : 'ইমেইল যাচাই বন্ধ করবেন?',
            'সারা সাইটে যাচাই ছাড়াই নতুন অ্যাকাউন্ট খোলা যাবে। ভুয়া অ্যাকাউন্টের ঝুঁকি বাড়ে।', 'হ্যাঁ, বন্ধ করুন', true)) {
        if (toggleEl) toggleEl.checked = true;
        return;
    }
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const badge = document.getElementById(`${type}VerBadge`);
    const icon = document.getElementById(`${type}VerIcon`);

    if (toggleEl) toggleEl.disabled = true;

    fetch(window.dashboardData.settingsToggleVerification, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': csrfToken
        },
        body: JSON.stringify({
            type: type,
            status: isChecked,
            confirmed: true
        })
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            showDashboardToast(data.message, isChecked ? 'success' : 'warning');
            if (badge) {
                badge.className = `badge ${isChecked ? 'bg-success' : 'bg-danger'} rounded-pill font-monospace`;
                badge.textContent = isChecked ? 'চালু' : 'বন্ধ';
            }
            if (icon) {
                icon.className = `fa-solid ${type === 'phone' ? 'fa-mobile-screen' : 'fa-envelope'} ${isChecked ? 'text-success' : 'text-danger'}`;
            }
        } else {
            showDashboardToast(data.message || 'সেটিং বদলানো যায়নি।', 'danger');
            if (toggleEl) toggleEl.checked = !isChecked;
        }
    })
    .catch(err => {
        console.error(err);
        showDashboardToast('সেটিং বদলানো যায়নি।', 'danger');
        if (toggleEl) toggleEl.checked = !isChecked;
    })
    .finally(() => {
        if (toggleEl) toggleEl.disabled = false;
    });
}

// Non-blocking background SMS balance fetcher (runs after window load so page spinner stops immediately)
window.addEventListener('load', function() {
    setTimeout(function() {
        const smsBadge = document.getElementById('admDashboardSmsBalanceBadge');
        if (smsBadge && (!smsBadge.textContent || smsBadge.textContent.trim() === '')) {
            if (!window.dashboardData.maySeeSms) return;
            fetch(window.dashboardData.smsBalance)
                .then(res => res.json())
                .then(data => {
                    if (data && data.balance !== null && data.balance !== undefined && !isNaN(data.balance)) {
                        smsBadge.textContent = bnNum(Number(data.balance).toLocaleString());
                        smsBadge.style.display = 'inline-block';
                    }
                })
                .catch(() => {});
        }
    }, 300);
});
