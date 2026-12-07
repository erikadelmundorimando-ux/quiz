<?php
// teacher/dashboard.php
require_once __DIR__ . '/../includes/config.php';
require_teacher();

$uid = (int) $_SESSION['user_id'];
$filter_sql = semester_filter_sql('s');

// ── Stats ──
$stats = [
    'quizzes'     => mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM quizzes q LEFT JOIN subjects s ON s.id = q.subject_id WHERE q.teacher_id=$uid $filter_sql"))[0],
    'students'    => mysqli_fetch_row(mysqli_query($conn, $filter_sql !== ''
        ? "SELECT COUNT(DISTINCT u.id) FROM users u JOIN enrollments e ON e.student_id = u.id JOIN subjects s ON s.id = e.subject_id WHERE u.role='student' AND s.teacher_id=$uid $filter_sql"
        : "SELECT COUNT(DISTINCT u.id) FROM users u LEFT JOIN enrollments e ON e.student_id = u.id LEFT JOIN subjects s ON s.id = e.subject_id WHERE u.role='student' AND (u.teacher_id=$uid OR s.teacher_id=$uid)"))[0],
    'attempts'    => mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM results r JOIN quizzes q ON q.id=r.quiz_id LEFT JOIN subjects s ON s.id = q.subject_id WHERE q.teacher_id=$uid $filter_sql"))[0],
];

// ── Recent Quizzes ──
$q_res = mysqli_query($conn, "
    SELECT q.*, COUNT(qs.id) as question_count
    FROM quizzes q
    LEFT JOIN subjects s ON s.id = q.subject_id
    LEFT JOIN questions qs ON qs.quiz_id = q.id
    WHERE q.teacher_id = $uid $filter_sql
    GROUP BY q.id ORDER BY q.created_at DESC LIMIT 5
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
        <?php render_semester_filter_bar($uid); ?>
        <!-- Welcome Banner -->
        <div class="welcome-banner">
            <div>
                <h2>Welcome, <?= htmlspecialchars($_SESSION['full_name']) ?></h2>
                <p>Manage your classes, quizzes, and student results.</p>
            </div>
        </div>

        <!-- Stats Cards -->
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="stat-card">
                    <div class="stat-icon blue"><i class="bi bi-journal-text"></i></div>
                    <div>
                        <div class="stat-label">Total Quizzes</div>
                        <div class="stat-value"><?= $stats['quizzes'] ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card">
                    <div class="stat-icon green"><i class="bi bi-people"></i></div>
                    <div>
                        <div class="stat-label">Students</div>
                        <div class="stat-value"><?= $stats['students'] ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card">
                    <div class="stat-icon orange"><i class="bi bi-bar-chart"></i></div>
                    <div>
                        <div class="stat-label">Quiz Attempts</div>
                        <div class="stat-value"><?= $stats['attempts'] ?></div>
                    </div>
                </div>
            </div>
        </div>
        <div class="row g-3">
            <!-- Recent Quizzes -->
            <div class="col-12">
                <div class="card-box">
                    <div class="card-box-header">
                        <span class="card-box-title">Recent Quizzes</span>
                        <a href="<?= BASE_URL ?>/teacher/quizzes.php" class="btn-primary"><i class="bi bi-plus-lg"></i> New Quiz</a>
                    </div>
                    <div class="table-responsive">
                        <table class="table-custom">
                            <thead><tr><th>Title</th><th>Category</th><th>Questions</th></tr></thead>
                            <tbody>
                            <?php if (empty($recent_quizzes)): ?>
                                <tr><td colspan="3"><div class="empty-state"><i class="bi bi-journal-x"></i><p>No quizzes yet.</p></div></td></tr>
                            <?php else: ?>
                                <?php foreach ($recent_quizzes as $q): ?>
                                <tr>
                                    <td class="fw-700"><?= htmlspecialchars($q['title']) ?></td>
                                    <td><span class="badge-cat"><?= htmlspecialchars($q['category']) ?></span></td>
                                    <td><?= $q['question_count'] ?></td>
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
