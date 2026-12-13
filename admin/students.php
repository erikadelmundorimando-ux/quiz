<?php
// admin/students.php
require_once __DIR__ . '/../includes/config.php';
require_admin();

// Show the cohort section, teachers from enrolled classes, and quiz activity.
$res = mysqli_query($conn, "
    SELECT u.id, u.full_name, u.email, u.username, u.student_number, u.section_id,
        COALESCE(CONCAT_WS(' · ', NULLIF(sec.section_code,''), NULLIF(sec.year_level,'')), u.section) AS section,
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
                <div class="d-flex gap-2 flex-wrap align-items-center">
                    <button class="btn btn-outline btn-sm" data-bs-toggle="modal" data-bs-target="#importStudentsModal">
                        <i class="bi bi-file-earmark-arrow-up"></i> Import CSV
                    </button>
                    <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addStudentModal">
                        <i class="bi bi-person-plus-fill"></i> Add Student
                    </button>
                    <select id="studentYearFilter" class="form-select form-select-sm" style="width:auto;">
                        <option value="">All Years</option>
                        <option value="1st Year">1st Year</option>
                        <option value="2nd Year">2nd Year</option>
                        <option value="3rd Year">3rd Year</option>
                        <option value="4th Year">4th Year</option>
                    </select>
                    <select id="studentSectionFilter" class="form-select form-select-sm" style="width:auto;">
                        <option value="">All Sections</option>
                        <?php foreach ($sections_list as $sec): ?>
                        <option value="<?= htmlspecialchars($sec['section_code'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($sec['section_code']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="search-bar">
                        <i class="bi bi-search"></i>
                        <input type="text" id="studentSearch" placeholder="Search name, email, or teacher...">
                    </div>
                    <button type="button" id="studentResetFilter" class="btn btn-outline btn-sm" style="display:none;"><i class="bi bi-x-circle"></i> Reset</button>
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
                                    <span class="badge-cat" style="background: rgba(37, 99, 235, 0.08); color: var(--primary); border: 1px solid rgba(37, 99, 235, 0.18); padding: 4px 8px; border-radius: 6px; font-weight: 600; font-size: 0.8rem;">
                                        <i class="bi bi-mortarboard me-1"></i> <?= htmlspecialchars($s['teacher_name']) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-muted" style="font-size: 0.8rem; font-style: italic;">Unassigned</span>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge-cat"><?= $s['quiz_count'] ?></span></td>
                            <td style="text-align:center; white-space:nowrap;">
                                <button class="btn-icon view me-1" title="Edit Student" onclick='openEditStudentModal(<?= (int) $s['id'] ?>, <?= json_encode((string) $s['full_name'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?>, <?= json_encode((string) $s['username'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?>, <?= json_encode((string) $s['email'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?>, <?= json_encode((string) ($s['section_id'] ?? ''), JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?>, <?= json_encode((string) ($s['student_number'] ?? ''), JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?>)'>
                                    <i class="bi bi-pencil-square" style="color: var(--primary)"></i>
                                </button>
                                <button class="btn-icon del" title="Delete Student" onclick='deleteStudent(<?= (int) $s['id'] ?>, <?= json_encode((string) $s['full_name'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?>)'>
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
                            <label class="form-label">Student ID # <span class="text-muted small">(auto if blank)</span></label>
                            <input type="text" class="form-control" id="s_student_number" placeholder="Auto-assigned">
                        </div>
                        <div class="col-6">
                            <label class="form-label">Year Level *</label>
                            <select class="form-select" id="s_year_level" onchange="filterSectionsByYear('s_year_level','s_section_id')">
                                <option value="">All Year Levels</option>
                                <option value="1st Year">1st Year</option>
                                <option value="2nd Year">2nd Year</option>
                                <option value="3rd Year">3rd Year</option>
                                <option value="4th Year">4th Year</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">College section *</label>
                        <select class="form-select" id="s_section_id" required onchange="syncYearFromSection('s_section_id','s_year_level')"><option value="">Choose section...</option><?php foreach($sections_list as $sec): ?><option value="<?= $sec['id'] ?>" data-year="<?= htmlspecialchars((string) ($sec['year_level'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($sec['section_code'] . (!empty($sec['year_level']) ? ' · ' . $sec['year_level'] : '') . ' (' . $sec['school_year'] . ')') ?></option><?php endforeach; ?></select>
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

<!-- Import Students CSV Modal -->
<div class="modal fade" id="importStudentsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-file-earmark-spreadsheet me-2 text-primary"></i>Import Students via CSV</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="importStudentsForm" onsubmit="return false;">
                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label mb-0" for="csv_student_file">CSV File *</label>
                            <a href="<?= BASE_URL ?>/student_import_template.csv" download class="small text-decoration-none">
                                <i class="bi bi-download"></i> Sample CSV
                            </a>
                        </div>
                        <input type="file" class="form-control" id="csv_student_file" accept=".csv,text/csv" required onchange="previewStudentCsv(this)">
                        <div class="form-text mt-1">
                            <strong>Required:</strong> <code>first_name</code>, <code>last_name</code>, <code>email</code>, <code>username</code><br>
                            <strong>Optional:</strong> <code>student_number</code> (auto), <code>year_level</code>, <code>section</code>, <code>password</code> (default: <strong>123456</strong>)
                        </div>
                    </div>

                    <div id="csvPreviewBox" class="d-none mb-3"></div>

                    <div id="csvSectionWrap" class="mb-2 d-none">
                        <label class="form-label" for="csv_section_id">
                            <span id="csvSectionLabel">Assign Section</span>
                        </label>
                        <select class="form-select" id="csv_section_id">
                            <option value="">Select a section...</option>
                            <?php foreach ($sections_list as $sec): ?>
                            <option value="<?= (int) $sec['id'] ?>"><?= htmlspecialchars($sec['section_code'] . (!empty($sec['year_level']) ? ' · ' . $sec['year_level'] : '')) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text" id="csvSectionHint">Used only for rows where the CSV <code>section</code> column is blank.</div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="importCsvBtn" onclick="importStudentsCsv()">
                    <i class="bi bi-upload"></i> Import Students
                </button>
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
                            <label class="form-label">Year Level</label>
                            <select class="form-select" id="edit_s_year_level" onchange="filterSectionsByYear('edit_s_year_level','edit_s_section_id')">
                                <option value="">All Year Levels</option>
                                <option value="1st Year">1st Year</option>
                                <option value="2nd Year">2nd Year</option>
                                <option value="3rd Year">3rd Year</option>
                                <option value="4th Year">4th Year</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">College Section *</label>
                        <select class="form-select" id="edit_s_section_id" required onchange="syncYearFromSection('edit_s_section_id','edit_s_year_level')"><option value="">Choose section...</option><?php foreach($sections_list as $sec): ?><option value="<?= $sec['id'] ?>" data-year="<?= htmlspecialchars((string) ($sec['year_level'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($sec['section_code'] . (!empty($sec['year_level']) ? ' · ' . $sec['year_level'] : '') . ' (' . $sec['school_year'] . ')') ?></option><?php endforeach; ?></select>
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
// Combined filter + pagination
initTableControls({
    tbodyId: 'studentTableBody',
    searchId: 'studentSearch',
    resetId: 'studentResetFilter',
    perPage: 10,
    filters: [
        { id: 'studentYearFilter', colIndex: 2 },
        { id: 'studentSectionFilter', colIndex: 2 }
    ]
});

// Delete student with confirmation
function deleteStudent(id, name) {
    Swal.fire({
        title: 'Delete Student?',
        text: 'All quiz records and enrollments for ' + name + ' will be permanently removed.',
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
            })
            .catch(() => Swal.fire('Error', 'Server connection failed.', 'error'));
        }
    });
}

