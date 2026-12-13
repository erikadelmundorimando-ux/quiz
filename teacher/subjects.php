<?php
// teacher/subjects.php — View assigned classes, manage roster & grading settings
require_once __DIR__ . '/../includes/config.php';
require_teacher();

$uid = (int) $_SESSION['user_id'];
$filter_sql = semester_filter_sql('s');
$res = mysqli_query($conn, "
    SELECT s.*,
           sec.section_code, sec.program, sec.year_level,
           (SELECT COUNT(*) FROM enrollments e WHERE e.subject_id = s.id) AS student_count,
           (SELECT COUNT(*) FROM quizzes q WHERE q.subject_id = s.id) AS quiz_count
    FROM subjects s
    LEFT JOIN sections sec ON sec.id = s.section_id
    WHERE s.teacher_id = $uid $filter_sql
    ORDER BY s.school_year DESC, s.semester DESC, s.subject_code ASC, sec.section_code ASC
");
$subjects = [];
while ($row = mysqli_fetch_assoc($res)) {
    $subjects[] = $row;
}

$pageTitle   = 'My Classes';
$currentPage = 'subjects';
include __DIR__ . '/../includes/header.php';
?>
<meta name="base-url" content="<?= BASE_URL ?>">
<div class="app-layout">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-content">
    <div class="topbar">
        <div class="topbar-left">
            <button class="sidebar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
            <span class="topbar-title">My Classes</span>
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

        <?php
            $classSections = array_values(array_unique(array_filter(array_column($subjects, 'section_code'))));
            sort($classSections);
            $scaleLabels = ['percent' => 'Percentage', 'gpa' => 'GPA', 'letter' => 'Letter'];
        ?>
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
            <div>
                <h2 class="mb-1">My Classes (<?= count($subjects) ?>)</h2>
                <p class="text-muted small mb-0">Classes assigned to you by the Admin. Manage your class list, view the gradebook, or adjust quiz scoring.</p>
            </div>
            <?php if (count($classSections) > 1): ?>
            <select id="myClassSectionFilter" class="form-select form-select-sm" style="width:auto;" onchange="filterMyClassCards()">
                <option value="">All Sections</option>
                <?php foreach ($classSections as $cs): ?>
                <option value="<?= htmlspecialchars(strtolower($cs), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($cs) ?></option>
                <?php endforeach; ?>
            </select>
            <?php endif; ?>
        </div>

        <div class="row g-4" id="myClassGrid">
            <?php if (empty($subjects)): ?>
                <div class="col-12 text-center text-muted p-5">
                    <i class="bi bi-journal-x fs-1"></i>
                    <p class="mt-2">No classes assigned to you yet.<br>Ask the administrator to assign a class to you.</p>
                </div>
            <?php else: ?>
                <?php foreach ($subjects as $s):
                    $stuCount = (int) ($s['student_count'] ?? 0);
                    $qCount   = (int) ($s['quiz_count'] ?? 0);
                    $secCode  = (string) ($s['section_code'] ?? '');
                    $secLabel = trim(implode(' · ', array_filter([$secCode, $s['year_level'] ?? ''])));
                    $scaleLbl = $scaleLabels[$s['grade_scale'] ?? 'percent'] ?? 'Percentage';
                ?>
                <div class="col-md-6 col-lg-4 my-class-card" data-section="<?= htmlspecialchars(strtolower($secCode), ENT_QUOTES, 'UTF-8') ?>">
                    <div class="card-box h-100 d-flex flex-column">
                        <div class="card-box-header border-bottom-0 pb-0 flex-wrap gap-2">
                            <span class="badge-cat"><?= htmlspecialchars($s['subject_code']) ?></span>
                            <?php if ($secLabel !== ''): ?>
                            <span class="badge bg-primary-subtle text-primary fw-600">
                                <i class="bi bi-diagram-3 me-1"></i><?= htmlspecialchars($secLabel) ?>
                            </span>
                            <?php endif; ?>
                        </div>
                        <div class="p-3 flex-grow-1 d-flex flex-column">
                            <h5 class="fw-bold mb-1" style="min-height:2.5em; line-height:1.25;"><?= htmlspecialchars($s['subject_name']) ?></h5>
                            <p class="text-muted small mb-3"><?= htmlspecialchars($s['semester']) ?> · <?= htmlspecialchars($s['school_year']) ?></p>

                            <div class="row g-2 text-center mb-3">
                                <div class="col-6">
                                    <div class="p-2 rounded border bg-light">
                                        <div class="fw-bold fs-5 text-dark"><?= $stuCount ?></div>
                                        <div class="text-muted" style="font-size:12px"><?= $stuCount === 1 ? 'Student' : 'Students' ?></div>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="p-2 rounded border bg-light">
                                        <div class="fw-bold fs-5 text-primary"><?= $qCount ?></div>
                                        <div class="text-muted" style="font-size:12px"><?= $qCount === 1 ? 'Quiz' : 'Quizzes' ?></div>
                                    </div>
                                </div>
                            </div>

                            <div class="text-muted small mt-auto">
                                <i class="bi bi-sliders me-1"></i>
                                Scoring: <strong><?= ucfirst($s['quiz_score_policy'] ?? 'highest') ?></strong> attempt · <?= htmlspecialchars($scaleLbl) ?>
                            </div>
                        </div>
                        <div class="p-2 px-3 border-top bg-light d-flex gap-2 align-items-center rounded-bottom">
                            <button type="button" class="btn btn-primary btn-sm flex-grow-1 justify-content-center px-2 btn-manage-class text-nowrap"
                                data-subject-id="<?= (int) $s['id'] ?>"
                                data-subject-name="<?= htmlspecialchars($s['subject_name'] . ($secCode ? ' (' . $secCode . ')' : ''), ENT_QUOTES, 'UTF-8') ?>">
                                <i class="bi bi-people"></i> Class List
                            </button>
                            <a href="<?= BASE_URL ?>/teacher/gradebook.php?subject_id=<?= (int) $s['id'] ?>" class="btn btn-outline btn-sm justify-content-center px-2 text-nowrap">
                                <i class="bi bi-calculator"></i> Gradebook
                            </a>
                            <button type="button" class="btn btn-outline btn-sm px-2 flex-shrink-0 btn-class-settings" title="Quiz grading settings"
                                data-subject="<?= htmlspecialchars(json_encode($s, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>">
                                <i class="bi bi-gear"></i>
                            </button>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>
</div>

<!-- Class settings only (teacher cannot edit code/term) -->
<div class="modal fade" id="settingsModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Class Settings</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small" id="settingsSubjectLabel"></p>
                <input type="hidden" id="settings_subject_id">
                <div class="mb-3">
                    <label class="form-label">Quiz score policy</label>
                    <select class="form-select" id="settings_quiz_policy">
                        <option value="highest">Highest attempt</option>
                        <option value="average">Average of attempts</option>
                        <option value="latest">Latest attempt</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Grade display</label>
                    <select class="form-select" id="settings_grade_scale">
                        <option value="percent">Percentage (%)</option>
                        <option value="gpa">GPA (1.00-5.00)</option>
                        <option value="letter">Letter (A-F)</option>
                    </select>
                </div>
                <div class="alert alert-light border small py-2 mb-3">
                    <strong>Quiz grade</strong>. The quizzes in this class share the quiz weight equally.
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label">Quiz grade (% of final)</label>
                        <input type="number" step="0.01" min="0" max="100" class="form-control" id="settings_quiz_weight" value="100">
                    </div>
                    <input type="hidden" id="settings_assign_weight" value="0">
                </div>
                <p class="small text-muted mb-0" id="settingsWeightHint">Quiz weight: 100%</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="btnSaveClassSettings">Save Settings</button>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/enrollment_modal.php'; ?>
<?php
$extraJs = 'enrollment';
$tsVer = @filemtime(__DIR__ . '/../assets/js/teacher_subjects.js') ?: 1;
$pageScripts = '<script src="' . BASE_URL . '/assets/js/teacher_subjects.js?v=' . $tsVer . '"></script>'
    . '<script>function filterMyClassCards(){const v=(document.getElementById("myClassSectionFilter")?.value||"").toLowerCase();document.querySelectorAll("#myClassGrid .my-class-card").forEach(c=>{c.style.display=(!v||c.dataset.section===v)?"":"none";});}</script>';
include __DIR__ . '/../includes/footer.php';
?>
