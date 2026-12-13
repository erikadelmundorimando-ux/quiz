<?php
// student/results.php
require_once __DIR__ . '/../includes/config.php';
require_student();

$uid = (int) $_SESSION['user_id'];
$filter_sql = semester_filter_sql('s');

$res = mysqli_query($conn, "
    SELECT r.*, q.title, q.category, s.subject_code, s.subject_name
    FROM results r
    JOIN quizzes q ON q.id = r.quiz_id
    LEFT JOIN subjects s ON s.id = q.subject_id
    WHERE r.student_id = $uid $filter_sql
    ORDER BY r.submitted_at DESC
");

$results = [];
while ($row = mysqli_fetch_assoc($res)) {
    $results[] = $row;
}

$pageTitle   = 'My Results';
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
            <span class="topbar-title">My Results</span>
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
        <div class="card-box">
            <div class="card-box-header flex-wrap gap-2">
                <span class="card-box-title">My Quiz History (<span id="sResultCount"><?= count($results) ?></span>)</span>
                <div class="d-flex gap-2 flex-wrap align-items-center">
                    <select id="sResultStatusFilter" class="form-select form-select-sm" style="width:auto;">
                        <option value="">All Status</option>
                        <option value="Passed">Passed</option>
                        <option value="Failed">Failed</option>
                    </select>
                    <div class="search-bar">
                        <i class="bi bi-search"></i>
                        <input type="text" id="resultSearch" placeholder="Search...">
                    </div>
                    <button type="button" id="sResultResetFilter" class="btn btn-outline btn-sm" style="display:none;"><i class="bi bi-x-circle"></i> Reset</button>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table-custom">
                    <thead>
                        <tr><th>Subject</th><th>Quiz</th><th>Category</th><th>Score</th><th>Percentage</th><th>Status</th><th>Date</th><th>Review</th></tr>
                    </thead>
                    <tbody id="resultTableBody">
                    <?php if (empty($results)): ?>
                        <tr><td colspan="8"><div class="empty-state"><i class="bi bi-clipboard-x"></i><p>No results yet. <a href="<?= BASE_URL ?>/student/quizzes.php">Take a quiz!</a></p></div></td></tr>
                    <?php else: ?>
                        <?php foreach ($results as $r):
                            $pct    = getPct($r['score'], $r['total_questions']);
                            $passed = $pct >= PASS_MIN;
                        ?>
                        <tr>
                            <td><span class="badge-cat bg-secondary text-white" title="<?= htmlspecialchars($r['subject_name'] ?? '') ?>"><?= htmlspecialchars($r['subject_code'] ?? '—') ?></span></td>
                            <td class="fw-700"><?= htmlspecialchars($r['title']) ?></td>
                            <td><span class="badge-cat"><?= htmlspecialchars($r['category']) ?></span></td>
                            <td><b><?= $r['score'] ?></b>/<?= $r['total_questions'] ?></td>
                            <td>
                                <div style="display:flex;align-items:center;gap:8px">
                                    <div style="flex:1;height:6px;background:var(--border);border-radius:3px;overflow:hidden">
                                        <div style="width:<?= $pct ?>%;height:100%;background:<?= $passed ? 'var(--success)' : 'var(--danger)' ?>;border-radius:3px"></div>
                                    </div>
                                    <span style="font-size:13px;font-weight:600"><?= $pct ?>%</span>
                                </div>
                            </td>
                            <td><span class="status-badge <?= $passed ? 'passed' : 'failed' ?>"><?= $passed ? 'Passed' : 'Failed' ?></span></td>
                            <td class="text-muted-sm"><?= date('M j, Y', strtotime($r['submitted_at'])) ?></td>
                            <td>
                                <button class="btn-icon view" onclick="reviewAnswers(<?= $r['id'] ?>)" title="View Answers">
                                    <i class="bi bi-eye"></i>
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
<script src="<?= BASE_URL ?>/assets/js/quiz_take.js?v=<?= @filemtime(__DIR__ . '/../assets/js/quiz_take.js') ?: 1 ?>"></script>
<script>
initTableControls({
    tbodyId: 'resultTableBody',
    searchId: 'resultSearch',
    countId: 'sResultCount',
    resetId: 'sResultResetFilter',
    perPage: 10,
    filters: [
        { id: 'sResultStatusFilter', colIndex: 5 }
    ]
});
</script>
