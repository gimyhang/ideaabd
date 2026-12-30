// Admin look: the colour and size drawer
function applyPresetPalette(primary, secondary, accent, sidebar) {
        AdminTheme.setColors(primary, secondary, accent, true);
        if (sidebar) {
            AdminTheme.setSidebarTheme(sidebar, true);
        }
        document.getElementById('drawerPrimaryColorPicker').value = primary;
        document.getElementById('drawerPrimaryColorHex').value = primary;
        document.getElementById('drawerSecondaryColorPicker').value = secondary;
        document.getElementById('drawerSecondaryColorHex').value = secondary;
        updateCustomizerActiveState();
    }

    function onCustomColorChange(type, value) {
        if (!value) return;
        if (type === 'primary') {
            document.getElementById('drawerPrimaryColorPicker').value = value;
            document.getElementById('drawerPrimaryColorHex').value = value;
            AdminTheme.setColors(value, null, null, true);
        } else if (type === 'secondary') {
            document.getElementById('drawerSecondaryColorPicker').value = value;
            document.getElementById('drawerSecondaryColorHex').value = value;
            AdminTheme.setColors(null, value, null, true);
        }
    }

    function updateCustomizerActiveState() {
        var currentMode = AdminTheme.state.mode;
        var currentSidebar = AdminTheme.state.sidebar;

        document.querySelectorAll('[data-mode-btn]').forEach(function(btn) {
            if (btn.getAttribute('data-mode-btn') === currentMode) {
                btn.className = 'btn btn-outline-secondary w-100 p-2.5 rounded-3 text-center border d-flex flex-column align-items-center gap-1.5 border-primary bg-primary-subtle text-primary fw-bold';
            } else {
                btn.className = 'btn btn-outline-secondary w-100 p-2.5 rounded-3 text-center border d-flex flex-column align-items-center gap-1.5';
            }
        });

        document.querySelectorAll('[data-sidebar-btn]').forEach(function(btn) {
            if (btn.getAttribute('data-sidebar-btn') === currentSidebar) {
                btn.classList.add('border-primary', 'bg-primary-subtle', 'fw-bold');
            } else {
                btn.classList.remove('border-primary', 'bg-primary-subtle', 'fw-bold');
            }
        });
    }

    function saveThemePreferences(saveGlobal) {
        AdminTheme.saveToServer(saveGlobal, function(data) {
            if (window.SwalToast) {
                window.SwalToast('success', data.message || 'থিম সেটিংস সফলভাবে সংরক্ষিত হয়েছে!');
            }
            var offcanvasEl = document.getElementById('admThemeCustomizerDrawer');
            var bsOffcanvas = bootstrap.Offcanvas.getInstance(offcanvasEl);
            if (bsOffcanvas) bsOffcanvas.hide();
        });
    }

    function resetThemeDefaults() {
        if (confirm('আপনি কি নিশ্চিত যে থিম সেটিংস ফ্যাক্টরি ডিফল্টে ফিরিয়ে নিতে চান?')) {
            AdminTheme.resetDefaults(true, function(data) {
                document.getElementById('drawerPrimaryColorPicker').value = '#0066cc';
                document.getElementById('drawerPrimaryColorHex').value = '#0066cc';
                document.getElementById('drawerSecondaryColorPicker').value = '#0099ff';
                document.getElementById('drawerSecondaryColorHex').value = '#0099ff';
                document.getElementById('drawerFontSelect').value = 'Kalpurush';
                updateCustomizerActiveState();
            });
        }
    }

    document.addEventListener('DOMContentLoaded', function() {
        updateCustomizerActiveState();
    });
