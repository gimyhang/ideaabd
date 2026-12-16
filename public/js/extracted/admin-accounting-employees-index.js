function onEmploymentTypeChanged(prefix, empType) {
    const rateTypeSelect = document.getElementById(`${prefix === 'add' ? 'add_emp_rate_type' : 'edit_rate_type'}`);
    const unitInput = document.getElementById(`${prefix === 'add' ? 'add_emp_unit' : 'edit_unit'}`);
    const scheduleSelect = document.getElementById(`${prefix === 'add' ? 'add_emp_schedule' : 'edit_schedule'}`);

    if (empType === 'contract_piece') {
        if (rateTypeSelect) rateTypeSelect.value = 'per_book';
        if (unitInput) unitInput.value = 'Book Binding';
        if (scheduleSelect) scheduleSelect.value = 'per_job';
    } else if (empType === 'daily') {
        if (rateTypeSelect) rateTypeSelect.value = 'daily';
        if (unitInput) unitInput.value = 'Day';
        if (scheduleSelect) scheduleSelect.value = 'daily';
    } else if (empType === 'weekly') {
        if (rateTypeSelect) rateTypeSelect.value = 'weekly';
        if (unitInput) unitInput.value = 'Week';
        if (scheduleSelect) scheduleSelect.value = 'weekly';
    } else if (empType === 'contract_project') {
        if (rateTypeSelect) rateTypeSelect.value = 'project_fixed';
        if (unitInput) unitInput.value = 'Project';
        if (scheduleSelect) scheduleSelect.value = 'per_job';
    } else { // monthly
        if (rateTypeSelect) rateTypeSelect.value = 'monthly';
        if (unitInput) unitInput.value = 'Month';
        if (scheduleSelect) scheduleSelect.value = 'monthly';
    }
    onRateTypeChanged(prefix, rateTypeSelect ? rateTypeSelect.value : 'monthly');
}

function onRateTypeChanged(prefix, rateType) {
    const labelEl = document.getElementById(`${prefix}_rate_label`);
    const hintEl = document.getElementById(`${prefix}_rate_hint`);
    const unitInput = document.getElementById(`${prefix === 'add' ? 'add_emp_unit' : 'edit_unit'}`);

    if (rateType === 'per_book') {
        if (labelEl) labelEl.textContent = 'Per Book Binding Rate (৳ / Book) *';
        if (hintEl) hintEl.textContent = 'per book binding';
        if (unitInput && !unitInput.value) unitInput.value = 'Book';
    } else if (rateType === 'per_forma') {
        if (labelEl) labelEl.textContent = 'Per Forma Binding Rate (৳ / Forma) *';
        if (hintEl) hintEl.textContent = 'per forma';
        if (unitInput) unitInput.value = 'Forma';
    } else if (rateType === 'per_thousand') {
        if (labelEl) labelEl.textContent = 'Per 1,000 Sheets Rate (৳ / 1000) *';
        if (hintEl) hintEl.textContent = 'per 1000 sheets';
        if (unitInput) unitInput.value = '1000 Sheets';
    } else if (rateType === 'per_page') {
        if (labelEl) labelEl.textContent = 'Per Page Rate (৳ / Page) *';
        if (hintEl) hintEl.textContent = 'per page';
        if (unitInput) unitInput.value = 'Page';
    } else if (rateType === 'daily') {
        if (labelEl) labelEl.textContent = 'Daily Wage Rate (৳ / Day) *';
        if (hintEl) hintEl.textContent = 'daily wage';
        if (unitInput) unitInput.value = 'Day';
    } else if (rateType === 'weekly') {
        if (labelEl) labelEl.textContent = 'Weekly Wage Rate (৳ / Week) *';
        if (hintEl) hintEl.textContent = 'weekly wage';
        if (unitInput) unitInput.value = 'Week';
    } else if (rateType === 'project_fixed') {
        if (labelEl) labelEl.textContent = 'Project Fixed Fee (৳ / Project) *';
        if (hintEl) hintEl.textContent = 'Total fixed contract amount';
        if (unitInput) unitInput.value = 'Project';
    } else {
        if (labelEl) labelEl.textContent = 'Monthly Fixed Salary (৳ / Month) *';
        if (hintEl) hintEl.textContent = 'Fixed basic monthly salary';
        if (unitInput) unitInput.value = 'Month';
    }
}

