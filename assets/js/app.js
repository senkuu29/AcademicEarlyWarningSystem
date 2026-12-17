/**
 * AEWS UPI — UI Enhancement Helpers (Pure Client-Side)
 * Tidak mengubah alur form, database, atau autentikasi.
 */
document.addEventListener('DOMContentLoaded', () => {
    // 1. Ingat tab aktif pada halaman dashboard yang sama setelah submit form
    const tabButtons = document.querySelectorAll('[data-bs-toggle="tab"]');
    if (tabButtons.length > 0 && window.bootstrap && bootstrap.Tab) {
        const storageKey = 'aews_active_tab_' + window.location.pathname;
        const savedTarget = sessionStorage.getItem(storageKey);

        if (savedTarget) {
            const targetBtn = document.querySelector(`[data-bs-toggle="tab"][data-bs-target="${savedTarget}"]`);
            if (targetBtn) {
                bootstrap.Tab.getOrCreateInstance(targetBtn).show();
            }
        }

        tabButtons.forEach((btn) => {
            btn.addEventListener('shown.bs.tab', (e) => {
                const target = e.target.getAttribute('data-bs-target');
                if (target) {
                    sessionStorage.setItem(storageKey, target);
                }
            });
        });
    }

    // 2. Pencarian tabel live (data-table-search="#tableId")
    document.querySelectorAll('[data-table-search]').forEach((input) => {
        const targetSelector = input.getAttribute('data-table-search');
        const table = document.querySelector(targetSelector);
        if (!table) return;

        input.addEventListener('input', () => {
            const keyword = input.value.trim().toLowerCase();
            const rows = table.querySelectorAll('tbody tr');
            rows.forEach((row) => {
                if (row.hasAttribute('data-empty-row')) return;
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(keyword) ? '' : 'none';
            });
        });
    });

    const dismissAlert = (alertEl) => {
        if (!alertEl || !alertEl.parentNode) return;
        if (window.bootstrap && bootstrap.Alert) {
            bootstrap.Alert.getOrCreateInstance(alertEl).close();
            return;
        }
        alertEl.style.transition = 'opacity 0.25s ease, transform 0.25s ease';
        alertEl.style.opacity = '0';
        alertEl.style.transform = 'translateY(-4px)';
        setTimeout(() => alertEl.remove(), 260);
    };

    // 3. Auto-dismiss alert sukses setelah 3.5 detik + dukung tombol close tanpa Bootstrap JS
    document.querySelectorAll('.aews-auto-dismiss').forEach((alertEl) => {
        setTimeout(() => dismissAlert(alertEl), 3500);
    });

    document.querySelectorAll('.alert [data-bs-dismiss="alert"]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (!(window.bootstrap && bootstrap.Alert)) {
                dismissAlert(btn.closest('.alert'));
            }
        });
    });

    // Bersihkan parameter flash (?pesan=..., ?msg=..., ?status=...) di URL agar tidak muncul lagi saat refresh
    if (window.history && window.history.replaceState && window.location.search) {
        const url = new URL(window.location.href);
        let changed = false;
        ['pesan', 'msg', 'status'].forEach((param) => {
            if (url.searchParams.has(param)) {
                url.searchParams.delete(param);
                changed = true;
            }
        });
        if (changed) {
            const cleanUrl = url.pathname + (url.searchParams.toString() ? '?' + url.searchParams.toString() : '') + url.hash;
            window.history.replaceState({}, document.title, cleanUrl);
        }
    }

    // 4. Toggle tampil/sembunyikan password di halaman login
    const togglePwBtn = document.getElementById('togglePasswordBtn');
    const pwInput = document.getElementById('loginPassword');
    if (togglePwBtn && pwInput) {
        togglePwBtn.addEventListener('click', () => {
            const isHidden = pwInput.type === 'password';
            pwInput.type = isHidden ? 'text' : 'password';
            const icon = togglePwBtn.querySelector('i');
            if (icon) {
                icon.className = isHidden ? 'bi bi-eye-slash' : 'bi bi-eye';
            }
        });
    }
});
