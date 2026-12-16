let blogCropper = null;
const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

function switchToBannerTab() {
    const tabBtn = document.getElementById('tab-banner-btn');
    if (tabBtn) {
        bootstrap.Tab.getOrCreateInstance(tabBtn).show();
    }
}

// Live Banner Cropper Logic
function initBannerCropper(input) {
    if (input.files && input.files[0]) {
        const file = input.files[0];
        const reader = new FileReader();
        reader.onload = function(e) {
            const imageEl = document.getElementById('bannerCropperImageEl');
            imageEl.src = e.target.result;

            const cropModalEl = document.getElementById('bannerCropperModal');
            const cropModal = bootstrap.Modal.getOrCreateInstance(cropModalEl);
            cropModal.show();

            cropModalEl.addEventListener('shown.bs.modal', function onShown() {
                if (blogCropper) {
                    blogCropper.destroy();
                }
                blogCropper = new Cropper(imageEl, {
                    aspectRatio: 16 / 9,
                    viewMode: 2,
                    dragMode: 'move',
                    autoCropArea: 1,
                    restore: false,
                    guides: true,
                    center: true,
                    highlight: false,
                    cropBoxMovable: true,
                    cropBoxResizable: true,
                    toggleDragModeOnDblclick: false,
                });
                cropModalEl.removeEventListener('shown.bs.modal', onShown);
            });
        };
        reader.readAsDataURL(file);
    }
}

function applyBannerCrop() {
    if (!blogCropper) return;
    const canvas = blogCropper.getCroppedCanvas({
        width: 1200,
        height: 630,
        imageSmoothingEnabled: true,
        imageSmoothingQuality: 'high',
    });

    const croppedBase64 = canvas.toDataURL('image/jpeg', 0.92);
    document.getElementById('modalBannerCropped').value = croppedBase64;
    
    // Update live previews
    const modalPrev = document.getElementById('modalBannerPreview');
    if (modalPrev) modalPrev.src = croppedBase64;
    
    const heroThumb = document.getElementById('heroBannerThumb');
    if (heroThumb) heroThumb.src = croppedBase64;

    const cropModalEl = document.getElementById('bannerCropperModal');
    bootstrap.Modal.getInstance(cropModalEl)?.hide();
}

// AJAX Toggle Post Featured Star
function toggleFeatured(postId) {
    const starBtn = document.getElementById('starBtn' + postId);
    starBtn.disabled = true;

    fetch(`/admin/blog/${postId}/toggle-featured`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': csrfToken
        }
    })
    .then(res => res.json())
    .then(data => {
        starBtn.disabled = false;
        if (data.success) {
            if (data.is_featured) {
                starBtn.classList.add('active');
                starBtn.title = 'Featured post (Click to unfeature)';
            } else {
                starBtn.classList.remove('active');
                starBtn.title = 'Standard post (Click to feature)';
            }
        }
    })
    .catch(() => {
        starBtn.disabled = false;
        (window.adminNotice || alert)('Server error occurred.');
    });
}

