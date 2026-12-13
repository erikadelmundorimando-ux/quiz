<?php
require_once __DIR__ . '/../includes/config.php';
require_admin();

$filter_sql = semester_filter_sql('s');
$res = mysqli_query($conn, "
    SELECT s.*, u.full_name AS teacher_name, sec.section_code, sec.program, sec.year_level,
           (SELECT COUNT(*) FROM enrollments e WHERE e.subject_id = s.id) AS student_count
    FROM subjects s
    JOIN users u ON u.id = s.teacher_id
    LEFT JOIN sections sec ON sec.id = s.section_id AND sec.school_year=s.school_year
    WHERE 1=1 $filter_sql
    ORDER BY s.school_year DESC, s.semester DESC, s.subject_code ASC
");
$subjects = [];
while ($row = mysqli_fetch_assoc($res)) {
    $subjects[] = $row;
}

$teachers = db_fetch_all("
    SELECT u.id, u.full_name,
           (SELECT COUNT(*) FROM subjects s2 WHERE s2.teacher_id = u.id) AS subject_count
    FROM users u
    WHERE u.role = 'teacher'
    ORDER BY u.full_name ASC
");
$sections = list_sections();
$existing_sections = $sections;

$pageTitle   = 'Class Offerings';
$currentPage = 'subjects';
include __DIR__ . '/../includes/header.php';
?>
<meta name="base-url" content="<?= BASE_URL ?>">
<div class="app-layout">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-content">
    <div class="topbar">
        <div class="topbar-left">
            <button class="sidebar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
            <span class="topbar-title">Class Offerings</span>
        </div>
        <div class="topbar-right">
            <div class="topbar-user">
                <div class="user-avatar" style="background:#ef4444;"><i class="bi bi-shield-lock-fill"></i></div>
                <span><?= htmlspecialchars($_SESSION['full_name']) ?> (Admin)</span>
            </div>
        </div>
    </div>

    <div class="page-content">
        <?php render_semester_filter_bar(); ?>

<div class="alert alert-info py-2 small mb-3">
            <i class="bi bi-info-circle"></i>
            <strong>Example:</strong> Assign IT 101 and a teacher to BSIT · 3rd Year · 3D · 2025-2026. Students on that section roster are enrolled in this class automatically.
        </div>

        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <h2 class="mb-0">All Class Offerings</h2>
            <button class="btn btn-primary btn-sm" onclick="openSubjectModal()" <?= (empty($teachers) || empty($sections)) ? 'disabled title="Add at least one teacher and section first"' : '' ?>>
                <i class="bi bi-plus-lg"></i> Create Class
            </button>
        </div>

        <?php if (empty($teachers)): ?>
        <div class="alert alert-warning">Add at least one <a href="<?= BASE_URL ?>/admin/teachers.php">instructor</a> before creating subjects.</div>
        <?php endif; ?>
        <?php if (empty($sections)): ?>
        <div class="alert alert-warning">Create at least one active <a href="<?= BASE_URL ?>/admin/sections.php">section</a> before creating class offerings.</div>
        <?php endif; ?>

        <div class="card-box">
            <div class="card-box-header flex-wrap gap-2">
                <span class="card-box-title">Class Offerings (<span id="subjectCount"><?= count($subjects) ?></span>)</span>
                <div class="d-flex gap-2 flex-wrap align-items-center">
                    <select id="subjectSectionFilter" class="form-select form-select-sm" style="width:auto;">
                        <option value="">All Sections</option>
                        <?php foreach ($existing_sections as $sec): ?>
                        <option value="<?= htmlspecialchars($sec['section_code'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($sec['section_code']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select id="subjectTeacherFilter" class="form-select form-select-sm" style="width:auto;">
                        <option value="">All Instructors</option>
                        <?php foreach ($teachers as $t): ?>
                        <option value="<?= htmlspecialchars($t['full_name'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($t['full_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="search-bar">
                        <i class="bi bi-search"></i>
                        <input type="text" id="subjectSearch" placeholder="Search code, subject...">
                    </div>
                    <button type="button" id="subjectResetFilter" class="btn btn-outline btn-sm" style="display:none;"><i class="bi bi-x-circle"></i> Reset</button>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table-custom">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Subject</th>
                            <th>Term</th>
                            <th>College Section</th>
                            <th>Instructor</th>
                            <th>Students</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="subjectTableBody">
                    <?php if (empty($subjects)): ?>
                        <tr><td colspan="7" class="text-center text-muted p-4">No class offerings yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($subjects as $s): ?>
                        <tr>
                            <td><span class="badge-cat"><?= htmlspecialchars($s['subject_code']) ?></span></td>
                            <td class="fw-700"><?= htmlspecialchars($s['subject_name']) ?></td>
                            <td class="text-muted-sm"><?= htmlspecialchars($s['semester']) ?><br><?= htmlspecialchars($s['school_year']) ?></td>
                            <td><?= $s['section_code'] ? htmlspecialchars(($s['program'] ?: 'Program not set').' · '.($s['year_level'] ?: 'Year not set').' · '.$s['section_code'].' · '.$s['school_year']) : '<span class="text-muted">Needs assignment</span>' ?></td>
                            <td><?= htmlspecialchars($s['teacher_name']) ?></td>
                            <td><?= (int) $s['student_count'] ?></td>
                            <td>
                                <button class="btn-icon view me-1" title="Edit" onclick='editSubject(<?= json_encode($s, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'><i class="bi bi-pencil"></i></button>
                                <button class="btn-icon view me-1" title="Enroll students" onclick='openEnrollmentModal(<?= (int) $s['id'] ?>, <?= json_encode($s['subject_name'], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'><i class="bi bi-people"></i></button>
                                <button class="btn-icon del" title="Delete" onclick="deleteSubject(<?= $s['id'] ?>)"><i class="bi bi-trash3"></i></button>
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
</div>

<!-- Subject Modal -->
<div class="modal fade" id="subjectModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="subjectModalTitle">Create Class Offering</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="subjectForm">
                    <input type="hidden" id="subj_id" value="0">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">What does “student group” mean?</label>
                            <p class="small text-muted mb-0">A group is a roster, such as BSIT 3D for one school year. The subject and teacher are assigned to that roster below. Its students then get this class automatically.</p>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Subject Code *</label>
                            <input type="text" class="form-control" id="subj_code" required placeholder="IT 101">
                        </div>
                        <div class="col-md-8">
                            <label class="form-label">Subject Name *</label>
                            <input type="text" class="form-control" id="subj_name" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Semester *</label>
                            <select class="form-select" id="subj_semester" required>
                                <option value="1st Semester">1st Semester</option>
                                <option value="2nd Semester">2nd Semester</option>
                                <option value="Summer">Summer</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">School Year *</label>
                            <input type="text" class="form-control" id="subj_year" required placeholder="2025-2026">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Assign Instructor *</label>
                            <select class="form-select" id="subj_teacher" required>
                                <option value="">Select teacher...</option>
                                <?php foreach ($teachers as $t): $tc = (int) ($t['subject_count'] ?? 0); ?>
                                <option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['full_name'] . " ({$tc}/3 subjects)") ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">Max 3 subjects per instructor per semester.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">College section for this class *</label>
                            <select class="form-select" id="subj_section" required onchange="syncSchoolYearFromSection(this)">
                                <option value="">Choose a student group...</option>
                                <?php foreach ($existing_sections as $sec): ?>
                                <option value="<?= $sec['id'] ?>" data-sy="<?= htmlspecialchars($sec['school_year'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(($sec['program'] ?: 'Program not set').' · '.($sec['year_level'] ?: 'Year not set').' · '.$sec['section_code'].' · '.$sec['school_year']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Quiz score policy</label>
                            <select class="form-select" id="subj_quiz_policy">
                                <option value="highest">Highest attempt</option>
                                <option value="average">Average of attempts</option>
                                <option value="latest">Latest attempt</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Grade display</label>
                            <select class="form-select" id="subj_grade_scale">
                                <option value="percent">Percentage</option>
                                <option value="gpa">GPA</option>
                                <option value="letter">Letter grade</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Quiz grade (% of final grade)</label>
                            <input type="number" step="0.01" min="0" max="100" class="form-control" id="subj_quiz_weight" value="100">
                        </div>
                        <input type="hidden" id="subj_assign_weight" value="0">
                        <div class="col-12">
                            <p class="small text-muted mb-0">Quiz weights must total 100%. Each quiz in this class shares the quiz category equally.</p>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="saveSubjectBtn" onclick="saveSubject()">Save Class</button>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/enrollment_modal.php'; ?>
<?php
$extraJs = 'enrollment';
ob_start();
?>
<script>
const baseUrl = document.querySelector('meta[name="base-url"]').content;
const subjectModal = new bootstrap.Modal(document.getElementById('subjectModal'));

function openSubjectModal() {
    document.getElementById('subjectForm').reset();
    document.getElementById('subj_id').value = '0';
    document.getElementById('subjectModalTitle').innerText = 'Create Class Offering';
    subjectModal.show();
}

function editSubject(s) {
    document.getElementById('subj_id').value = s.id;
    document.getElementById('subj_code').value = s.subject_code;
    document.getElementById('subj_name').value = s.subject_name;
    document.getElementById('subj_semester').value = s.semester;
    document.getElementById('subj_year').value = s.school_year;
    document.getElementById('subj_teacher').value = s.teacher_id;
    document.getElementById('subj_section').value = s.section_id || '';
    document.getElementById('subj_quiz_policy').value = s.quiz_score_policy || 'highest';
    document.getElementById('subj_grade_scale').value = s.grade_scale || 'percent';
    const qw = parseFloat(s.quiz_category_weight);
    document.getElementById('subj_quiz_weight').value = (!isNaN(qw) && Math.abs(qw - 100) < 0.01) ? qw : 100;
    document.getElementById('subj_assign_weight').value = 0;
    document.getElementById('subjectModalTitle').innerText = 'Edit Class Offering';
    subjectModal.show();
}

function syncSchoolYearFromSection(sel) {
    const opt = sel?.options?.[sel.selectedIndex];
    const sy = opt?.getAttribute('data-sy') || '';
    if (sy) {
        const yr = document.getElementById('subj_year');
        if (yr) yr.value = sy;
    }
}

function saveSubject() {
    const form = document.getElementById('subjectForm');
    if (!form.checkValidity()) { form.reportValidity(); return; }
    const fd = new FormData();
    fd.append('action', 'save_subject');
    fd.append('id', document.getElementById('subj_id').value);
    fd.append('subject_code', document.getElementById('subj_code').value.trim());
    fd.append('subject_name', document.getElementById('subj_name').value.trim());
    fd.append('semester', document.getElementById('subj_semester').value);
    fd.append('school_year', document.getElementById('subj_year').value.trim());
    fd.append('teacher_id', document.getElementById('subj_teacher').value);
    fd.append('section_id', document.getElementById('subj_section').value);
    fd.append('quiz_score_policy', document.getElementById('subj_quiz_policy').value);
    fd.append('grade_scale', document.getElementById('subj_grade_scale').value);
    const qw = parseFloat(document.getElementById('subj_quiz_weight').value) || 0;
    const aw = 0;
    if (Math.abs(qw + aw - 100) >= 0.01) {
        Swal.fire({ icon: 'warning', title: 'Weights must total 100%', text: 'The quiz category must equal 100%.' });
        return;
    }
    fd.append('quiz_category_weight', qw);
    fd.append('assignment_category_weight', aw);
    const btn = document.getElementById('saveSubjectBtn');
    if (btn && btn.disabled) return;
    const origHtml = btn ? btn.innerHTML : 'Save Class';
    if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving...'; }
    fetch(baseUrl + '/ajax/admin_subject.php', { method: 'POST', body: fd })
    .then(parseJsonResponse)
    .then(res => {
        if (btn) { btn.disabled = false; btn.innerHTML = origHtml; }
        if (res.success) {
            Swal.fire({ icon: 'success', title: 'Saved', text: res.message, timer: 1500, showConfirmButton: false }).then(() => location.reload());
        } else {
            Swal.fire({ icon: 'error', title: 'Error', text: res.message });
        }
    })
    .catch(() => {
        if (btn) { btn.disabled = false; btn.innerHTML = origHtml; }
        Swal.fire({ icon: 'error', title: 'Error', text: 'Could not save class offering.' });
    });
}

function deleteSubject(id) {
    Swal.fire({
        title: 'Delete class offering?',
        text: 'This removes the class, quizzes, and enrollments linked to it.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#ef4444'
    }).then(r => {
        if (!r.isConfirmed) return;
        const fd = new FormData();
        fd.append('action', 'delete_subject');
        fd.append('id', id);
        fetch(baseUrl + '/ajax/admin_subject.php', { method: 'POST', body: fd })
        .then(parseJsonResponse)
        .then(data => {
            if (data.success) location.reload();
            else Swal.fire({ icon: 'error', title: 'Error', text: data.message });
        })
        .catch(() => Swal.fire({ icon: 'error', title: 'Error', text: 'Could not delete class offering.' }));
    });
}

initTableControls({
    tbodyId: 'subjectTableBody',
    searchId: 'subjectSearch',
    countId: 'subjectCount',
    resetId: 'subjectResetFilter',
    perPage: 10,
    filters: [
        { id: 'subjectSectionFilter', colIndex: 3 },
        { id: 'subjectTeacherFilter', colIndex: 4 }
    ]
});
</script>
<?php
$pageScripts = ob_get_clean();
include __DIR__ . '/../includes/footer.php';
?>
