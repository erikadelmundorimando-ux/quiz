/* Shared class enrollment UI (teacher + admin) */

function getEnrollmentModal() {
    const el = document.getElementById('enrollmentModal');
    if (!el || typeof bootstrap === 'undefined') {
        return null;
    }
    return bootstrap.Modal.getOrCreateInstance(el);
}

function isStudentEnrolled(studentId, enrolled) {
    const id = Number(studentId);
    return enrolled.some(eid => Number(eid) === id);
}

function openEnrollmentModal(subjectId, subjectName) {
    const modal = getEnrollmentModal();
    if (!modal) {
        if (typeof Swal !== 'undefined') {
            Swal.fire({ icon: 'error', title: 'Error', text: 'Class list dialog could not be opened. Refresh the page and try again.' });
        }
        return;
    }

    const subjectIdEl = document.getElementById('enroll_subject_id');
    const nameEl = document.getElementById('enrollmentSubjectName');
    const listEl = document.getElementById('studentList');

    if (!subjectIdEl || !nameEl || !listEl) {
        Swal.fire({ icon: 'error', title: 'Error', text: 'Enrollment form is missing from this page.' });
        return;
    }

    subjectIdEl.value = subjectId;
    nameEl.textContent = subjectName;
    const searchEl = document.getElementById('enrollStudentSearch');
    if (searchEl) searchEl.value = '';
    window._enrollFilterMode = 'all';
    document.querySelectorAll('[data-enroll-filter]').forEach(b => {
        const isAll = b.getAttribute('data-enroll-filter') === 'all';
        b.classList.toggle('btn-primary', isAll);
        b.classList.toggle('btn-outline-secondary', !isAll);
    });
    const regForm = document.getElementById('registerEnrollForm');
    if (regForm) regForm.reset();
    const csvFile = document.getElementById('enroll_csv_file');
    if (csvFile) csvFile.value = '';
    const existingTabBtn = document.querySelector('#enrollmentModal [data-bs-target="#tabExisting"]');
    if (existingTabBtn && typeof bootstrap !== 'undefined') {
        bootstrap.Tab.getOrCreateInstance(existingTabBtn).show();
    }
    const saveBtn = document.getElementById('saveEnrollmentsBtn');
    if (saveBtn) {
        saveBtn.style.display = '';
        saveBtn.disabled = true;
    }
    const modalEl = document.getElementById('enrollmentModal');
    if (modalEl && !modalEl.dataset.tabListenerBound) {
        modalEl.dataset.tabListenerBound = '1';
        modalEl.addEventListener('shown.bs.tab', (ev) => {
            const target = ev.target?.getAttribute('data-bs-target');
            const sb = document.getElementById('saveEnrollmentsBtn');
            if (sb) sb.style.display = (target === '#tabExisting') ? '' : 'none';
        });
    }
    listEl.innerHTML = '<div class="text-center p-3 text-muted">Loading students...</div>';

    modal.show();

    const base = document.querySelector('meta[name="base-url"]')?.content || '';
    const parseFn = typeof parseJsonResponse === 'function' ? parseJsonResponse : (r => r.json());

    fetch(`${base}/ajax/subject.php?action=get_enrollments&subject_id=${encodeURIComponent(subjectId)}`)
        .then(parseFn)
        .then(res => {
            if (!res.success) {
                Swal.fire({ icon: 'error', title: 'Error', text: res.message || 'Could not load students.' });
                return;
            }
            renderStudentCheckboxes(res.students || [], res.enrolled || []);
            if (saveBtn) saveBtn.disabled = false;
        })
        .catch(err => {
            console.error(err);
            Swal.fire({ icon: 'error', title: 'Error', text: 'Could not load class list. Please log in again or refresh the page.' });
        });
}

function updateEnrollCounts() {
    const items = Array.from(document.querySelectorAll('#studentList .student-item'));
    const enrolled = items.filter(i => i.querySelector('input[type="checkbox"]')?.checked).length;
    const badge = document.getElementById('enrollCountBadge');
    if (badge) badge.textContent = String(enrolled);
}

