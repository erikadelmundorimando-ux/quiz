<?php
// admin/teachers.php
require_once __DIR__ . '/../includes/config.php';
require_admin();

// Get all teachers with quiz counts
$res = mysqli_query($conn, "
    SELECT u.id, u.full_name, u.email, u.username,
        (SELECT COUNT(*) FROM quizzes q WHERE q.teacher_id = u.id) AS quiz_count
    FROM users u
    WHERE u.role = 'teacher'
    ORDER BY u.full_name ASC
");

$teachers = [];
while ($row = mysqli_fetch_assoc($res)) {
    $teachers[] = $row;
}

$pageTitle   = 'Manage Teachers';
$currentPage = 'teachers';
include __DIR__ . '/../includes/header.php';
?>
<meta name="base-url" content="<?= BASE_URL ?>">
<div class="app-layout">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-content">
    <div class="topbar">
        <div class="topbar-left">
            <button class="sidebar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
            <span class="topbar-title">Instructors</span>
        </div>
        <div class="topbar-right">
            <div class="topbar-user">
                <div class="user-avatar" style="background:#ef4444;"><i class="bi bi-shield-lock-fill"></i></div>
                <span><?= htmlspecialchars($_SESSION['full_name']) ?> (Admin)</span>
            </div>
        </div>
    </div>

    <div class="page-content">
        <div class="card-box">
            <div class="card-box-header">
                <span class="card-box-title">Teacher Directory</span>
                <div class="d-flex gap-2 flex-wrap">
                    <button class="btn btn-outline btn-sm" data-bs-toggle="modal" data-bs-target="#importTeachersModal">
                        <i class="bi bi-file-earmark-arrow-up"></i> Import CSV
                    </button>
                    <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addTeacherModal">
                        <i class="bi bi-person-plus-fill"></i> Add Teacher
                    </button>
                    <div class="search-bar">
                        <i class="bi bi-search"></i>
                        <input type="text" id="teacherSearch" placeholder="Search name or email...">
                    </div>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table-custom">
                    <thead>
                        <tr>
                            <th>Full Name</th>
                            <th>Email</th>
                            <th>Quizzes Created</th>
                            <th style="text-align:center">Action</th>
                        </tr>
                    </thead>
                    <tbody id="teacherTableBody">
                    <?php if (empty($teachers)): ?>
                        <tr><td colspan="4"><div class="empty-state"><i class="bi bi-people"></i><p>No teachers registered yet.</p></div></td></tr>
                    <?php else: ?>
                        <?php foreach ($teachers as $t): ?>
                        <tr>
                            <td class="fw-700"><?= htmlspecialchars($t['full_name']) ?></td>
                            <td class="text-muted-sm"><?= htmlspecialchars($t['email']) ?></td>
                            <td><span class="badge-cat"><?= $t['quiz_count'] ?></span></td>
                            <td style="text-align:center">
                                <button class="btn-icon view" title="Edit Teacher" onclick='openEditTeacherModal(<?= (int) $t['id'] ?>, <?= json_encode((string) $t['full_name'], JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= json_encode((string) $t['username'], JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= json_encode((string) $t['email'], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                                    <i class="bi bi-pencil-square" style="color: var(--accent-cyan)"></i>
                                </button>
                                <button class="btn-icon del" title="Delete Teacher" onclick='deleteTeacher(<?= (int) $t['id'] ?>, <?= json_encode((string) $t['full_name'], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                                    <i class="bi bi-trash3"></i>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Add Teacher Modal -->
<div class="modal fade" id="addTeacherModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Register New Instructor</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="addTeacherForm">
                    <div class="row mb-3">
                        <div class="col-6">
                            <label class="form-label">First Name</label>
                            <div class="input-icon">
                                <i class="bi bi-person"></i>
                                <input type="text" class="form-control" id="t_firstname" placeholder="Erika" required>
                            </div>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Last Name</label>
                            <div class="input-icon">
                                <i class="bi bi-person"></i>
                                <input type="text" class="form-control" id="t_lastname" placeholder="Rimando" required>
                            </div>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email Address</label>
                        <div class="input-icon">
                            <i class="bi bi-envelope"></i>
                            <input type="email" class="form-control" id="t_email" placeholder="teacher@email.com" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Username</label>
                        <div class="input-icon">
                            <i class="bi bi-at"></i>
                            <input type="text" class="form-control" id="t_username" placeholder="username" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Password</label>
                        <div class="input-icon">
                            <i class="bi bi-lock"></i>
                            <input type="password" class="form-control" id="t_password" placeholder="Min. 6 characters" required>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="saveTeacherBtn" onclick="saveTeacher()">Create Teacher</button>
            </div>
        </div>
    </div>
</div>

<!-- Import Teachers CSV Modal -->
<div class="modal fade" id="importTeachersModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-file-earmark-spreadsheet me-2 text-primary"></i>Import Teachers via CSV</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-3">
                    Upload a CSV file to bulk-register instructor accounts.
                    Leave <code>password</code> blank to assign the default password <strong>123456</strong>.
                </p>
                <div class="mb-3">
                    <a href="<?= BASE_URL ?>/teacher_import_template.csv" download class="btn btn-outline btn-sm">
                        <i class="bi bi-download"></i> Download CSV Template
                    </a>
                </div>
                <form id="importTeachersForm" onsubmit="return false;">
                    <div class="mb-2">
                        <label class="form-label">CSV File *</label>
                        <input type="file" class="form-control" id="csv_teacher_file" accept=".csv,text/csv" required>
                        <div class="form-text">Columns: <code>first_name, last_name, email, username, password</code> (max 300 rows, 2 MB).</div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="importTeachersCsvBtn" onclick="importTeachersCsv()">
                    <i class="bi bi-upload"></i> Import Teachers
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Edit Teacher Modal -->
<div class="modal fade" id="editTeacherModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit Instructor Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="editTeacherForm">
                    <input type="hidden" id="edit_t_id">
                    <div class="row mb-3">
                        <div class="col-6">
                            <label class="form-label">First Name</label>
                            <div class="input-icon">
                                <i class="bi bi-person"></i>
                                <input type="text" class="form-control" id="edit_t_firstname" required>
                            </div>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Last Name</label>
                            <div class="input-icon">
                                <i class="bi bi-person"></i>
                                <input type="text" class="form-control" id="edit_t_lastname" required>
                            </div>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email Address</label>
                        <div class="input-icon">
                            <i class="bi bi-envelope"></i>
                            <input type="email" class="form-control" id="edit_t_email" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Username</label>
                        <div class="input-icon">
                            <i class="bi bi-at"></i>
                            <input type="text" class="form-control" id="edit_t_username" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">New Password (Leave blank to keep current)</label>
                        <div class="input-icon">
                            <i class="bi bi-lock"></i>
                            <input type="password" class="form-control" id="edit_t_password" placeholder="New password (optional)">
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="updateTeacherBtn" onclick="updateTeacher()">Save Changes</button>
            </div>
        </div>
    </div>
</div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>

<script>
// Live search
document.getElementById('teacherSearch').addEventListener('input', function() {
    var q = this.value.toLowerCase();
    document.querySelectorAll('#teacherTableBody tr').forEach(function(row) {
        row.style.display = row.textContent.toLowerCase().includes(q) ? '' : 'none';
    });
});

// Delete teacher with confirmation
function deleteTeacher(id, name) {
    Swal.fire({
        title: 'Delete Instructor?',
        text: 'Delete instructor account for ' + name + '? (Instructors with assigned classes or quizzes must be reassigned first.)',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#ef4444',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Yes, delete instructor'
    }).then((result) => {
        if (result.isConfirmed) {
            var data = new FormData();
            data.append('action', 'delete_teacher');
            data.append('id', id);
            fetch('<?= BASE_URL ?>/ajax/admin_actions.php', { method: 'POST', body: data })
            .then(parseJsonResponse)
            .then(res => {
                if (res.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Deleted!',
                        text: 'Instructor record has been removed.',
                        timer: 1500,
                        showConfirmButton: false
                    }).then(() => location.reload());
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Error',
                        text: res.message || 'Could not delete instructor.'
                    });
                }
            })
            .catch(() => Swal.fire('Error', 'Server connection failed.', 'error'));
        }
    });
}

