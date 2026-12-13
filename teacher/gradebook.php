<?php
require_once __DIR__ . '/../includes/config.php';
require_teacher();

$uid = (int) $_SESSION['user_id'];
$filter_sql = semester_filter_sql('s');

$subj_res = mysqli_query($conn, "
    SELECT s.id, s.subject_code, s.subject_name, s.semester, s.school_year, s.quiz_score_policy, s.grade_scale,
           sec.section_code
    FROM subjects s
    LEFT JOIN sections sec ON sec.id = s.section_id
    WHERE s.teacher_id = $uid $filter_sql
    ORDER BY s.school_year DESC, s.semester DESC, s.subject_name ASC
");
$subjects = [];
while ($row = mysqli_fetch_assoc($subj_res)) {
    $subjects[] = $row;
}

$subject_ids = array_map(static fn($s) => (int) $s['id'], $subjects);
$selected_subject_id = isset($_GET['subject_id']) ? (int) $_GET['subject_id'] : 0;
if (!in_array($selected_subject_id, $subject_ids, true)) {
    $selected_subject_id = count($subject_ids) > 0 ? $subject_ids[0] : 0;
}

$grades = [];
$activities = [];
$weight_info = null;

if ($selected_subject_id > 0 && teacher_owns_subject($uid, $selected_subject_id)) {
    $computed = compute_subject_grades($selected_subject_id);
    $grades = $computed['students'];
    $activities = $computed['activities'];
    $weight_info = $computed['weight_info'];
}

$pageTitle   = 'Gradebook';
$currentPage = 'gradebook';
include __DIR__ . '/../includes/header.php';
?>
<meta name="base-url" content="<?= BASE_URL ?>">
<div class="app-layout">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-content">
    <div class="topbar">
        <div class="topbar-left">
            <button class="sidebar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
            <span class="topbar-title">Gradebook</span>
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

        <div class="alert alert-light border py-2 small mb-3">
            <strong>Quiz grading:</strong>
            Set the quiz grade weight in <a href="<?= BASE_URL ?>/teacher/subjects.php">My Classes → Settings</a>.
            Quizzes in a class share the quiz grade weight equally.
            <span class="badge bg-secondary">Missing</span> = 0%.
        </div>

        <div class="card-box mb-4">
            <div class="card-box-header flex-wrap gap-2">
                <span class="card-box-title">Course Gradebook</span>
                <div class="d-flex gap-2 flex-wrap align-items-center">
                    <div class="search-bar">
                        <i class="bi bi-search"></i>
                        <input type="text" id="gradebookSearch" placeholder="Search student or section...">
                    </div>
                    <form method="GET" class="d-flex gap-2 flex-wrap">
                        <input type="hidden" name="filter_school_year" value="<?= htmlspecialchars($_SESSION['filter_school_year'] ?? '') ?>">
                        <input type="hidden" name="filter_semester" value="<?= htmlspecialchars($_SESSION['filter_semester'] ?? '') ?>">
                        <select name="subject_id" class="form-select" onchange="this.form.submit()">
                            <?php if (empty($subjects)): ?>
                                <option value="">No subjects assigned</option>
                            <?php else: ?>
                                <?php foreach ($subjects as $s): ?>
                                <option value="<?= $s['id'] ?>" <?= $selected_subject_id == $s['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($s['subject_code'] . ' - ' . $s['subject_name'] . (!empty($s['section_code']) ? ' (' . $s['section_code'] . ')' : '')) ?>
                                </option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </select>
                    </form>
                </div>
            </div>

            <?php if ($weight_info && $selected_subject_id > 0): ?>
            <div class="px-3 pt-3">
                <?php if (!$weight_info['is_valid'] && $weight_info['total'] > 0): ?>
                <div class="alert alert-warning py-2 mb-2 small">
                    <i class="bi bi-exclamation-triangle"></i>
                    Quiz grade weight totals <strong><?= round($weight_info['total'], 1) ?>%</strong> (must be 100%).
                    <a href="<?= BASE_URL ?>/teacher/subjects.php">My Classes → Settings</a>
                </div>
                <?php elseif ($weight_info['total'] > 0): ?>
                <div class="alert alert-success py-2 mb-2 small">
                    <i class="bi bi-check-circle"></i>
                    <strong>Quizzes <?= round($weight_info['quiz_weight'], 0) ?>%</strong>
                    (<?= (int) $weight_info['quiz_count'] ?> <?= $weight_info['quiz_count'] === 1 ? 'quiz' : 'quizzes' ?>,
                    <?= $weight_info['quiz_count'] > 0 ? round($weight_info['per_quiz_weight'], 1) . '% each' : 'none yet' ?>)
                    Quiz rule: <strong><?= ucfirst($weight_info['quiz_policy']) ?></strong> ·
                    Passing: <strong><?= PASS_MIN ?>%</strong>
                </div>
                <?php else: ?>
                <div class="alert alert-warning py-2 mb-2 small">
                    Set the quiz grade weight in <a href="<?= BASE_URL ?>/teacher/subjects.php">My Classes → Settings</a>.
                </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <?php if ($selected_subject_id > 0): ?>
            <div class="table-responsive">
                <table class="table-custom table-sm">
                    <thead>
                        <tr>
                            <th>Student</th>
                            <?php foreach ($activities as $act): ?>
                            <th class="text-center" title="<?= htmlspecialchars($act['title']) ?>">
                                <div class="text-truncate" style="max-width:90px;font-size:11px"><?= htmlspecialchars($act['title']) ?></div>
                                <small class="text-primary fw-bold"><?= $act['weight_percentage'] ?>%</small>
                            </th>
                            <?php endforeach; ?>
                            <th class="bg-light text-center">Final Grade</th>
                        </tr>
                    </thead>
                    <tbody id="gradebookTableBody">
                        <?php if (empty($grades)): ?>
                        <tr><td colspan="<?= count($activities) + 2 ?>" class="text-center text-muted p-4">No students enrolled.</td></tr>
                        <?php else: ?>
                            <?php foreach ($grades as $g): ?>
                            <tr>
                                <td class="fw-bold" style="min-width:140px">
                                    <a href="<?= BASE_URL ?>/teacher/student_report.php?id=<?= (int) $g['id'] ?>" class="text-decoration-none text-dark">
                                        <?= htmlspecialchars($g['full_name']) ?>
                                    </a>
                                    <div class="text-muted small">
                                        <?php
                                            $meta = [];
                                            if (!empty($g['student_number'])) $meta[] = '#' . $g['student_number'];
                                            if (!empty($g['section'])) $meta[] = $g['section'];
                                            echo htmlspecialchars(implode(' · ', $meta));
                                        ?>
                                    </div>
                                </td>
                                <?php foreach ($activities as $act_key => $act): ?>
                                <?php $cell = $g['activities'][$act_key] ?? ['status' => 'missing']; ?>
                                <td class="text-center small">
                                    <?php if (($cell['status'] ?? '') === 'graded'): ?>
                                        <div class="fw-bold"><?= round($cell['pct'], 1) ?>%</div>
                                        <div class="text-muted"><?= '+' . round($cell['contribution'] ?? 0, 1) ?>%</div>
                                        <?php if ($act['type'] === 'Quiz' && !empty($cell['attempts']) && $cell['attempts'] > 1): ?>
                                        <div class="text-muted" style="font-size:10px"><?= (int) $cell['attempts'] ?> tries</div>
                                        <?php endif; ?>
                                    <?php elseif (($cell['status'] ?? '') === 'pending'): ?>
                                        <span class="badge <?= grade_status_badge_class('pending') ?>">Pending</span>
                                    <?php else: ?>
                                        <span class="badge <?= grade_status_badge_class('missing') ?>">Missing</span>
                                        <div class="text-muted" style="font-size:10px">0%</div>
                                    <?php endif; ?>
                                </td>
                                <?php endforeach; ?>
                                <td class="bg-light text-center">
                                    <?php if (empty($activities)): ?>
                                        <span class="text-muted fw-semibold">—</span>
                                        <div class="text-muted" style="font-size:10px">No quizzes yet</div>
                                    <?php elseif (!empty($g['has_pending']) && !$g['is_complete']): ?>
                                        <div class="small text-warning mb-1">In progress</div>
                                        <b><?= format_grade_display($g['provisional_grade'] ?? 0, $weight_info['grade_scale'] ?? 'percent') ?></b>
                                        <div class="text-muted" style="font-size:10px">provisional</div>
                                    <?php else: ?>
                                        <b class="<?= ($g['display_grade'] ?? 0) >= PASS_MIN ? 'text-success' : 'text-danger' ?>">
                                            <?= htmlspecialchars($g['grade_display']) ?>
                                        </b>
                                        <?php if (!empty($g['is_complete'])): ?>
                                            <div class="text-muted" style="font-size:10px"><?= ($g['display_grade'] ?? 0) >= PASS_MIN ? 'Passed' : 'Failed' ?></div>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
<script>
if (document.getElementById('gradebookTableBody')) {
    initTableControls({
        tbodyId: 'gradebookTableBody',
        searchId: 'gradebookSearch',
        perPage: 15
    });
}
</script>