function applyEmployeePreset(prefix, jsonStr) {
    if (!jsonStr) return;
    try {
        const item = JSON.parse(jsonStr);
        if (item.desig) document.getElementById(`${prefix === 'add' ? 'add_emp_designation' : 'edit_designation'}`).value = item.desig;
        if (item.dept) document.getElementById(`${prefix === 'add' ? 'add_emp_department' : 'edit_department'}`).value = item.dept;
        if (item.skill) document.getElementById(`${prefix === 'add' ? 'add_emp_skill' : 'edit_skill'}`).value = item.skill;
        if (item.type) {
            document.getElementById(`${prefix === 'add' ? 'add_emp_type' : 'edit_type'}`).value = item.type;
        }
        if (item.rate_type) {
            document.getElementById(`${prefix === 'add' ? 'add_emp_rate_type' : 'edit_rate_type'}`).value = item.rate_type;
        }
        if (item.unit) {
            document.getElementById(`${prefix === 'add' ? 'add_emp_unit' : 'edit_unit'}`).value = item.unit;
        }
        if (item.rate !== undefined) {
            document.getElementById(`${prefix === 'add' ? 'add_emp_basic_salary' : 'edit_basic_salary'}`).value = item.rate;
        }
        if (item.schedule) {
            document.getElementById(`${prefix === 'add' ? 'add_emp_schedule' : 'edit_schedule'}`).value = item.schedule;
        }
        onRateTypeChanged(prefix, item.rate_type);
    } catch(e) {
        console.error('Error loading preset', e);
    }
}

function openEditEmployeeModal(emp) {
    document.getElementById('edit_name').value = emp.name || '';
    document.getElementById('edit_designation').value = emp.designation || '';
    document.getElementById('edit_department').value = emp.department || '';
    document.getElementById('edit_skill').value = emp.skill_category || '';
    document.getElementById('edit_type').value = emp.employment_type || 'monthly';
    document.getElementById('edit_rate_type').value = emp.salary_rate_type || 'monthly';
    document.getElementById('edit_basic_salary').value = emp.basic_salary || '';
    document.getElementById('edit_unit').value = emp.rate_unit_name || (emp.salary_rate_type === 'per_book' ? 'Book' : 'Month');
    document.getElementById('edit_schedule').value = emp.payment_schedule || 'monthly';
    document.getElementById('edit_phone').value = emp.phone || '';
    document.getElementById('edit_email').value = emp.email || '';
    document.getElementById('edit_joining_date').value = emp.joining_date ? emp.joining_date.substring(0, 10) : '';
    document.getElementById('edit_status').value = emp.status || 'active';
    document.getElementById('edit_nid').value = emp.nid_passport || '';
    document.getElementById('edit_emergency').value = emp.emergency_contact || '';
    document.getElementById('edit_address').value = emp.address || '';
    document.getElementById('edit_notes').value = emp.notes || '';

    onRateTypeChanged('edit', emp.salary_rate_type || 'monthly');

    document.getElementById('editEmployeeForm').action = `${window.__EMP_CFG__.baseUrl}/${emp.id}`;

    const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('editEmployeeModal'));
    modal.show();
}

