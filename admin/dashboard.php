<?php
// admin/dashboard.php
require_once __DIR__ . '/../includes/config.php';
require_admin();

// ── Stats ──
$stats = [
    'teachers'    => mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM users WHERE role='teacher'"))[0],
    'students'    => mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM users WHERE role='student'"))[0],
    'quizzes'     => mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM quizzes"))[0],
    'sections'    => mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM sections WHERE is_active=1"))[0],
];

// ── Recent Users ──
$u_res = mysqli_query($conn, "
    SELECT id, full_name, email, role, created_at 
    FROM users 
    ORDER BY created_at DESC LIMIT 5
");
$recent_users = [];
while($row = mysqli_fetch_assoc($u_res)) {
    $recent_users[] = $row;
}

// ── Recent Quizzes ──
$q_res = mysqli_query($conn, "
    SELECT q.title, q.category, q.created_at, u.full_name as teacher_name
    FROM quizzes q JOIN users u ON u.id = q.teacher_id
    ORDER BY q.created_at DESC LIMIT 5
");
$recent_quizzes = [];
while($row = mysqli_fetch_assoc($q_res)) {
    $recent_quizzes[] = $row;
}

$pageTitle   = 'Admin Dashboard';
$currentPage = 'dashboard';
include __DIR__ . '/../includes/header.php';
?>
<meta name="base-url" content="<?= BASE_URL ?>">
<div class="app-layout">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-content">
    <div class="topbar">
        <div class="topbar-left">
            <button class="sidebar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
            <span class="topbar-title">Admin Dashboard</span>
        </div>
        <div class="topbar-right">
            <div class="topbar-user">
                <div class="user-avatar" style="background:#ef4444;"><i class="bi bi-shield-lock-fill"></i></div>
                <span><?= htmlspecialchars($_SESSION['full_name']) ?> (Admin)</span>
            </div>
        </div>
    </div>

    <div class="page-content">
        <!-- Welcome Banner -->
        <div class="welcome-banner">
            <div>
                <h2>Welcome, <?= htmlspecialchars($_SESSION['full_name']) ?></h2>
                <p>Set up teachers, sections, classes, and quizzes.</p>
            </div>
        </div>

        <div class="card-box mb-4">
            <div class="card-box-header"><span class="card-box-title">Getting started</span></div>
            <div class="d-flex flex-wrap gap-2 align-items-center">
                <a href="<?= BASE_URL ?>/admin/teachers.php" class="btn btn-outline btn-sm">1. Add teachers</a>
                <a href="<?= BASE_URL ?>/admin/sections.php" class="btn btn-outline btn-sm">2. Create sections</a>
                <a href="<?= BASE_URL ?>/admin/students.php" class="btn btn-outline btn-sm">3. Add students to sections</a>
                <a href="<?= BASE_URL ?>/admin/subjects.php" class="btn btn-primary btn-sm">4. Assign classes and teachers</a>
            </div>
            <p class="text-muted-sm mt-3 mb-0">Students in a section are enrolled automatically in the classes assigned to that section.</p>
        </div>

        <!-- Stats Cards -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-lg-3">
                <div class="stat-card">
                    <div class="stat-icon blue"><i class="bi bi-person-workspace"></i></div>
                    <div>
                        <div class="stat-label">Instructors</div>
                        <div class="stat-value"><?= $stats['teachers'] ?></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="stat-card">
                    <div class="stat-icon green"><i class="bi bi-people"></i></div>
                    <div>
                        <div class="stat-label">Students</div>
                        <div class="stat-value"><?= $stats['students'] ?></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="stat-card">
                    <div class="stat-icon orange"><i class="bi bi-diagram-3"></i></div>
                    <div>
                        <div class="stat-label">Sections</div>
                        <div class="stat-value"><?= $stats['sections'] ?></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="stat-card">
                    <div class="stat-icon blue"><i class="bi bi-journal-text"></i></div>
                    <div>
                        <div class="stat-label">Total Quizzes</div>
                        <div class="stat-value"><?= $stats['quizzes'] ?></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-3">
            <!-- Recent Users -->
            <div class="col-lg-6">
                <div class="card-box">
                    <div class="card-box-header">
                        <span class="card-box-title">Recent Registrations</span>
                        <div class="d-flex gap-2 flex-wrap">
                            <a href="<?= BASE_URL ?>/admin/subjects.php" class="btn btn-outline btn-sm"><i class="bi bi-journal-bookmark"></i> Classes</a>
                            <a href="<?= BASE_URL ?>/admin/sections.php" class="btn btn-outline btn-sm"><i class="bi bi-diagram-3"></i> Sections</a>
                            <a href="<?= BASE_URL ?>/admin/teachers.php" class="btn btn-outline btn-sm"><i class="bi bi-person-plus"></i> Add Teacher</a>
                            <a href="<?= BASE_URL ?>/admin/students.php" class="btn btn-primary btn-sm"><i class="bi bi-person-plus"></i> Add Student</a>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table-custom">
                            <thead><tr><th>Name</th><th>Role</th><th>Registered</th></tr></thead>
                            <tbody>
                            <?php if (empty($recent_users)): ?>
                                <tr><td colspan="3"><div class="empty-state"><i class="bi bi-people-fill"></i><p>No registrations yet.</p></div></td></tr>
                            <?php else: ?>
                                <?php foreach ($recent_users as $u): ?>
                                <tr>
                                    <td class="fw-700">
                                        <?= htmlspecialchars($u['full_name']) ?>
                                        <div class="text-muted-sm" style="font-size:0.75rem;"><?= htmlspecialchars($u['email']) ?></div>
                                    </td>
                                    <td>
                                        <?php if ($u['role'] === 'admin'): ?>
                                            <span class="badge-role badge-admin" style="background: rgba(239, 68, 68, 0.12); color: #dc2626; border: 1px solid rgba(239, 68, 68, 0.25); padding: 4px 8px; border-radius: 9999px; font-size: 0.7rem; font-weight: 700;">Admin</span>
                                        <?php elseif ($u['role'] === 'teacher'): ?>
                                            <span class="badge-cat" style="padding: 4px 8px; border-radius: 9999px; font-size: 0.7rem; font-weight: 700;">Teacher</span>
                                        <?php else: ?>
                                            <span class="badge-assignment" style="padding: 4px 8px; border-radius: 9999px; font-size: 0.7rem; font-weight: 700; background:rgba(99,102,241,0.12); color:#4f46e5; border:1px solid rgba(99,102,241,0.25);">Student</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-muted-sm"><?= date('M j, g:i a', strtotime($u['created_at'])) ?></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Recent Quizzes -->
            <div class="col-lg-6">
                <div class="card-box">
                    <div class="card-box-header">
                        <span class="card-box-title">Recent Quizzes</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table-custom">
                            <thead><tr><th>Title</th><th>Category</th><th>Created By</th></tr></thead>
                            <tbody>
                            <?php if (empty($recent_quizzes)): ?>
                                <tr><td colspan="3"><div class="empty-state"><i class="bi bi-journal-x"></i><p>No quizzes created yet.</p></div></td></tr>
                            <?php else: ?>
                                <?php foreach ($recent_quizzes as $q): ?>
                                <tr>
                                    <td class="fw-700"><?= htmlspecialchars($q['title']) ?></td>
                                    <td><span class="badge-cat"><?= htmlspecialchars($q['category']) ?></span></td>
                                    <td class="text-muted-sm"><?= htmlspecialchars($q['teacher_name']) ?></td>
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
</div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
