<?php
require_once __DIR__ . '/../includes/config.php';
require_teacher();

$uid = (int) $_SESSION['user_id'];

$res = mysqli_query($conn, "
    SELECT q.*, COUNT(qs.id) AS question_count,
           s.subject_code, sec.section_code
    FROM quizzes q
    LEFT JOIN questions qs ON qs.quiz_id = q.id
    LEFT JOIN subjects s ON s.id = q.subject_id
    LEFT JOIN sections sec ON sec.id = s.section_id
    WHERE q.teacher_id = $uid
    GROUP BY q.id
    ORDER BY q.created_at DESC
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
            <span class="topbar-title">All Quizzes</span>
        </div>
        <div class="topbar-right">
            <div class="topbar-user">
                <div class="user-avatar"><?= strtoupper(substr($_SESSION['full_name'], 0, 1)) ?></div>
                <span><?= htmlspecialchars($_SESSION['full_name']) ?></span>
            </div>
        </div>
    </div>

    <div class="page-content">
        <div class="alert alert-info py-2 small mb-3">
            <i class="bi bi-info-circle"></i>
            Quizzes are linked to a class. Students assigned to that class can take active quizzes.
        </div>
        <div class="card-box">
            <div class="card-box-header">
                <span class="card-box-title">All Quizzes</span>
                <div class="d-flex gap-2 flex-wrap align-items-center">
                    <div class="search-bar">
                        <i class="bi bi-search"></i>
                        <input type="text" id="quizSearch" placeholder="Search quizzes...">
                    </div>
                    <?php
                        $quizClassLabels = [];
                        foreach ($quizzes as $qz) {
                            if (!empty($qz['subject_code'])) {
                                $lbl = $qz['subject_code'] . (!empty($qz['section_code']) ? ' · ' . $qz['section_code'] : '');
                                $quizClassLabels[$lbl] = true;
                            }
                        }
                        $quizClassList = array_keys($quizClassLabels);
                        sort($quizClassList);
                    ?>
                    <select class="form-select form-select-sm" id="quizClassFilter" style="width:auto;">
                        <option value="">All Classes</option>
                        <?php foreach ($quizClassList as $cl): ?>
                        <option value="<?= htmlspecialchars($cl, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($cl) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php
                        $quizCategories = array_values(array_unique(array_filter(array_map(
                            fn($r) => trim((string) ($r['category'] ?? '')),
                            $quizzes
                        ))));
                        sort($quizCategories);
                    ?>
                    <select class="form-select form-select-sm" id="categoryFilter" style="width:auto;">
                        <option value="">All Categories</option>
                        <?php foreach ($quizCategories as $qc): ?>
                        <option value="<?= htmlspecialchars($qc, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($qc) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select class="form-select form-select-sm" id="quizStatusFilter" style="width:auto;">
                        <option value="">All Status</option>
                        <option value="Active">Active</option>
                        <option value="Hidden">Hidden</option>
                    </select>
                    <button type="button" id="quizResetFilter" class="btn btn-outline btn-sm" style="display:none;"><i class="bi bi-x-circle"></i> Reset</button>
                    <button class="btn-primary" onclick="openCreateModal()">
                        <i class="bi bi-plus-lg"></i> Create Quiz
                    </button>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table-custom">
                    <thead>
                        <tr>
                            <th>Title</th><th>Category</th><th>Questions</th><th>Time</th><th>Status</th><th>Created</th><th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="quizTableBody">
                    <?php if (empty($quizzes)): ?>
                        <tr><td colspan="7">
                            <div class="empty-state">
                                <i class="bi bi-journal-x"></i>
                                <p>No quizzes yet. Click <b>Create Quiz</b> to get started.</p>
                            </div>
                        </td></tr>
                    <?php else: ?>
                        <?php foreach ($quizzes as $q): ?>
                        <tr id="quiz-row-<?= $q['id'] ?>">
                            <td class="fw-700">
                                <?= htmlspecialchars($q['title']) ?>
                                <?php if (!empty($q['subject_code'])): ?>
                                <div class="text-muted-sm" style="font-size:11px;"><?= htmlspecialchars($q['subject_code'] . (!empty($q['section_code']) ? ' · ' . $q['section_code'] : '')) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge-cat"><?= htmlspecialchars($q['category']) ?></span></td>
                            <td><?= $q['question_count'] ?></td>
                            <td><?= $q['time_limit'] ?> min</td>
                            <td>
                                <button type="button" class="btn btn-sm <?= !empty($q['is_active']) ? 'btn-success' : 'btn-outline-secondary' ?>"
                                    onclick="toggleQuizActive(<?= $q['id'] ?>, <?= !empty($q['is_active']) ? 0 : 1 ?>)">
                                    <?= !empty($q['is_active']) ? 'Active' : 'Hidden' ?>
                                </button>
                            </td>
                            <td class="text-muted-sm"><?= date('M j, Y', strtotime($q['created_at'])) ?></td>
                            <td>
                                <button class="btn-icon edit me-1" onclick="editQuiz(<?= $q['id'] ?>)" title="Edit"><i class="bi bi-pencil"></i></button>
                                <button class="btn-icon del"       onclick='deleteQuiz(<?= (int) $q['id'] ?>, <?= json_encode((string) $q['title'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?>)' title="Delete"><i class="bi bi-trash"></i></button>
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

<?php include __DIR__ . '/../includes/quiz_modal.php'; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
<script src="<?= BASE_URL ?>/assets/js/quiz_builder.js?v=<?= @filemtime(__DIR__ . '/../assets/js/quiz_builder.js') ?: 1 ?>"></script>
