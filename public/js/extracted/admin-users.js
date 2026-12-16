const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

// 1. Toast Notification Utility
function showUserToast(message, type = 'success') {
    const toastEl = document.getElementById('liveUserToast');
    const toastMsgEl = document.getElementById('userToastMessage');
    const iconClass = type === 'success' ? 'fa-circle-check text-success' : 'fa-circle-exclamation text-danger';
    
    toastMsgEl.innerHTML = `<i class="fa-solid ${iconClass} fs-5"></i> <span>${message}</span>`;
    const toast = new bootstrap.Toast(toastEl, { delay: 3500 });
    toast.show();
}

// 2. Clipboard Copy Helper
function copyText(text, message = 'Copied!') {
    navigator.clipboard.writeText(text).then(() => {
        showUserToast(message, 'success');
    }).catch(() => {
        showUserToast('Copy failed!', 'error');
    });
}

// 3. Live Client-Side Quick Filter Debounce
let userSearchTimeout;
const liveSearchInput = document.getElementById('userLiveSearchInput');
if (liveSearchInput) {
    liveSearchInput.addEventListener('input', function() {
        clearTimeout(userSearchTimeout);
        const query = this.value.trim().toLowerCase();
        
        // Instant client-side DOM filter on table rows
        const rows = document.querySelectorAll('.user-row-item');
        rows.forEach(row => {
            const dataText = row.getAttribute('data-user-text') || '';
            if (!query || dataText.includes(query)) {
                row.style.display = '';
            } else {
                row.style.display = 'none';
            }
        });

        // Submit form after debounce
        userSearchTimeout = setTimeout(() => {
            document.getElementById('usersFilterForm').submit();
        }, 650);
    });
}

// 4. Instant AJAX User Status Toggle
async function toggleUserStatusAjax(id, checkbox) {
    const isChecked = checkbox.checked;
    try {
        const res = await fetch(`/admin/users/${id}/toggle-status`, {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken,
                'Content-Type': 'application/json'
            }
        });
        const data = await res.json();
        if (data.success) {
            showUserToast(data.message || 'Status updated successfully!');
        } else {
            checkbox.checked = !isChecked;
            showUserToast('Failed to update status!', 'error');
        }
    } catch (err) {
        checkbox.checked = !isChecked;
        showUserToast('Server error!', 'error');
    }
}

// 5. Instant 1-Click Approve User Registration
async function approveUserAjax(id, name) {
    if (!confirm(`Are you sure you want to approve registration for "${name}"?`)) return;

    try {
        const res = await fetch(`/admin/users/${id}/approve`, {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken,
                'Content-Type': 'application/json'
            }
        });
        const data = await res.json();
        if (data.success) {
            showUserToast(data.message || 'User approved successfully!');
            const cell = document.getElementById(`approvalCell-${id}`);
            if (cell) {
                cell.innerHTML = `
                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2.5 py-1">
                        <i class="fa-solid fa-circle-check me-1"></i> Approved
                    </span>`;
            }
            const switchEl = document.getElementById(`userStatus-${id}`);
            if (switchEl) switchEl.checked = true;
        } else {
            showUserToast('Approval failed!', 'error');
        }
    } catch (err) {
        showUserToast('Server error!', 'error');
    }
}

// 6. Reject User Registration Modal Handler
function rejectUserModal(id, name) {
    document.getElementById('rejectUserId').value = id;
    document.getElementById('rejectUserNameTitle').textContent = name;
    document.getElementById('rejectUserReason').value = '';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('rejectUserModal')).show();
}

async function submitRejectUser(e) {
    e.preventDefault();
    const id = document.getElementById('rejectUserId').value;
    const reason = document.getElementById('rejectUserReason').value;
    const btn = document.getElementById('btnSubmitReject');
    btn.disabled = true;

    try {
        const res = await fetch(`/admin/users/${id}/reject`, {
            method: 'POST',
            body: JSON.stringify({ reason }),
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken,
                'Content-Type': 'application/json'
            }
        });
        const data = await res.json();
        if (data.success) {
            showUserToast(data.message || 'Registration rejected!');
            bootstrap.Modal.getInstance(document.getElementById('rejectUserModal')).hide();
            const cell = document.getElementById(`approvalCell-${id}`);
            if (cell) {
                cell.innerHTML = `
                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-2 py-0.5">
                        <i class="fa-solid fa-circle-xmark me-1"></i> Rejected
                    </span>`;
            }
        } else {
            showUserToast('Rejection failed!', 'error');
        }
    } catch (err) {
        showUserToast('Server error!', 'error');
    } finally {
        btn.disabled = false;
    }
}

