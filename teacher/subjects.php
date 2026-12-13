<?php
// teacher/subjects.php — View assigned classes, manage roster & grading settings
require_once __DIR__ . '/../includes/config.php';
require_teacher();

$uid = (int) $_SESSION['user_id'];
$filter_sql = semester_filter_sql('s');
$res = mysqli_query($conn, "
    SELECT s.*,
           sec.section_code, sec.program, sec.year_level,
           (SELECT COUNT(*) FROM enrollments e WHERE e.subject_id = s.id) AS student_count
    FROM subjects s
    LEFT JOIN sections sec ON sec.id = s.section_id
    WHERE s.teacher_id = $uid $filter_sql
    ORDER BY s.school_year DESC, s.semester DESC, s.subject_name ASC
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

        <div class="alert alert-info py-2 small mb-3">
            <i class="bi bi-info-circle"></i>
            Subjects are created by the <strong>administrator</strong>, who assigns you as instructor. You manage the <strong>class list</strong> and <strong>grading settings</strong> here.
        </div>

        <div class="mb-4">
            <h2 class="mb-1">Assigned Subjects</h2>
            <p class="text-muted mb-0">Manage existing student enrollments and quiz grading settings for each class.</p>
        </div>

        <div class="row g-4">
            <?php if (empty($subjects)): ?>
                <div class="col-12 text-center text-muted p-5">
                    <i class="bi bi-journal-x fs-1"></i>
                    <p class="mt-2">No subjects assigned to you yet.<br>Ask the administrator to create a subject and assign you as instructor.</p>
                </div>
            <?php else: ?>
                <?php foreach ($subjects as $s): ?>
                <div class="col-md-6 col-lg-4">
                    <div class="card-box h-100 d-flex flex-column">
                        <div class="card-box-header border-bottom-0 pb-0">
                            <span class="badge-cat mb-2"><?= htmlspecialchars($s['subject_code']) ?></span>
                            <button type="button" class="btn btn-link text-dark p-0 btn-class-settings" title="Class settings"
                                data-subject="<?= htmlspecialchars(json_encode($s, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>">
                                <i class="bi bi-gear"></i>
                            </button>
                        </div>
                        <div class="p-3 flex-grow-1">
                            <h4 class="mb-1"><?= htmlspecialchars($s['subject_name']) ?></h4>
                            <p class="text-muted small mb-2">
                                <?= htmlspecialchars($s['semester']) ?> | <?= htmlspecialchars($s['school_year']) ?>
                                <?php if (!empty($s['section_code'])): ?>
                                    <br><span class="text-primary fw-600"><i class="bi bi-diagram-3 me-1"></i><?= htmlspecialchars(trim(implode(' · ', array_filter([$s['program'] ?? '', $s['year_level'] ?? '', $s['section_code']])))) ?></span>
                                <?php endif; ?>
                            </p>
                            <p class="small mb-3">
                                <span class="badge-cat">Quizzes <?= round((float)($s['quiz_category_weight'] ?? DEFAULT_QUIZ_CATEGORY_WEIGHT), 0) ?>%</span>
                                <br class="d-md-none">
                                <span class="badge-cat mt-1 d-inline-block">Quiz: <?= ucfirst($s['quiz_score_policy'] ?? 'highest') ?></span>
                            </p>
                            <div class="d-flex align-items-center">
                                <div class="stat-icon green shadow-sm me-3" style="width:40px;height:40px;font-size:1.2rem">
                                    <i class="bi bi-people"></i>
                                </div>
                                <div>
                                    <div class="fw-bold"><?= (int) $s['student_count'] ?></div>
                                    <div class="small text-muted">Enrolled</div>
                                </div>
                            </div>
                        </div>
                        <div class="p-3 border-top bg-light text-center rounded-bottom">
                            <button type="button" class="btn btn-primary btn-sm w-100 btn-manage-class"
                                data-subject-id="<?= (int) $s['id'] ?>"
                                data-subject-name="<?= htmlspecialchars($s['subject_name'], ENT_QUOTES, 'UTF-8') ?>">
                                <i class="bi bi-person-plus"></i> Manage Class List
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
$pageScripts = '<script src="' . BASE_URL . '/assets/js/teacher_subjects.js?v=' . $tsVer . '"></script>';
include __DIR__ . '/../includes/footer.php';
?>
