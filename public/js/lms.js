document.addEventListener('DOMContentLoaded', function () {
    var bs = window.bootstrap || (window.tabler && (window.tabler.bootstrap || window.tabler));
    if (!bs) return;

    // Desktop sidebar collapse toggle (state tersimpan di localStorage)
    var sidebarToggle = document.getElementById('lms-sidebar-toggle');
    if (sidebarToggle) {
        sidebarToggle.addEventListener('click', function () {
            var collapsed = document.body.classList.toggle('lms-sidebar-collapsed');
            sidebarToggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
            try { localStorage.setItem('lms-sidebar', collapsed ? 'collapsed' : 'expanded'); } catch (e) {}
        });
    }

    // Pintasan keyboard "/" atau Ctrl+K untuk fokus pencarian global di desktop
    var topSearch = document.getElementById('lms-topbar-search-input');
    if (topSearch) {
        document.addEventListener('keydown', function (e) {
            var tag = (document.activeElement && document.activeElement.tagName || '').toLowerCase();
            var isTyping = tag === 'input' || tag === 'textarea' || tag === 'select' || (document.activeElement && document.activeElement.isContentEditable);
            if ((e.key === 'k' && (e.ctrlKey || e.metaKey)) || (e.key === '/' && !isTyping)) {
                e.preventDefault();
                topSearch.focus();
                topSearch.select();
            }
        });
    }

    // Status offline & PWA install
    var network = document.getElementById('network-status');
    function updateNetwork() { if (network) network.classList.toggle('d-none', navigator.onLine); }
    updateNetwork(); window.addEventListener('online', updateNetwork); window.addEventListener('offline', updateNetwork);
    if ('serviceWorker' in navigator) navigator.serviceWorker.register('/service-worker.js').catch(function () {});
    var installPrompt = null, installButton = document.getElementById('install-app');
    window.addEventListener('beforeinstallprompt', function (e) { e.preventDefault(); installPrompt = e; if (installButton) installButton.classList.remove('d-none'); });
    if (installButton) installButton.addEventListener('click', function () { if (!installPrompt) return; installPrompt.prompt(); installPrompt.userChoice.finally(function () { installPrompt = null; installButton.classList.add('d-none'); }); });

    // Tampilkan semua toast otomatis
    document.querySelectorAll('.toast').forEach(function (el) { new bs.Toast(el).show(); });

    // Aktifkan tooltip
    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (el) { new bs.Tooltip(el); });

    // Progress bar navigasi
    var np = document.getElementById('nprogress');
    function npStart() { if (!np) return; np.classList.add('on'); np.style.width = '0'; requestAnimationFrame(function () { np.style.width = '85%'; }); }
    document.addEventListener('click', function (e) {
        var a = e.target.closest('a');
        if (!a) return;
        var href = a.getAttribute('href');
        if (!href || href.charAt(0) === '#' || a.target === '_blank' || a.hasAttribute('download') || a.hasAttribute('data-bs-toggle') || href.indexOf('javascript:') === 0) return;
        if (a.origin && a.origin !== location.origin) return;
        npStart();
    });
    document.addEventListener('submit', npStart);
    window.addEventListener('pageshow', function () { if (np) { np.classList.remove('on'); np.style.width = '0'; } });

    // Auto-refresh badge notifikasi (polling ringan, tiap 30 detik saat tab aktif)
    (function () {
        var badge = document.getElementById('nav-bell-badge');
        var url = badge && badge.getAttribute('data-count-url');
        if (!badge || !url) return;
        function refresh() {
            if (document.hidden) return;
            fetch(url, { headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (d) {
                    if (!d) return;
                    var n = d.unread || 0;
                    badge.textContent = n > 9 ? '9+' : n;
                    badge.classList.toggle('d-none', n < 1);
                })
                .catch(function () {});
        }
        setInterval(refresh, 30000);
        document.addEventListener('visibilitychange', function () { if (!document.hidden) refresh(); });
    })();

    // Modal konfirmasi untuk form/link dengan data-confirm
    var modalEl = document.getElementById('confirm-modal');
    var modal = modalEl ? new bs.Modal(modalEl) : null;
    var pending = null;
    var okBtn = document.getElementById('confirm-modal-ok');
    var txt = document.getElementById('confirm-modal-text');

    if (modal && okBtn && txt) {
        document.querySelectorAll('form[data-confirm]').forEach(function (form) {
            form.addEventListener('submit', function (e) {
                if (form.dataset.confirmed === '1') return;
                e.preventDefault();
                pending = form;
                txt.textContent = form.getAttribute('data-confirm');
                modal.show();
            });
        });

        okBtn.addEventListener('click', function () {
            if (pending) { pending.dataset.confirmed = '1'; setLoading(pending); pending.submit(); }
            modal.hide();
        });
    }

    function setLoading(form) {
        var b = form.querySelector('button[data-loading]');
        if (!b || b.disabled) return;
        var label = b.getAttribute('data-loading') || 'Memproses…';
        b.dataset.orig = b.innerHTML;
        b.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status"></span>' + label;
        b.disabled = true;
    }

    // Pencarian tabel: <input data-table-search="#idTabel">
    document.querySelectorAll('[data-table-search]').forEach(function (input) {
        var table = document.querySelector(input.getAttribute('data-table-search'));
        if (!table) return;
        input.addEventListener('input', function () {
            var q = input.value.toLowerCase();
            table.querySelectorAll('tbody tr').forEach(function (tr) {
                tr.style.display = tr.textContent.toLowerCase().indexOf(q) > -1 ? '' : 'none';
            });
        });
    });

    // Loading state untuk tombol operasi lambat: <button data-loading="teks…">
    document.querySelectorAll('form').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (event.defaultPrevented) return;
            setLoading(form);
        });
    });

    // Peringatan perubahan belum disimpan: <form data-warn-unsaved>
    document.querySelectorAll('form[data-warn-unsaved]').forEach(function (form) {
        var dirty = false;
        form.addEventListener('input', function () { dirty = true; });
        form.addEventListener('change', function () { dirty = true; });
        form.addEventListener('submit', function () { dirty = false; });
        window.addEventListener('beforeunload', function (e) {
            if (dirty) { e.preventDefault(); e.returnValue = ''; }
        });
    });

    document.querySelectorAll('form[data-autosave]').forEach(function (form) {
        var key = 'lms-draft:' + (form.getAttribute('data-autosave') || location.pathname);
        var fields = Array.from(form.querySelectorAll('textarea, input[type="text"], input[type="radio"], input[type="checkbox"], select')).filter(function (field) { return field.name; });
        try { var saved = JSON.parse(localStorage.getItem(key) || '{}'); fields.forEach(function (field) { if ((field.type === 'radio' || field.type === 'checkbox') && saved[field.name] === field.value) field.checked = true; else if (!field.value && saved[field.name]) field.value = saved[field.name]; }); } catch (e) {}
        function saveDraft() { var data = {}; fields.forEach(function (field) { if (field.type === 'radio' || field.type === 'checkbox') { if (field.checked) data[field.name] = field.value; } else data[field.name] = field.value; }); try { localStorage.setItem(key, JSON.stringify(data)); } catch (e) {} }
        fields.forEach(function (field) { field.addEventListener('input', saveDraft); });
        form.addEventListener('submit', function () { try { localStorage.removeItem(key); } catch (e) {} });
    });

    // Sort tabel: <table class="table-sortable"> — klik <th> (kecuali .no-sort)
    document.querySelectorAll('table.table-sortable thead th').forEach(function (th) {
        if (th.classList.contains('no-sort')) return;
        th.style.cursor = 'pointer';
        th.addEventListener('click', function () {
            var table = th.closest('table');
            var tbody = table.querySelector('tbody');
            var rows = Array.from(tbody.querySelectorAll('tr'));
            var ci = Array.from(th.parentNode.children).indexOf(th);
            var asc = th.dataset.sortAsc !== '1';
            th.dataset.sortAsc = asc ? '1' : '0';
            rows.sort(function (a, b) {
                var x = (a.children[ci] ? a.children[ci].textContent : '').trim();
                var y = (b.children[ci] ? b.children[ci].textContent : '').trim();
                var nx = parseFloat(x.replace(/[^0-9.\-]/g, '')), ny = parseFloat(y.replace(/[^0-9.\-]/g, ''));
                if (!isNaN(nx) && !isNaN(ny) && x.replace(/[^0-9.\-]/g,'') !== '' && y.replace(/[^0-9.\-]/g,'') !== '') return asc ? nx - ny : ny - nx;
                return asc ? x.localeCompare(y) : y.localeCompare(x);
            });
            rows.forEach(function (r) { tbody.appendChild(r); });
        });
    });
});
