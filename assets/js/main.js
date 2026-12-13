/* ============================================
   E-Learning Quiz Platform — Main JS
   ============================================ */

const BASE_URL = document.querySelector('meta[name="base-url"]')?.content || '';

// ── Automatic CSRF header for same-origin mutating fetch() calls ──
(function () {
    const origFetch = window.fetch;
    if (typeof origFetch !== 'function') return;
    window.fetch = function (input, init) {
        const opts = init ? Object.assign({}, init) : {};
        const method = String(opts.method || (input instanceof Request ? input.method : 'GET')).toUpperCase();
        if (['POST', 'PUT', 'PATCH', 'DELETE'].includes(method)) {
            const reqUrl = typeof input === 'string' ? input : (input instanceof Request ? input.url : '');
            const isSameOrigin = !reqUrl || reqUrl.startsWith('/') || reqUrl.startsWith(window.location.origin) || (BASE_URL && reqUrl.startsWith(BASE_URL));
            const csrf = isSameOrigin ? (document.querySelector('meta[name="csrf-token"]')?.content || '') : '';
            if (csrf) {
                const headers = new Headers(opts.headers || (input instanceof Request ? input.headers : undefined));
                if (!headers.has('X-CSRF-Token')) {
                    headers.set('X-CSRF-Token', csrf);
                }
                opts.headers = headers;
                if (opts.body instanceof FormData && !opts.body.has('csrf_token')) {
                    opts.body.append('csrf_token', csrf);
                }
            }
        }
        return origFetch.call(this, input, opts);
    };
})();

/** Shared HTML escape helper safe for both text and HTML attributes. */
window.escHtml = function(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
};

/** Parse fetch body as JSON; clear error if server returned HTML (e.g. login redirect). */
window.parseJsonResponse = function(response) {
    return response.text().then(text => {
        try {
            return JSON.parse(text);
        } catch (e) {
            const err = new Error('Session expired or invalid server response. Please log in again.');
            err.isAuthError = true;
            throw err;
        }
    });
};

// ── Sidebar Toggle (with mobile outside-click dismiss) ──
const sidebarEl = document.getElementById('sidebar');
const sidebarToggleEl = document.getElementById('sidebarToggle');
sidebarToggleEl?.addEventListener('click', (e) => {
    e.stopPropagation();
    sidebarEl?.classList.toggle('open');
});
document.addEventListener('click', (e) => {
    if (sidebarEl?.classList.contains('open') && !sidebarEl.contains(e.target) && !sidebarToggleEl?.contains(e.target)) {
        sidebarEl.classList.remove('open');
    }
});

// ── Toast helper ──
window.showToast = function(icon, title, timer = 2000) {
    Swal.fire({
        toast: true, position: 'top-end', icon, title,
        showConfirmButton: false, timer,
        timerProgressBar: true
    });
};

// ── Live search table filter ──
window.initSearch = function(inputId, tableBodyId) {
    const input = document.getElementById(inputId);
    if (!input) return;
    input.addEventListener('input', function() {
        const q = this.value.toLowerCase();
        document.querySelectorAll(`#${tableBodyId} tr`).forEach(row => {
            row.style.display = row.textContent.toLowerCase().includes(q) ? '' : 'none';
        });
    });
};

// ── Warn if subject activity weights ≠ 100% ──
window.checkSubjectWeights = function(subjectId) {
    if (!subjectId || typeof Swal === 'undefined') return Promise.resolve();
    const base = document.querySelector('meta[name="base-url"]')?.content || BASE_URL || '';
    return fetch(`${base}/ajax/grades.php?action=weight_check&subject_id=${subjectId}`)
        .then(parseJsonResponse)
        .then(res => {
            if (res.success && !res.is_valid && res.total > 0) {
                return Swal.fire({ icon: 'warning', title: 'Weight total', text: res.message, confirmButtonColor: '#2563eb' });
            }
        })
        .catch(() => {});
};

// ── Category filter ──
window.initCategoryFilter = function(selectId, tableBodyId, colIndex = 1) {
    const sel = document.getElementById(selectId);
    if (!sel) return;
    sel.addEventListener('change', function() {
        const val = this.value.toLowerCase();
        document.querySelectorAll(`#${tableBodyId} tr`).forEach(row => {
            const cell = row.cells[colIndex];
            if (!val || !cell) { row.style.display = ''; return; }
            row.style.display = cell.textContent.toLowerCase().includes(val) ? '' : 'none';
        });
    });
};

