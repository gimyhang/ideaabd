// View Switcher (Grid vs Table)
    function switchView(mode) {
        var gridView = document.getElementById('categoryGridView');
        var tableView = document.getElementById('categoryTableView');
        var btnGrid = document.getElementById('btnViewGrid');
        var btnTable = document.getElementById('btnViewTable');

        if (mode === 'table') {
            gridView.style.display = 'none';
            tableView.style.display = 'block';
            btnTable.classList.add('active');
            btnGrid.classList.remove('active');
            localStorage.setItem('admin_cat_view_mode', 'table');
        } else {
            gridView.style.display = 'block';
            tableView.style.display = 'none';
            btnGrid.classList.add('active');
            btnTable.classList.remove('active');
            localStorage.setItem('admin_cat_view_mode', 'grid');
        }
    }

    // Restore saved view preference
    document.addEventListener('DOMContentLoaded', function () {
        var savedMode = localStorage.getItem('admin_cat_view_mode');
        if (savedMode === 'table') {
            switchView('table');
        }
    });

    // Delete confirmation handler
    function confirmCategoryDelete(catId, catName) {
        SwalConfirm({
            title: 'ক্যাটাগরি মুছে ফেলা',
            text: 'আপনি কি নিশ্চিত যে "' + catName + '" ক্যাটাগরিটি মুছে ফেলতে চান?',
            icon: 'warning',
            confirmButtonText: '<i class="fa-solid fa-trash-can me-1"></i> হ্যাঁ, মুছে ফেলুন',
            cancelButtonText: '<i class="fa-solid fa-times me-1"></i> বাতিল'
        }).then(function(result) {
            if (result.isConfirmed) {
                var form = document.getElementById('globalCategoryDeleteForm');
                form.action = (window.__CAT_CFG__?.baseUrl || "/admin/content/categories") + "/" + catId;
                form.submit();
            }
        });
    }

    // Interactive Slide Cycler
    function cycleCategorySlide(catId, direction, event) {
        if (event) {
            event.stopPropagation();
            event.preventDefault();
        }
        var stage = document.getElementById('stage_' + catId);
        if (!stage) return;

        var images = stage.querySelectorAll('.cat-book-img');
        if (images.length <= 1) return;

        var currentIndex = 0;
        images.forEach(function(img, idx) {
            if (img.classList.contains('active')) {
                currentIndex = idx;
            }
            img.classList.remove('active');
        });

        var nextIndex = (currentIndex + direction + images.length) % images.length;
        images[nextIndex].classList.add('active');
    }

    // Dynamic Staggered Auto-Slideshow for Category Covers
    document.addEventListener('DOMContentLoaded', function () {
        var stages = document.querySelectorAll('.cat-stage-box[data-total]');

        stages.forEach(function (stage, index) {
            var total = parseInt(stage.getAttribute('data-total') || '1', 10);
            if (total <= 1) return;

            var catId = stage.id.replace('stage_', '');
            var isHovered = false;

            var card = stage.closest('.cat-modern-card');
            if (card) {
                card.addEventListener('mouseenter', function () { isHovered = true; });
                card.addEventListener('mouseleave', function () { isHovered = false; });
            }

            // Staggered interval
            var staggerOffset = (index % 6) * 550;
            var intervalTime = 3600 + staggerOffset;

            setInterval(function () {
                if (!isHovered) {
                    cycleCategorySlide(catId, 1, null);
                }
            }, intervalTime);
        });
    });