// Open Blog Reject Modal
function openBlogRejectModal(postId, title) {
    document.getElementById('rejectBlogPostId').value = postId;
    document.getElementById('rejectBlogPostTitle').textContent = title;
    document.getElementById('rejectBlogPostReason').value = '';
    const modalEl = document.getElementById('rejectBlogModal');
    if (modalEl) {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
}

// Submit Blog Rejection via AJAX
async function ajaxRejectBlogPostSubmit() {
    const postId = document.getElementById('rejectBlogPostId').value;
    const reason = document.getElementById('rejectBlogPostReason').value.trim();
    if (!reason) {
        (window.adminNotice || alert)('অনুগ্রহ করে বাতিলের সুনির্দিষ্ট কারণ লিখুন।');
        return;
    }

    const btn = document.getElementById('confirmRejectBlogBtn');
    const origHtml = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = `<i class="fa-solid fa-spinner fa-spin me-1"></i> প্রক্রিয়াকরণ হচ্ছে...`;

    try {
        await updatePostStatus(postId, 'rejected', null, reason);
        const modalEl = document.getElementById('rejectBlogModal');
        if (modalEl) {
            bootstrap.Modal.getInstance(modalEl)?.hide();
        }
    } finally {
        btn.disabled = false;
        btn.innerHTML = origHtml;
    }
}

// Open Blog Post Preview Modal
function openBlogPostPreviewModal(postId) {
    const modalEl = document.getElementById('blogPostPreviewModal');
    if (!modalEl) return;

    // Reset Modal UI
    document.getElementById('previewModalCategory').textContent = 'Loading...';
    document.getElementById('previewModalCategory').className = 'badge bg-secondary rounded-pill px-2.5 py-1';
    document.getElementById('previewModalStatus').textContent = '...';
    document.getElementById('previewModalStatus').className = 'badge bg-secondary rounded-pill px-2.5 py-1';
    document.getElementById('previewModalId').textContent = `ID: #${postId}`;
    document.getElementById('previewModalReadTime').innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Loading...';
    
    document.getElementById('previewModalBody').innerHTML = `
        <div class="text-center py-5">
            <div class="spinner-border text-primary" role="status"></div>
            <div class="small text-muted mt-2">লেখা ও প্রিভিউ লোড হচ্ছে...</div>
        </div>
    `;
    document.getElementById('previewModalLeftActions').innerHTML = '';
    document.getElementById('previewModalRightActions').innerHTML = '';

    const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    modal.show();

    fetch(`/admin/blog/${postId}/details`, {
        headers: {
            'Accept': 'application/json',
            'X-CSRF-TOKEN': csrfToken
        }
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            // 1. Header Badges
            document.getElementById('previewModalCategory').textContent = data.category || 'General';
            document.getElementById('previewModalCategory').className = 'badge bg-primary bg-opacity-25 text-white border border-primary border-opacity-25 rounded-pill px-2.5 py-1 fw-bold';
            
            const isPub = data.is_published;
            const isPen = (data.status === 'pending' || data.mod_status === 'pending');
            const isRej = (data.status === 'rejected' || data.mod_status === 'rejected');
            
            const statusEl = document.getElementById('previewModalStatus');
            if (isPub) {
                statusEl.className = 'badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2.5 py-1 fw-bold';
                statusEl.innerHTML = '<i class="fa-solid fa-circle-check me-1"></i> Published';
            } else if (isPen) {
                statusEl.className = 'badge bg-warning-subtle text-warning border border-warning-subtle rounded-pill px-2.5 py-1 fw-bold';
                statusEl.innerHTML = '<i class="fa-solid fa-clock me-1"></i> Pending';
            } else if (isRej) {
                statusEl.className = 'badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-2.5 py-1 fw-bold';
                statusEl.innerHTML = '<i class="fa-solid fa-circle-xmark me-1"></i> Rejected';
            } else {
                statusEl.className = 'badge bg-secondary-subtle text-secondary border border-secondary-subtle rounded-pill px-2.5 py-1 fw-bold';
                statusEl.innerHTML = '<i class="fa-solid fa-file-pen me-1"></i> Draft';
            }

            document.getElementById('previewModalReadTime').innerHTML = `<i class="fa-solid fa-book-open me-1 text-warning"></i> ${data.read_time}`;

            // 2. Cover image markup
            let coverMarkup = '';
            if (data.cover_url) {
                coverMarkup = `
                    <div class="mb-4 text-center">
                        <div class="rounded-4 overflow-hidden shadow-sm border mx-auto d-inline-block position-relative" style="max-width: 760px; width: 100%; aspect-ratio: 16/9; background: #0f172a;">
                            <img src="${data.cover_url}" alt="${data.title}" class="w-100 h-100 object-fit-cover">
                        </div>
                    </div>
                `;
            }

            // 3. Author Info Bar
            let authorContact = '';
            if (data.author_phone) {
                const cleanPhone = data.author_phone.replace(/[^0-9]/g, '');
                authorContact += `
                    <a href="https://wa.me/88${cleanPhone}" target="_blank" class="btn btn-xs btn-outline-success rounded-pill px-2.5 py-1 shadow-xs" style="font-size: 11px;">
                        <i class="fab fa-whatsapp me-1"></i>${data.author_phone}
                    </a>
                `;
            }
            if (data.author_email) {
                authorContact += `
                    <a href="mailto:${data.author_email}" class="btn btn-xs btn-outline-secondary rounded-pill px-2.5 py-1 shadow-xs" style="font-size: 11px;">
                        <i class="fa-solid fa-envelope me-1"></i>${data.author_email}
                    </a>
                `;
            }

            let avatarMarkup = '';
            if (data.author_avatar) {
                avatarMarkup = `<img src="${data.author_avatar}" class="w-100 h-100 object-fit-cover rounded-circle">`;
            } else {
                avatarMarkup = `<div class="w-100 h-100 rounded-circle bg-primary bg-opacity-10 text-primary d-flex align-items-center justify-content-center fw-bold fs-6">${(data.author_name || 'আই').substring(0, 1)}</div>`;
            }

            // 4. Tags
            let tagsMarkup = '';
            if (Array.isArray(data.tags) && data.tags.length > 0) {
                tagsMarkup = `
                    <div class="d-flex align-items-center gap-1.5 flex-wrap mt-4 pt-3 border-top">
                        <span class="text-muted small fw-semibold me-1"><i class="fa-solid fa-tags me-1 text-primary"></i>Tags:</span>
                        ${data.tags.map(t => `<span class="badge bg-light text-dark border rounded-pill px-2.5 py-1 small">${t}</span>`).join('')}
                    </div>
                `;
            }

            // 5. Excerpt blockquote
            let excerptMarkup = '';
            if (data.excerpt) {
                excerptMarkup = `
                    <div class="p-3.5 bg-light border-start border-4 border-primary rounded-end-3 mb-4 shadow-xs">
                        <div class="text-primary small fw-bold mb-1 text-uppercase" style="font-size: 11px; letter-spacing: 0.04em;">সারসংক্ষেপ (Excerpt):</div>
                        <p class="mb-0 text-dark" style="line-height: 1.6; font-size: 0.95rem; font-style: italic;">${data.excerpt}</p>
                    </div>
                `;
            }

            // 6. Alerts (Rejection / Edit Request)
            let alertsMarkup = '';
            if (data.status === 'rejected' && data.rejection_reason) {
                alertsMarkup += `
                    <div class="alert alert-danger rounded-3 shadow-xs mb-4">
                        <i class="fa-solid fa-triangle-exclamation me-1.5"></i>
                        <strong>বাতিলের কারণ:</strong> ${data.rejection_reason}
                    </div>
                `;
            }
            if (data.has_edit_request) {
                alertsMarkup += `
                    <div class="alert alert-warning rounded-3 shadow-xs mb-4 d-flex align-items-center justify-content-between flex-wrap gap-2">
                        <div>
                            <i class="fa-solid fa-code-compare text-warning-emphasis me-1.5"></i>
                            <strong>লেখকের সংশোধিত কারেকশন আবেদন পেন্ডিং রয়েছে!</strong>
                        </div>
                        <button type="button" class="btn btn-warning btn-sm rounded-pill px-3 fw-bold text-dark shadow-xs" onclick="bootstrap.Modal.getInstance(document.getElementById('blogPostPreviewModal'))?.hide(); openBlogEditRequestModal(${data.id});">
                            কারেকশন পর্যালোচনা করুন
                        </button>
                    </div>
                `;
            }

            // Render Full Body
            document.getElementById('previewModalBody').innerHTML = `
                <div class="p-4 p-md-5 bg-white">
                    <div style="max-width: 820px; margin: 0 auto;">
                        ${alertsMarkup}
                        ${coverMarkup}

                        <!-- Article Header -->
                        <div class="mb-4 pb-3 border-bottom">
                            <div class="d-flex align-items-center gap-2 mb-2 flex-wrap">
                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-2.5 py-1">
                                    <i class="fa-solid fa-folder me-1"></i>${data.category}
                                </span>
                                <span class="text-muted small">
                                    <i class="far fa-calendar-alt me-1"></i>${data.published_at || data.created_at || '—'}
                                </span>
                                <span class="text-muted small">
                                    <i class="far fa-eye me-1"></i>${data.views_count} ভিউ
                                </span>
                            </div>

                            <h2 class="fw-bold text-dark mb-2" style="font-size: 1.85rem; line-height: 1.35; font-family: 'Kalpurush', 'Hind Siliguri', sans-serif;">
                                ${data.title}
                            </h2>

                            ${data.subtitle ? `<h5 class="text-muted fw-normal mb-3" style="line-height: 1.4;">${data.subtitle}</h5>` : ''}

                            <!-- Author Card -->
                            <div class="d-flex align-items-center justify-content-between p-3 rounded-4 bg-light border flex-wrap gap-2 mt-3">
                                <div class="d-flex align-items-center gap-2.5">
                                    <div class="rounded-circle overflow-hidden flex-shrink-0" style="width: 44px; height: 44px;">
                                        ${avatarMarkup}
                                    </div>
                                    <div>
                                        <div class="fw-bold text-dark fs-6">${data.author_name}</div>
                                        <div class="small text-muted" style="font-size: 12px;">লেখক / কন্ট্রিবিউটর</div>
                                    </div>
                                </div>
                                <div class="d-flex align-items-center gap-2 flex-wrap">
                                    ${authorContact}
                                </div>
                            </div>
                        </div>

                        ${excerptMarkup}

                        <!-- Reading Content -->
                        <div class="reading-article-prose mt-4" style="font-family: 'Kalpurush', 'Hind Siliguri', 'SolaimanLipi', sans-serif; font-size: 1.08rem; line-height: 1.75; color: #1e293b;">
                            ${data.content || '<em class="text-muted">কোনো কনটেন্ট পাওয়া যায়নি।</em>'}
                        </div>

                        ${tagsMarkup}
                    </div>
                </div>
            `;

            // Left Actions
            const safeTitle = (data.title || '').replace(/'/g, "\\'").replace(/"/g, '&quot;');
            document.getElementById('previewModalLeftActions').innerHTML = `
                <a href="${data.edit_url}" class="btn btn-outline-primary btn-sm rounded-pill px-3 shadow-xs">
                    <i class="fa-solid fa-pen-to-square me-1"></i> Edit
                </a>
                ${isPub ? `
                    <a href="${data.show_url}" target="_blank" class="btn btn-outline-info btn-sm rounded-pill px-3 shadow-xs">
                        <i class="fa-solid fa-arrow-up-right-from-square me-1"></i> Live
                    </a>
                ` : ''}
            `;

            // Right Actions with prominent Approve & Hold Buttons
            let rightButtons = '';
            if (isPub) {
                rightButtons = `
                    <button type="button" class="btn btn-outline-danger btn-sm rounded-pill px-3" onclick="bootstrap.Modal.getInstance(document.getElementById('blogPostPreviewModal'))?.hide(); openBlogRejectModal(${data.id}, '${safeTitle}');">
                        <i class="fa-solid fa-ban me-1"></i> Reject
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3" onclick="updatePostStatus(${data.id}, 'hold', this)">
                        <i class="fa-solid fa-pause me-1"></i> Hold
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3" onclick="updatePostStatus(${data.id}, 'draft', this)">
                        <i class="fa-solid fa-file-pen me-1"></i> Draft
                    </button>
                    <span class="badge bg-success-subtle text-success border border-success-subtle py-2 px-3 rounded-pill fw-bold fs-6">
                        <i class="fa-solid fa-circle-check me-1"></i> Approved
                    </span>
                `;
            } else if (data.status === 'hold' || data.mod_status === 'hold') {
                rightButtons = `
                    <button type="button" class="btn btn-outline-danger btn-sm rounded-pill px-3" onclick="bootstrap.Modal.getInstance(document.getElementById('blogPostPreviewModal'))?.hide(); openBlogRejectModal(${data.id}, '${safeTitle}');">
                        <i class="fa-solid fa-times me-1"></i> Reject
                    </button>
                    <button type="button" class="btn btn-outline-warning btn-sm rounded-pill px-3" onclick="updatePostStatus(${data.id}, 'pending', this)">
                        <i class="fa-solid fa-play me-1"></i> Unhold
                    </button>
                    <button type="button" class="btn btn-success btn-sm rounded-pill px-4 fw-bold shadow-xs btn-approve-action" onclick="ajaxApproveBlogPost(${data.id}, this)">
                        <i class="fa-solid fa-circle-check me-1.5"></i> Approve
                    </button>
                `;
            } else {
                rightButtons = `
                    <button type="button" class="btn btn-outline-danger btn-sm rounded-pill px-3 fw-semibold" onclick="bootstrap.Modal.getInstance(document.getElementById('blogPostPreviewModal'))?.hide(); openBlogRejectModal(${data.id}, '${safeTitle}');">
                        <i class="fa-solid fa-times me-1"></i> Reject
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3" onclick="updatePostStatus(${data.id}, 'hold', this)">
                        <i class="fa-solid fa-pause me-1"></i> Hold
                    </button>
                    <button type="button" class="btn btn-success btn-sm rounded-pill px-4 fw-bold shadow-xs btn-approve-action" onclick="ajaxApproveBlogPost(${data.id}, this)">
                        <i class="fa-solid fa-circle-check me-1.5"></i> Approve
                    </button>
                `;
            }
            rightButtons += `<button type="button" class="btn btn-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">Close</button>`;

            document.getElementById('previewModalRightActions').innerHTML = rightButtons;

        } else {
            document.getElementById('previewModalBody').innerHTML = `
                <div class="alert alert-danger m-4">
                    ${data.message || 'পোস্টের তথ্য লোড করতে ব্যর্থ হয়েছে।'}
                </div>
            `;
        }
    })
    .catch(err => {
        console.error(err);
        document.getElementById('previewModalBody').innerHTML = `
            <div class="alert alert-danger m-4">
                সার্ভার যোগাযোগে ত্রুটি হয়েছে। অনুগ্রহ করে আবার চেষ্টা করুন।
            </div>
        `;
    });
}

