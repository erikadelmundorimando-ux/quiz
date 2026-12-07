<?php
// includes/sidebar.php
$currentPage = $currentPage ?? '';
$role = $_SESSION['role'] ?? 'student';

if ($role === 'admin') {
    $links = [
        ['href' => BASE_URL . '/admin/dashboard.php',    'icon' => 'bi-grid-1x2-fill',      'label' => 'Dashboard',    'key' => 'dashboard'],
        ['href' => BASE_URL . '/admin/teachers.php',     'icon' => 'bi-person-workspace',  'label' => 'Teachers',     'key' => 'teachers'],
        ['href' => BASE_URL . '/admin/sections.php',     'icon' => 'bi-diagram-3-fill',     'label' => 'Sections', 'key' => 'sections'],
        ['href' => BASE_URL . '/admin/subjects.php',     'icon' => 'bi-journal-bookmark-fill', 'label' => 'Classes', 'key' => 'subjects'],
        ['href' => BASE_URL . '/admin/students.php',     'icon' => 'bi-people-fill',        'label' => 'Students',     'key' => 'students'],
        ['href' => BASE_URL . '/admin/enrollments.php',  'icon' => 'bi-card-checklist',     'label' => 'Enrollments',  'key' => 'enrollments'],
    ];
} else if ($role === 'teacher') {
    $links = [
        ['href' => BASE_URL . '/teacher/dashboard.php',    'icon' => 'bi-grid-1x2-fill',  'label' => 'Dashboard',    'key' => 'dashboard'],
        ['href' => BASE_URL . '/teacher/subjects.php',     'icon' => 'bi-journal-bookmark-fill', 'label' => 'My Classes',  'key' => 'subjects'],
        ['href' => BASE_URL . '/teacher/students.php',     'icon' => 'bi-people-fill',     'label' => 'Students',     'key' => 'students'],
        ['href' => BASE_URL . '/teacher/quizzes.php',      'icon' => 'bi-journal-text',    'label' => 'Quizzes',      'key' => 'quizzes'],
        ['href' => BASE_URL . '/teacher/results.php',      'icon' => 'bi-bar-chart-fill',  'label' => 'Results',      'key' => 'results'],
        ['href' => BASE_URL . '/teacher/gradebook.php',    'icon' => 'bi-calculator-fill', 'label' => 'Gradebook',    'key' => 'gradebook'],
    ];
} else {
    $links = [
        ['href' => BASE_URL . '/student/dashboard.php',    'icon' => 'bi-grid-1x2-fill',  'label' => 'Dashboard',    'key' => 'dashboard'],
        ['href' => BASE_URL . '/student/subjects.php',     'icon' => 'bi-journal-bookmark-fill', 'label' => 'My Classes', 'key' => 'subjects'],
        ['href' => BASE_URL . '/student/quizzes.php',      'icon' => 'bi-journal-text',    'label' => 'Quizzes',      'key' => 'quizzes'],
        ['href' => BASE_URL . '/student/results.php',      'icon' => 'bi-bar-chart-fill',  'label' => 'My Results',   'key' => 'results'],
        ['href' => BASE_URL . '/student/grades.php',       'icon' => 'bi-award-fill',      'label' => 'My Grades',    'key' => 'grades'],
    ];
}
?>
<aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
        <span class="sidebar-brand-mark"><?= strtoupper(substr($role, 0, 1)) ?></span>
        <span class="sidebar-brand-copy"><strong>E-Learning</strong><small><?= ucfirst($role) ?> portal</small></span>
    </div>
    <nav class="sidebar-nav">
        <div class="sidebar-section-label">MENU</div>
        <?php foreach ($links as $link): ?>
        <a href="<?= $link['href'] ?>" class="sidebar-link <?= $currentPage === $link['key'] ? 'active' : '' ?>">
            <i class="bi <?= $link['icon'] ?>" aria-hidden="true"></i>
            <span><?= $link['label'] ?></span>
        </a>
        <?php endforeach; ?>
        <div class="sidebar-section-label sidebar-account-label">ACCOUNT</div>
        <a href="<?= BASE_URL ?>/ajax/auth.php?action=logout" class="sidebar-link logout-link">
            <i class="bi bi-box-arrow-left"></i>
            <span>Logout</span>
        </a>
    </nav>
</aside>
