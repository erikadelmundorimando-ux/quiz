<?php
// admin/students.php
require_once __DIR__ . '/../includes/config.php';
require_admin();

// Show the cohort section, teachers from enrolled classes, and quiz activity.
$res = mysqli_query($conn, "
    SELECT u.id, u.full_name, u.email, u.username, u.student_number, u.section_id,
        COALESCE(CONCAT_WS(' · ', NULLIF(sec.program,''), NULLIF(sec.year_level,''), NULLIF(sec.section_code,''), NULLIF(sec.school_year,'')), u.section) AS section,
        (SELECT GROUP_CONCAT(DISTINCT t.full_name ORDER BY t.full_name SEPARATOR ', ')
         FROM enrollments e JOIN subjects s ON s.id=e.subject_id JOIN users t ON t.id=s.teacher_id
         WHERE e.student_id=u.id AND (sec.school_year IS NULL OR s.school_year=sec.school_year)) AS teacher_name,
        (SELECT COUNT(*) FROM results r WHERE r.student_id = u.id)                    AS quiz_count
    FROM users u
    LEFT JOIN sections sec ON sec.id = u.section_id
    WHERE u.role = 'student'
    ORDER BY u.full_name ASC
");

$students = [];
while ($row = mysqli_fetch_assoc($res)) {
    $students[] = $row;
}

$sections_list = list_sections();

$pageTitle   = 'Manage Students';
$currentPage = 'students';
include __DIR__ . '/../includes/header.php';
?>
<meta name="base-url" content="<?= BASE_URL ?>">
<div class="app-layout">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-content">
    <div class="topbar">
        <div class="topbar-left">
            <button class="sidebar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
            <span class="topbar-title">Students</span>
        </div>
        <div class="topbar-right">
            <div class="topbar-user">
                <div class="user-avatar" style="background:#ef4444;"><i class="bi bi-shield-lock-fill"></i></div>
                <span><?= htmlspecialchars($_SESSION['full_name']) ?> (Admin)</span>
            </div>
        </div>
    </div>

    <div class="page-content">
        <div class="alert alert-info py-2 small"><strong>College section:</strong> A student belongs to one program, year level, section, and school year roster. Their teachers come from the classes assigned to that section.</div>
        <div class="card-box">
            <div class="card-box-header">
                <span class="card-box-title">Student Directory</span>
                <div class="d-flex gap-2">
                    <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addStudentModal">
                        <i class="bi bi-person-plus-fill"></i> Add Student
                    </button>
                    <div class="search-bar">
                        <i class="bi bi-search"></i>
                        <input type="text" id="studentSearch" placeholder="Search name, email, or teacher...">
                    </div>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table-custom">
                    <thead>
                        <tr>
                            <th>Full Name</th>
                            <th>Student ID</th>
            <th>College Section</th>
                            <th>Email</th>
                            <th>Teachers</th>
                            <th>Quizzes Taken</th>
                            <th style="text-align:center">Action</th>
                        </tr>
                    </thead>
                    <tbody id="studentTableBody">
                    <?php if (empty($students)): ?>
                        <tr><td colspan="7"><div class="empty-state"><i class="bi bi-people"></i><p>No students registered yet.</p></div></td></tr>
                    <?php else: ?>
                        <?php foreach ($students as $s): ?>
                        <tr>
                            <td class="fw-700"><?= htmlspecialchars($s['full_name']) ?></td>
                            <td class="text-muted-sm"><?= $s['student_number'] ? htmlspecialchars($s['student_number']) : '—' ?></td>
                            <td class="text-muted-sm"><?= $s['section'] ? htmlspecialchars($s['section']) : '—' ?></td>
                            <td class="text-muted-sm"><?= htmlspecialchars($s['email']) ?></td>
                            <td>
                                <?php if ($s['teacher_name']): ?>
                                    <span class="badge-cat" style="background: rgba(6, 182, 212, 0.08); color: var(--accent-cyan); border: 1px solid rgba(6, 182, 212, 0.15); padding: 4px 8px; border-radius: 6px; font-weight: 600; font-size: 0.8rem;">
                                        <i class="bi bi-mortarboard me-1"></i> <?= htmlspecialchars($s['teacher_name']) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-muted" style="font-size: 0.8rem; font-style: italic;">Unassigned</span>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge-cat"><?= $s['quiz_count'] ?></span></td>
                            <td style="text-align:center">
                                <button class="btn-icon view" title="Edit Student" onclick="openEditStudentModal(<?= $s['id'] ?>, '<?= htmlspecialchars(addslashes($s['full_name'])) ?>', '<?= htmlspecialchars(addslashes($s['username'])) ?>', '<?= htmlspecialchars(addslashes($s['email'])) ?>', '<?= $s['section_id'] ?? '' ?>', '<?= htmlspecialchars(addslashes($s['student_number'] ?? '')) ?>')">
                                    <i class="bi bi-pencil-square" style="color: var(--accent-cyan)"></i>
                                </button>
                                <button class="btn-icon del" title="Delete Student" onclick="deleteStudent(<?= $s['id'] ?>, '<?= htmlspecialchars(addslashes($s['full_name'])) ?>')">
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

<!-- Add Student Modal -->
<div class="modal fade" id="addStudentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Register New Student</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="addStudentForm">
                    <div class="row mb-3">
                        <div class="col-6">
                            <label class="form-label">First Name</label>
                            <div class="input-icon">
                                <i class="bi bi-person"></i>
                                <input type="text" class="form-control" id="s_firstname" placeholder="Erika" required>
                            </div>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Last Name</label>
                            <div class="input-icon">
                                <i class="bi bi-person"></i>
                                <input type="text" class="form-control" id="s_lastname" placeholder="Rimando" required>
                            </div>
                        </div>
                    </div>
                    <div class="row mb-3">
                        <div class="col-6">
                            <label class="form-label">Student ID #</label>
                            <input type="text" class="form-control" id="s_student_number" placeholder="e.g. 2025-001">
                        </div>
                        <div class="col-6">
                            <label class="form-label">College section *</label>
                            <select class="form-select" id="s_section_id" required><option value="">Choose program, year, and section...</option><?php foreach($sections_list as $sec): ?><option value="<?= $sec['id'] ?>"><?= htmlspecialchars(($sec['program'] ?: 'Program not set').' · '.($sec['year_level'] ?: 'Year not set').' · '.$sec['section_code'].' · '.$sec['school_year']) ?></option><?php endforeach; ?></select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email Address</label>
                        <div class="input-icon">
                            <i class="bi bi-envelope"></i>
                            <input type="email" class="form-control" id="s_email" placeholder="student@email.com" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Username</label>
                        <div class="input-icon">
                            <i class="bi bi-at"></i>
                            <input type="text" class="form-control" id="s_username" placeholder="username" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Password</label>
                        <div class="input-icon">
                            <i class="bi bi-lock"></i>
                            <input type="password" class="form-control" id="s_password" placeholder="Min. 6 characters" required>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="saveStudentBtn" onclick="saveStudent()">Create Student</button>
            </div>
        </div>
    </div>
</div>

<!-- Edit Student Modal -->
<div class="modal fade" id="editStudentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit Student Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="editStudentForm">
                    <input type="hidden" id="edit_s_id">
                    <div class="row mb-3">
                        <div class="col-6">
                            <label class="form-label">First Name</label>
                            <div class="input-icon">
                                <i class="bi bi-person"></i>
                                <input type="text" class="form-control" id="edit_s_firstname" required>
                            </div>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Last Name</label>
                            <div class="input-icon">
                                <i class="bi bi-person"></i>
                                <input type="text" class="form-control" id="edit_s_lastname" required>
                            </div>
                        </div>
                    </div>
                    <div class="row mb-3">
                        <div class="col-6">
                            <label class="form-label">Student ID #</label>
                            <input type="text" class="form-control" id="edit_s_student_number">
                        </div>
                        <div class="col-6">
                            <label class="form-label">Section</label>
                            <select class="form-select" id="edit_s_section_id" required><option value="">Choose program, year, and section...</option><?php foreach($sections_list as $sec): ?><option value="<?= $sec['id'] ?>"><?= htmlspecialchars(($sec['program'] ?: 'Program not set').' · '.($sec['year_level'] ?: 'Year not set').' · '.$sec['section_code'].' · '.$sec['school_year']) ?></option><?php endforeach; ?></select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email Address</label>
                        <div class="input-icon">
                            <i class="bi bi-envelope"></i>
                            <input type="email" class="form-control" id="edit_s_email" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Username</label>
                        <div class="input-icon">
                            <i class="bi bi-at"></i>
                            <input type="text" class="form-control" id="edit_s_username" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">New Password (Leave blank to keep current)</label>
                        <div class="input-icon">
                            <i class="bi bi-lock"></i>
                            <input type="password" class="form-control" id="edit_s_password" placeholder="New password (optional)">
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="updateStudentBtn" onclick="updateStudent()">Save Changes</button>
            </div>
        </div>
    </div>
</div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>

<script>
// Live search
document.getElementById('studentSearch').addEventListener('input', function() {
    var q = this.value.toLowerCase();
    document.querySelectorAll('#studentTableBody tr').forEach(function(row) {
        row.style.display = row.textContent.toLowerCase().includes(q) ? '' : 'none';
    });
});

// Delete student with confirmation
function deleteStudent(id, name) {
    Swal.fire({
        title: 'Delete Student?',
        text: 'All quiz and assignment records for ' + name + ' will be permanently removed.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#ef4444',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Yes, delete student'
    }).then((result) => {
        if (result.isConfirmed) {
            var data = new FormData();
            data.append('action', 'delete_student');
            data.append('id', id);
            fetch('<?= BASE_URL ?>/ajax/admin_actions.php', { method: 'POST', body: data })
            .then(parseJsonResponse)
            .then(res => {
                if (res.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Deleted!',
                        text: 'Student record has been removed.',
                        timer: 1500,
                        showConfirmButton: false
                    }).then(() => location.reload());
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Error',
                        text: res.message || 'Could not delete student.'
                    });
                }
            });
        }
    });
}

