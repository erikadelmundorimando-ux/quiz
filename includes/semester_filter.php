<?php
// includes/semester_filter.php — Session-based semester / school year filter

function semester_filter_init() {
    if (isset($_GET['clear_semester_filter'])) {
        unset($_SESSION['filter_school_year'], $_SESSION['filter_semester']);
        return;
    }
    if (isset($_GET['filter_school_year'])) {
        $_SESSION['filter_school_year'] = trim($_GET['filter_school_year']);
    }
    if (isset($_GET['filter_semester'])) {
        $_SESSION['filter_semester'] = trim($_GET['filter_semester']);
    }
}

function semester_filter_active() {
    return !empty($_SESSION['filter_school_year']) || !empty($_SESSION['filter_semester']);
}

function semester_filter_sql($alias = 's') {
    global $conn;
    $parts = [];
    if (!empty($_SESSION['filter_school_year'])) {
        $sy = mysqli_real_escape_string($conn, $_SESSION['filter_school_year']);
        $parts[] = "$alias.school_year = '$sy'";
    }
    if (!empty($_SESSION['filter_semester'])) {
        $sem = mysqli_real_escape_string($conn, $_SESSION['filter_semester']);
        $parts[] = "$alias.semester = '$sem'";
    }
    return $parts ? ' AND ' . implode(' AND ', $parts) : '';
}

function semester_filter_options($teacher_id = null) {
    global $conn;
    $teacher_id = $teacher_id !== null ? (int) $teacher_id : null;
    $where = $teacher_id ? " WHERE teacher_id = $teacher_id" : '';
    $res = mysqli_query($conn, "
        SELECT DISTINCT school_year, semester FROM subjects $where
        ORDER BY school_year DESC, FIELD(semester, '1st Semester', '2nd Semester', 'Summer')
    ");
    $options = [];
    while ($row = mysqli_fetch_assoc($res)) {
        $options[] = $row;
    }
    return $options;
}

function render_semester_filter_bar($teacher_id = null) {
    $options = semester_filter_options($teacher_id);
    $cur_sy = $_SESSION['filter_school_year'] ?? '';
    $cur_sem = $_SESSION['filter_semester'] ?? '';
    $action = htmlspecialchars($_SERVER['REQUEST_URI'] ?? '');
    $qpos = strpos($action, '?');
    if ($qpos !== false) {
        $action = substr($action, 0, $qpos);
    }
    ?>
    <form method="GET" action="<?= $action ?>" class="d-flex flex-wrap gap-2 align-items-center semester-filter-bar mb-3 p-2 rounded" style="background:var(--bg-secondary, #f8fafc);">
        <span class="small text-muted fw-600"><i class="bi bi-funnel"></i> Term filter:</span>
        <select name="filter_school_year" class="form-select form-select-sm" style="width:auto;min-width:130px;">
            <option value="">All school years</option>
            <?php
            $years = array_unique(array_column($options, 'school_year'));
            foreach ($years as $y):
                if ($y === '') continue;
            ?>
            <option value="<?= htmlspecialchars($y) ?>" <?= $cur_sy === $y ? 'selected' : '' ?>><?= htmlspecialchars($y) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="filter_semester" class="form-select form-select-sm" style="width:auto;min-width:140px;">
            <option value="">All semesters</option>
            <?php foreach (['1st Semester', '2nd Semester', 'Summer'] as $sem): ?>
            <option value="<?= $sem ?>" <?= $cur_sem === $sem ? 'selected' : '' ?>><?= $sem ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-primary btn-sm">Apply</button>
        <?php if (semester_filter_active()): ?>
        <a href="<?= htmlspecialchars($action) ?>?clear_semester_filter=1" class="btn btn-outline btn-sm">Clear</a>
        <?php endif; ?>
    </form>
    <?php
}

if (!defined('APP_SCHEMA_VERSION')) {
    define('APP_SCHEMA_VERSION', '2026_12_v1');
}

function ensure_schema_columns() {
    global $conn;
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    if (($_SESSION['schema_version'] ?? '') === APP_SCHEMA_VERSION) {
        return;
    }

    $marker = rtrim(sys_get_temp_dir(), '\\/') . '/quiz_final_schema_' . md5(DB_HOST . '|' . DB_NAME) . '.ver';
    if (is_readable($marker) && trim((string) @file_get_contents($marker)) === APP_SCHEMA_VERSION) {
        $_SESSION['schema_version'] = APP_SCHEMA_VERSION;
        return;
    }

    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS sections (
        id INT AUTO_INCREMENT PRIMARY KEY,
        section_code VARCHAR(50) NOT NULL,
        program VARCHAR(100) NULL,
        year_level VARCHAR(30) NULL,
        school_year VARCHAR(20) NOT NULL,
        adviser_id INT NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_college_section_term (program, year_level, section_code, school_year)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS subject_catalog (
        id INT AUTO_INCREMENT PRIMARY KEY,
        subject_code VARCHAR(50) NOT NULL UNIQUE,
        subject_name VARCHAR(100) NOT NULL,
        description TEXT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $checks = [
        'users' => [
            'student_number' => "VARCHAR(50) NULL DEFAULT NULL",
            'section' => "VARCHAR(50) NULL DEFAULT NULL",
            'section_id' => "INT NULL DEFAULT NULL",
        ],
        'subjects' => [
            'catalog_subject_id' => "INT NULL DEFAULT NULL",
            'section_id' => "INT NULL DEFAULT NULL",
            'quiz_score_policy' => "ENUM('highest','average','latest') NOT NULL DEFAULT 'highest'",
            'grade_scale' => "ENUM('percent','gpa','letter') NOT NULL DEFAULT 'percent'",
            'quiz_category_weight' => 'DECIMAL(5,2) NOT NULL DEFAULT 100.00',
            'assignment_category_weight' => 'DECIMAL(5,2) NOT NULL DEFAULT 0.00',
            'quiz_weight_explicit' => 'TINYINT(1) NOT NULL DEFAULT 0',
        ],
    ];

    foreach ($checks as $table => $columns) {
        foreach ($columns as $col => $definition) {
            $r = mysqli_query($conn, "SHOW COLUMNS FROM `$table` LIKE '$col'");
            if ($r && mysqli_num_rows($r) === 0) {
                mysqli_query($conn, "ALTER TABLE `$table` ADD COLUMN `$col` $definition");
            }
        }
    }

    mysqli_query($conn, "UPDATE subjects SET quiz_category_weight=100.00, assignment_category_weight=0.00 WHERE quiz_weight_explicit=0 AND assignment_category_weight=50.00 AND quiz_category_weight=50.00");
    $indexes = mysqli_query($conn, "SHOW INDEX FROM sections WHERE Key_name='uq_section_term'");
    if ($indexes && mysqli_num_rows($indexes) > 0) {
        mysqli_query($conn, 'ALTER TABLE sections DROP INDEX uq_section_term');
    }
    $indexes = mysqli_query($conn, "SHOW INDEX FROM sections WHERE Key_name='uq_college_section_term'");
    if (!$indexes || mysqli_num_rows($indexes) === 0) {
        mysqli_query($conn, 'ALTER TABLE sections ADD UNIQUE KEY uq_college_section_term (program, year_level, section_code, school_year)');
    }

    @file_put_contents($marker, APP_SCHEMA_VERSION, LOCK_EX);
    $_SESSION['schema_version'] = APP_SCHEMA_VERSION;
}
