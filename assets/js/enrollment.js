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
    const quickEl = document.getElementById('quickAddStudent');

    if (!subjectIdEl || !nameEl || !listEl) {
        Swal.fire({ icon: 'error', title: 'Error', text: 'Enrollment form is missing from this page.' });
        return;
    }

    subjectIdEl.value = subjectId;
    nameEl.textContent = subjectName;
    const searchEl = document.getElementById('enrollStudentSearch');
    if (searchEl) searchEl.value = '';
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
    if (quickEl) {
        quickEl.innerHTML = '<option value="">Quick add one student...</option>';
    }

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
            populateQuickAdd(res.students || [], res.enrolled || []);
            if (saveBtn) saveBtn.disabled = false;
        })
        .catch(err => {
            console.error(err);
            Swal.fire({ icon: 'error', title: 'Error', text: 'Could not load class list. Please log in again or refresh the page.' });
        });
}

function renderEnrollmentBadges(enrollments) {
    if (!enrollments || !enrollments.length) {
        return '<div class="small text-muted mt-1">Not enrolled in any class yet</div>';
    }
    return '<div class="d-flex flex-wrap gap-1 mt-1">' + enrollments.map(function(e) {
        const cls = e.in_this_class ? 'badge-cat' : 'badge-enroll-other';
        const label = escapeHtml(e.subject_code) + ' — ' + escapeHtml(e.teacher_name || 'Instructor');
        return '<span class="' + cls + '" title="' + escapeHtml(e.subject_name || '') + '">' + label + '</span>';
    }).join('') + '</div>';
}

function renderStudentCheckboxes(students, enrolled) {
    let html = '';
    students.forEach(s => {
        const checked = isStudentEnrolled(s.id, enrolled) ? 'checked' : '';
        const meta = [s.student_number, s.section, s.username].filter(Boolean).join(' · ');
        html += `
            <label class="list-group-item d-flex gap-2 align-items-start student-item">
                <input class="form-check-input flex-shrink-0 mt-1" type="checkbox" value="${s.id}" ${checked}>
                <span class="flex-grow-1">
                    <span class="fw-600">${escapeHtml(s.full_name)}</span>
                    ${meta ? `<br><small class="text-muted">${escapeHtml(meta)}</small>` : ''}
                    ${renderEnrollmentBadges(s.enrollments)}
                </span>
            </label>`;
    });
    document.getElementById('studentList').innerHTML = html
        || '<div class="p-3 text-muted text-center">No students available to add yet.</div>';
}

function populateQuickAdd(students, enrolled) {
    const sel = document.getElementById('quickAddStudent');
    if (!sel) return;
    students.forEach(s => {
        if (isStudentEnrolled(s.id, enrolled)) return;
        const opt = document.createElement('option');
        opt.value = s.id;
        const quickMeta = [s.student_number, s.section].filter(Boolean).join(' · ');
        opt.textContent = s.full_name + (quickMeta ? ` (${quickMeta})` : '');
        sel.appendChild(opt);
    });
}

function quickEnrollStudent(sel) {
    const studentId = sel.value;
    if (!studentId) return;
    const subjectId = document.getElementById('enroll_subject_id').value;
    const base = document.querySelector('meta[name="base-url"]').content;
    const parseFn = typeof parseJsonResponse === 'function' ? parseJsonResponse : (r => r.json());
    const fd = new FormData();
    fd.append('action', 'enroll_student');
    fd.append('subject_id', subjectId);
    fd.append('student_id', studentId);
    fetch(base + '/ajax/subject.php', { method: 'POST', body: fd })
        .then(parseFn)
        .then(res => {
            if (res.success) {
                Swal.fire({ icon: 'success', title: 'Added', text: res.message, timer: 1200, showConfirmButton: false });
                openEnrollmentModal(subjectId, document.getElementById('enrollmentSubjectName').textContent);
            } else {
                Swal.fire({ icon: 'error', title: 'Error', text: res.message });
            }
            sel.value = '';
        })
        .catch(() => {
            sel.value = '';
            Swal.fire({ icon: 'error', title: 'Error', text: 'Could not enroll student. Please try again.' });
        });
}

function filterEnrollStudents() {
    const el = document.getElementById('enrollStudentSearch');
    if (!el) return;
    const val = el.value.toLowerCase();
    document.querySelectorAll('.student-item').forEach(item => {
        const matches = item.innerText.toLowerCase().includes(val);
        item.classList.toggle('d-flex', matches);
        item.classList.toggle('d-none', !matches);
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