// 1-Click Approve Blog Post via AJAX
async function ajaxApproveBlogPost(postId, triggerBtn = null) {
    let origHtml = '';
    if (triggerBtn) {
        origHtml = triggerBtn.innerHTML;
        triggerBtn.disabled = true;
        triggerBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i> Approving...';
    }

    try {
        const res = await fetch(`/admin/blog/${postId}/approve`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            }
        });

        const data = await res.json();

        if (triggerBtn) {
            triggerBtn.disabled = false;
            triggerBtn.innerHTML = origHtml;
        }

        if (data.success) {
            // 1. Update Preview Modal Status & Action if modal is open
            const modalStatus = document.getElementById('previewModalStatus');
            if (modalStatus) {
                modalStatus.className = 'badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2.5 py-1 fw-bold';
                modalStatus.innerHTML = '<i class="fa-solid fa-circle-check me-1"></i> Published';
            }
            const rightActions = document.getElementById('previewModalRightActions');
            if (rightActions) {
                rightActions.innerHTML = `
                    <button type="button" class="btn btn-outline-danger btn-sm rounded-pill px-3" onclick="bootstrap.Modal.getInstance(document.getElementById('blogPostPreviewModal'))?.hide(); openBlogRejectModal(${postId}, '');">
                        <i class="fa-solid fa-ban me-1"></i> Reject
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3" onclick="updatePostStatus(${postId}, 'hold', this)">
                        <i class="fa-solid fa-pause me-1"></i> Hold
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3" onclick="updatePostStatus(${postId}, 'draft', this)">
                        <i class="fa-solid fa-file-pen me-1"></i> Draft
                    </button>
                    <span class="badge bg-success-subtle text-success border border-success-subtle py-2 px-3 rounded-pill fw-bold fs-6">
                        <i class="fa-solid fa-circle-check me-1"></i> Approved
                    </span>
                    <button type="button" class="btn btn-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">Close</button>
                `;
            }
            const leftActions = document.getElementById('previewModalLeftActions');
            if (leftActions && data.show_url) {
                leftActions.innerHTML = `
                    <a href="/admin/content/blog/${postId}/edit" class="btn btn-outline-primary btn-sm rounded-pill px-3 shadow-xs">
                        <i class="fa-solid fa-pen-to-square me-1"></i> Edit
                    </a>
                    <a href="${data.show_url}" target="_blank" class="btn btn-outline-info btn-sm rounded-pill px-3 shadow-xs">
                        <i class="fa-solid fa-arrow-up-right-from-square me-1"></i> Live
                    </a>
                `;
            }

            // 2. Update Table Select Dropdown
            const select = document.getElementById('statusSelect' + postId);
            if (select) {
                select.value = 'published';
                select.className = 'form-select form-select-sm status-select-badge bg-success-subtle text-success border-success-subtle';
            }

            // 3. Row Green Flash Animation
            const row = document.getElementById('postRow' + postId);
            if (row) {
                row.classList.remove('row-approved-flash');
                void row.offsetWidth; // Force Reflow
                row.classList.add('row-approved-flash');
            }

            // 4. Update Approve & Reject Button States in table row
            const approveBtn = document.getElementById('approveBtn' + postId);
            if (approveBtn) {
                approveBtn.className = 'adm-action-btn btn btn-outline-success shadow-xs';
                approveBtn.innerHTML = '<i class="fa-solid fa-check-double me-1"></i> Approved';
                approveBtn.title = 'Published (Click to re-approve)';
                approveBtn.disabled = false;
            }
            const rejectBtn = document.getElementById('rejectBtn' + postId);
            if (rejectBtn) {
                rejectBtn.className = 'adm-action-btn btn btn-outline-danger shadow-xs';
                rejectBtn.innerHTML = '<i class="fa-solid fa-times me-1"></i> Reject';
                rejectBtn.title = 'Reject / Request Changes';
                rejectBtn.disabled = false;
            }
            const holdBtn = document.getElementById('holdBtn' + postId);
            if (holdBtn) {
                holdBtn.className = 'adm-action-btn btn btn-outline-secondary shadow-xs';
                holdBtn.innerHTML = '<i class="fa-solid fa-pause me-1"></i> Hold';
                holdBtn.title = 'Hold / অপ্রকাশযোগ্য হিসেবে আলাদা রাখুন';
                holdBtn.onclick = function() { updatePostStatus(postId, 'hold', this); };
            }

            // 5. Update KPI Counter Badges
            updateBlogCountersLive('published');

            // 6. Show Toast
            showBlogToast('success', data.message);
        } else {
            showBlogToast('danger', data.message || 'অনুমোদন ব্যর্থ হয়েছে।');
        }
    } catch (err) {
        console.error(err);
        if (triggerBtn) {
            triggerBtn.disabled = false;
            triggerBtn.innerHTML = origHtml;
        }
        showBlogToast('danger', 'সার্ভার যোগাযোগে ত্রুটি হয়েছে।');
    }
}

