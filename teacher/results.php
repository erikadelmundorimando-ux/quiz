<?php
// teacher/results.php — Performance Report (Quiz + Assignment)
require_once __DIR__ . '/../includes/config.php';
require_teacher();

$uid = $_SESSION['user_id'];

// ── Overall Stats ──
$stats_res = mysqli_query($conn, "
    SELECT
        COUNT(r.id)                                   AS total_attempts,
        AVG((r.score / r.total_questions) * 100)     AS avg_score
    FROM results r
    JOIN quizzes q ON q.id = r.quiz_id
    WHERE q.teacher_id = $uid
");
$stats = mysqli_fetch_assoc($stats_res);

// ── Per-Quiz Performance Report ──
$qr_res = mysqli_query($conn, "
    SELECT
        q.id,
        q.title,
        q.category,
        COUNT(r.id)                                   AS total_takers,
        ROUND(AVG((r.score / r.total_questions)*100)) AS avg_pct,
        SUM(CASE WHEN (r.score/r.total_questions)*100 >= " . PASS_MIN . " THEN 1 ELSE 0 END) AS passed_count,
        SUM(CASE WHEN (r.score/r.total_questions)*100 <  " . PASS_MIN . " THEN 1 ELSE 0 END) AS failed_count
    FROM quizzes q
    LEFT JOIN results r ON r.quiz_id = q.id
    WHERE q.teacher_id = $uid
    GROUP BY q.id, q.title, q.category
    ORDER BY q.created_at ASC
");
$quiz_report = [];
while ($row = mysqli_fetch_assoc($qr_res)) {
    $quiz_report[] = $row;
}

// ── All Individual Quiz Results ──
$qres_res = mysqli_query($conn, "
    SELECT r.*, u.full_name AS student_name, q.title AS quiz_title, q.category
    FROM results r
    JOIN users   u ON u.id = r.student_id
    JOIN quizzes q ON q.id = r.quiz_id
    WHERE q.teacher_id = $uid
    ORDER BY r.submitted_at DESC
");
$quiz_results = [];
while ($row = mysqli_fetch_assoc($qres_res)) {
    $quiz_results[] = $row;
}

// ── All Assignment Submissions ──
$ares_res = mysqli_query($conn, "
    SELECT s.*, u.full_name AS student_name, a.title AS assignment_title, a.max_score, a.due_date
    FROM assignment_submissions s
    JOIN users       u ON u.id = s.student_id
    JOIN assignments a ON a.id = s.assignment_id
    WHERE a.teacher_id = $uid
    ORDER BY s.submitted_at DESC
");
$assignment_results = [];
while ($row = mysqli_fetch_assoc($ares_res)) {
    $assignment_results[] = $row;
}

$pageTitle   = 'Results & Reports';
$currentPage = 'results';
include __DIR__ . '/../includes/header.php';
?>
<meta name="base-url" content="<?= BASE_URL ?>">
<div class="app-layout">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-content">
    <div class="topbar">
        <div class="topbar-left">
            <button class="sidebar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
            <span class="topbar-title">Results & Reports</span>
        </div>
        <div class="topbar-right">
            <div class="topbar-user">
                <div class="user-avatar"><?= strtoupper(substr($_SESSION['full_name'], 0, 1)) ?></div>
                <span><?= htmlspecialchars($_SESSION['full_name']) ?></span>
            </div>
        </div>
    </div>

    <div class="page-content">

        <!-- Overall Stats -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-lg-3">
                <div class="stat-card">
                    <div class="stat-icon blue"><i class="bi bi-send-check"></i></div>
                    <div>
                        <div class="stat-label">Total Quiz Submissions</div>
                        <div class="stat-value"><?= $stats['total_attempts'] ?? 0 ?></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="stat-card">
                    <div class="stat-icon green"><i class="bi bi-graph-up"></i></div>
                    <div>
                        <div class="stat-label">Average Quiz Score</div>
                        <div class="stat-value"><?= number_format($stats['avg_score'] ?? 0, 1) ?>%</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ============================================ -->
        <!-- PER-QUIZ PERFORMANCE REPORT                 -->
        <!-- (This is what the teacher asked for!)       -->
        <!-- ============================================ -->
        <div class="card-box mb-4">
            <div class="card-box-header">
                <span class="card-box-title"><i class="bi bi-bar-chart-line me-2"></i>Quiz Performance Report</span>
                <small class="text-muted-sm">Passing score: <?= PASS_MIN ?>%</small>
            </div>
            <div class="table-responsive">
                <table class="table-custom">
                    <thead>
                        <tr>
                            <th>Quiz Title</th>
                            <th>Category</th>
                            <th>Total Takers</th>
                            <th>Class Avg</th>
                            <th>Passed</th>
                            <th>Failed</th>
                            <th>Pass Rate</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($quiz_report)): ?>
                        <tr><td colspan="7"><div class="empty-state"><i class="bi bi-bar-chart"></i><p>No quiz data yet.</p></div></td></tr>
                    <?php else: ?>
                        <?php foreach ($quiz_report as $qr):
                            $pass_rate = $qr['total_takers'] > 0 ? round(($qr['passed_count'] / $qr['total_takers']) * 100) : 0;
                        ?>
                        <tr>
                            <td class="fw-700"><?= htmlspecialchars($qr['title']) ?></td>
                            <td><span class="badge-cat"><?= htmlspecialchars($qr['category']) ?></span></td>
                            <td><?= $qr['total_takers'] ?></td>
                            <td>
                                <!-- Progress bar showing average score -->
                                <?php $avg_pct = (int) ($qr['avg_pct'] ?? 0); ?>
                                <div style="display:flex;align-items:center;gap:8px">
                                    <div style="flex:1;height:6px;background:var(--border);border-radius:3px;overflow:hidden;min-width:60px">
                                        <div style="width:<?= $avg_pct ?>%;height:100%;background:<?= $avg_pct >= PASS_MIN ? 'var(--success)' : 'var(--danger)' ?>;border-radius:3px"></div>
                                    </div>
                                    <span style="font-size:13px;font-weight:600"><?= $avg_pct ?>%</span>
                                </div>
                            </td>
                            <td><span style="color:var(--success);font-weight:700"><?= $qr['passed_count'] ?></span></td>
                            <td><span style="color:var(--danger);font-weight:700"><?= $qr['failed_count'] ?></span></td>
                            <td>
                                <span class="status-badge <?= $pass_rate >= 50 ? 'passed' : 'failed' ?>">
                                    <?= $pass_rate ?>%
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Tab Navigation for Individual Results -->
        <ul class="nav nav-tabs mb-3" id="resultTabs">
            <li class="nav-item">
                <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#quizTab">
                    <i class="bi bi-journal-text me-1"></i> Quiz Results
                </button>
            </li>
            <li class="nav-item">
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#assignmentTab">
                    <i class="bi bi-folder2-open me-1"></i> Assignment Submissions
                </button>
            </li>
        </ul>

        <div class="tab-content">
            <!-- Quiz Results Tab -->
            <div class="tab-pane fade show active" id="quizTab">
                <div class="card-box">
                    <div class="card-box-header">
                        <span class="card-box-title">All Quiz Results</span>
                        <div class="search-bar">
                            <i class="bi bi-search"></i>
                            <input type="text" id="quizSearch" placeholder="Search student or quiz...">
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table-custom">
                            <thead>
                                <tr><th>Student</th><th>Quiz</th><th>Category</th><th>Score</th><th>Status</th><th>Date</th></tr>
                            </thead>
                            <tbody id="quizResultBody">
                            <?php if (empty($quiz_results)): ?>
                                <tr><td colspan="6"><div class="empty-state"><i class="bi bi-bar-chart"></i><p>No quiz results yet.</p></div></td></tr>
                            <?php else: ?>
                                <?php foreach ($quiz_results as $r):
                                    $pct    = getPct($r['score'], $r['total_questions']);
                                    $passed = $pct >= PASS_MIN;
                                ?>
                                <tr>
                                    <td class="fw-700">
                                        <a href="student_report.php?id=<?= (int) $r['student_id'] ?>" class="text-decoration-none text-dark">
                                            <?= htmlspecialchars($r['student_name']) ?>
                                        </a>
                                    </td>
                                    <td><?= htmlspecialchars($r['quiz_title']) ?></td>
                                    <td><span class="badge-cat"><?= htmlspecialchars($r['category']) ?></span></td>
                                    <td><b><?= $r['score'] ?></b>/<?= $r['total_questions'] ?> <span class="text-muted-sm">(<?= $pct ?>%)</span></td>
                                    <td>
                                        <span class="status-badge <?= $passed ? 'passed' : 'failed' ?>">
                                            <?= $passed ? 'Passed' : 'Failed' ?>
                                        </span>
                                    </td>
                                    <td class="text-muted-sm"><?= date('M j, Y g:i A', strtotime($r['submitted_at'])) ?></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Assignment Submissions Tab -->
            <div class="tab-pane fade" id="assignmentTab">
                <div class="card-box">
                    <div class="card-box-header">
                        <span class="card-box-title">Assignment Submissions</span>
                        <div class="search-bar">
                            <i class="bi bi-search"></i>
                            <input type="text" id="assignSearch" placeholder="Search student or assignment...">
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table-custom">
                            <thead>
                                <tr><th>Student</th><th>Assignment</th><th>Score</th><th>Status</th><th>Remarks</th><th>Submitted</th></tr>
                            </thead>
                            <tbody id="assignResultBody">
                            <?php if (empty($assignment_results)): ?>
                                <tr><td colspan="6"><div class="empty-state"><i class="bi bi-folder-x"></i><p>No assignment submissions yet.</p></div></td></tr>
                            <?php else: ?>
                                <?php foreach ($assignment_results as $s):
                                    $isGraded = $s['score'] !== null;
                                    $pct = $isGraded ? getPct($s['score'], $s['max_score']) : 0;
                                    $passed = $isGraded && $pct >= PASS_MIN;
                                ?>
                                <tr>
                                    <td class="fw-700"><?= htmlspecialchars($s['student_name']) ?></td>
                                    <td><?= htmlspecialchars($s['assignment_title']) ?></td>
                                    <td>
                                        <?php if ($isGraded): ?>
                                            <b><?= $s['score'] ?></b>/<?= $s['max_score'] ?> <span class="text-muted-sm">(<?= $pct ?>%)</span>
                                        <?php else: ?>
                                            <span class="text-muted-sm">Not graded</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!$isGraded): ?>
                                            <span class="status-badge pending">Pending</span>
                                        <?php elseif ($passed): ?>
                                            <span class="status-badge passed">Passed</span>
                                        <?php else: ?>
                                            <span class="status-badge failed">Failed</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-muted-sm"><?= htmlspecialchars($s['remarks'] ?? '—') ?></td>
                                    <td class="text-muted-sm"><?= date('M j, Y', strtotime($s['submitted_at'])) ?></td>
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
<script>
// Simple live search for both tabs
function liveSearch(inputId, tableBodyId) {
    document.getElementById(inputId).addEventListener('input', function() {
        var q = this.value.toLowerCase();
        document.querySelectorAll('#' + tableBodyId + ' tr').forEach(function(row) {
            row.style.display = row.textContent.toLowerCase().includes(q) ? '' : 'none';
        });
    });
}
liveSearch('quizSearch',   'quizResultBody');
liveSearch('assignSearch', 'assignResultBody');
</script>