// Quick Toggle Staff Status via AJAX
function quickToggleStaffStatus(employeeId, newStatus) {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    const cell = document.getElementById(`staff-status-cell-${employeeId}`);
    
    fetch(window.__EMP_CFG__.quickStatusUrl, {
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
                    statusLabel = '<span class="text-success"><i class="fa-solid fa-circle-check me-1"></i>Active</span>';
                } else if (newStatus === 'on_leave') {
                    statusLabel = '<span class="text-warning"><i class="fa-solid fa-clock me-1"></i>On Leave</span>';
                } else {
                    statusLabel = '<span class="text-secondary"><i class="fa-solid fa-circle-xmark me-1"></i>Inactive</span>';
                }
                const btn = cell.querySelector(`.status-toggle-btn-${employeeId}`);
                if (btn) btn.innerHTML = statusLabel;
            }
            if (typeof Swal !== 'undefined') {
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
            <p class="small text-muted mt-2">Loading profile details...</p>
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
            const earned = Number(data.total_earned || 0).toLocaleString('en-US', {minimumFractionDigits: 2});
            const paid = Number(data.total_paid || 0).toLocaleString('en-US', {minimumFractionDigits: 2});
            const due = Number(data.balance_due || 0).toLocaleString('en-US', {minimumFractionDigits: 2});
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
                            <span class="text-muted d-block" style="font-size: 11px;">Department</span>
                            <strong class="text-dark">${emp.department}</strong>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="p-2.5 bg-light rounded-3 border">
                            <span class="text-muted d-block" style="font-size: 11px;">Employment Nature</span>
                            <strong class="text-dark">${(emp.employment_type || 'monthly').toUpperCase()}</strong>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="p-2.5 bg-light rounded-3 border">
                            <span class="text-muted d-block" style="font-size: 11px;">Salary / Rate Scale</span>
                            <strong class="text-primary font-monospace">${data.formatted_rate}</strong>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="p-2.5 bg-light rounded-3 border">
                            <span class="text-muted d-block" style="font-size: 11px;">Payment Schedule</span>
                            <strong class="text-dark">${(emp.payment_schedule || 'monthly').toUpperCase()}</strong>
                        </div>
                    </div>
                </div>

                <div class="p-3 rounded-3 border mb-3" style="background: linear-gradient(135deg, #f8fafc 0%, #ffffff 100%);">
                    <div class="row g-2 text-center small font-monospace">
                        <div class="col-4">
                            <span class="text-muted d-block" style="font-size: 10.5px;">Total Earned</span>
                            <strong class="text-dark">৳${earned}</strong>
                        </div>
                        <div class="col-4 border-start">
                            <span class="text-muted d-block" style="font-size: 10.5px;">Total Paid</span>
                            <strong class="text-success">৳${paid}</strong>
                        </div>
                        <div class="col-4 border-start">
                            <span class="text-muted d-block" style="font-size: 10.5px;">Balance Due</span>
                            <strong class="text-danger">৳${due}</strong>
                        </div>
                    </div>
                </div>

                <div class="small">
                    <div class="d-flex justify-content-between py-1 border-bottom">
                        <span class="text-muted"><i class="fa-solid fa-phone me-1.5 text-success"></i>Phone:</span>
                        <span class="fw-semibold font-monospace text-dark">${emp.phone || '—'}</span>
                    </div>
                    <div class="d-flex justify-content-between py-1 border-bottom">
                        <span class="text-muted"><i class="fa-solid fa-envelope me-1.5 text-primary"></i>Email:</span>
                        <span class="fw-semibold text-dark">${emp.email || '—'}</span>
                    </div>
                    <div class="d-flex justify-content-between py-1">
                        <span class="text-muted"><i class="fa-solid fa-calendar-check me-1.5 text-info"></i>Joining Date:</span>
                        <span class="fw-semibold text-dark">${emp.joining_date ? new Date(emp.joining_date).toLocaleDateString('en-GB') : '—'}</span>
                    </div>
                </div>
            `;
        }
    })
    .catch(err => {
        bodyEl.innerHTML = `<div class="alert alert-danger mb-0">Failed to load staff details.</div>`;
    });
}