// Save student via AJAX
function saveStudent() {
    const btn       = document.getElementById('saveStudentBtn');
    if (btn && btn.disabled) return;
    const firstname = document.getElementById('s_firstname').value.trim();
    const lastname  = document.getElementById('s_lastname').value.trim();
    const email     = document.getElementById('s_email').value.trim();
    const username  = document.getElementById('s_username').value.trim();
    const password  = document.getElementById('s_password').value;
    const sectionId = document.getElementById('s_section_id').value;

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

// Filter Section options by selected Year Level (1st–4th Year)
function filterSectionsByYear(yearSelId, secSelId) {
    const yr = (document.getElementById(yearSelId)?.value || '').toLowerCase();
    const secSel = document.getElementById(secSelId);
    if (!secSel) return;
    Array.from(secSel.options).forEach((opt, i) => {
        if (i === 0) { opt.hidden = false; return; }
        const optYr = (opt.getAttribute('data-year') || '').toLowerCase();
        opt.hidden = Boolean(yr && optYr && optYr !== yr);
    });
    const cur = secSel.options[secSel.selectedIndex];
    if (cur && cur.hidden) secSel.value = '';
}

function syncYearFromSection(secSelId, yearSelId) {
    const secSel = document.getElementById(secSelId);
    const yrSel = document.getElementById(yearSelId);
    if (!secSel || !yrSel) return;
    const opt = secSel.options[secSel.selectedIndex];
    const optYr = opt?.getAttribute('data-year') || '';
    if (optYr) yrSel.value = optYr;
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
    const yrEl = document.getElementById('edit_s_year_level');
    if (yrEl) yrEl.value = '';
    filterSectionsByYear('edit_s_year_level', 'edit_s_section_id');
    document.getElementById('edit_s_section_id').value = sectionId || '';
    syncYearFromSection('edit_s_section_id', 'edit_s_year_level');
    document.getElementById('edit_s_password').value = '';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('editStudentModal')).show();
}