// Save teacher via AJAX
function saveTeacher() {
    const btn       = document.getElementById('saveTeacherBtn');
    if (btn && btn.disabled) return;
    const firstname = document.getElementById('t_firstname').value.trim();
    const lastname  = document.getElementById('t_lastname').value.trim();
    const email     = document.getElementById('t_email').value.trim();
    const username  = document.getElementById('t_username').value.trim();
    const password  = document.getElementById('t_password').value;

    if (!firstname || !lastname || !email || !username || !password) {
        Swal.fire('Error', 'Please fill in all fields.', 'error');
        return;
    }

    if (password.length < 6) {
        Swal.fire('Error', 'Password must be at least 6 characters.', 'error');
        return;
    }

    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Creating...';

    const fd = new FormData();
    fd.append('action',     'register');
    fd.append('first_name', firstname);
    fd.append('last_name',  lastname);
    fd.append('email',      email);
    fd.append('username',   username);
    fd.append('password',   password);
    fd.append('role',       'teacher');

    fetch('<?= BASE_URL ?>/ajax/auth.php', { method: 'POST', body: fd })
    .then(parseJsonResponse)
    .then(data => {
        if (data.success) {
            Swal.fire({
                icon: 'success',
                title: 'Instructor Created!',
                text: 'New teacher account has been registered.',
                timer: 1500,
                showConfirmButton: false
            }).then(() => location.reload());
        } else {
            Swal.fire('Error', data.message || 'Failed to create teacher.', 'error');
            btn.disabled = false;
            btn.innerHTML = 'Create Teacher';
        }
    })
    .catch(err => {
        Swal.fire('Error', 'Server connection failed.', 'error');
        btn.disabled = false;
        btn.innerHTML = 'Create Teacher';
    });
}

