<?php
// teacher/results.php — Performance Report (Quiz + Assignment)
require_once __DIR__ . '/../includes/config.php';
require_teacher();

$uid = (int) $_SESSION['user_id'];

// ── Overall Stats ──
$stats_res = mysqli_query($conn, "
    SELECT
        COUNT(r.id)                                                 AS total_attempts,
        AVG((r.score / NULLIF(r.total_questions, 0)) * 100)         AS avg_score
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
        s.subject_code,
        sec.section_code,
        COUNT(r.id)                                                 AS total_takers,
        ROUND(AVG((r.score / NULLIF(r.total_questions, 0)) * 100))  AS avg_pct,
        SUM(CASE WHEN (r.score / NULLIF(r.total_questions, 0)) * 100 >= " . PASS_MIN . " THEN 1 ELSE 0 END) AS passed_count,
        SUM(CASE WHEN (r.score / NULLIF(r.total_questions, 0)) * 100 <  " . PASS_MIN . " THEN 1 ELSE 0 END) AS failed_count
    FROM quizzes q
    LEFT JOIN subjects s ON s.id = q.subject_id
    LEFT JOIN sections sec ON sec.id = s.section_id
    LEFT JOIN results r ON r.quiz_id = q.id
    WHERE q.teacher_id = $uid
    GROUP BY q.id, q.title, q.category, s.subject_code, sec.section_code
    ORDER BY q.created_at ASC
");
$quiz_report = [];
while ($row = mysqli_fetch_assoc($qr_res)) {
    $quiz_report[] = $row;
}

// ── All Individual Quiz Results ──
$qres_res = mysqli_query($conn, "
    SELECT r.*, u.full_name AS student_name,
           COALESCE(sec.section_code, u.section) AS student_section,
           q.title AS quiz_title, q.category
    FROM results r
    JOIN users   u ON u.id = r.student_id
    LEFT JOIN sections sec ON sec.id = u.section_id
    JOIN quizzes q ON q.id = r.quiz_id
    WHERE q.teacher_id = $uid
    ORDER BY r.submitted_at DESC
");
$quiz_results = [];
while ($row = mysqli_fetch_assoc($qres_res)) {
    $quiz_results[] = $row;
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
                        <div class="stat-value"><?= ((int) ($stats['total_attempts'] ?? 0)) > 0 ? number_format((float) ($stats['avg_score'] ?? 0), 1) . '%' : '—' ?></div>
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
                            <td class="fw-700">
                                <?= htmlspecialchars($qr['title']) ?>
                                <?php if (!empty($qr['subject_code'])): ?>
                                <div class="text-muted-sm" style="font-size:11px;"><?= htmlspecialchars($qr['subject_code'] . (!empty($qr['section_code']) ? ' · ' . $qr['section_code'] : '')) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge-cat"><?= htmlspecialchars($qr['category']) ?></span></td>
                            <td><?= $qr['total_takers'] ?></td>
                            <td>
                                <?php if ((int) $qr['total_takers'] === 0): ?>
                                    <span class="text-muted-sm">—</span>
                                <?php else: ?>
                                    <?php $avg_pct = (int) ($qr['avg_pct'] ?? 0); ?>
                                    <div style="display:flex;align-items:center;gap:8px">
                                        <div style="flex:1;height:6px;background:var(--border);border-radius:3px;overflow:hidden;min-width:60px">
                                            <div style="width:<?= $avg_pct ?>%;height:100%;background:<?= $avg_pct >= PASS_MIN ? 'var(--success)' : 'var(--danger)' ?>;border-radius:3px"></div>
                                        </div>
                                        <span style="font-size:13px;font-weight:600"><?= $avg_pct ?>%</span>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td><span style="color:var(--success);font-weight:700"><?= $qr['passed_count'] ?></span></td>
                            <td><span style="color:var(--danger);font-weight:700"><?= $qr['failed_count'] ?></span></td>
                            <td>
                                <?php if ((int) $qr['total_takers'] === 0): ?>
                                    <span class="text-muted-sm">No attempts</span>
                                <?php else: ?>
                                    <span class="status-badge <?= $pass_rate >= 50 ? 'passed' : 'failed' ?>">
                                        <?= $pass_rate ?>%
                                    </span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- All Individual Quiz Results -->
        <div class="card-box">
            <div class="card-box-header flex-wrap gap-2">
                <span class="card-box-title">All Quiz Results (<span id="tResultCount"><?= count($quiz_results) ?></span>)</span>
                <div class="d-flex gap-2 flex-wrap align-items-center">
                    <?php
                        $resSections = array_values(array_unique(array_filter(array_column($quiz_results, 'student_section'))));
                        sort($resSections);
                        $resQuizzes = array_values(array_unique(array_filter(array_column($quiz_results, 'quiz_title'))));
                        sort($resQuizzes);
                    ?>
                    <select id="tResultSectionFilter" class="form-select form-select-sm" style="width:auto;">
                        <option value="">All Sections</option>
                        <?php foreach ($resSections as $rs): ?>
                        <option value="<?= htmlspecialchars($rs, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($rs) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select id="tResultQuizFilter" class="form-select form-select-sm" style="width:auto;max-width:200px;">
                        <option value="">All Quizzes</option>
                        <?php foreach ($resQuizzes as $rq): ?>
                        <option value="<?= htmlspecialchars($rq, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($rq) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select id="tResultStatusFilter" class="form-select form-select-sm" style="width:auto;">
                        <option value="">All Status</option>
                        <option value="Passed">Passed</option>
                        <option value="Failed">Failed</option>
                    </select>
                    <div class="search-bar">
                        <i class="bi bi-search"></i>
                        <input type="text" id="quizSearch" placeholder="Search student or quiz...">
                    </div>
                    <button type="button" id="tResultResetFilter" class="btn btn-outline btn-sm" style="display:none;"><i class="bi bi-x-circle"></i> Reset</button>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table-custom">
                    <thead>
                        <tr><th>Student</th><th>Section</th><th>Quiz</th><th>Category</th><th>Score</th><th>Status</th><th>Date</th></tr>
                    </thead>
                    <tbody id="quizResultBody">
                    <?php if (empty($quiz_results)): ?>
                        <tr><td colspan="7"><div class="empty-state"><i class="bi bi-bar-chart"></i><p>No quiz results yet.</p></div></td></tr>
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
                            <td class="text-muted-sm"><?= !empty($r['student_section']) ? htmlspecialchars($r['student_section']) : '—' ?></td>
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
</div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
<script>
initTableControls({
    tbodyId: 'quizResultBody',
    searchId: 'quizSearch',
    countId: 'tResultCount',
    resetId: 'tResultResetFilter',
    perPage: 10,
    filters: [
        { id: 'tResultSectionFilter', colIndex: 1 },
        { id: 'tResultQuizFilter', colIndex: 2 },
        { id: 'tResultStatusFilter', colIndex: 5 }
    ]
});
</script>