// Save student via AJAX
function saveStudent() {
    const firstname = document.getElementById('s_firstname').value.trim();
    const lastname  = document.getElementById('s_lastname').value.trim();
    const email     = document.getElementById('s_email').value.trim();
    const username  = document.getElementById('s_username').value.trim();
    const password  = document.getElementById('s_password').value;
    const sectionId = document.getElementById('s_section_id').value;
    const btn       = document.getElementById('saveStudentBtn');

    if (!firstname || !lastname || !email || !username || !password || !sectionId) {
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
    fd.append('role',       'student');
    fd.append('student_number', document.getElementById('s_student_number').value.trim());
    fd.append('section_id', sectionId);

    fetch('<?= BASE_URL ?>/ajax/auth.php', { method: 'POST', body: fd })
    .then(parseJsonResponse)
    .then(data => {
        if (data.success) {
            Swal.fire({
                icon: 'success',
                title: 'Student Created!',
                text: 'New student account has been registered and assigned.',
                timer: 1500,
                showConfirmButton: false
            }).then(() => location.reload());
        } else {
            Swal.fire('Error', data.message || 'Failed to create student.', 'error');
            btn.disabled = false;
            btn.innerHTML = 'Create Student';
        }
    })
    .catch(err => {
        Swal.fire('Error', 'Server connection failed.', 'error');
        btn.disabled = false;
        btn.innerHTML = 'Create Student';
    });
}

// Open Edit Student Modal
function openEditStudentModal(id, fullname, username, email, sectionId, studentNumber) {
    document.getElementById('edit_s_id').value = id;
    
    // Split fullname
    var parts = fullname.trim().split(/\s+/);
    var lastname = parts.length > 1 ? parts.pop() : '';
    var firstname = parts.join(' ');

    document.getElementById('edit_s_firstname').value = firstname;
    document.getElementById('edit_s_lastname').value = lastname;
    document.getElementById('edit_s_username').value = username;
    document.getElementById('edit_s_email').value = email;
    document.getElementById('edit_s_student_number').value = studentNumber || '';
    document.getElementById('edit_s_section_id').value = sectionId || '';
    document.getElementById('edit_s_password').value = '';
    new bootstrap.Modal(document.getElementById('editStudentModal')).show();
}

// Save student updates via AJAX
function updateStudent() {
    const id        = document.getElementById('edit_s_id').value;
    const firstname = document.getElementById('edit_s_firstname').value.trim();
    const lastname  = document.getElementById('edit_s_lastname').value.trim();
    const email     = document.getElementById('edit_s_email').value.trim();
    const username  = document.getElementById('edit_s_username').value.trim();
    const password  = document.getElementById('edit_s_password').value;
    const sectionId = document.getElementById('edit_s_section_id').value;
    const btn       = document.getElementById('updateStudentBtn');

    if (!firstname || !lastname || !email || !username || !sectionId) {
        Swal.fire('Error', 'First Name, Last Name, Email, and Username are required.', 'error');
        return;
    }

    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Saving...';

    const fd = new FormData();
    fd.append('action',     'update_student');
    fd.append('id',         id);
    fd.append('first_name', firstname);
    fd.append('last_name',  lastname);
    fd.append('email',      email);
    fd.append('username',   username);
    fd.append('password',   password);
    fd.append('student_number', document.getElementById('edit_s_student_number').value.trim());
    fd.append('section_id', sectionId);

    fetch('<?= BASE_URL ?>/ajax/admin_actions.php', { method: 'POST', body: fd })
    .then(parseJsonResponse)
    .then(data => {
        if (data.success) {
            Swal.fire({
                icon: 'success',
                title: 'Student Updated!',
                text: 'Changes saved successfully.',
                timer: 1500,
                showConfirmButton: false
            }).then(() => location.reload());
        } else {
            Swal.fire('Error', data.message || 'Failed to update student.', 'error');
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
</script>