function renderStudentCheckboxes(students, enrolled) {
    // Sort enrolled students to the top, then alphabetically by name
    const sorted = [...students].sort((a, b) => {
        const ae = isStudentEnrolled(a.id, enrolled) ? 0 : 1;
        const be = isStudentEnrolled(b.id, enrolled) ? 0 : 1;
        if (ae !== be) return ae - be;
        return String(a.full_name || '').localeCompare(String(b.full_name || ''));
    });

    let html = '';
    sorted.forEach(s => {
        const isIn = isStudentEnrolled(s.id, enrolled);
        const checked = isIn ? 'checked' : '';
        const secLabel = [s.section, s.year_level].filter(Boolean).join(' · ');
        const secBadge = secLabel ? `<span class="badge bg-light text-dark border fw-normal">${escapeHtml(secLabel)}</span>` : '';
        const idText = s.student_number ? `<span class="text-muted small">${escapeHtml(s.student_number)}</span>` : '';
        const statusBadge = isIn
            ? '<span class="badge bg-success-subtle text-success enroll-status-pill">In Class</span>'
            : '<span class="badge bg-light text-muted border enroll-status-pill">Not in class</span>';
        html += `
            <label class="list-group-item d-flex gap-3 align-items-center justify-content-between student-item py-2" style="cursor:pointer;">
                <div class="d-flex gap-2 align-items-center min-w-0">
                    <input class="form-check-input flex-shrink-0 m-0" type="checkbox" value="${s.id}" ${checked} onchange="onEnrollToggle(this)">
                    <div class="min-w-0">
                        <div class="fw-600 text-truncate">${escapeHtml(s.full_name)}</div>
                        <div class="d-flex align-items-center gap-2 flex-wrap mt-1">${secBadge}${idText}</div>
                    </div>
                </div>
                <div class="flex-shrink-0">${statusBadge}</div>
            </label>`;
    });
    document.getElementById('studentList').innerHTML = html
        || '<div class="p-3 text-muted text-center">No students available yet.</div>';
    updateEnrollCounts();
}

function onEnrollToggle(checkbox) {
    const item = checkbox.closest('.student-item');
    const pill = item?.querySelector('.enroll-status-pill');
    if (pill) {
        if (checkbox.checked) {
            pill.className = 'badge bg-success-subtle text-success enroll-status-pill';
            pill.textContent = 'In Class';
        } else {
            pill.className = 'badge bg-light text-muted border enroll-status-pill';
            pill.textContent = 'Not in class';
        }
    }
    updateEnrollCounts();
    filterEnrollStudents();
}

function setEnrollFilter(mode, btn) {
    window._enrollFilterMode = mode;
    document.querySelectorAll('[data-enroll-filter]').forEach(b => {
        const active = b === btn;
        b.classList.toggle('btn-primary', active);
        b.classList.toggle('btn-outline-secondary', !active);
    });
    filterEnrollStudents();
}

function filterEnrollStudents() {
    const el = document.getElementById('enrollStudentSearch');
    const val = (el ? el.value : '').toLowerCase().trim();
    const mode = window._enrollFilterMode || 'all';
    document.querySelectorAll('#studentList .student-item').forEach(item => {
        const checked = !!item.querySelector('input[type="checkbox"]')?.checked;
        const matchText = !val || item.innerText.toLowerCase().includes(val);
        const matchMode = mode === 'all' || (mode === 'enrolled' && checked) || (mode === 'unenrolled' && !checked);
        const show = matchText && matchMode;
        item.classList.toggle('d-flex', show);
        item.classList.toggle('d-none', !show);
    });
}

function saveEnrollments() {
    const saveBtn = document.getElementById('saveEnrollmentsBtn');
    if (saveBtn && saveBtn.disabled) return;
    const subjectId = document.getElementById('enroll_subject_id').value;
    const checkboxes = document.querySelectorAll('#studentList input[type="checkbox"]:checked');
    const studentIds = Array.from(checkboxes).map(c => c.value);
    const base = document.querySelector('meta[name="base-url"]').content;
    const parseFn = typeof parseJsonResponse === 'function' ? parseJsonResponse : (r => r.json());
    if (saveBtn) saveBtn.disabled = true;
    const fd = new FormData();
    fd.append('action', 'save_enrollments');
    fd.append('subject_id', subjectId);
    studentIds.forEach(id => fd.append('student_ids[]', id));
    fetch(base + '/ajax/subject.php', { method: 'POST', body: fd })
        .then(parseFn)
        .then(res => {
            if (saveBtn) saveBtn.disabled = false;
            if (res.success) {
                Swal.fire({ icon: 'success', title: 'Saved', text: res.message, timer: 1500, showConfirmButton: false })
                    .then(() => location.reload());
            } else {
                Swal.fire({ icon: 'error', title: 'Error', text: res.message });
            }
        })
        .catch(() => {
            if (saveBtn) saveBtn.disabled = false;
            Swal.fire({ icon: 'error', title: 'Error', text: 'Could not save class list. Please try again.' });
        });
}

