<?php
// teacher/students.php
require_once __DIR__ . '/../includes/config.php';
require_teacher();

// List only students enrolled in this teacher's classes.
$uid = intval($_SESSION['user_id']);
$res = mysqli_query($conn, "
    SELECT DISTINCT u.id, u.full_name, u.email, u.username, u.student_number,
        COALESCE(CONCAT_WS(' · ', NULLIF(sec.program,''), NULLIF(sec.year_level,''), NULLIF(sec.section_code,'')), u.section) AS section_label,
        (SELECT COUNT(*) FROM results r JOIN quizzes q ON q.id = r.quiz_id WHERE r.student_id = u.id AND q.teacher_id = $uid) AS quiz_count,
        (SELECT COUNT(*) FROM enrollments e2 JOIN subjects s2 ON s2.id = e2.subject_id WHERE e2.student_id = u.id AND s2.teacher_id = $uid) AS my_subject_count
    FROM users u
    LEFT JOIN sections sec ON sec.id = u.section_id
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
                <div class="d-flex gap-2 flex-wrap align-items-center">
                    <a href="<?= BASE_URL ?>/teacher/subjects.php" class="btn btn-primary btn-sm">
                        <i class="bi bi-journal-bookmark"></i> Manage Class Lists
                    </a>
                    <?php
                        $stuSections = array_values(array_unique(array_filter(array_column($students, 'section_label'))));
                        sort($stuSections);
                    ?>
                    <select id="tStudentSectionFilter" class="form-select form-select-sm" style="width:auto;">
                        <option value="">All Sections</option>
                        <?php foreach ($stuSections as $secLbl): ?>
                        <option value="<?= htmlspecialchars($secLbl, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($secLbl) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select id="tStudentClassFilter" class="form-select form-select-sm" style="width:auto;">
                        <option value="">All Classes</option>
                        <?php foreach ($teacher_subjects as $ts): ?>
                        <option value="<?= htmlspecialchars($ts['subject_code'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($ts['subject_code'] . ' — ' . $ts['subject_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="search-bar">
                        <i class="bi bi-search"></i>
                        <input type="text" id="studentSearch" placeholder="Search name, section, or email...">
                    </div>
                    <button type="button" id="tStudentResetFilter" class="btn btn-outline btn-sm" style="display:none;"><i class="bi bi-x-circle"></i> Reset</button>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table-custom">
                    <thead>
                        <tr>
                            <th>Full Name</th>
                            <th>Section</th>
                            <th>Email</th>
                            <th>Classes / Instructors</th>
                            <th>Quizzes</th>
                            <th style="text-align:center">Action</th>
                        </tr>
                    </thead>
                    <tbody id="studentTableBody">
                    <?php if (empty($students)): ?>
                        <tr><td colspan="6"><div class="empty-state"><i class="bi bi-people"></i><p>No students are enrolled in your classes yet. Open My Classes to manage class rosters.</p></div></td></tr>
                    <?php else: ?>
                        <?php foreach ($students as $s): ?>
                        <tr>
                            <td class="fw-700">
                                <a href="student_report.php?id=<?= (int) $s['id'] ?>" class="text-decoration-none text-dark">
                                    <?= htmlspecialchars($s['full_name']) ?>
                                </a>
                                <?php if (!empty($s['student_number'])): ?>
                                    <div class="text-muted small">#<?= htmlspecialchars($s['student_number']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-muted-sm">
                                <?php if (!empty($s['section_label'])): ?>
                                    <span class="badge-cat"><i class="bi bi-diagram-3 me-1"></i><?= htmlspecialchars($s['section_label']) ?></span>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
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
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
<script>
initTableControls({
    tbodyId: 'studentTableBody',
    searchId: 'studentSearch',
    resetId: 'tStudentResetFilter',
    perPage: 10,
    filters: [
        { id: 'tStudentSectionFilter', colIndex: 1 },
        { id: 'tStudentClassFilter', colIndex: 3 }
    ]
});
</script>
