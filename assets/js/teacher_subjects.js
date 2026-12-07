/* teacher/subjects.php — class settings modal */
(function () {
    const baseUrl = document.querySelector('meta[name="base-url"]')?.content || '';
    const settingsEl = document.getElementById('settingsModal');
    if (!settingsEl || typeof bootstrap === 'undefined') return;

    const settingsModal = bootstrap.Modal.getOrCreateInstance(settingsEl);

    function updateSettingsWeightHint() {
        const q = parseFloat(document.getElementById('settings_quiz_weight')?.value) || 0;
        const a = 0;
        const t = q + a;
        const el = document.getElementById('settingsWeightHint');
        if (!el) return;
        el.textContent = 'Quiz weight: ' + t.toFixed(1) + '%' + (Math.abs(t - 100) < 0.01 ? ' (OK)' : ' (should be 100%)');
        el.className = 'small mb-0 ' + (Math.abs(t - 100) < 0.01 ? 'text-success' : 'text-danger');
    }

    ['settings_quiz_weight', 'settings_assign_weight'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.addEventListener('input', updateSettingsWeightHint);
    });

    document.querySelectorAll('.btn-class-settings').forEach(btn => {
        btn.addEventListener('click', function () {
            let s;
            try {
                s = JSON.parse(this.getAttribute('data-subject') || '{}');
            } catch (e) {
                Swal.fire({ icon: 'error', title: 'Error', text: 'Could not load class settings.' });
                return;
            }
            document.getElementById('settings_subject_id').value = s.id;
            document.getElementById('settingsSubjectLabel').textContent =
                (s.subject_code || '') + ' - ' + (s.subject_name || '');
            document.getElementById('settings_quiz_policy').value = s.quiz_score_policy || 'highest';
            document.getElementById('settings_grade_scale').value = s.grade_scale || 'percent';
            document.getElementById('settings_quiz_weight').value = s.quiz_category_weight ?? 100;
            document.getElementById('settings_assign_weight').value = 0;
            updateSettingsWeightHint();
            settingsModal.show();
        });
    });

    const saveBtn = document.getElementById('btnSaveClassSettings');
    if (saveBtn) {
        saveBtn.addEventListener('click', function () {
            const q = parseFloat(document.getElementById('settings_quiz_weight').value) || 0;
            const a = 0;
            if (Math.abs(q + a - 100) >= 0.01) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Weights must total 100%',
                    text: 'Quiz grade must equal 100%.'
                });
                return;
            }
            const parseFn = typeof parseJsonResponse === 'function' ? parseJsonResponse : (r => r.json());
            const fd = new FormData();
            fd.append('action', 'update_settings');
            fd.append('id', document.getElementById('settings_subject_id').value);
            fd.append('quiz_score_policy', document.getElementById('settings_quiz_policy').value);
            fd.append('grade_scale', document.getElementById('settings_grade_scale').value);
            fd.append('quiz_category_weight', q);
            fd.append('assignment_category_weight', '0');
            fetch(baseUrl + '/ajax/subject.php', { method: 'POST', body: fd })
                .then(parseFn)
                .then(res => {
                    if (res.success) {
                        Swal.fire({ icon: 'success', title: 'Saved', timer: 1200, showConfirmButton: false })
                            .then(() => location.reload());
                    } else {
                        Swal.fire({ icon: 'error', title: 'Error', text: res.message });
                    }
                })
                .catch(() => Swal.fire({ icon: 'error', title: 'Error', text: 'Could not save settings.' }));
        });
    }

    document.querySelectorAll('.btn-manage-class').forEach(btn => {
        btn.addEventListener('click', function () {
            const id = this.getAttribute('data-subject-id');
            const name = this.getAttribute('data-subject-name') || '';
            if (typeof openEnrollmentModal === 'function') {
                openEnrollmentModal(id, name);
            } else {
                Swal.fire({ icon: 'error', title: 'Error', text: 'Class list is not available. Refresh the page.' });
            }
        });
    });
})();