// Live KPI Counters Update
function updateBlogCountersLive(newStatus) {
    const publishedStat = document.querySelector('.card.border-success h3');
    const pendingStat = document.querySelector('.card.border-warning h3');
    const holdStat = document.querySelector('.card.border-secondary h3');

    if (newStatus === 'published') {
        if (pendingStat) {
            let pVal = parseInt(pendingStat.textContent.replace(/,/g, '')) || 0;
            if (pVal > 0) pendingStat.textContent = (pVal - 1).toLocaleString();
        }
        if (publishedStat) {
            let pubVal = parseInt(publishedStat.textContent.replace(/,/g, '')) || 0;
            publishedStat.textContent = (pubVal + 1).toLocaleString();
        }
    } else if (newStatus === 'hold') {
        if (pendingStat) {
            let pVal = parseInt(pendingStat.textContent.replace(/,/g, '')) || 0;
            if (pVal > 0) pendingStat.textContent = (pVal - 1).toLocaleString();
        }
        if (holdStat) {
            let hVal = parseInt(holdStat.textContent.replace(/,/g, '')) || 0;
            holdStat.textContent = (hVal + 1).toLocaleString();
        }
    }
}

// AJAX Update Post Status with Instant Visual Feedback
async function updatePostStatus(postId, newStatus, triggerBtn = null, reason = null) {
    const select = document.getElementById('statusSelect' + postId);
    if (select) select.disabled = true;

    let originalBtnHtml = '';
    if (triggerBtn) {
        originalBtnHtml = triggerBtn.innerHTML;
        triggerBtn.disabled = true;
        triggerBtn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i>`;
    }

    try {
        const payload = { status: newStatus };
        if (reason) {
            payload.rejection_reason = reason;
        }

        const res = await fetch(`/admin/blog/${postId}/toggle-status`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify(payload)
        });

        const data = await res.json();

        if (select) select.disabled = false;
        if (triggerBtn) {
            triggerBtn.disabled = false;
            triggerBtn.innerHTML = originalBtnHtml;
        }

        if (data.success) {
            // 1. Update Select Dropdown Value & Classes
            if (select) {
                select.value = newStatus;
                select.className = 'form-select form-select-sm status-select-badge';
                if (newStatus === 'published') {
                    select.classList.add('bg-success-subtle', 'text-success', 'border-success-subtle');
                } else if (newStatus === 'hold') {
                    select.classList.add('bg-secondary-subtle', 'text-secondary', 'border-secondary-subtle');
                } else if (newStatus === 'pending') {
                    select.classList.add('bg-warning-subtle', 'text-warning', 'border-warning-subtle');
                } else if (newStatus === 'rejected') {
                    select.classList.add('bg-danger-subtle', 'text-danger', 'border-danger-subtle');
                } else {
                    select.classList.add('bg-secondary-subtle', 'text-secondary', 'border-secondary-subtle');
                }
            }

            // 2. Row Green Flash Animation
            const row = document.getElementById('postRow' + postId);
            if (row) {
                row.classList.remove('row-approved-flash');
                void row.offsetWidth; // Force Reflow
                row.classList.add('row-approved-flash');
            }

            // 3. Update Approve, Hold & Reject Button States
            const approveBtn = document.getElementById('approveBtn' + postId);
            if (approveBtn) {
                if (newStatus === 'published') {
                    approveBtn.className = 'adm-action-btn btn btn-outline-success shadow-xs';
                    approveBtn.innerHTML = '<i class="fa-solid fa-check-double me-1"></i> Approved';
                    approveBtn.title = 'Published (Click to re-approve)';
                } else {
                    approveBtn.className = 'adm-action-btn btn btn-success shadow-xs btn-approve-action text-white';
                    approveBtn.innerHTML = '<i class="fa-solid fa-circle-check me-1"></i> Approve';
                    approveBtn.title = 'Approve & Publish Immediately';
                }
                approveBtn.disabled = false;
            }

            const holdBtn = document.getElementById('holdBtn' + postId);
            if (holdBtn) {
                if (newStatus === 'hold') {
                    holdBtn.className = 'adm-action-btn btn btn-outline-warning shadow-xs';
                    holdBtn.innerHTML = '<i class="fa-solid fa-play me-1"></i> Unhold';
                    holdBtn.title = 'Held / স্থগিত (ক্লিক করে পুনরায় পেন্ডিং করুন)';
                    holdBtn.onclick = function() { updatePostStatus(postId, 'pending', this); };
                } else {
                    holdBtn.className = 'adm-action-btn btn btn-outline-secondary shadow-xs';
                    holdBtn.innerHTML = '<i class="fa-solid fa-pause me-1"></i> Hold';
                    holdBtn.title = 'Hold / অপ্রকাশযোগ্য হিসেবে আলাদা রাখুন';
                    holdBtn.onclick = function() { updatePostStatus(postId, 'hold', this); };
                }
                holdBtn.disabled = false;
            }

            const rejectBtn = document.getElementById('rejectBtn' + postId);
            if (rejectBtn) {
                if (newStatus === 'rejected') {
                    rejectBtn.className = 'adm-action-btn btn btn-outline-danger shadow-xs';
                    rejectBtn.innerHTML = '<i class="fa-solid fa-circle-xmark me-1"></i> Rejected';
                    rejectBtn.title = 'Rejected (Click to edit reason)';
                } else {
                    rejectBtn.className = 'adm-action-btn btn btn-outline-danger shadow-xs';
                    rejectBtn.innerHTML = '<i class="fa-solid fa-times me-1"></i> Reject';
                    rejectBtn.title = 'Reject / Request Changes';
                }
                rejectBtn.disabled = false;
            }

            // 4. Update preview modal if open
            const modalEl = document.getElementById('blogPostPreviewModal');
            if (modalEl && modalEl.classList.contains('show')) {
                const statusEl = document.getElementById('previewModalStatus');
                if (statusEl) {
                    if (newStatus === 'published') {
                        statusEl.className = 'badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2.5 py-1 fw-bold';
                        statusEl.innerHTML = '<i class="fa-solid fa-circle-check me-1"></i> Published';
                    } else if (newStatus === 'hold') {
                        statusEl.className = 'badge bg-secondary text-white border border-secondary rounded-pill px-2.5 py-1 fw-bold';
                        statusEl.innerHTML = '<i class="fa-solid fa-pause-circle me-1"></i> Hold';
                    } else if (newStatus === 'pending') {
                        statusEl.className = 'badge bg-warning-subtle text-warning border border-warning-subtle rounded-pill px-2.5 py-1 fw-bold';
                        statusEl.innerHTML = '<i class="fa-solid fa-clock me-1"></i> Pending';
                    } else if (newStatus === 'rejected') {
                        statusEl.className = 'badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-2.5 py-1 fw-bold';
                        statusEl.innerHTML = '<i class="fa-solid fa-circle-xmark me-1"></i> Rejected';
                    } else {
                        statusEl.className = 'badge bg-secondary-subtle text-secondary border border-secondary-subtle rounded-pill px-2.5 py-1 fw-bold';
                        statusEl.innerHTML = '<i class="fa-solid fa-file-pen me-1"></i> Draft';
                    }
                }
            }

            // 5. Update KPI stats live
            updateBlogCountersLive(newStatus);

            // 6. Floating Toast Alert
            showBlogToast(newStatus === 'published' ? 'success' : (newStatus === 'rejected' ? 'warning' : 'info'), data.message);
        } else {
            showBlogToast('danger', data.message || 'স্ট্যাটাস পরিবর্তন ব্যর্থ হয়েছে।');
        }
    } catch (err) {
        console.error(err);
        if (select) select.disabled = false;
        if (triggerBtn) {
            triggerBtn.disabled = false;
            triggerBtn.innerHTML = originalBtnHtml;
        }
        showBlogToast('danger', 'সার্ভারের সাথে যোগাযোগে ত্রুটি হয়েছে।');
    }
}

function showBlogToast(type, msg) {
    const alertDiv = document.createElement('div');
    alertDiv.className = `alert alert-${type === 'error' ? 'danger' : type} alert-dismissible fade show position-fixed top-0 end-0 m-3 shadow-lg rounded-4`;
    alertDiv.style.zIndex = '99999';
    alertDiv.style.maxWidth = '420px';
    alertDiv.innerHTML = `
        <div class="d-flex align-items-center gap-2">
            <i class="fas ${type === 'success' ? 'fa-circle-check text-success' : (type === 'warning' ? 'fa-triangle-exclamation text-warning' : 'fa-circle-xmark text-danger')} fs-5"></i>
            <div class="small fw-bold text-dark">${msg}</div>
            <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
        </div>
    `;
    document.body.appendChild(alertDiv);
    setTimeout(() => { alertDiv.remove(); }, 4000);
}

// Delete Post Action
function deletePost(postId, title) {
    SwalConfirm({
        title: 'লেখাটি ডিলিট করতে চান?',
        html: `আপনি কি নিশ্চিত যে <strong>‘${title}’</strong> পোস্টটি ডিলিট করতে চান?<br><span class="text-danger small">এটি ব্লগ ও রিডিং পেজ থেকে মুছে যাবে।</span>`,
        icon: 'warning',
        confirmButtonText: '<i class="fa-solid fa-trash-can me-1"></i> Delete',
        confirmButtonColor: '#ef4444',
        cancelButtonText: 'বাতিল'
    }).then(function(result) {
        if (result.isConfirmed) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = `/admin/blog/${postId}`;
            
            const csrfInput = document.createElement('input');
            csrfInput.type = 'hidden';
            csrfInput.name = '_token';
            csrfInput.value = csrfToken;
            form.appendChild(csrfInput);

            const methodInput = document.createElement('input');
            methodInput.type = 'hidden';
            methodInput.name = '_method';
            methodInput.value = 'DELETE';
            form.appendChild(methodInput);

            document.body.appendChild(form);
            form.submit();
        }
    });
}

// Bulk Actions Select All
function toggleSelectAll(masterCheckbox) {
    document.querySelectorAll('.row-checkbox').forEach(cb => {
        cb.checked = masterCheckbox.checked;
    });
}

function handleBulkActionSubmit(e) {
    const action = document.getElementById('bulkActionSelect').value;
    if (!action) {
        Swal.fire({ title: 'অ্যাকশন নির্বাচন করুন', text: 'অনুগ্রহ করে একটি বাল্ক অ্যাকশন বেছে নিন।', icon: 'info' });
        return false;
    }
    const checkedCount = document.querySelectorAll('.row-checkbox:checked').length;
    if (checkedCount === 0) {
        Swal.fire({ title: 'পোস্ট নির্বাচন করুন', text: 'অনুগ্রহ করে অন্তত একটি পোস্ট সিলেক্ট করুন।', icon: 'warning' });
        return false;
    }
    e.preventDefault();
    SwalConfirm({
        title: 'বাল্ক অ্যাকশন নিশ্চিতকরণ',
        text: `আপনি কি নিশ্চিত যে নির্বাচিত ${checkedCount}টি পোস্টে এই অ্যাকশন প্রয়োগ করতে চান?`,
        icon: 'question',
        confirmButtonText: '<i class="fa-solid fa-check me-1"></i> হ্যাঁ, প্রয়োগ করুন',
    }).then(function(result) {
        if (result.isConfirmed) {
            e.target.submit();
        }
    });
}

// Live Preview Controller for Blog Customizer
function updateLivePreview() {
    const font = document.getElementById('custFontFamily')?.value || 'sans-serif';
    const fontSize = document.getElementById('custFontSize')?.value || '1.08rem';
    const lineHeight = document.getElementById('custLineHeight')?.value || '1.6';
    const poetryLineHeight = document.getElementById('custPoetryLineHeight')?.value || '1.45';
    const poetryAlign = document.getElementById('custPoetryAlign')?.value || 'left';
    const paraMargin = document.getElementById('custParaMargin')?.value || '0.85rem';
    const headerGradient = document.getElementById('custHeaderGradient')?.value || '';
    const heroBadge = document.getElementById('custHeroBadge')?.value || '';
    const heroTitle = document.getElementById('custHeroTitle')?.value || '';
    const heroSubtitle = document.getElementById('custHeroSubtitle')?.value || '';
    const writeBtnText = document.getElementById('custWriteBtnText')?.value || '';
    const readingBg = document.getElementById('custReadingBg')?.value || '#ffffff';

    const prevHeaderBox = document.getElementById('prevHeaderBox');
    if (prevHeaderBox && headerGradient) prevHeaderBox.style.background = headerGradient;

    const prevBadgeText = document.getElementById('prevBadgeText');
    if (prevBadgeText) prevBadgeText.innerText = heroBadge;

    const prevHeroTitle = document.getElementById('prevHeroTitle');
    if (prevHeroTitle) prevHeroTitle.innerText = heroTitle;

    const prevHeroSubtitle = document.getElementById('prevHeroSubtitle');
    if (prevHeroSubtitle) prevHeroSubtitle.innerText = heroSubtitle;

    const prevWriteBtn = document.getElementById('prevWriteBtn');
    if (prevWriteBtn) prevWriteBtn.querySelector('span').innerText = writeBtnText;

    const prevBookSheet = document.getElementById('prevBookSheet');
    if (prevBookSheet) {
        prevBookSheet.style.backgroundColor = readingBg;
        prevBookSheet.style.fontFamily = font;
    }

    const prevArticleContent = document.getElementById('prevArticleContent');
    if (prevArticleContent) {
        prevArticleContent.style.fontSize = fontSize;
        prevArticleContent.style.lineHeight = lineHeight;
    }

    const prevPoetryVerse = document.getElementById('prevPoetryVerse');
    if (prevPoetryVerse) {
        prevPoetryVerse.style.lineHeight = poetryLineHeight;
        prevPoetryVerse.style.marginBottom = paraMargin;
        prevPoetryVerse.style.textAlign = poetryAlign;
    }

    const prevProsePara = document.getElementById('prevProsePara');
    if (prevProsePara) {
        prevProsePara.style.marginBottom = paraMargin;
    }
}

// Bulk Normalize AJAX Engine
async function runBulkNormalizeTypography() {
    const btn = document.getElementById('startBulkNormalizeBtn');
    const target = document.getElementById('bulkTargetSelect')?.value || 'all';
    const progressBox = document.getElementById('bulkProgressBox');
    const resultAlert = document.getElementById('bulkResultAlert');

    const result = await SwalConfirm({
        title: 'ফরম্যাটিং অটোমেশন',
        text: 'আপনি কি নিশ্চিত যে সকল আর্টিকেলের লাইন স্পেসিং ও অনুচ্ছেদের মার্জিন অটো-ফরম্যাট করতে চান?',
        icon: 'question',
        confirmButtonText: '<i class="fa-solid fa-check me-1"></i> Start',
    });
    if (!result.isConfirmed) return;

    btn.disabled = true;
    progressBox.classList.remove('d-none');
    resultAlert.innerHTML = '';

    fetch(window.__BLOG_CFG__.bulkNormalizeUrl, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': csrfToken
        },
        body: JSON.stringify({ target: target })
    })
    .then(res => res.json())
    .then(data => {
        progressBox.classList.add('d-none');
        btn.disabled = false;
        if (data.success) {
            resultAlert.innerHTML = `
                <div class="alert alert-success p-3 small mb-3 rounded-3">
                    <i class="fa-solid fa-circle-check fs-5 text-success me-2"></i>
                    <strong>Success!</strong> ${data.message}
                </div>`;
            setTimeout(() => {
                location.reload();
            }, 1200);
        } else {
            resultAlert.innerHTML = `
                <div class="alert alert-danger p-3 small mb-3 rounded-3">
                    <i class="fa-solid fa-triangle-exclamation me-1"></i> ${data.message || 'Error occurred'}
                </div>`;
        }
    })
    .catch(() => {
        progressBox.classList.add('d-none');
        btn.disabled = false;
        resultAlert.innerHTML = `
            <div class="alert alert-danger p-3 small mb-3 rounded-3">
                <i class="fa-solid fa-triangle-exclamation me-1"></i> Server error occurred. Please try again.
            </div>`;
    });
}

// ─────────────────────────────────────────────────────────────────────────
// Author Correction / Edit Request Review & Actions
// ─────────────────────────────────────────────────────────────────────────
let currentEditReqPostId = null;

function openBlogEditRequestModal(postId) {
    const dataEl = document.getElementById(`editReqData${postId}`);
    if (!dataEl) return;

    try {
        const item = JSON.parse(dataEl.textContent);
        currentEditReqPostId = postId;
        const req = item.req_data || {};

        document.getElementById('editReqMetaHeader').textContent = `পোস্ট আইডি: #${item.id} | লেখক: ${item.author_name} | জমার সময়: ${item.edit_requested_at || 'সাম্প্রতিক'}`;
        document.getElementById('editReqNotesDisplay').textContent = item.edit_request_notes || 'কোনো আলাদা নোট দেওয়া হয়নি।';

        // Original info
        document.getElementById('origTitleDisplay').textContent = item.title;
        document.getElementById('origSubtitleDisplay').textContent = item.subtitle || '—';
        document.getElementById('origCategoryDisplay').textContent = item.category || 'General';
        document.getElementById('origExcerptDisplay').textContent = item.excerpt || '—';
        document.getElementById('origContentDisplay').innerHTML = item.content || '<em class="text-muted">খালি</em>';

        // Revised info
        document.getElementById('revTitleDisplay').textContent = req.title || item.title;
        document.getElementById('revSubtitleDisplay').textContent = req.subtitle || '—';
        document.getElementById('revCategoryDisplay').textContent = req.category_name || item.category || 'General';
        document.getElementById('revExcerptDisplay').textContent = req.excerpt || '—';
        document.getElementById('revContentDisplay').innerHTML = req.content || '<em class="text-muted">খালি</em>';

        document.getElementById('btnModalEditManual').href = `/admin/content/blog/${postId}/edit`;

        const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('blogEditRequestModal'));
        modal.show();
    } catch (e) {
        console.error("Could not parse edit request payload:", e);
    }
}

