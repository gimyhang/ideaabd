function previewEbookCover(input) {
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            const previewImg = document.getElementById('ebookCoverPreviewImg');
            const placeholder = document.getElementById('ebookCoverPlaceholder');
            if (previewImg) {
                previewImg.src = e.target.result;
                previewImg.classList.remove('d-none');
            }
            if (placeholder) {
                placeholder.classList.add('d-none');
            }
        };
        reader.readAsDataURL(input.files[0]);
    }
}

function onEbookAuthorChange(select) {
    const authorNameInput = document.getElementById('f-author_name');
    const authorLinkIdInput = document.getElementById('f-author_link_id');
    const mockupAuthor = document.getElementById('mockupEbookAuthor');
    if (select && select.value) {
        const selectedName = select.options[select.selectedIndex]?.text?.trim() || '';
        if (authorLinkIdInput) {
            authorLinkIdInput.value = select.value;
        }
        if (authorNameInput) {
            authorNameInput.value = selectedName;
        }
        if (mockupAuthor) {
            mockupAuthor.textContent = selectedName;
        }
    } else {
        if (authorLinkIdInput) {
            authorLinkIdInput.value = '';
        }
        if (mockupAuthor) {
            mockupAuthor.textContent = authorNameInput?.value?.trim() || 'Idea Prokashon';
        }
    }
}

function updateEbookLivePreview() {
    const titleInput = document.getElementById('f-title');
    const mockupTitle = document.getElementById('mockupEbookTitle');
    if (titleInput && mockupTitle) {
        mockupTitle.textContent = titleInput.value.trim() || 'E-Book Title';
    }

    const authorSelect = document.getElementById('f-author_id');
    const authorNameInput = document.getElementById('f-author_name');
    const mockupAuthor = document.getElementById('mockupEbookAuthor');
    if (mockupAuthor) {
        const authorName = authorNameInput?.value?.trim() || (authorSelect && authorSelect.value ? authorSelect.options[authorSelect.selectedIndex]?.text?.trim() : '');
        mockupAuthor.textContent = authorName && !authorName.includes('—') ? authorName : 'Idea Prokashon';
    }
}

function calculateEbookDiscount() {
    const price = parseFloat(document.getElementById('f-price')?.value) || 0;
    const discPrice = parseFloat(document.getElementById('f-discount_price')?.value) || 0;
    const badge = document.getElementById('ebookSavingsBadge');
    const amountSpan = document.getElementById('ebookSavingsAmount');
    const percentSpan = document.getElementById('ebookSavingsPercent');

    if (badge && amountSpan && percentSpan) {
        if (price > 0 && discPrice > 0 && discPrice < price) {
            const savings = price - discPrice;
            const percent = Math.round((savings / price) * 100);
            amountSpan.textContent = savings.toFixed(2);
            percentSpan.textContent = percent;
            badge.classList.remove('d-none');
        } else {
            badge.classList.add('d-none');
        }
    }
}

function toggleEbookRoyaltyInputs(cb) {
    const group = document.getElementById('ebookRoyaltyPercentGroup');
    const pctInput = document.getElementById('f-royalty_percentage');
    if (cb && cb.checked) {
        if (pctInput) pctInput.value = '0';
        if (group) group.style.opacity = '0.5';
    } else {
        if (pctInput && (pctInput.value === '0' || !pctInput.value)) pctInput.value = '50';
        if (group) group.style.opacity = '1';
    }
}

document.addEventListener('DOMContentLoaded', function() {
    calculateEbookDiscount();
    updateEbookLivePreview();
    const royaltyFreeCb = document.getElementById('f-is_royalty_free');
    if (royaltyFreeCb) {
        toggleEbookRoyaltyInputs(royaltyFreeCb);
    }
});