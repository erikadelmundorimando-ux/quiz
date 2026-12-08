<?php
require_once __DIR__ . '/../includes/config.php';
require_student();

$uid = (int) $_SESSION['user_id'];
$filter_sql = semester_filter_sql('sbj');

$enrolled_subjects = db_fetch_all(
    "SELECT sbj.id, sbj.subject_code, sbj.subject_name
     FROM subjects sbj
     JOIN enrollments e ON e.subject_id = sbj.id AND e.student_id = ?
     WHERE 1=1 $filter_sql
     ORDER BY sbj.subject_code ASC, sbj.subject_name ASC",
    'i',
    $uid
);

$enrolled_subject_ids = array_map(static fn($s) => (int) $s['id'], $enrolled_subjects);
$subject_id = isset($_GET['subject_id']) ? (int) $_GET['subject_id'] : 0;
if ($subject_id > 0 && !in_array($subject_id, $enrolled_subject_ids, true)) {
    $subject_id = 0;
}

$res = mysqli_query($conn, "
    SELECT q.*, COUNT(qs.id) AS question_count,
           (SELECT COUNT(*) FROM results r WHERE r.quiz_id = q.id AND r.student_id = $uid) AS attempts,
           (SELECT MAX(ROUND((r.score / NULLIF(r.total_questions, 0)) * 100)) FROM results r WHERE r.quiz_id = q.id AND r.student_id = $uid) AS best_pct,
           sbj.subject_name, sbj.subject_code, t.full_name AS teacher_name
    FROM quizzes q
    LEFT JOIN questions qs ON qs.quiz_id = q.id
    JOIN enrollments e ON e.subject_id = q.subject_id AND e.student_id = $uid
    JOIN subjects sbj ON sbj.id = q.subject_id
    LEFT JOIN users t ON t.id = sbj.teacher_id
    WHERE q.is_active = 1 $filter_sql
    GROUP BY q.id
    ORDER BY q.created_at DESC
");

$quizzes = [];
while ($res && ($row = mysqli_fetch_assoc($res))) {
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
        <?php render_semester_filter_bar(); ?>
        <div class="card-box">
            <div class="card-box-header flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <span class="card-box-title">Available Quizzes</span>
                    <span class="badge-cat" id="quizCountBadge"><?= count($quizzes) ?></span>
                </div>
                <div class="d-flex gap-2 flex-wrap align-items-center">
                    <div class="search-bar">
                        <i class="bi bi-search"></i>
                        <input type="text" id="quizSearch" placeholder="Search quizzes...">
                    </div>
                    <select class="form-select form-select-sm" id="subjectFilter" style="width:auto;max-width:240px;">
                        <option value="">All Subjects</option>
                        <?php foreach ($enrolled_subjects as $es): ?>
                        <option value="<?= (int) $es['id'] ?>" <?= $subject_id === (int) $es['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($es['subject_code'] . ' — ' . $es['subject_name']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                    <select class="form-select form-select-sm" id="categoryFilter" style="width:auto;">
                        <option value="">All Categories</option>
                        <option>Programming</option>
                        <option>Web Development</option>
                        <option>Database</option>
                        <option>Networking</option>
                        <option>General</option>
                    </select>
                    <button type="button" class="btn btn-outline btn-sm" id="resetQuizFiltersBtn" style="display:none;" onclick="resetQuizFilters()">
                        <i class="bi bi-x-circle"></i> Reset
                    </button>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table-custom">
                    <thead>
                        <tr><th>Subject</th><th>Title</th><th>Category</th><th>Questions</th><th>Time</th><th>Attempts / Best</th><th>Action</th></tr>
                    </thead>
                    <tbody id="quizTableBody">
                    <?php foreach ($quizzes as $q):
                        $attempts = (int) $q['attempts'];
                        $allowed  = (int) $q['attempts_allowed'];
                        $qCount   = (int) $q['question_count'];
                        $bestPct  = $q['best_pct'] !== null ? (int) $q['best_pct'] : null;
                    ?>
                        <tr class="quiz-row"
                            data-subject-id="<?= (int) $q['subject_id'] ?>"
                            data-category="<?= htmlspecialchars(strtolower((string) $q['category']), ENT_QUOTES, 'UTF-8') ?>"
                            data-search="<?= htmlspecialchars(strtolower($q['subject_code'] . ' ' . $q['subject_name'] . ' ' . $q['title'] . ' ' . $q['category'] . ' ' . ($q['teacher_name'] ?? '')), ENT_QUOTES, 'UTF-8') ?>">
                            <td>
                                <span class="badge-cat bg-secondary text-white" title="<?= htmlspecialchars($q['subject_name']) ?>"><?= htmlspecialchars($q['subject_code']) ?></span>
                                <div class="text-muted-sm" style="font-size:11px;"><?= htmlspecialchars($q['subject_name']) ?></div>
                            </td>
                            <td class="fw-700"><?= htmlspecialchars($q['title']) ?></td>
                            <td><span class="badge-cat"><?= htmlspecialchars($q['category']) ?></span></td>
                            <td><?= $qCount ?></td>
                            <td><?= (int) $q['time_limit'] ?> min</td>
                            <td>
                                <div><?= $attempts ?> / <?= $allowed ?></div>
                                <?php if ($bestPct !== null): ?>
                                    <span class="status-badge <?= $bestPct >= PASS_MIN ? 'passed' : 'failed' ?>" style="font-size:11px;">Best: <?= $bestPct ?>%</span>
                                <?php else: ?>
                                    <span class="text-muted-sm" style="font-size:11px;">Not taken</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($qCount > 0 && $attempts < $allowed): ?>
                                <button class="btn-primary" onclick='startQuiz(<?= (int) $q['id'] ?>, <?= json_encode((string) $q['title'], JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= (int) $q['time_limit'] ?>)'>
                                    <i class="bi bi-play-fill"></i> <?= $attempts > 0 ? 'Retake' : 'Start' ?>
                                </button>
                                <?php elseif ($qCount <= 0): ?>
                                <span class="text-muted-sm" title="Instructor has not added questions yet">No questions</span>
                                <?php else: ?>
                                <button class="btn-outline btn-sm" onclick='startQuiz(<?= (int) $q['id'] ?>, <?= json_encode((string) $q['title'], JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= (int) $q['time_limit'] ?>)'>
                                    <i class="bi bi-eye"></i> View Attempts
                                </button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <tr id="noQuizzesRow" style="<?= empty($quizzes) ? '' : 'display:none;' ?>">
                        <td colspan="7"><div class="empty-state"><i class="bi bi-journal-x"></i><p id="noQuizzesMsg">No quizzes available.</p></div></td>
                    </tr>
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
        <div class="d-flex justify-content-center gap-2 flex-wrap mt-4">
            <button class="btn-outline" id="viewAnswersBtn"><i class="bi bi-eye"></i> View Answers</button>
            <button class="btn-outline" data-bs-dismiss="modal"><i class="bi bi-list-ul"></i> Back to Quizzes</button>
            <button class="btn-primary" onclick="location.href='<?= BASE_URL ?>/student/dashboard.php'"><i class="bi bi-house"></i> Dashboard</button>
        </div>
      </div>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
<script src="<?= BASE_URL ?>/assets/js/quiz_take.js?v=<?= @filemtime(__DIR__ . '/../assets/js/quiz_take.js') ?: 1 ?>"></script>
<script>
function applyQuizFilters() {
    const q    = (document.getElementById('quizSearch')?.value || '').trim().toLowerCase();
    const subj = document.getElementById('subjectFilter')?.value || '';
    const cat  = (document.getElementById('categoryFilter')?.value || '').toLowerCase();
    const rows = document.querySelectorAll('#quizTableBody tr.quiz-row');
    let visible = 0;

    rows.forEach(row => {
        const matchSubj = !subj || row.dataset.subjectId === subj;
        const matchCat  = !cat  || row.dataset.category === cat;
        const matchText = !q    || (row.dataset.search || '').includes(q);
        const show = matchSubj && matchCat && matchText;
        row.style.display = show ? '' : 'none';
        if (show) visible++;
    });

    const badge = document.getElementById('quizCountBadge');
    if (badge) badge.textContent = visible;

    const resetBtn = document.getElementById('resetQuizFiltersBtn');
    const hasFilter = Boolean(q || subj || cat);
    if (resetBtn) resetBtn.style.display = hasFilter ? '' : 'none';

    const emptyRow = document.getElementById('noQuizzesRow');
    const emptyMsg = document.getElementById('noQuizzesMsg');
    if (emptyRow) {
        emptyRow.style.display = visible === 0 ? '' : 'none';
        if (emptyMsg) {
            emptyMsg.textContent = hasFilter ? 'No quizzes match your current filters.' : 'No quizzes available.';
        }
    }
}

function resetQuizFilters() {
    const s = document.getElementById('quizSearch');
    const sub = document.getElementById('subjectFilter');
    const c = document.getElementById('categoryFilter');
    if (s) s.value = '';
    if (sub) sub.value = '';
    if (c) c.value = '';
    if (window.history && window.history.replaceState) {
        window.history.replaceState({}, '', '<?= BASE_URL ?>/student/quizzes.php');
    }
    applyQuizFilters();
}

document.getElementById('quizSearch')?.addEventListener('input', applyQuizFilters);
document.getElementById('subjectFilter')?.addEventListener('change', applyQuizFilters);
document.getElementById('categoryFilter')?.addEventListener('change', applyQuizFilters);
document.addEventListener('DOMContentLoaded', applyQuizFilters);
</script>