// ── Reusable Combined Filter + Pagination Engine ──
window.initTableControls = function(cfg) {
    const tbody = document.getElementById(cfg.tbodyId);
    if (!tbody) return null;

    const perPage = Math.max(1, Number(cfg.perPage) || 10);
    const searchEl = cfg.searchId ? document.getElementById(cfg.searchId) : null;
    const filters = Array.isArray(cfg.filters) ? cfg.filters : [];
    const countEl = cfg.countId ? document.getElementById(cfg.countId) : null;
    const resetEl = cfg.resetId ? document.getElementById(cfg.resetId) : null;

    // Create pagination container right below the table wrapper if not provided
    let pagerEl = cfg.pagerId ? document.getElementById(cfg.pagerId) : null;
    if (!pagerEl) {
        const tableWrap = tbody.closest('.table-responsive') || tbody.closest('table');
        if (tableWrap) {
            pagerEl = document.createElement('div');
            pagerEl.className = 'd-flex justify-content-between align-items-center flex-wrap gap-2 px-3 py-2 border-top small text-muted';
            pagerEl.style.display = 'none';
            tableWrap.insertAdjacentElement('afterend', pagerEl);
        }
    }

    const getDataRows = () => Array.from(tbody.querySelectorAll('tr')).filter(tr =>
        !tr.classList.contains('js-no-match-row') &&
        !tr.id?.startsWith('noQuizzesRow') &&
        !tr.querySelector('.empty-state') &&
        !(tr.cells.length === 1 && tr.cells[0].hasAttribute('colspan'))
    );

    const staticEmptyRow = Array.from(tbody.querySelectorAll('tr')).find(tr =>
        tr.id === 'noQuizzesRow' ||
        tr.querySelector('.empty-state') ||
        (tr.cells.length === 1 && tr.cells[0].hasAttribute('colspan'))
    );

    const colSpan = cfg.emptyColspan || (tbody.closest('table')?.querySelectorAll('thead th').length || 6);
    let page = 1;

    function rowMatches(tr) {
        if (searchEl) {
            const q = searchEl.value.trim().toLowerCase();
            if (q) {
                const hay = (tr.dataset.search || tr.textContent || '').toLowerCase();
                if (!hay.includes(q)) return false;
            }
        }
        for (const f of filters) {
            const el = document.getElementById(f.id);
            const val = (el?.value || '').trim().toLowerCase();
            if (!val) continue;
            if (f.attr) {
                const rv = (tr.getAttribute('data-' + f.attr) || '').toLowerCase();
                if (f.exact ? (rv !== val) : !rv.includes(val)) return false;
            } else if (typeof f.colIndex === 'number') {
                const cellText = (tr.cells[f.colIndex]?.textContent || '').toLowerCase();
                if (!cellText.includes(val)) return false;
            }
        }
        return true;
    }

    function hasActiveFilter() {
        if (searchEl && searchEl.value.trim() !== '') return true;
        return filters.some(f => {
            const el = document.getElementById(f.id);
            return Boolean(el && el.value.trim() !== '');
        });
    }

    function render() {
        const allRows = getDataRows();
        const matched = allRows.filter(rowMatches);
        const total = matched.length;
        const totalPages = Math.max(1, Math.ceil(total / perPage));
        if (page > totalPages) page = totalPages;
        if (page < 1) page = 1;

        const startIdx = (page - 1) * perPage;
        const endIdx = startIdx + perPage;

        allRows.forEach(tr => { tr.style.display = 'none'; });
        matched.slice(startIdx, endIdx).forEach(tr => { tr.style.display = ''; });

        if (countEl) countEl.textContent = String(total);
        if (resetEl) resetEl.style.display = hasActiveFilter() ? '' : 'none';

        let noMatchRow = tbody.querySelector('tr.js-no-match-row');
        if (allRows.length === 0) {
            if (staticEmptyRow) staticEmptyRow.style.display = '';
            if (noMatchRow) noMatchRow.remove();
        } else if (total === 0) {
            if (staticEmptyRow) staticEmptyRow.style.display = 'none';
            if (!noMatchRow) {
                noMatchRow = document.createElement('tr');
                noMatchRow.className = 'js-no-match-row';
                noMatchRow.innerHTML = `<td colspan="${colSpan}" class="text-center text-muted p-4">No matching records found.</td>`;
                tbody.appendChild(noMatchRow);
            }
        } else {
            if (staticEmptyRow) staticEmptyRow.style.display = 'none';
            if (noMatchRow) noMatchRow.remove();
        }

        if (pagerEl) {
            if (total === 0 || (total <= perPage && !cfg.alwaysShowSummary)) {
                pagerEl.style.display = 'none';
            } else {
                pagerEl.style.display = 'flex';
                const showFrom = startIdx + 1;
                const showTo = Math.min(endIdx, total);
                let btns = `<button type="button" class="page-btn" data-p="${page - 1}" ${page <= 1 ? 'disabled' : ''}>&lsaquo;</button>`;
                for (let p = 1; p <= totalPages; p++) {
                    if (totalPages > 7 && p > 2 && p < totalPages - 1 && Math.abs(p - page) > 1) {
                        if (p === 3 || p === totalPages - 2) btns += `<span class="px-1">…</span>`;
                        continue;
                    }
                    btns += `<button type="button" class="page-btn ${p === page ? 'active' : ''}" data-p="${p}">${p}</button>`;
                }
                btns += `<button type="button" class="page-btn" data-p="${page + 1}" ${page >= totalPages ? 'disabled' : ''}>&rsaquo;</button>`;
                pagerEl.innerHTML = `<span>Showing <strong>${showFrom}–${showTo}</strong> of <strong>${total}</strong></span><div class="pagination-custom m-0">${btns}</div>`;
                pagerEl.querySelectorAll('button.page-btn').forEach(b => {
                    b.addEventListener('click', () => {
                        const target = Number(b.getAttribute('data-p'));
                        if (target >= 1 && target <= totalPages && target !== page) {
                            page = target;
                            render();
                        }
                    });
                });
            }
        }
    }

    searchEl?.addEventListener('input', () => { page = 1; render(); });
    filters.forEach(f => {
        document.getElementById(f.id)?.addEventListener('change', () => { page = 1; render(); });
    });
    resetEl?.addEventListener('click', () => {
        if (searchEl) searchEl.value = '';
        filters.forEach(f => {
            const el = document.getElementById(f.id);
            if (el) el.value = '';
        });
        page = 1;
        render();
    });

    render();
    return { refresh: render, resetPage: () => { page = 1; render(); } };
};