function registerAndEnroll() {
    const form = document.getElementById('registerEnrollForm');
    if (!form.checkValidity()) { form.reportValidity(); return; }
    const btn = document.getElementById('registerEnrollBtn');
    const subjectId = document.getElementById('enroll_subject_id').value;
    const base = document.querySelector('meta[name="base-url"]').content;
    const parseFn = typeof parseJsonResponse === 'function' ? parseJsonResponse : (r => r.json());
    btn.disabled = true;
    const fd = new FormData();
    fd.append('action', 'register_and_enroll');
    fd.append('subject_id', subjectId);
    fd.append('first_name', document.getElementById('reg_firstname').value.trim());
    fd.append('last_name', document.getElementById('reg_lastname').value.trim());
    fd.append('student_number', document.getElementById('reg_student_number').value.trim());
    fd.append('section', document.getElementById('reg_section').value.trim());
    fd.append('email', document.getElementById('reg_email').value.trim());
    fd.append('username', document.getElementById('reg_username').value.trim());
    fd.append('password', document.getElementById('reg_password').value);
    fetch(base + '/ajax/subject.php', { method: 'POST', body: fd })
        .then(parseFn)
        .then(res => {
            btn.disabled = false;
            if (res.success) {
                Swal.fire({ icon: 'success', title: 'Registered', text: res.message, timer: 1800, showConfirmButton: false })
                    .then(() => location.reload());
            } else {
                Swal.fire({ icon: 'error', title: 'Error', text: res.message });
            }
        })
        .catch(() => {
            btn.disabled = false;
            Swal.fire({ icon: 'error', title: 'Error', text: 'Server connection failed.' });
        });
}

function importClassCsv() {
    const subjectId = document.getElementById('enroll_subject_id')?.value || '';
    const fileInput = document.getElementById('enroll_csv_file');
    const file = fileInput?.files?.[0];
    if (!subjectId) {
        Swal.fire({ icon: 'error', title: 'Error', text: 'No target class selected.' });
        return;
    }
    if (!file) {
        Swal.fire({ icon: 'warning', title: 'File Required', text: 'Please select a .csv file to upload.' });
        return;
    }

    const btn = document.getElementById('enrollCsvBtn');
    const origHtml = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Importing...';

    const base = document.querySelector('meta[name="base-url"]')?.content || '';
    const parseFn = typeof parseJsonResponse === 'function' ? parseJsonResponse : (r => r.json());
    const fd = new FormData();
    fd.append('action', 'import_students_csv');
    fd.append('subject_id', subjectId);
    fd.append('csv_file', file);

    fetch(base + '/ajax/subject.php', { method: 'POST', body: fd })
        .then(parseFn)
        .then(res => {
            btn.disabled = false;
            btn.innerHTML = origHtml;
            if (fileInput) fileInput.value = '';

            let html = `<p class="mb-2">${escapeHtml(res.message || '')}</p>`;
            if (res.default_pw_count > 0) {
                html += `<p class="small text-muted mb-2">Default password <code>${escapeHtml(res.default_password || '123456')}</code> applied to ${res.default_pw_count} new account(s).</p>`;
            }
            if (Array.isArray(res.skipped) && res.skipped.length > 0) {
                html += `<div class="text-start small border rounded p-2 bg-light" style="max-height:180px;overflow-y:auto"><strong>Skipped rows:</strong><ul class="mb-0 ps-3 mt-1">`
                      + res.skipped.map(s => `<li>${escapeHtml(s)}</li>`).join('')
                      + `</ul></div>`;
            }

            Swal.fire({
                icon: res.success ? (res.skipped_count > 0 ? 'warning' : 'success') : 'error',
                title: res.success ? 'Import Complete' : 'Import Failed',
                html,
                width: '560px'
            }).then(() => {
                if ((res.imported || 0) > 0 || (res.enrolled_existing || 0) > 0) {
                    location.reload();
                }
            });
        })
        .catch(() => {
            btn.disabled = false;
            btn.innerHTML = origHtml;
            Swal.fire({ icon: 'error', title: 'Error', text: 'Server connection failed while importing CSV.' });
        });
}

function escapeHtml(str) {
    return String(str || '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}