function triggerApproveEditRequest() {
    if (!currentEditReqPostId) return;

    SwalConfirm({
        title: 'কারেকশন অনুমোদন নিশ্চিতকরণ',
        html: `আপনি কি নিশ্চিত যে সংশোধিত লেখাটি লাইভ পোস্টের সাথে রিপ্লেস করতে চান?<br><span class="text-success small">এটি লাইভ আর্টিকেলে অবিলম্বে সক্রিয় হয়ে যাবে।</span>`,
        icon: 'question',
        confirmButtonText: '<i class="fa-solid fa-circle-check me-1"></i> Approve',
        confirmButtonColor: '#16a34a'
    }).then(function(result) {
        if (result.isConfirmed) {
            const btn = document.getElementById('btnModalApproveEditReq');
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i> Working...';
            }

            fetch(`/admin/blog/${currentEditReqPostId}/approve-edit-request`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                }
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    showBlogToast('success', data.message);
                    setTimeout(() => { location.reload(); }, 1000);
                } else {
                    Swal.fire({ title: 'ত্রুটি', text: data.message || 'সমস্যা হয়েছে।', icon: 'error' });
                    if (btn) {
                        btn.disabled = false;
                        btn.innerHTML = '<i class="fa-solid fa-circle-check me-1"></i> Approve';
                    }
                }
            })
            .catch(err => {
                console.error(err);
                Swal.fire({ title: 'সার্ভার ত্রুটি', text: 'অনুরোধ সম্পন্ন করতে ব্যর্থ হয়েছে।', icon: 'error' });
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fa-solid fa-circle-check me-1"></i> Approve';
                }
            });
        }
    });
}

