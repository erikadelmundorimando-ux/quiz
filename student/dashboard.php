<?php
// student/dashboard.php
require_once __DIR__ . '/../includes/config.php';
require_student();

$uid = (int) $_SESSION['user_id'];
$student_section = get_student_section($uid);
$student_section_label = !empty($student_section['section_code'])
    ? trim(implode(' · ', array_filter([$student_section['program'] ?? '', $student_section['year_level'] ?? '', $student_section['section_code'], $student_section['school_year'] ?? ''])))
    : '';
$filter_sql = semester_filter_sql('s');
$sem_filter = $_SESSION['filter_semester'] ?? '';
$sy_filter  = $_SESSION['filter_school_year'] ?? '';

$course_list = compute_student_course_grades_list($uid);
if ($sem_filter !== '' || $sy_filter !== '') {
    $course_list = array_values(array_filter($course_list, function ($c) use ($sem_filter, $sy_filter) {
        if ($sem_filter !== '' && ($c['semester'] ?? '') !== $sem_filter) return false;
        if ($sy_filter !== '' && ($c['school_year'] ?? '') !== $sy_filter) return false;
        return true;
    }));
}
$course_avg = average_course_grades($course_list);

// ── Stats ──
$stats = [
    'available'   => mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(DISTINCT q.id) FROM quizzes q JOIN enrollments e ON e.subject_id = q.subject_id JOIN subjects s ON s.id = q.subject_id WHERE e.student_id = $uid AND q.is_active=1 $filter_sql"))[0] ?? 0,
    'taken'       => mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(DISTINCT r.quiz_id) FROM results r JOIN quizzes q ON q.id = r.quiz_id LEFT JOIN subjects s ON s.id = q.subject_id WHERE r.student_id=$uid $filter_sql"))[0] ?? 0,
    'avg'         => $course_avg !== null ? $course_avg . '%' : '—',
    'subjects'    => count($course_list),
];

// ── Recent Quiz Results ──
$q_res = mysqli_query($conn, "
    SELECT r.*, q.title, q.category
    FROM results r
    JOIN quizzes q ON q.id = r.quiz_id
    LEFT JOIN subjects s ON s.id = q.subject_id
    WHERE r.student_id = $uid $filter_sql
    ORDER BY r.submitted_at DESC LIMIT 5
");
$recent_quizzes = [];
while($row = mysqli_fetch_assoc($q_res)) {
    $recent_quizzes[] = $row;
}

$pageTitle   = 'Dashboard';
$currentPage = 'dashboard';
include __DIR__ . '/../includes/header.php';
?>
<meta name="base-url" content="<?= BASE_URL ?>">
<div class="app-layout">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-content">
    <div class="topbar">
        <div class="topbar-left">
            <button class="sidebar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
            <span class="topbar-title">Dashboard</span>
        </div>
        <div class="topbar-right">
            <div class="topbar-user">
                <div class="user-avatar"><?= strtoupper(substr($_SESSION['full_name'], 0, 1)) ?></div>
                <span><?= htmlspecialchars($_SESSION['full_name']) ?></span>
            </div>
        </div>
    </div>

    <div class="page-content">
        <?php render_semester_filter_bar(); ?>
        <div class="welcome-banner">
            <div>
                <h2>Welcome, <?= htmlspecialchars($_SESSION['full_name']) ?></h2>
                <p>See your classes, available quizzes, and quiz results.</p>
                <?php if ($student_section_label !== ''): ?>
                <div class="mt-2">
                    <span class="badge bg-white text-primary px-3 py-2 rounded-pill fw-600">
                        <i class="bi bi-diagram-3 me-1"></i> Section: <?= htmlspecialchars($student_section_label) ?>
                    </span>
                </div>
                <?php endif; ?>
            </div>
                <a href="<?= BASE_URL ?>/student/quizzes.php" class="btn-primary" style="background:#fff;color:var(--primary)">
                <i class="bi bi-play-fill"></i> Take a Quiz
            </a>
        </div>

        <!-- Stats -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-lg-3">
                <div class="stat-card">
                    <div class="stat-icon blue"><i class="bi bi-journal-text"></i></div>
                    <div><div class="stat-label">Quizzes Available</div><div class="stat-value"><?= $stats['available'] ?></div></div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="stat-card">
                    <div class="stat-icon green"><i class="bi bi-check2-circle"></i></div>
                    <div><div class="stat-label">Quizzes Taken</div><div class="stat-value"><?= $stats['taken'] ?></div></div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="stat-card">
                    <div class="stat-icon orange"><i class="bi bi-graph-up"></i></div>
                    <div><div class="stat-label">Avg Course Grade</div><div class="stat-value"><?= $stats['avg'] ?></div></div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="stat-card">
                    <div class="stat-icon red"><i class="bi bi-book"></i></div>
                    <div><div class="stat-label">Classes</div><div class="stat-value"><?= $stats['subjects'] ?></div></div>
                </div>
            </div>
        </div>

        <div class="row g-3">
            <!-- Recent Quiz Results -->
            <div class="col-lg-12">
                <div class="card-box">
                    <div class="card-box-header">
                        <span class="card-box-title">Recent Quiz Results</span>
                        <a href="<?= BASE_URL ?>/student/results.php" class="btn-outline">View All</a>
                    </div>
                    <div class="table-responsive">
                        <table class="table-custom">
                            <thead><tr><th>Quiz</th><th>Score</th><th>Status</th><th>Date</th></tr></thead>
                            <tbody>
                            <?php if (empty($recent_quizzes)): ?>
                                <tr><td colspan="4"><div class="empty-state"><i class="bi bi-journal-bookmark"></i><p>No quizzes taken yet.</p></div></td></tr>
                            <?php else: ?>
                                <?php foreach ($recent_quizzes as $r):
                                    $pct = getPct($r['score'], $r['total_questions']);
                                ?>
                                <tr>
                                    <td class="fw-700"><?= htmlspecialchars($r['title']) ?></td>
                                    <td><b><?= $r['score'] ?></b>/<?= $r['total_questions'] ?> <span class="text-muted-sm">(<?= $pct ?>%)</span></td>
                                    <td><span class="status-badge <?= $pct >= PASS_MIN ? 'passed' : 'failed' ?>"><?= $pct >= PASS_MIN ? 'Passed' : 'Failed' ?></span></td>
                                    <td class="text-muted-sm"><?= date('M j, Y', strtotime($r['submitted_at'])) ?></td>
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
</div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
