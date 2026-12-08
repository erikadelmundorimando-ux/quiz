<?php
require_once __DIR__ . '/../includes/config.php';
require_student();

$uid = (int) $_SESSION['user_id'];

$subject_id = isset($_GET['subject_id']) ? (int) $_GET['subject_id'] : 0;
$active_subject = null;
if ($subject_id > 0 && !student_enrolled_in_subject($uid, $subject_id)) {
    $subject_id = 0;
} elseif ($subject_id > 0) {
    $active_subject = db_fetch_one('SELECT subject_code, subject_name FROM subjects WHERE id = ? LIMIT 1', 'i', $subject_id);
}
$subject_filter = $subject_id > 0 ? "AND q.subject_id = $subject_id" : "";

$res = mysqli_query($conn, "
    SELECT q.*, COUNT(qs.id) as question_count,
           (SELECT COUNT(*) FROM results r WHERE r.quiz_id=q.id AND r.student_id=$uid) as attempts,
           sbj.subject_name, sbj.subject_code
    FROM quizzes q 
    LEFT JOIN questions qs ON qs.quiz_id=q.id
    JOIN enrollments e ON e.subject_id = q.subject_id AND e.student_id = $uid
    JOIN subjects sbj ON sbj.id = q.subject_id
    WHERE q.is_active=1 $subject_filter
    GROUP BY q.id ORDER BY q.created_at DESC
");

$quizzes = [];
while ($row = mysqli_fetch_assoc($res)) {
    $quizzes[] = $row;
}

$pageTitle   = 'Quizzes';
$currentPage = 'quizzes';
include __DIR__ . '/../includes/header.php';
?>
<meta name="base-url" content="<?= BASE_URL ?>">
<div class="app-layout">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-content">
    <div class="topbar">
        <div class="topbar-left">
            <button class="sidebar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
            <span class="topbar-title">Available Quizzes</span>
        </div>
        <div class="topbar-right">
            <div class="topbar-user">
                <div class="user-avatar"><?= strtoupper(substr($_SESSION['full_name'], 0, 1)) ?></div>
                <span><?= htmlspecialchars($_SESSION['full_name']) ?></span>
            </div>
        </div>
    </div>

    <div class="page-content">
        <div class="card-box">
            <div class="card-box-header">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <span class="card-box-title">Available Quizzes</span>
                    <?php if ($active_subject): ?>
                    <span class="badge-cat"><?= htmlspecialchars($active_subject['subject_code'] . ' — ' . $active_subject['subject_name']) ?></span>
                    <a href="<?= BASE_URL ?>/student/quizzes.php" class="btn btn-outline btn-sm py-0 px-2">Show All</a>
                    <?php endif; ?>
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    <div class="search-bar">
                        <i class="bi bi-search"></i>
                        <input type="text" id="quizSearch" placeholder="Search quizzes...">
                    </div>
                    <select class="form-select form-select-sm" id="categoryFilter" style="width:auto;">
                        <option value="">All Categories</option>
                        <option>Programming</option>
                        <option>Web Development</option>
                        <option>Database</option>
                        <option>Networking</option>
                        <option>General</option>
                    </select>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table-custom">
                    <thead>
                        <tr><th>Subject</th><th>Title</th><th>Category</th><th>Questions</th><th>Time</th><th>Attempts</th><th>Action</th></tr>
                    </thead>
                    <tbody id="quizTableBody">
                    <?php foreach ($quizzes as $q): ?>
                        <tr>
                            <td><span class="badge-cat bg-secondary text-white"><?= htmlspecialchars($q['subject_code']) ?></span></td>
                            <td class="fw-700"><?= htmlspecialchars($q['title']) ?></td>
                            <td><span class="badge-cat"><?= htmlspecialchars($q['category']) ?></span></td>
                            <td><?= $q['question_count'] ?></td>
                            <td><?= $q['time_limit'] ?> min</td>
                            <td><?= $q['attempts'] ?> / <?= $q['attempts_allowed'] ?></td>
                            <td>
                                <?php if ((int) $q['question_count'] > 0 && (int) $q['attempts'] < (int) $q['attempts_allowed']): ?>
                                <button class="btn-primary" onclick='startQuiz(<?= (int) $q['id'] ?>, <?= json_encode((string) $q['title'], JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= (int) $q['time_limit'] ?>)'>
                                    <i class="bi bi-play-fill"></i> Start
                                </button>
                                <?php elseif ((int) $q['question_count'] <= 0): ?>
                                <span class="text-muted-sm" title="Instructor has not added questions yet">No questions</span>
                                <?php else: ?>
                                <button class="btn-outline btn-sm" onclick='startQuiz(<?= (int) $q['id'] ?>, <?= json_encode((string) $q['title'], JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= (int) $q['time_limit'] ?>)'>
                                    <i class="bi bi-eye"></i> View Attempts
                                </button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($quizzes)): ?>
                        <tr><td colspan="7"><div class="empty-state"><i class="bi bi-journal-x"></i><p>No quizzes available.</p></div></td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
</div>

<!-- Quiz Modal -->
<div class="modal fade" id="quizTakeModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="quizTakeTitle">Quiz</h5>
        <div class="timer-badge ms-auto" id="timerBadge"><i class="bi bi-clock"></i> <span id="timerDisplay">--:--</span></div>
      </div>
      <div class="modal-body p-0">
        <div id="quizTakeBody" style="padding:24px;">
            <div class="text-center py-5"><span class="spinner-border text-primary"></span></div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Result Modal -->
<div class="modal fade" id="resultModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-body text-center py-5">
        <div id="resultCircle" class="score-circle mb-2"><i class="bi bi-check-lg" style="font-size:48px"></i></div>
        <div class="score-label mb-1">Your Score</div>
        <div class="score-text" id="resultScore">0 / 0</div>
        <div id="resultStatus" class="status-badge passed mt-2">Passed</div>
        <div class="d-flex justify-content-center gap-3 mt-4">
            <button class="btn-outline" id="viewAnswersBtn"><i class="bi bi-eye"></i> View Answers</button>
            <button class="btn-primary" onclick="location.href='<?= BASE_URL ?>/student/dashboard.php'"><i class="bi bi-house"></i> Dashboard</button>
        </div>
      </div>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
<script src="<?= BASE_URL ?>/assets/js/quiz_take.js?v=<?= time() ?>"></script>
<script>
    initSearch('quizSearch', 'quizTableBody');
    initCategoryFilter('categoryFilter', 'quizTableBody', 2);
</script>
