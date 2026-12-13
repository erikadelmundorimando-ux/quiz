<?php
require_once __DIR__ . '/../includes/config.php';
require_admin();

$filter_sql = semester_filter_sql('sub');

$res = mysqli_query($conn, "
    SELECT e.id AS enrollment_id,
           u.full_name AS student_name,
           u.username AS student_username,
           u.student_number,
           u.section,
           sub.subject_code,
           sub.subject_name,
           sub.semester,
           sub.school_year,
           t.full_name AS teacher_name,
           e.student_id,
           e.subject_id
    FROM enrollments e
    JOIN users u ON u.id = e.student_id
    JOIN subjects sub ON sub.id = e.subject_id
    JOIN users t ON t.id = sub.teacher_id
    WHERE u.role = 'student' $filter_sql
    ORDER BY sub.school_year DESC, sub.semester DESC, sub.subject_code ASC, u.full_name ASC
");

$rows = [];
while ($row = mysqli_fetch_assoc($res)) {
    $rows[] = $row;
}

$pageTitle   = 'Enrollments';
$currentPage = 'enrollments';
include __DIR__ . '/../includes/header.php';
?>
<meta name="base-url" content="<?= BASE_URL ?>">
<div class="app-layout">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-content">
    <div class="topbar">
        <div class="topbar-left">
            <button class="sidebar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
            <span class="topbar-title">All Enrollments</span>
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
            To add or change class rosters, go to <a href="<?= BASE_URL ?>/admin/subjects.php" class="fw-bold">Classes</a> and use <strong>Enroll students</strong> on each row.
        </div>

        <div class="card-box">
            <div class="card-box-header flex-wrap gap-2">
                <span class="card-box-title">Enrollment Records (<span id="enrollCount"><?= count($rows) ?></span>)</span>
                <div class="d-flex gap-2 flex-wrap align-items-center">
                    <?php
                        $enrSections = array_values(array_unique(array_filter(array_column($rows, 'section'))));
                        sort($enrSections);
                        $enrSubjects = array_values(array_unique(array_filter(array_column($rows, 'subject_code'))));
                        sort($enrSubjects);
                        $enrTeachers = array_values(array_unique(array_filter(array_column($rows, 'teacher_name'))));
                        sort($enrTeachers);
                    ?>
                    <select id="enrollSectionFilter" class="form-select form-select-sm" style="width:auto;">
                        <option value="">All Sections</option>
                        <?php foreach ($enrSections as $sec): ?>
                        <option value="<?= htmlspecialchars($sec, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($sec) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select id="enrollSubjectFilter" class="form-select form-select-sm" style="width:auto;">
                        <option value="">All Subjects</option>
                        <?php foreach ($enrSubjects as $sc): ?>
                        <option value="<?= htmlspecialchars($sc, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($sc) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select id="enrollTeacherFilter" class="form-select form-select-sm" style="width:auto;">
                        <option value="">All Instructors</option>
                        <?php foreach ($enrTeachers as $tn): ?>
                        <option value="<?= htmlspecialchars($tn, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($tn) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="search-bar">
                        <i class="bi bi-search"></i>
                        <input type="text" id="enrollSearch" placeholder="Search student, subject, teacher...">
                    </div>
                    <button type="button" id="enrollResetFilter" class="btn btn-outline btn-sm" style="display:none;"><i class="bi bi-x-circle"></i> Reset</button>
                </div>
            </div>
            <p class="text-muted small px-3 mb-0">Students may appear multiple times — one row per subject. Different teachers can enroll the same student.</p>
            <div class="table-responsive">
                <table class="table-custom">
                    <thead>
                        <tr>
                            <th>Student</th>
                            <th>Student ID</th>
                            <th>Section</th>
                            <th>Subject</th>
                            <th>Term</th>
                            <th>Instructor</th>
                        </tr>
                    </thead>
                    <tbody id="enrollTableBody">
                    <?php if (empty($rows)): ?>
                        <tr><td colspan="6" class="text-center text-muted p-4">No enrollments found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($rows as $r): ?>
                        <tr>
                            <td class="fw-700">
                                <?= htmlspecialchars($r['student_name']) ?>
                                <div class="text-muted small">@<?= htmlspecialchars($r['student_username']) ?></div>
                            </td>
                            <td><?= $r['student_number'] ? htmlspecialchars($r['student_number']) : '<span class="text-muted">—</span>' ?></td>
                            <td><?= $r['section'] ? htmlspecialchars($r['section']) : '<span class="text-muted">—</span>' ?></td>
                            <td>
                                <span class="badge-cat"><?= htmlspecialchars($r['subject_code']) ?></span>
                                <?= htmlspecialchars($r['subject_name']) ?>
                            </td>
                            <td class="text-muted-sm"><?= htmlspecialchars($r['semester']) ?><br><?= htmlspecialchars($r['school_year']) ?></td>
                            <td><?= htmlspecialchars($r['teacher_name']) ?></td>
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
    tbodyId: 'enrollTableBody',
    searchId: 'enrollSearch',
    countId: 'enrollCount',
    resetId: 'enrollResetFilter',
    perPage: 15,
    filters: [
        { id: 'enrollSectionFilter', colIndex: 2 },
        { id: 'enrollSubjectFilter', colIndex: 3 },
        { id: 'enrollTeacherFilter', colIndex: 5 }
    ]
});
</script>