// Open Edit Teacher Modal
function openEditTeacherModal(id, fullname, username, email) {
    document.getElementById('edit_t_id').value = id;
    
    // Split fullname
    var parts = fullname.trim().split(/\s+/);
    var lastname = parts.length > 1 ? parts.pop() : '';
    var firstname = parts.join(' ');

    document.getElementById('edit_t_firstname').value = firstname;
    document.getElementById('edit_t_lastname').value = lastname;
    document.getElementById('edit_t_username').value = username;
    document.getElementById('edit_t_email').value = email;
    document.getElementById('edit_t_password').value = '';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('editTeacherModal')).show();
}

// Save teacher updates via AJAX
function updateTeacher() {
    const btn       = document.getElementById('updateTeacherBtn');
    if (btn && btn.disabled) return;
    const id        = document.getElementById('edit_t_id').value;
    const firstname = document.getElementById('edit_t_firstname').value.trim();
    const lastname  = document.getElementById('edit_t_lastname').value.trim();
    const email     = document.getElementById('edit_t_email').value.trim();
    const username  = document.getElementById('edit_t_username').value.trim();
    const password  = document.getElementById('edit_t_password').value;

    if (!firstname || !lastname || !email || !username) {
        Swal.fire('Error', 'First Name, Last Name, Email, and Username are required.', 'error');
        return;
    }
    if (password !== '' && password.length < 6) {
        Swal.fire('Error', 'New password must be at least 6 characters.', 'error');
        return;
    }

    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Saving...';

    const fd = new FormData();
    fd.append('action',     'update_teacher');
    fd.append('id',         id);
    fd.append('first_name', firstname);
    fd.append('last_name',  lastname);
    fd.append('email',      email);
    fd.append('username',   username);
    fd.append('password',   password);

    fetch('<?= BASE_URL ?>/ajax/admin_actions.php', { method: 'POST', body: fd })
    .then(parseJsonResponse)
    .then(data => {
        if (data.success) {
            Swal.fire({
                icon: 'success',
                title: 'Instructor Updated!',
                text: 'Changes saved successfully.',
                timer: 1500,
                showConfirmButton: false
            }).then(() => location.reload());
        } else {
            Swal.fire('Error', data.message || 'Failed to update teacher.', 'error');
            btn.disabled = false;
            btn.innerHTML = 'Save Changes';
        }
    })
    .catch(err => {
        Swal.fire('Error', 'Server connection failed.', 'error');
        btn.disabled = false;
        btn.innerHTML = 'Save Changes';
    });
}

function importTeachersCsv() {
    const fileInput = document.getElementById('csv_teacher_file');
    const file = fileInput?.files?.[0];
    if (!file) {
        Swal.fire('File Required', 'Please select a .csv file to upload.', 'warning');
        return;
    }

    const btn = document.getElementById('importTeachersCsvBtn');
    const origHtml = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Importing...';

    const fd = new FormData();
    fd.append('action', 'import_teachers_csv');
    fd.append('csv_file', file);

    fetch('<?= BASE_URL ?>/ajax/admin_actions.php', { method: 'POST', body: fd })
    .then(parseJsonResponse)
    .then(data => {
        btn.disabled = false;
        btn.innerHTML = origHtml;
        if (fileInput) fileInput.value = '';

        let html = `<p class="mb-2">${escHtml(data.message || '')}</p>`;
        if (data.default_pw_count > 0) {
            html += `<p class="small text-muted mb-2">Default password <code>${escHtml(data.default_password || '123456')}</code> applied to ${data.default_pw_count} account(s).</p>`;
        }
        if (Array.isArray(data.skipped) && data.skipped.length > 0) {
            html += `<div class="text-start small border rounded p-2 bg-light" style="max-height:180px;overflow-y:auto"><strong>Skipped rows:</strong><ul class="mb-0 ps-3 mt-1">`
                  + data.skipped.map(s => `<li>${escHtml(s)}</li>`).join('')
                  + `</ul></div>`;
        }

        Swal.fire({
            icon: data.success ? (data.skipped_count > 0 ? 'warning' : 'success') : 'error',
            title: data.success ? 'Import Complete' : 'Import Failed',
            html,
            width: '560px'
        }).then(() => {
            if (data.imported > 0) location.reload();
        });
    })
    .catch(() => {
        btn.disabled = false;
        btn.innerHTML = origHtml;
        Swal.fire('Error', 'Server connection failed while importing CSV.', 'error');
    });
}

document.getElementById('addTeacherModal')?.addEventListener('hidden.bs.modal', () => {
    document.getElementById('addTeacherForm')?.reset();
});
document.getElementById('importTeachersModal')?.addEventListener('hidden.bs.modal', () => {
    document.getElementById('importTeachersForm')?.reset();
});
</script>
