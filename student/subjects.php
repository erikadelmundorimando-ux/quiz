<?php
// student/subjects.php
require_once __DIR__ . '/../includes/config.php';
require_student();

$uid = (int) $_SESSION['user_id'];
$student_section = get_student_section($uid);
$student_section_label = !empty($student_section['section_code'])
    ? trim(implode(' · ', array_filter([$student_section['program'] ?? '', $student_section['year_level'] ?? '', $student_section['section_code'], $student_section['school_year'] ?? ''])))
    : '';

// Get all enrolled subjects + active quiz counts + section info
$res = mysqli_query($conn, "
    SELECT s.*, u.full_name AS teacher_name,
           sec.section_code, sec.program, sec.year_level,
           (SELECT COUNT(*) FROM quizzes q WHERE q.subject_id = s.id AND q.is_active = 1) AS active_quizzes
    FROM subjects s
    JOIN enrollments e ON e.subject_id = s.id
    JOIN users u ON u.id = s.teacher_id
    LEFT JOIN sections sec ON sec.id = s.section_id
    WHERE e.student_id = $uid" . semester_filter_sql('s') . "
    ORDER BY s.school_year DESC, s.semester DESC, s.subject_name ASC
");
$subjects = [];
while($row = mysqli_fetch_assoc($res)) {
    $subjects[] = $row;
}

$pageTitle   = 'My Subjects';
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
            <span class="topbar-title">My Subjects</span>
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
        <div class="mb-4 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h2 class="mb-1">Enrolled Subjects</h2>
                <p class="text-muted mb-0">Select a class to view its quizzes and teacher.</p>
            </div>
            <?php if ($student_section_label !== ''): ?>
            <span class="badge-cat px-3 py-2" style="font-size:13px;">
                <i class="bi bi-diagram-3 me-1"></i> My Section: <?= htmlspecialchars($student_section_label) ?>
            </span>
            <?php endif; ?>
        </div>

        <div class="row g-4">
            <?php if (empty($subjects)): ?>
                <div class="col-12 text-center text-muted p-5">
                    <i class="bi bi-journal-x fs-1"></i>
                    <p class="mt-2">You are not enrolled in any subjects yet.</p>
                </div>
            <?php else: ?>
                <?php foreach($subjects as $s): ?>
                <div class="col-md-6 col-lg-4">
                    <div class="card-box h-100 d-flex flex-column">
                        <div class="card-box-header border-bottom-0 pb-0">
                            <span class="badge-cat mb-2"><?= htmlspecialchars($s['subject_code']) ?></span>
                            <span class="text-muted small"><?= (int) ($s['active_quizzes'] ?? 0) ?> <?= ((int) ($s['active_quizzes'] ?? 0)) === 1 ? 'quiz' : 'quizzes' ?></span>
                        </div>
                        <div class="p-3 flex-grow-1">
                            <h4 class="mb-1 text-primary"><?= htmlspecialchars($s['subject_name']) ?></h4>
                            <p class="text-muted small mb-3">
                                <?= htmlspecialchars($s['semester']) ?> | <?= htmlspecialchars($s['school_year']) ?>
                                <?php if (!empty($s['section_code'])): ?>
                                    <br><span class="text-primary fw-600"><i class="bi bi-diagram-3 me-1"></i><?= htmlspecialchars(trim(implode(' · ', array_filter([$s['program'] ?? '', $s['year_level'] ?? '', $s['section_code']])))) ?></span>
                                <?php endif; ?>
                            </p>
                            
                            <div class="d-flex align-items-center mt-3">
                                <div class="user-avatar shadow-sm me-2" style="width: 30px; height: 30px; font-size: 12px;">
                                    <?= strtoupper(substr($s['teacher_name'], 0, 1)) ?>
                                </div>
                                <div class="small text-muted">Teacher: <span class="fw-bold text-dark"><?= htmlspecialchars($s['teacher_name']) ?></span></div>
                            </div>
                        </div>
                        <div class="p-3 border-top bg-light d-flex justify-content-around rounded-bottom">
                            <a href="<?= BASE_URL ?>/student/quizzes.php?subject_id=<?= (int) $s['id'] ?>" class="text-primary fw-600 text-decoration-none">
                                <i class="bi bi-journal-text me-1"></i> Quizzes
                            </a>
                            <a href="<?= BASE_URL ?>/student/grades.php?subject_id=<?= (int) $s['id'] ?>" class="text-success fw-600 text-decoration-none">
                                <i class="bi bi-award me-1"></i> Grades
                            </a>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