// Save student updates via AJAX
function updateStudent() {
    const btn       = document.getElementById('updateStudentBtn');
    if (btn && btn.disabled) return;
    const id        = document.getElementById('edit_s_id').value;
    const firstname = document.getElementById('edit_s_firstname').value.trim();
    const lastname  = document.getElementById('edit_s_lastname').value.trim();
    const email     = document.getElementById('edit_s_email').value.trim();
    const username  = document.getElementById('edit_s_username').value.trim();
    const password  = document.getElementById('edit_s_password').value;
    const sectionId = document.getElementById('edit_s_section_id').value;

    if (!firstname || !lastname || !email || !username || !sectionId) {
        Swal.fire('Error', 'First Name, Last Name, Section, Email, and Username are required.', 'error');
        return;
    }
    if (password !== '' && password.length < 6) {
        Swal.fire('Error', 'New password must be at least 6 characters.', 'error');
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

function parseCsvLine(line) {
    const out = [];
    let cur = '', inQ = false;
    for (let i = 0; i < line.length; i++) {
        const ch = line[i];
        if (inQ) {
            if (ch === '"' && line[i + 1] === '"') { cur += '"'; i++; }
            else if (ch === '"') inQ = false;
            else cur += ch;
        } else if (ch === '"') { inQ = true; }
        else if (ch === ',') { out.push(cur.trim()); cur = ''; }
        else { cur += ch; }
    }
    out.push(cur.trim());
    return out;
}

function resetCsvPreview() {
    const box = document.getElementById('csvPreviewBox');
    const wrap = document.getElementById('csvSectionWrap');
    const btn = document.getElementById('importCsvBtn');
    if (box) { box.className = 'd-none mb-3'; box.innerHTML = ''; }
    if (wrap) wrap.classList.add('d-none');
    if (btn) btn.disabled = false;
}

function previewStudentCsv(input) {
    resetCsvPreview();
    const file = input?.files?.[0];
    if (!file) return;

    const reader = new FileReader();
    reader.onload = () => {
        const raw = String(reader.result || '').replace(/^\uFEFF/, '');
        const lines = raw.split(/\r?\n/).filter(l => l.trim() !== '');
        const box = document.getElementById('csvPreviewBox');
        const wrap = document.getElementById('csvSectionWrap');
        const label = document.getElementById('csvSectionLabel');
        const hint = document.getElementById('csvSectionHint');
        const btn = document.getElementById('importCsvBtn');
        if (!box) return;

        if (lines.length < 2) {
            box.className = 'alert alert-warning py-2 small mb-3';
            box.innerHTML = '<i class="bi bi-exclamation-triangle me-1"></i>This file has no student rows yet. Add at least one row below the header.';
            if (btn) btn.disabled = true;
            return;
        }

        const headers = parseCsvLine(lines[0]).map(h => h.toLowerCase().replace(/\s+/g, '_'));
        const idx = (names) => names.map(n => headers.indexOf(n)).find(i => i >= 0) ?? -1;
        const iFirst = idx(['first_name', 'firstname']);
        const iLast  = idx(['last_name', 'lastname']);
        const iFull  = idx(['full_name', 'name']);
        const iEmail = idx(['email', 'email_address']);
        const iUser  = idx(['username', 'user']);
        const iSec   = idx(['section', 'section_code', 'class_section']);
        const iYr    = idx(['year_level', 'year', 'yr_level', 'grade_level']);
        const iSn    = idx(['student_number', 'student_id', 'id_number', 'student_no']);

        const missing = [];
        if (iFull < 0 && (iFirst < 0 || iLast < 0)) missing.push('first_name & last_name');
        if (iEmail < 0) missing.push('email');
        if (iUser < 0) missing.push('username');

        if (missing.length > 0) {
            box.className = 'alert alert-danger py-2 small mb-3';
            box.innerHTML = `<i class="bi bi-x-circle me-1"></i>Missing required column(s): <code>${escHtml(missing.join(', '))}</code>. Use the Sample CSV format.`;
            if (btn) btn.disabled = true;
            return;
        }

        const hasTeacherOnly = ['teacher_id', 'faculty_id', 'employee_id', 'department'].some(c => headers.includes(c));
        const hasStudentCol = iSec >= 0 || iYr >= 0 || iSn >= 0;
        if (hasTeacherOnly || !hasStudentCol) {
            box.className = 'alert alert-danger py-2 small mb-3';
            box.innerHTML = '<i class="bi bi-shield-exclamation me-1"></i><strong>Wrong CSV file:</strong> This looks like a Teacher CSV. A Student CSV must include a <code>section</code>, <code>year_level</code>, or <code>student_number</code> column.';
            if (btn) btn.disabled = true;
            return;
        }

        const rows = lines.slice(1).map(parseCsvLine).filter(r => r.some(c => c !== ''));
        const sections = new Set();
        let blankSectionRows = 0;
        rows.forEach(r => {
            const s = iSec >= 0 ? (r[iSec] || '').trim() : '';
            if (s) sections.add(s);
            else blankSectionRows++;
        });

        const previewRows = rows.slice(0, 3).map(r => {
            const name = iFull >= 0 ? (r[iFull] || '') : `${r[iFirst] || ''} ${r[iLast] || ''}`.trim();
            const sec  = iSec >= 0 && r[iSec] ? r[iSec] : 'Default';
            const mail = r[iEmail] || '';
            return `<tr><td class="fw-600">${escHtml(name)}</td><td>${escHtml(sec)}</td><td class="text-muted">${escHtml(mail)}</td></tr>`;
        }).join('');

        const secSummary = sections.size > 0
            ? ` · Sections: <strong>${escHtml(Array.from(sections).join(', '))}</strong>`
            : '';
        box.className = 'border rounded p-2 px-3 bg-light mb-3';
        box.innerHTML = `
            <div class="small mb-2 text-success fw-600">
                <i class="bi bi-check-circle-fill me-1"></i>${rows.length} student${rows.length === 1 ? '' : 's'} ready${secSummary}
            </div>
            <table class="table table-sm mb-0 small bg-white rounded">
                <thead><tr class="text-muted"><th>Name</th><th>Section</th><th>Email</th></tr></thead>
                <tbody>${previewRows}</tbody>
            </table>
            ${rows.length > 3 ? `<div class="text-muted mt-1" style="font-size:11px">Showing first 3 of ${rows.length} rows</div>` : ''}
        `;

        if (wrap) {
            if (iSec < 0 || blankSectionRows > 0) {
                wrap.classList.remove('d-none');
                if (label) label.textContent = iSec < 0
                    ? 'Assign all students to section *'
                    : `Fallback section for ${blankSectionRows} row(s) without a section *`;
                if (hint) hint.textContent = iSec < 0
                    ? 'Your CSV has no section column, so choose which section these students belong to.'
                    : 'Rows that already list a section in the CSV will keep their own section.';
            } else {
                wrap.classList.add('d-none');
                const sel = document.getElementById('csv_section_id');
                if (sel) sel.value = '';
            }
        }
    };
    reader.readAsText(file);
}

function importStudentsCsv() {
    const sectionWrap = document.getElementById('csvSectionWrap');
    const sectionId = document.getElementById('csv_section_id')?.value || '';
    const fileInput = document.getElementById('csv_student_file');
    const file = fileInput?.files?.[0];
    if (!file) {
        Swal.fire('File Required', 'Please select a .csv file to upload.', 'warning');
        return;
    }
    if (sectionWrap && !sectionWrap.classList.contains('d-none') && !sectionId) {
        Swal.fire('Section Required', 'Please choose a section for rows that do not have a section in the CSV.', 'warning');
        return;
    }

    const btn = document.getElementById('importCsvBtn');
    const origHtml = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Importing...';

    const fd = new FormData();
    fd.append('action', 'import_students_csv');
    fd.append('section_id', sectionId);
    fd.append('csv_file', file);

    fetch('<?= BASE_URL ?>/ajax/admin_actions.php', { method: 'POST', body: fd })
    .then(parseJsonResponse)
    .then(data => {
        btn.disabled = false;
        btn.innerHTML = origHtml;
        if (fileInput) fileInput.value = '';
        resetCsvPreview();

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

document.getElementById('addStudentModal')?.addEventListener('hidden.bs.modal', () => {
    document.getElementById('addStudentForm')?.reset();
    filterSectionsByYear('s_year_level', 's_section_id');
});
document.getElementById('importStudentsModal')?.addEventListener('hidden.bs.modal', () => {
    document.getElementById('importStudentsForm')?.reset();
    resetCsvPreview();
});
</script>
