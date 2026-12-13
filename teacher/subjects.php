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

            // Group offerings by subject + term so multiple sections of the same subject appear in one clean card
            $groupedSubjects = [];
            foreach ($subjects as $s) {
                $gKey = implode('|', [
                    (string) ($s['school_year'] ?? ''),
                    (string) ($s['semester'] ?? ''),
                    strtoupper(trim((string) ($s['subject_code'] ?? ''))),
                    trim((string) ($s['subject_name'] ?? '')),
                ]);
                if (!isset($groupedSubjects[$gKey])) {
                    $groupedSubjects[$gKey] = [
                        'subject_code' => $s['subject_code'],
                        'subject_name' => $s['subject_name'],
                        'semester'     => $s['semester'],
                        'school_year'  => $s['school_year'],
                        'sections'     => [],
                    ];
                }
                $groupedSubjects[$gKey]['sections'][] = $s;
            }
        ?>
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
            <div>
                <h2 class="mb-1">My Classes (<?= count($groupedSubjects) ?> <?= count($groupedSubjects) === 1 ? 'Subject' : 'Subjects' ?> · <?= count($subjects) ?> <?= count($subjects) === 1 ? 'Section' : 'Sections' ?>)</h2>
                <p class="text-muted small mb-0">Grouped by subject. Manage each section's class list, gradebook, or quiz scoring.</p>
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

        <div class="d-flex flex-column gap-3" id="myClassGrid">
            <?php if (empty($groupedSubjects)): ?>
                <div class="card-box text-center text-muted p-5">
                    <i class="bi bi-journal-x fs-1"></i>
                    <p class="mt-2 mb-0">No classes assigned to you yet.<br>Ask the administrator to assign a class to you.</p>
                </div>
            <?php else: ?>
                <?php foreach ($groupedSubjects as $grp):
                    $secCount = count($grp['sections']);
                ?>
                <div class="card-box my-subject-group">
                    <div class="card-box-header flex-wrap gap-2">
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <span class="badge-cat"><?= htmlspecialchars($grp['subject_code']) ?></span>
                            <span class="card-box-title"><?= htmlspecialchars($grp['subject_name']) ?></span>
                        </div>
                        <span class="text-muted small">
                            <?= htmlspecialchars($grp['semester']) ?> · <?= htmlspecialchars($grp['school_year']) ?>
                            · <strong><?= $secCount ?> <?= $secCount === 1 ? 'Section' : 'Sections' ?></strong>
                        </span>
                    </div>
                    <div class="list-group list-group-flush">
                        <?php foreach ($grp['sections'] as $s):
                            $stuCount = (int) ($s['student_count'] ?? 0);
                            $qCount   = (int) ($s['quiz_count'] ?? 0);
                            $secCode  = (string) ($s['section_code'] ?? '');
                            $secLabel = trim(implode(' · ', array_filter([$secCode, $s['year_level'] ?? ''])));
                            $scaleLbl = $scaleLabels[$s['grade_scale'] ?? 'percent'] ?? 'Percentage';
                        ?>
                        <div class="list-group-item px-3 py-3 d-flex flex-wrap align-items-center justify-content-between gap-3 my-section-row"
                             data-section="<?= htmlspecialchars(strtolower($secCode), ENT_QUOTES, 'UTF-8') ?>">
                            <div class="d-flex align-items-center gap-3 flex-wrap">
                                <span class="badge bg-primary-subtle text-primary fw-600 px-2 py-2" style="min-width:135px;">
                                    <i class="bi bi-diagram-3 me-1"></i><?= htmlspecialchars($secLabel ?: 'Unassigned') ?>
                                </span>
                                <div class="d-flex align-items-center gap-3 flex-wrap small text-muted">
                                    <span><strong class="text-dark"><?= $stuCount ?></strong> <?= $stuCount === 1 ? 'Student' : 'Students' ?></span>
                                    <span>·</span>
                                    <span><strong class="text-primary"><?= $qCount ?></strong> <?= $qCount === 1 ? 'Quiz' : 'Quizzes' ?></span>
                                    <span>·</span>
                                    <span>Scoring: <strong class="text-dark"><?= ucfirst($s['quiz_score_policy'] ?? 'highest') ?></strong> · <?= htmlspecialchars($scaleLbl) ?></span>
                                </div>
                            </div>
                            <div class="d-flex align-items-center gap-2 flex-shrink-0">
                                <button type="button" class="btn btn-primary btn-sm px-3 btn-manage-class text-nowrap"
                                    data-subject-id="<?= (int) $s['id'] ?>"
                                    data-subject-name="<?= htmlspecialchars($s['subject_name'] . ($secCode ? ' (' . $secCode . ')' : ''), ENT_QUOTES, 'UTF-8') ?>">
                                    <i class="bi bi-people"></i> Class List
                                </button>
                                <a href="<?= BASE_URL ?>/teacher/gradebook.php?subject_id=<?= (int) $s['id'] ?>" class="btn btn-outline btn-sm px-3 text-nowrap">
                                    <i class="bi bi-calculator"></i> Gradebook
                                </a>
                                <button type="button" class="btn btn-outline btn-sm px-2 btn-class-settings" title="Quiz grading settings"
                                    data-subject="<?= htmlspecialchars(json_encode($s, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>">
                                    <i class="bi bi-gear"></i>
                                </button>
                            </div>
                        </div>
                        <?php endforeach; ?>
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
    . '<script>function filterMyClassCards(){const v=(document.getElementById("myClassSectionFilter")?.value||"").toLowerCase();document.querySelectorAll("#myClassGrid .my-subject-group").forEach(g=>{let visible=0;g.querySelectorAll(".my-section-row").forEach(r=>{const show=!v||r.dataset.section===v;r.classList.toggle("d-none",!show);r.classList.toggle("d-flex",show);if(show)visible++;});g.style.display=visible>0?"":"none";});}</script>';
include __DIR__ . '/../includes/footer.php';
?>