function triggerRejectEditRequest() {
    if (!currentEditReqPostId) return;

    Swal.fire({
        title: 'কারেকশন বাতিল করুন',
        input: 'textarea',
        inputLabel: 'বাতিল করার কারণ (ঐচ্ছিক)',
        inputPlaceholder: 'লেখকের সংশোধনী কেন গ্রহণ করা গেল না তা লিখুন...',
        showCancelButton: true,
        confirmButtonText: '<i class="fa-solid fa-ban me-1"></i> Reject',
        confirmButtonColor: '#ef4444',
        cancelButtonText: 'ফিরে যান'
    }).then(function(result) {
        if (result.isConfirmed) {
            fetch(`/admin/blog/${currentEditReqPostId}/reject-edit-request`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify({ reason: result.value || '' })
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    showBlogToast('info', data.message);
                    setTimeout(() => { location.reload(); }, 1000);
                } else {
                    Swal.fire({ title: 'ত্রুটি', text: data.message || 'সমস্যা হয়েছে।', icon: 'error' });
                }
            })
            .catch(() => {
                Swal.fire({ title: 'সার্ভার ত্রুটি', text: 'অনুরোধ সম্পন্ন করতে ব্যর্থ হয়েছে।', icon: 'error' });
            });
        }
    });
}