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

// ── DiceBear Avatars API (with automatic offline fallback to initial) ──
(function () {
    const avatarUrl = document.querySelector('meta[name="user-avatar-url"]')?.content || '';
    if (!avatarUrl) return;
    document.querySelectorAll('.topbar-user .user-avatar').forEach(el => {
        const fallbackHtml = el.innerHTML;
        const img = document.createElement('img');
        img.src = avatarUrl;
        img.alt = 'User Avatar';
        img.className = 'user-avatar-img';
        img.onerror = function () {
            el.innerHTML = fallbackHtml;
        };
        img.onload = function () {
            el.style.background = 'transparent';
        };
        el.innerHTML = '';
        el.appendChild(img);
    });
})();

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
