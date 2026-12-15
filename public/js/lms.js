document.addEventListener('DOMContentLoaded', function () {
    var bs = window.bootstrap || (window.tabler && (window.tabler.bootstrap || window.tabler));
    if (!bs) return;

    // Command Palette (Ctrl+K / "/") + pencarian live
    var cmdModalEl = document.getElementById('command-palette-modal');
    var cmdInput = document.getElementById('cmd-palette-input');
    var topSearch = document.getElementById('lms-topbar-search-input');
    if (cmdModalEl && cmdInput && bs.Modal) {
        var cmdModal = new bs.Modal(cmdModalEl);
        var cmdResults = document.getElementById('cmd-palette-results');
        var cmdActions = document.getElementById('cmd-palette-actions');
        var cmdAllLink = document.getElementById('cmd-palette-all-link');
        var cmdTimer = null;
        var selectedIdx = -1;

        function visibleCmdItems() {
            return Array.from(cmdModalEl.querySelectorAll('.cmd-palette-item')).filter(function (el) {
                return el.offsetParent !== null;
            });
        }

        function highlightCmd(idx) {
            var items = visibleCmdItems();
            items.forEach(function (el) { el.classList.remove('is-selected'); });
            if (items.length === 0) { selectedIdx = -1; return; }
            selectedIdx = (idx + items.length) % items.length;
            items[selectedIdx].classList.add('is-selected');
            items[selectedIdx].scrollIntoView({ block: 'nearest' });
        }

        function openPalette(prefill) {
            if (prefill !== undefined) cmdInput.value = prefill;
            cmdModal.show();
        }

        cmdModalEl.addEventListener('shown.bs.modal', function () {
            cmdInput.focus();
            cmdInput.select();
            highlightCmd(0);
        });

        if (topSearch) {
            topSearch.addEventListener('focus', function () {
                topSearch.blur();
                openPalette(topSearch.value);
            });
        }

        document.addEventListener('keydown', function (e) {
            var tag = (document.activeElement && document.activeElement.tagName || '').toLowerCase();
            var isTyping = tag === 'input' || tag === 'textarea' || tag === 'select' || (document.activeElement && document.activeElement.isContentEditable);
            if ((e.key.toLowerCase() === 'k' && (e.ctrlKey || e.metaKey)) || (e.key === '/' && !isTyping)) {
                e.preventDefault();
                openPalette();
            }
        });

        var toggleThemeBtn = document.getElementById('cmd-palette-toggle-theme');
        if (toggleThemeBtn) {
            toggleThemeBtn.addEventListener('click', function () {
                var cur = document.documentElement.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
                document.documentElement.setAttribute('data-bs-theme', cur);
                try { localStorage.setItem('lms-theme', cur); } catch (e) {}
                cmdModal.hide();
            });
        }

        cmdInput.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown') { e.preventDefault(); highlightCmd(selectedIdx + 1); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); highlightCmd(selectedIdx - 1); }
            else if (e.key === 'Enter') {
                var items = visibleCmdItems();
                if (selectedIdx >= 0 && items[selectedIdx]) {
                    e.preventDefault();
                    items[selectedIdx].click();
                } else if (cmdAllLink) {
                    e.preventDefault();
                    window.location.href = cmdAllLink.href;
                }
            }
        });

        cmdInput.addEventListener('input', function () {
            var q = cmdInput.value.trim();
            if (cmdAllLink) {
                var base = cmdInput.getAttribute('data-search-url') || '/search';
                cmdAllLink.href = q ? (base + '?q=' + encodeURIComponent(q)) : base;
            }
            clearTimeout(cmdTimer);
            if (!q) {
                cmdResults.innerHTML = '';
                cmdActions.classList.remove('d-none');
                highlightCmd(0);
                return;
            }
            cmdActions.classList.add('d-none');
            cmdTimer = setTimeout(function () {
                var url = (cmdInput.getAttribute('data-quick-url') || '/search/quick') + '?q=' + encodeURIComponent(q);
                fetch(url, { headers: { 'Accept': 'application/json' } })
                    .then(function (r) { return r.ok ? r.json() : null; })
                    .then(function (d) {
                        var list = (d && d.results) || [];
                        cmdResults.innerHTML = '';
                        if (list.length === 0) {
                            var empty = document.createElement('div');
                            empty.className = 'list-group-item text-secondary small py-3 text-center';
                            empty.textContent = 'Tidak ada hasil langsung. Tekan Enter untuk pencarian lengkap.';
                            cmdResults.appendChild(empty);
                            selectedIdx = -1;
                            return;
                        }
                        list.forEach(function (it) {
                            var a = document.createElement('a');
                            a.href = it.url;
                            a.className = 'list-group-item list-group-item-action cmd-palette-item d-flex align-items-center justify-content-between gap-2 py-2 px-3';
                            var left = document.createElement('div');
                            left.className = 'min-w-0';
                            var t = document.createElement('div');
                            t.className = 'fw-semibold text-truncate';
                            t.textContent = it.label;
                            var m = document.createElement('div');
                            m.className = 'small text-secondary text-truncate';
                            m.textContent = it.meta;
                            left.appendChild(t);
                            left.appendChild(m);
                            var b = document.createElement('span');
                            b.className = 'badge bg-secondary-lt flex-shrink-0';
                            b.textContent = it.badge;
                            a.appendChild(left);
                            a.appendChild(b);
                            cmdResults.appendChild(a);
                        });
                        highlightCmd(0);
                    })
                    .catch(function () {});
            }, 180);
        });
    } else if (topSearch) {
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
                    var mobileBadge = document.querySelector('.mobile-bottom-nav__badge');
                    if (mobileBadge) {
                        mobileBadge.textContent = n > 99 ? '99+' : n;
                        mobileBadge.classList.toggle('d-none', n < 1);
                    }
                })
                .catch(function () {});
        }
        setInterval(refresh, 30000);
        document.addEventListener('visibilitychange', function () { if (!document.hidden) refresh(); });
    })();

    // Modal konfirmasi untuk form/link dengan data-confirm atau aksi callback
    var modalEl = document.getElementById('confirm-modal');
    var modal = modalEl ? new bs.Modal(modalEl) : null;
    var pending = null;
    var pendingAction = null;
    var okBtn = document.getElementById('confirm-modal-ok');
    var txt = document.getElementById('confirm-modal-text');

    if (modal && okBtn && txt) {
        document.querySelectorAll('form[data-confirm]').forEach(function (form) {
            form.addEventListener('submit', function (e) {
                if (form.dataset.confirmed === '1') return;
                e.preventDefault();
                pending = form;
                pendingAction = null;
                txt.textContent = form.getAttribute('data-confirm');
                modal.show();
            });
        });

        okBtn.addEventListener('click', function () {
            if (pending) {
                var targetForm = pending;
                pending = null;
                targetForm.dataset.confirmed = '1';
                modal.hide();
                if (typeof targetForm.requestSubmit === 'function') {
                    targetForm.requestSubmit();
                } else {
                    setLoading(targetForm);
                    targetForm.submit();
                }
                return;
            }
            if (typeof pendingAction === 'function') {
                var fn = pendingAction;
                pendingAction = null;
                fn();
            }
            modal.hide();
        });
    }

    // Penilaian massal AI bertahap (1 pengumpulan per request AJAX agar anti-504 Gateway Time-out)
    document.querySelectorAll('[data-ai-bulk-url]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var msg = btn.getAttribute('data-ai-bulk-confirm') || 'Mulai penilaian AI?';
            var start = function () { runAiBulkBatch(btn); };
            if (modal && txt) {
                pending = null;
                pendingAction = start;
                txt.textContent = msg;
                modal.show();
            } else if (confirm(msg)) {
                start();
            }
        });
    });

    function runAiBulkBatch(btn) {
        var url = btn.getAttribute('data-ai-bulk-url');
        var initialTotal = parseInt(btn.getAttribute('data-ai-bulk-total') || '0', 10) || 0;
        var csrfMeta = document.querySelector('meta[name="csrf-token"]');
        var csrf = csrfMeta ? csrfMeta.getAttribute('content') : '';
        var panel = document.getElementById('ai-bulk-panel');
        var titleEl = document.getElementById('ai-bulk-title');
        var counterEl = document.getElementById('ai-bulk-counter');
        var barEl = document.getElementById('ai-bulk-bar');
        var detailEl = document.getElementById('ai-bulk-detail');
        var stopBtn = document.getElementById('ai-bulk-stop');
        var spinnerEl = document.getElementById('ai-bulk-spinner');

        var stopped = false;
        var skipIds = [];
        var graded = 0;
        var skipped = 0;
        var doneCount = 0;
        var lastError = '';
        var origHtml = btn.innerHTML;

        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status"></span>Menilai AI…';
        if (panel) {
            panel.classList.remove('d-none');
            var prevReload = panel.querySelector('#ai-bulk-reload');
            if (prevReload) prevReload.remove();
        }
        if (spinnerEl) spinnerEl.classList.remove('d-none');
        if (stopBtn) {
            stopBtn.classList.remove('d-none');
            stopBtn.disabled = false;
            stopBtn.textContent = 'Hentikan';
            stopBtn.onclick = function () {
                stopped = true;
                stopBtn.disabled = true;
                stopBtn.textContent = 'Menghentikan…';
            };
        }

        function updateProgress(detailText) {
            var totalEst = Math.max(initialTotal, doneCount);
            if (counterEl) counterEl.textContent = doneCount + ' / ' + totalEst;
            if (barEl) {
                var pct = totalEst > 0 ? Math.min(100, Math.round(doneCount / totalEst * 100)) : 100;
                barEl.style.width = pct + '%';
            }
            if (detailEl && detailText) detailEl.textContent = detailText;
        }

        function callOne(retry) {
            return fetch(url, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                body: JSON.stringify({ skip_ids: skipIds }),
            }).then(function (res) {
                return res.text().then(function (raw) {
                    var data = null;
                    try { data = raw ? JSON.parse(raw) : null; } catch (e) {}
                    if (!res.ok || !data) {
                        var transient = res.status === 502 || res.status === 504 || res.status === 429 || res.status === 503;
                        if (transient && retry < 1) {
                            updateProgress('Server sedang sibuk (HTTP ' + res.status + '), mencoba ulang sebentar lagi…');
                            return new Promise(function (resolve) { setTimeout(resolve, 3000); }).then(function () {
                                return callOne(retry + 1);
                            });
                        }
                        var errText = (data && data.message) ? data.message : ('Server mengembalikan HTTP ' + res.status + '.');
                        throw new Error(errText);
                    }
                    return data;
                });
            }, function () {
                if (retry < 1) {
                    updateProgress('Koneksi terganggu, mencoba ulang…');
                    return new Promise(function (resolve) { setTimeout(resolve, 3000); }).then(function () {
                        return callOne(retry + 1);
                    });
                }
                throw new Error('Koneksi ke server terputus.');
            });
        }

        function step() {
            if (stopped) {
                finish(false, 'Penilaian dihentikan oleh dosen (' + graded + ' berhasil dinilai' + (skipped ? ', ' + skipped + ' dilewati' : '') + ').');
                return;
            }
            updateProgress('Menganalisis pengumpulan ke-' + (doneCount + 1) + '…');
            callOne(0).then(function (d) {
                if (!d.ok) {
                    throw new Error(d.message || 'Gagal menilai.');
                }
                if (!d.processed_id) {
                    finish(true, 'Penilaian AI selesai: ' + graded + ' berhasil dinilai' + (skipped ? ', ' + skipped + ' dilewati.' : '.'));
                    return;
                }

                doneCount++;
                if (d.graded) graded++;
                if (d.skipped) {
                    skipped++;
                    skipIds.push(d.processed_id);
                    if (d.error) lastError = d.error;
                }
                if (typeof d.remaining === 'number') {
                    initialTotal = doneCount + d.remaining;
                }

                var label = d.label || ('#' + d.processed_id);
                var note = d.graded
                    ? label + ' → Nilai ' + d.score
                    : label + ' dilewati' + (d.error ? ' (' + d.error + ')' : '');
                updateProgress(note);

                if (d.done) {
                    var summary = 'Penilaian AI selesai: ' + graded + ' berhasil dinilai' + (skipped ? ', ' + skipped + ' dilewati' + (lastError ? ' (' + lastError + ')' : '') + '.' : '.');
                    finish(true, summary);
                } else {
                    step();
                }
            }).catch(function (err) {
                finish(false, (err && err.message ? err.message : 'Terjadi kesalahan.') + (graded > 0 ? ' (' + graded + ' pengumpulan yang sudah dinilai tetap tersimpan).' : ''));
            });
        }

        function finish(completed, message) {
            if (spinnerEl) spinnerEl.classList.add('d-none');
            if (stopBtn) stopBtn.classList.add('d-none');
            if (titleEl) titleEl.textContent = completed ? 'Penilaian AI Selesai' : 'Penilaian AI Berhenti';
            if (barEl && completed) barEl.style.width = '100%';
            if (detailEl) detailEl.textContent = message;
            btn.disabled = false;
            btn.innerHTML = origHtml;
            if (graded > 0) {
                if (completed && skipped === 0) {
                    setTimeout(function () { window.location.reload(); }, 1200);
                } else if (detailEl && detailEl.parentNode) {
                    var reloadBtn = document.createElement('button');
                    reloadBtn.type = 'button';
                    reloadBtn.id = 'ai-bulk-reload';
                    reloadBtn.className = 'btn btn-sm btn-primary mt-2';
                    reloadBtn.textContent = 'Muat ulang halaman';
                    reloadBtn.onclick = function () { window.location.reload(); };
                    detailEl.parentNode.appendChild(reloadBtn);
                }
            }
        }

        updateProgress('Memulai penilaian bertahap…');
        step();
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
        form.addEventListener('reset', function () { dirty = false; });
        form.addEventListener('submit', function (e) {
            if (e.defaultPrevented) return;
            dirty = false;
        });
        window.addEventListener('beforeunload', function (e) {
            if (dirty) { e.preventDefault(); e.returnValue = ''; }
        });
    });

    document.querySelectorAll('form[data-autosave]').forEach(function (form) {
        var key = 'lms-draft:' + (form.getAttribute('data-autosave') || location.pathname);
        var fields = Array.from(form.querySelectorAll('textarea, input[type="text"], input[type="radio"], input[type="checkbox"], select')).filter(function (field) { return field.name; });
        try {
            var saved = JSON.parse(localStorage.getItem(key) || '{}');
            var restored = false;
            fields.forEach(function (field) {
                if ((field.type === 'radio' || field.type === 'checkbox') && saved[field.name] === field.value) {
                    field.checked = true;
                    restored = true;
                } else if (!field.value && saved[field.name]) {
                    field.value = saved[field.name];
                    restored = true;
                }
            });
            if (restored) {
                form.dispatchEvent(new Event('change', { bubbles: true }));
            }
        } catch (e) {}
        function saveDraft() {
            var data = {};
            fields.forEach(function (field) {
                if (field.type === 'radio' || field.type === 'checkbox') {
                    if (field.checked) data[field.name] = field.value;
                } else {
                    data[field.name] = field.value;
                }
            });
            try { localStorage.setItem(key, JSON.stringify(data)); } catch (e) {}
        }
        fields.forEach(function (field) {
            field.addEventListener('input', saveDraft);
            field.addEventListener('change', saveDraft);
        });
        form.addEventListener('submit', function (e) {
            if (e.defaultPrevented) return;
            try { localStorage.removeItem(key); } catch (err) {}
        });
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
                function cellText(cell) {
                    if (!cell) return '';
                    var inp = cell.querySelector('input, select');
                    if (inp) return String(inp.value || inp.getAttribute('placeholder') || '').trim();
                    return cell.textContent.trim();
                }
                var x = cellText(a.children[ci]);
                var y = cellText(b.children[ci]);
                var nx = parseFloat(x.replace(/[^0-9.\-]/g, '')), ny = parseFloat(y.replace(/[^0-9.\-]/g, ''));
                if (!isNaN(nx) && !isNaN(ny) && x.replace(/[^0-9.\-]/g,'') !== '' && y.replace(/[^0-9.\-]/g,'') !== '') return asc ? nx - ny : ny - nx;
                return asc ? x.localeCompare(y) : y.localeCompare(x);
            });
            rows.forEach(function (r) { tbody.appendChild(r); });
        });
    });

    // Modal preview berkas terpusat (#modal-preview)
    var previewModal = document.getElementById('modal-preview');
    if (previewModal) {
        var previewFrame = document.getElementById('preview-frame');
        var previewTitle = document.getElementById('preview-title');
        var previewDl = document.getElementById('preview-download');
        previewModal.addEventListener('show.bs.modal', function (e) {
            var btn = e.relatedTarget;
            if (!btn) return;
            if (previewFrame) previewFrame.src = btn.getAttribute('data-preview-url') || '';
            if (previewTitle) previewTitle.textContent = btn.getAttribute('data-preview-title') || 'Preview Berkas';
            if (previewDl) previewDl.setAttribute('href', btn.getAttribute('data-download-url') || '#');
        });
        previewModal.addEventListener('hidden.bs.modal', function () {
            if (previewFrame) previewFrame.src = '';
        });
    }

    // Sinkronkan tinggi header sticky agar card mata kuliah & menu menempel rapi tanpa celah/tumpang-tindih
    var topWrap = document.querySelector('.v3-topcard-wrap');
    var courseHero = document.querySelector('.course-hero');
    var rootStyle = document.documentElement.style;
    function syncStickyOffsets() {
        var topH = topWrap ? Math.ceil(topWrap.getBoundingClientRect().height) : 0;
        var heroH = 0;
        if (courseHero && window.matchMedia('(min-width: 768px)').matches) {
            heroH = Math.ceil(courseHero.getBoundingClientRect().height);
        }
        rootStyle.setProperty('--lms-topbar-h', topH + 'px');
        rootStyle.setProperty('--lms-hero-h', heroH + 'px');
        if (courseHero) {
            var stuck = window.matchMedia('(min-width: 768px)').matches
                && window.scrollY > 4
                && courseHero.getBoundingClientRect().top <= topH + 2;
            courseHero.classList.toggle('is-stuck', stuck);
        }
    }
    syncStickyOffsets();
    window.addEventListener('scroll', syncStickyOffsets, { passive: true });
    window.addEventListener('resize', syncStickyOffsets, { passive: true });
    if (window.ResizeObserver) {
        var ro = new ResizeObserver(syncStickyOffsets);
        if (topWrap) ro.observe(topWrap);
        if (courseHero) ro.observe(courseHero);
    }
});

window.lmsCopy = function (btn, text) {
    if (!text) return;
    function markCopied() {
        if (!btn) return;
        var idle = btn.querySelector('[data-copy-idle]');
        var done = btn.querySelector('[data-copy-done]');
        if (idle) idle.classList.add('d-none');
        if (done) done.classList.remove('d-none');
        clearTimeout(btn._copyTimer);
        btn._copyTimer = setTimeout(function () {
            if (idle) idle.classList.remove('d-none');
            if (done) done.classList.add('d-none');
        }, 1800);
    }
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(markCopied).catch(function () {});
        return;
    }
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.setAttribute('readonly', '');
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    try { if (document.execCommand('copy')) markCopied(); } catch (e) {}
    document.body.removeChild(ta);
};