// 7. Quick Password Reset Modal
function openQuickPasswordResetModal(userId, userName, identity, role) {
    document.getElementById('qResetUserId').value = userId;
    document.getElementById('qResetUserName').value = userName + ` (#${userId})`;
    document.getElementById('qResetSuccessBox').classList.add('d-none');
    document.getElementById('qBtnWhatsappShare').classList.add('d-none');
    generateNewStrongPass();
    bootstrap.Modal.getOrCreateInstance(document.getElementById('quickPasswordResetModal')).show();
}

function generateNewStrongPass() {
    const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
    let pass = 'Idea@';
    for (let i = 0; i < 4; i++) {
        pass += chars.charAt(Math.floor(Math.random() * chars.length));
    }
    document.getElementById('qResetNewPass').value = pass;
}

async function submitQuickPasswordReset(e) {
    e.preventDefault();
    const id = document.getElementById('qResetUserId').value;
    const pass = document.getElementById('qResetNewPass').value;
    const btn = document.getElementById('btnSubmitQReset');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving...';

    try {
        const res = await fetch(`/admin/users/${id}/quick-password-reset`, {
            method: 'POST',
            body: JSON.stringify({ password: pass }),
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken,
                'Content-Type': 'application/json'
            }
        });
        const data = await res.json();
        if (data.success) {
            showUserToast(data.message || 'Password reset successfully!');
            document.getElementById('qResLoginId').textContent = data.login_identity;
            document.getElementById('qResPassword').textContent = data.new_password;
            document.getElementById('qResetSuccessBox').classList.remove('d-none');

            if (data.whatsapp_url) {
                const waBtn = document.getElementById('qBtnWhatsappShare');
                waBtn.href = data.whatsapp_url;
                waBtn.classList.remove('d-none');
            }
        } else {
            showUserToast(data.message || 'Password reset failed!', 'error');
        }
    } catch (err) {
        showUserToast('Server error!', 'error');
    } finally {
        btn.disabled = false;
        btn.innerHTML = '<i class="fa-solid fa-key me-1"></i> Save';
    }
}

function copyLoginCredentials() {
    const id = document.getElementById('qResLoginId').textContent;
    const pass = document.getElementById('qResPassword').textContent;
    const text = `ideaabd Login Credentials:\nUser ID: ${id}\nPassword: ${pass}\nLogin URL: ${window.__USERS_CFG__?.loginUrl || "/login"}`;
    copyText(text, 'Credentials copied to clipboard!');
}

// 8. Universal Role Assignment Modal
function handleRoleSelectChange(selectEl) {
    const opt = selectEl.options[selectEl.selectedIndex];
    const customId = opt ? opt.getAttribute('data-custom-id') : '';
    const customInput = document.getElementById('assignCustomRoleId');
    if (customInput) customInput.value = customId || '';
}

function openAssignRoleModal(userId, userName, currentRole, customRoleId, regStatus, isActive) {
    const form = document.getElementById('assignRoleForm');
    if (form) {
        form.action = `/admin/users/${userId}/assign-role`;
    }

    const nameEl = document.getElementById('assignModalUserName');
    if (nameEl) nameEl.textContent = userName + ` (#${userId})`;

    const curRoleEl = document.getElementById('assignModalCurrentRole');
    if (curRoleEl) curRoleEl.textContent = 'Current Role: ' + currentRole;

    const roleSelect = document.getElementById('assignRoleSelect');
    if (roleSelect) {
        roleSelect.value = currentRole;
        handleRoleSelectChange(roleSelect);
    }

    const regStatusSelect = document.getElementById('assignRegStatus');
    if (regStatusSelect) {
        regStatusSelect.value = regStatus || 'approved';
    }

    const isActiveSelect = document.getElementById('assignIsActive');
    if (isActiveSelect) {
        isActiveSelect.value = isActive ? '1' : '0';
    }

    const modalEl = document.getElementById('assignRoleModal');
    if (modalEl) {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
}