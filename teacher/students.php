<?php
// teacher/students.php
require_once __DIR__ . '/../includes/config.php';
require_teacher();

// List only students enrolled in this teacher's classes.
$uid = intval($_SESSION['user_id']);
$res = mysqli_query($conn, "
    SELECT DISTINCT u.id, u.full_name, u.email, u.username,
        (SELECT COUNT(*) FROM results r JOIN quizzes q ON q.id = r.quiz_id WHERE r.student_id = u.id AND q.teacher_id = $uid) AS quiz_count,
        (SELECT COUNT(*) FROM enrollments e2 JOIN subjects s2 ON s2.id = e2.subject_id WHERE e2.student_id = u.id AND s2.teacher_id = $uid) AS my_subject_count
    FROM users u
    JOIN enrollments e ON e.student_id = u.id
    JOIN subjects s ON s.id = e.subject_id AND s.teacher_id = $uid
    WHERE u.role = 'student'
    ORDER BY u.full_name ASC
");

$teacher_subjects = [];
$subj_res = mysqli_query($conn, "SELECT id, subject_code, subject_name, semester, school_year FROM subjects WHERE teacher_id = $uid ORDER BY subject_name ASC");
while ($row = mysqli_fetch_assoc($subj_res)) {
    $teacher_subjects[] = $row;
}

$students = [];
$student_ids = [];
while ($row = mysqli_fetch_assoc($res)) {
    $students[] = $row;
    $student_ids[] = (int) $row['id'];
}
$enrollment_map = student_enrollments_by_ids($student_ids);
foreach ($students as &$stu) {
    $sid = (int) $stu['id'];
    $list = array_values(array_filter($enrollment_map[$sid] ?? [], static function ($en) use ($uid) {
        return $en['teacher_id'] === $uid;
    }));
    foreach ($list as &$en) $en['is_mine'] = true;
    unset($en);
    $stu['enrollments'] = $list;
}
unset($stu);

$pageTitle   = 'Students';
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
                <div class="user-avatar"><?= strtoupper(substr($_SESSION['full_name'], 0, 1)) ?></div>
                <span><?= htmlspecialchars($_SESSION['full_name']) ?></span>
            </div>
        </div>
    </div>

    <div class="page-content">
        <div class="alert alert-info py-2 small mb-3"><i class="bi bi-info-circle"></i> This list shows students enrolled in your classes. Use <strong>My Classes</strong> to manage enrollment. Student accounts and section assignments are managed by the admin.</div>
        <div class="card-box">
            <div class="card-box-header">
                <span class="card-box-title">Student List</span>
                <div class="d-flex gap-2 flex-wrap">
                    <a href="<?= BASE_URL ?>/teacher/subjects.php" class="btn btn-primary btn-sm">
                        <i class="bi bi-journal-bookmark"></i> Manage Class Lists
                    </a>
                    <button class="btn btn-outline btn-sm" data-bs-toggle="modal" data-bs-target="#addStudentModal">
                        <i class="bi bi-person-plus-fill"></i> Register Student
                    </button>
                    <div class="search-bar">
                        <i class="bi bi-search"></i>
                        <input type="text" id="studentSearch" placeholder="Search name or email...">
                    </div>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table-custom">
                    <thead>
                        <tr>
                            <th>Full Name</th>
                            <th>Email</th>
                            <th>Classes / Instructors</th>
                            <th>Quizzes</th>
                            <th style="text-align:center">Action</th>
                        </tr>
                    </thead>
                    <tbody id="studentTableBody">
                    <?php if (empty($students)): ?>
                        <tr><td colspan="5"><div class="empty-state"><i class="bi bi-people"></i><p>No students are enrolled in your classes yet. Open My Classes to manage class rosters.</p></div></td></tr>
                    <?php else: ?>
                        <?php foreach ($students as $s): ?>
                        <tr>
                            <td class="fw-700">
                                <a href="student_report.php?id=<?= (int) $s['id'] ?>" class="text-decoration-none text-dark">
                                    <?= htmlspecialchars($s['full_name']) ?>
                                </a>
                            </td>
                            <td class="text-muted-sm"><?= htmlspecialchars($s['email']) ?></td>
                            <td>
                                <?php if (empty($s['enrollments'])): ?>
                                <span class="text-muted-sm">No classes enrolled</span>
                                <?php else: ?>
                                <div class="d-flex flex-wrap gap-1">
                                    <?php foreach ($s['enrollments'] as $en): ?>
                                    <span class="<?= !empty($en['is_mine']) ? 'badge-cat' : 'badge-enroll-other' ?>"
                                        title="<?= htmlspecialchars($en['subject_name']) ?>">
                                        <?= htmlspecialchars($en['subject_code']) ?> — <?= htmlspecialchars($en['teacher_name']) ?>
                                    </span>
                                    <?php endforeach; ?>
                                </div>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge-cat"><?= $s['quiz_count'] ?></span></td>
                            <td style="text-align:center">
                                <button class="btn-icon view me-1" title="Performance Report" onclick="location.href='student_report.php?id=<?= $s['id'] ?>'">
                                    <i class="bi bi-bar-chart-fill"></i>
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
                                <input type="text" class="form-control" id="s_firstname" placeholder="Juan" required>
                            </div>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Last Name</label>
                            <div class="input-icon">
                                <i class="bi bi-person"></i>
                                <input type="text" class="form-control" id="s_lastname" placeholder="Dela Cruz" required>
                            </div>
                        </div>
                    </div>
                    <div class="row mb-3">
                        <div class="col-6">
                            <label class="form-label">Student ID #</label>
                            <input type="text" class="form-control" id="s_student_number" placeholder="e.g. 2025-001">
                        </div>
                        <div class="col-6">
                            <label class="form-label">Section</label>
                            <input type="text" class="form-control" value="Assigned by admin" disabled>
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
                    <?php if (!empty($teacher_subjects)): ?>
                    <div class="mb-2">
                        <label class="form-label">Choose one or more classes for this student</label>
                        <?php foreach ($teacher_subjects as $ts): ?>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="enroll_subjects[]" value="<?= $ts['id'] ?>" id="enroll_<?= $ts['id'] ?>" checked>
                            <label class="form-check-label" for="enroll_<?= $ts['id'] ?>">
                                <?= htmlspecialchars($ts['subject_code'] . ' — ' . $ts['subject_name'] . ' (' . $ts['semester'] . ')') ?>
                            </label>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php else: ?>
                    <p class="small text-warning"><i class="bi bi-exclamation-triangle"></i> No classes assigned yet. Ask admin to create a subject, then use <a href="<?= BASE_URL ?>/teacher/subjects.php">My Classes</a> to enroll.</p>
                    <?php endif; ?>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="saveStudentBtn" onclick="saveStudent()">Create Student</button>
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

// Save student via AJAX
function saveStudent() {
    const firstname = document.getElementById('s_firstname').value.trim();
    const lastname  = document.getElementById('s_lastname').value.trim();
    const email     = document.getElementById('s_email').value.trim();
    const username  = document.getElementById('s_username').value.trim();
    const password  = document.getElementById('s_password').value;
    const btn       = document.getElementById('saveStudentBtn');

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
    fd.append('student_number', document.getElementById('s_student_number').value.trim());
    document.querySelectorAll('input[name="enroll_subjects[]"]:checked').forEach(cb => {
        fd.append('subject_ids[]', cb.value);
    });

    fetch('<?= BASE_URL ?>/ajax/auth.php', { method: 'POST', body: fd })
    .then(parseJsonResponse)
    .then(data => {
        if (data.success) {
            Swal.fire({
                icon: 'success',
                title: 'Student Created!',
                text: 'New student account has been registered.',
                timer: 1500,
                showConfirmButton: false
            }).then(() => location.reload());
        } else {
            Swal.fire('Error', data.message || 'Failed to create student.', 'error');
            btn.disabled = false;
            btn.innerHTML = 'Create Student';
        }
    })
    .catch(() => {
        Swal.fire('Error', 'Server connection failed.', 'error');
        btn.disabled = false;
        btn.innerHTML = 'Create Student';
    });
}

</script>
