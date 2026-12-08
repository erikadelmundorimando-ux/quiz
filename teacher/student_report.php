<?php
// teacher/student_report.php — Per-student grades aligned with gradebook
require_once __DIR__ . '/../includes/config.php';
require_teacher();

$student_id = (int) ($_GET['id'] ?? 0);
$teacher_id = (int) $_SESSION['user_id'];

$student = db_fetch_one(
    'SELECT full_name, email, student_number, section FROM users WHERE id = ? AND role = \'student\' LIMIT 1',
    'i',
    $student_id
);

if (!$student || !teacher_can_access_student($teacher_id, $student_id)) {
    header('Location: ' . BASE_URL . '/teacher/students.php');
    exit();
}

$course_grades = compute_student_course_grades_list($student_id, $teacher_id);
$overall_avg = average_course_grades($course_grades);

$quiz_res = mysqli_query($conn, "
    SELECT r.*, q.title AS quiz_title, q.category
    FROM results r
    JOIN quizzes q ON q.id = r.quiz_id
    WHERE r.student_id = $student_id AND q.teacher_id = $teacher_id
    ORDER BY r.submitted_at DESC
");
$quiz_results = [];
while ($row = mysqli_fetch_assoc($quiz_res)) {
    $quiz_results[] = $row;
}

$assign_res = mysqli_query($conn, "
    SELECT s.*, a.title AS assignment_title, a.max_score
    FROM assignment_submissions s
    JOIN assignments a ON a.id = s.assignment_id
    WHERE s.student_id = $student_id AND a.teacher_id = $teacher_id
    ORDER BY s.submitted_at DESC
");
$assignment_results = [];
while ($row = mysqli_fetch_assoc($assign_res)) {
    $assignment_results[] = $row;
}

$pageTitle   = 'Performance Report: ' . $student['full_name'];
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
            <span class="topbar-title">Performance Report</span>
        </div>
        <div class="topbar-right">
            <a href="students.php" class="btn btn-outline btn-sm me-3">
                <i class="bi bi-arrow-left"></i> Back to Students
            </a>
            <div class="topbar-user">
                <div class="user-avatar"><?= strtoupper(substr($_SESSION['full_name'], 0, 1)) ?></div>
                <span><?= htmlspecialchars($_SESSION['full_name']) ?></span>
            </div>
        </div>
    </div>

    <div class="page-content">
        <div class="welcome-banner mb-4">
            <div>
                <h2><?= htmlspecialchars($student['full_name']) ?></h2>
                <p><i class="bi bi-envelope me-1"></i> <?= htmlspecialchars($student['email']) ?></p>
                <?php if (!empty($student['student_number']) || !empty($student['section'])): ?>
                <p class="small mb-0"><?= htmlspecialchars(trim(($student['student_number'] ?? '') . ' ' . ($student['section'] ?? ''))) ?></p>
                <?php endif; ?>
            </div>
            <div class="text-end">
                <?php if ($overall_avg !== null): ?>
                <div class="badge bg-white text-primary p-2 px-3 rounded-pill fw-800">
                    COURSE AVG: <?= $overall_avg ?>%
                </div>
                <?php else: ?>
                <div class="badge bg-white text-secondary p-2 px-3 rounded-pill">Set category weights in My Classes</div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card-box mb-4">
            <div class="card-box-header">
                <span class="card-box-title">Final Grades by Subject</span>
                <a href="<?= BASE_URL ?>/teacher/gradebook.php" class="btn-outline btn-sm">Open Gradebook</a>
            </div>
            <div class="table-responsive">
                <table class="table-custom">
                    <thead>
                        <tr>
                            <th>Subject</th>
                            <th>Final Grade</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($course_grades)): ?>
                        <tr><td colspan="3" class="text-center text-muted p-4">Not enrolled in any of your classes.</td></tr>
                        <?php else: ?>
                            <?php foreach ($course_grades as $cg): ?>
                            <tr>
                                <td class="fw-700">
                                    <a href="<?= BASE_URL ?>/teacher/gradebook.php?subject_id=<?= (int) ($cg['subject_id'] ?? $cg['id'] ?? 0) ?>" class="text-decoration-none text-dark">
                                        <?= htmlspecialchars($cg['subject_code'] . ' — ' . $cg['subject_name']) ?>
                                    </a>
                                </td>
                                <td>
                                    <?php if (!empty($cg['grade_data']['has_pending']) && empty($cg['is_complete'])): ?>
                                        <span class="text-warning">Provisional: <?= htmlspecialchars($cg['grade_display']) ?></span>
                                    <?php else: ?>
                                        <b><?= htmlspecialchars($cg['grade_display']) ?></b>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="status-badge <?= $cg['passing'] ? 'passed' : 'failed' ?>">
                                        <?= $cg['passing'] ? 'Passing' : 'Below ' . PASS_MIN . '%' ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="stat-card">
                    <div class="stat-icon blue"><i class="bi bi-journal-check"></i></div>
                    <div>
                        <div class="stat-label">Quiz Attempts</div>
                        <div class="stat-value"><?= count($quiz_results) ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card">
                    <div class="stat-icon orange"><i class="bi bi-file-earmark-text"></i></div>
                    <div>
                        <div class="stat-label">Assignments Submitted</div>
                        <div class="stat-value"><?= count($assignment_results) ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card">
                    <div class="stat-icon green"><i class="bi bi-calculator"></i></div>
                    <div>
                        <div class="stat-label">Classes Enrolled</div>
                        <div class="stat-value"><?= count($course_grades) ?></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card-box mb-4">
            <div class="card-box-header">
                <span class="card-box-title">Quiz Attempts (detail)</span>
            </div>
            <div class="table-responsive">
                <table class="table-custom">
                    <thead>
                        <tr><th>Quiz</th><th>Category</th><th>Score</th><th>Status</th><th>Date</th></tr>
                    </thead>
                    <tbody>
                        <?php if (empty($quiz_results)): ?>
                        <tr><td colspan="5" class="text-center p-4 text-muted">No quiz attempts yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($quiz_results as $r):
                                $pct = getPct($r['score'], $r['total_questions']);
                            ?>
                            <tr>
                                <td class="fw-700"><?= htmlspecialchars($r['quiz_title']) ?></td>
                                <td><span class="badge-cat"><?= htmlspecialchars($r['category']) ?></span></td>
                                <td><b><?= $r['score'] ?></b> / <?= $r['total_questions'] ?> (<?= $pct ?>%)</td>
                                <td><span class="status-badge <?= $pct >= PASS_MIN ? 'passed' : 'failed' ?>"><?= $pct >= PASS_MIN ? 'Passed' : 'Failed' ?></span></td>
                                <td class="text-muted-sm"><?= date('M j, Y g:i A', strtotime($r['submitted_at'])) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card-box">
            <div class="card-box-header">
                <span class="card-box-title">Assignments (detail)</span>
            </div>
            <div class="table-responsive">
                <table class="table-custom">
                    <thead>
                        <tr><th>Assignment</th><th>Score</th><th>Status</th><th>Remarks</th><th>Submitted</th></tr>
                    </thead>
                    <tbody>
                        <?php if (empty($assignment_results)): ?>
                        <tr><td colspan="5" class="text-center p-4 text-muted">No submissions yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($assignment_results as $s):
                                $isGraded = $s['score'] !== null && $s['score'] !== '';
                                $pct = $isGraded ? getPct($s['score'], $s['max_score']) : 0;
                            ?>
                            <tr>
                                <td class="fw-700"><?= htmlspecialchars($s['assignment_title']) ?></td>
                                <td>
                                    <?php if ($isGraded): ?>
                                        <b><?= $s['score'] ?></b> / <?= $s['max_score'] ?> (<?= $pct ?>%)
                                    <?php else: ?>
                                        <span class="text-muted-sm">Pending grade</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!$isGraded): ?>
                                        <span class="status-badge pending">Pending</span>
                                    <?php elseif ($pct >= PASS_MIN): ?>
                                        <span class="status-badge passed">Passed</span>
                                    <?php else: ?>
                                        <span class="status-badge failed">Failed</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-muted-sm"><?= htmlspecialchars($s['remarks'] ?? '—') ?></td>
                                <td class="text-muted-sm"><?= $s['submitted_at'] ? date('M j, Y', strtotime($s['submitted_at'])) : '—' ?></td>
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
