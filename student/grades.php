<?php
require_once __DIR__ . '/../includes/config.php';
require_student();

$uid = (int) $_SESSION['user_id'];
$filter_sql = semester_filter_sql('s');

$res = mysqli_query($conn, "
    SELECT s.*, u.full_name AS teacher_name
    FROM subjects s
    JOIN enrollments e ON e.subject_id = s.id
    JOIN users u ON u.id = s.teacher_id
    WHERE e.student_id = $uid $filter_sql
    ORDER BY s.school_year DESC, s.semester DESC, s.subject_name ASC
");
$subjects = [];
while ($row = mysqli_fetch_assoc($res)) {
    $subjects[] = $row;
}

$subject_ids = array_map(static fn($s) => (int) $s['id'], $subjects);
$selected_subject_id = isset($_GET['subject_id']) ? (int) $_GET['subject_id'] : 0;
if (!in_array($selected_subject_id, $subject_ids, true)) {
    $selected_subject_id = count($subject_ids) > 0 ? $subject_ids[0] : 0;
}
$grade_data = null;

if ($selected_subject_id > 0 && student_enrolled_in_subject($uid, $selected_subject_id)) {
    $grade_data = compute_student_subject_grades($uid, $selected_subject_id);
}

$pageTitle   = 'My Grades';
$currentPage = 'grades';
include __DIR__ . '/../includes/header.php';
?>
<meta name="base-url" content="<?= BASE_URL ?>">
<div class="app-layout">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-content">
    <div class="topbar">
        <div class="topbar-left">
            <button class="sidebar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
            <span class="topbar-title">My Grades</span>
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

        <div class="card-box mb-4">
            <div class="card-box-header flex-wrap">
                <span class="card-box-title">Course Grades</span>
                <form method="GET" class="d-flex gap-2">
                    <input type="hidden" name="filter_school_year" value="<?= htmlspecialchars($_SESSION['filter_school_year'] ?? '') ?>">
                    <input type="hidden" name="filter_semester" value="<?= htmlspecialchars($_SESSION['filter_semester'] ?? '') ?>">
                    <select name="subject_id" class="form-select" onchange="this.form.submit()">
                        <?php if (empty($subjects)): ?>
                            <option value="">No subjects</option>
                        <?php else: ?>
                            <?php foreach ($subjects as $s): ?>
                            <option value="<?= $s['id'] ?>" <?= $selected_subject_id == $s['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($s['subject_code'] . ' - ' . $s['subject_name']) ?>
                            </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </form>
            </div>

            <?php if ($grade_data && $selected_subject_id > 0): ?>
            <?php $wi = $grade_data['weight_info']; ?>

            <?php if ($wi && !$wi['is_valid'] && $wi['total'] > 0): ?>
            <div class="alert alert-warning mx-3 mt-3 mb-0 small">
                Your instructor is still setting grade categories (total <?= round($wi['total'], 1) ?>%, should be 100%).
            </div>
            <?php endif; ?>

            <div class="p-4 bg-light border-bottom text-center">
                <?php if (empty($grade_data['activities'])): ?>
                <h3 class="mb-1">Final Grade</h3>
                <h1 class="display-4 fw-bold text-muted">—</h1>
                <p class="text-muted mb-0">No quizzes in this class yet · Passing: <?= PASS_MIN ?>%</p>
                <?php elseif (!empty($grade_data['has_pending']) && empty($grade_data['is_complete'])): ?>
                <p class="text-warning small mb-2"><i class="bi bi-hourglass-split"></i> Some work is not graded yet — showing <strong>provisional</strong> standing</p>
                <h1 class="display-5 fw-bold text-primary">
                    <?= format_grade_display($grade_data['provisional_grade'] ?? 0, $wi['grade_scale'] ?? 'percent') ?>
                </h1>
                <p class="text-muted small">Final grade will update when all items are graded</p>
                <?php else: ?>
                <h3 class="mb-1">Final Grade</h3>
                <h1 class="display-4 fw-bold <?= !empty($grade_data['passing']) ? 'text-success' : 'text-danger' ?>">
                    <?= htmlspecialchars($grade_data['grade_display']) ?>
                </h1>
                <p class="text-muted mb-0">
                    <?= !empty($grade_data['passing']) ? 'Passed' : 'Failed' ?> · Passing: <?= PASS_MIN ?>%
                </p>
                <?php endif; ?>
                <?php $qCount = (int) ($wi['quiz_count'] ?? 0); ?>
                <p class="text-muted small mt-2 mb-0">
                    Quizzes: <strong><?= round($wi['quiz_weight'] ?? 0, 0) ?>%</strong> of final
                    (<?= $qCount ?> <?= $qCount === 1 ? 'quiz' : 'quizzes' ?>, <?= $qCount > 0 ? round($wi['per_quiz_weight'] ?? 0, 1) . '% each' : 'none yet' ?>).
                    Quiz rule: <strong><?= ucfirst($wi['quiz_policy'] ?? 'highest') ?></strong> attempt.
                </p>
            </div>

            <div class="table-responsive">
                <table class="table-custom">
                    <thead>
                        <tr>
                            <th>Type</th>
                            <th>Activity</th>
                            <th>Status</th>
                            <th>Your Score</th>
                            <th>Score %</th>
                            <th>Weight</th>
                            <th>Points Toward Final</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($grade_data['activities'])): ?>
                        <tr><td colspan="7" class="text-center text-muted p-4">No graded activities in this class yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($grade_data['activities'] as $act): ?>
                            <?php
                                $st = $act['status'] ?? 'missing';
                                $w = (float) ($act['weight_percentage'] ?? 0);
                            ?>
                            <tr class="<?= $st === 'missing' ? 'table-light' : '' ?>">
                                <td>
                                    <?php if ($act['type'] === 'Quiz'): ?>
                                        <span class="badge-cat bg-primary text-white">Quiz</span>
                                    <?php else: ?>
                                        <span class="badge-cat bg-secondary text-white">Other</span>
                                    <?php endif; ?>
                                </td>
                                <td class="fw-bold">
                                    <?php if ($act['type'] === 'Quiz' && $st === 'missing'): ?>
                                        <a href="<?= BASE_URL ?>/student/quizzes.php?subject_id=<?= (int) $selected_subject_id ?>" class="text-decoration-none">
                                            <?= htmlspecialchars($act['title']) ?> <i class="bi bi-box-arrow-up-right small"></i>
                                        </a>
                                    <?php else: ?>
                                        <?= htmlspecialchars($act['title']) ?>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge <?= grade_status_badge_class($st) ?>">
                                        <?= htmlspecialchars($act['status_label'] ?? grade_status_label($st)) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($st === 'graded'): ?>
                                        <b><?= is_numeric($act['score']) ? $act['score'] : '—' ?></b> / <?= $act['max'] ?>
                                    <?php elseif ($st === 'pending'): ?>
                                        <span class="text-muted">Awaiting grade</span>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($st === 'graded'): ?>
                                        <?= round($act['pct'], 1) ?>%
                                    <?php elseif ($st === 'pending'): ?>
                                        —
                                    <?php else: ?>
                                        0%
                                    <?php endif; ?>
                                </td>
                                <td><?= $w ?>%</td>
                                <td class="fw-bold text-primary">
                                    <?php if ($st === 'graded'): ?>
                                        +<?= round($act['contribution'] ?? 0, 2) ?>%
                                    <?php elseif ($st === 'pending'): ?>
                                        <span class="text-muted small">pending</span>
                                    <?php else: ?>
                                        +0%
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <tr class="table-light fw-bold">
                                <td colspan="6" class="text-end">Weighted total<?= !empty($grade_data['has_pending']) ? ' (provisional)' : '' ?>:</td>
                                <td class="text-primary">
                                    <?php if (!empty($grade_data['has_pending']) && empty($grade_data['is_complete'])): ?>
                                        <?= format_grade_display($grade_data['provisional_grade'] ?? 0, $wi['grade_scale'] ?? 'percent') ?>
                                    <?php else: ?>
                                        <?= htmlspecialchars($grade_data['grade_display']) ?>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php elseif (empty($subjects)): ?>
            <div class="p-5 text-center text-muted">
                <i class="bi bi-journal-x fs-1"></i>
                <p class="mt-2">You are not enrolled in any subjects yet.</p>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
