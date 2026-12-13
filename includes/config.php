<?php
// includes/config.php
// ============================================================
// Simple OOP Configuration — Database + Auth Helper Classes
// ============================================================

// Detection of environment (CLI, localhost, 127.0.0.1, localhost:port)
function is_local_env() {
    if (PHP_SAPI === 'cli') {
        return true;
    }
    $host = strtolower($_SERVER['HTTP_HOST'] ?? 'localhost');
    return strpos($host, 'localhost') !== false || strpos($host, '127.0.0.1') !== false;
}

$is_localhost = is_local_env();
$_localSecretsFile = __DIR__ . '/secrets.local.php';
$_appSecrets = is_file($_localSecretsFile) ? (require $_localSecretsFile) : [];

if ($is_localhost) {
    define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
    define('DB_USER', getenv('DB_USER') ?: 'root');
    define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');
    define('DB_NAME', getenv('DB_NAME') ?: 'quiz_platform');
    $base_url = getenv('BASE_URL') ?: "http://localhost/quiz_final";
} else {
    define('DB_HOST', getenv('REMOTE_DB_HOST') ?: ($_appSecrets['REMOTE_DB_HOST'] ?? 'localhost'));
    define('DB_USER', getenv('REMOTE_DB_USER') ?: ($_appSecrets['REMOTE_DB_USER'] ?? ''));
    define('DB_PASS', getenv('REMOTE_DB_PASS') !== false ? getenv('REMOTE_DB_PASS') : ($_appSecrets['REMOTE_DB_PASS'] ?? ''));
    define('DB_NAME', getenv('REMOTE_DB_NAME') ?: ($_appSecrets['REMOTE_DB_NAME'] ?? ''));
    $base_url = getenv('REMOTE_BASE_URL') ?: ($_appSecrets['REMOTE_BASE_URL'] ?? '');
}

define('PASS_MIN', 60); // Passing score percentage
define('BASE_URL', $base_url);

if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf_token() {
    $expected = $_SESSION['csrf_token'] ?? '';
    $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? '');
    if ($expected === '' || !is_string($provided) || $provided === '') {
        return false;
    }
    return hash_equals($expected, $provided);
}

// Database Connection
$conn = mysqli_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// Check if connection failed
if (!$conn) {
    if (PHP_SAPI !== 'cli' && (strpos($_SERVER['SCRIPT_NAME'] ?? '', '/ajax/') !== false)) {
        header('Content-Type: application/json');
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Database connection failed.']);
        exit;
    }
    die("Database connection failed.");
}

// Set charset to avoid special character issues
mysqli_set_charset($conn, "utf8mb4");

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/grades_lib.php';
require_once __DIR__ . '/semester_filter.php';

ensure_schema_columns();
semester_filter_init();

if (PHP_SAPI !== 'cli' && is_api_request() && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!verify_csrf_token()) {
        header('Content-Type: application/json');
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Invalid or expired security token. Please refresh the page.']);
        exit;
    }
}

// ============================================================
// Simple Helper Functions (Easy to explain in defense)
// ============================================================

// Check if anyone is logged in
function is_logged_in() {
    return isset($_SESSION['user_id']);
}

// Check if the logged in user is a teacher
function is_teacher() {
    return isset($_SESSION['role']) && $_SESSION['role'] === 'teacher';
}

// Check if the logged in user is a student
function is_student() {
    return isset($_SESSION['role']) && $_SESSION['role'] === 'student';
}

// Check if the logged in user is an admin
function is_admin() {
    return isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
}

function is_api_request() {
    $script = $_SERVER['SCRIPT_NAME'] ?? '';
    if (strpos($script, '/ajax/') !== false) {
        return true;
    }
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])
        && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
        return true;
    }
    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    return strpos($accept, 'application/json') !== false;
}

function json_auth_fail($message, $httpCode = 401) {
    jsonResponse(['success' => false, 'message' => $message], $httpCode);
}

// Redirect to login if not logged in (JSON for AJAX/API)
function require_login() {
    if (!is_logged_in()) {
        if (is_api_request()) {
            json_auth_fail('Please log in to continue.');
        }
        header('Location: ' . BASE_URL . '/index.php');
        exit();
    }
}

function require_teacher() {
    require_login();
    if (is_admin()) {
        return;
    }
    if (!is_teacher()) {
        if (is_api_request()) {
            json_auth_fail('Teacher access required.');
        }
        header('Location: ' . BASE_URL . '/student/dashboard.php');
        exit();
    }
}

function require_student() {
    require_login();
    if (!is_student()) {
        if (is_api_request()) {
            json_auth_fail('Student access required.');
        }
        if (is_admin()) {
            header('Location: ' . BASE_URL . '/admin/dashboard.php');
        } else {
            header('Location: ' . BASE_URL . '/teacher/dashboard.php');
        }
        exit();
    }
}

function require_admin() {
    require_login();
    if (!is_admin()) {
        if (is_api_request()) {
            json_auth_fail('Administrator access required.');
        }
        if (is_teacher()) {
            header('Location: ' . BASE_URL . '/teacher/dashboard.php');
        } else {
            header('Location: ' . BASE_URL . '/student/dashboard.php');
        }
        exit();
    }
}

// Clean user input to prevent XSS (Easy to explain: "removes harmful tags")
function clean($data) {
    global $conn;
    $data = trim($data);
    $data = strip_tags($data);
    $data = htmlspecialchars($data);
    return mysqli_real_escape_string($conn, $data);
}

function jsonResponse($data, $httpCode = 200) {
    http_response_code((int) $httpCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit();
}

// Get percentage, rounded
function getPct($score, $total) {
    return $total > 0 ? (int) round(($score / $total) * 100) : 0;
}

// Calculate pass/fail status
function getStatus($score, $total) {
    if ($total === 0) return 'N/A';
    $pct = ($score / $total) * 100;
    return $pct >= PASS_MIN ? 'Passed' : 'Failed';
}

// Check if a student is enrolled in a subject
function student_enrolled_in_subject($student_id, $subject_id) {
    global $conn;
    $student_id = (int) $student_id;
    $subject_id = (int) $subject_id;
    if ($student_id <= 0 || $subject_id <= 0) return false;
    $res = mysqli_query($conn, "SELECT id FROM enrollments WHERE student_id = $student_id AND subject_id = $subject_id LIMIT 1");
    return $res && mysqli_num_rows($res) > 0;
}

// Check if a student may take a quiz (enrolled in quiz subject)
function student_can_take_quiz($student_id, $quiz_id) {
    global $conn;
    $student_id = (int) $student_id;
    $quiz_id = (int) $quiz_id;
    $res = mysqli_query($conn, "
        SELECT e.id FROM enrollments e
        JOIN quizzes q ON q.subject_id = e.subject_id
        WHERE e.student_id = $student_id AND q.id = $quiz_id AND q.is_active = 1
        LIMIT 1
    ");
    return $res && mysqli_num_rows($res) > 0;
}

// A teacher can access a student only through one of their own class enrollments.
function teacher_can_access_student($teacher_id, $student_id) {
    global $conn;
    $teacher_id = (int) $teacher_id;
    $student_id = (int) $student_id;
    $res = mysqli_query($conn, "
        SELECT u.id FROM users u
        JOIN enrollments e ON e.student_id = u.id
        JOIN subjects s ON s.id = e.subject_id AND s.teacher_id = $teacher_id
        WHERE u.id = $student_id AND u.role = 'student'
        LIMIT 1
    ");
    return $res && mysqli_num_rows($res) > 0;
}

// Verify subject belongs to teacher
function teacher_owns_subject($teacher_id, $subject_id) {
    global $conn;
    $teacher_id = (int) $teacher_id;
    $subject_id = (int) $subject_id;
    $res = mysqli_query($conn, "SELECT id FROM subjects WHERE id = $subject_id AND teacher_id = $teacher_id LIMIT 1");
    return $res && mysqli_num_rows($res) > 0;
}

// Enroll student in all subjects owned by a teacher (used after registration)
function enroll_student_in_teacher_subjects($student_id, $teacher_id) {
    global $conn;
    $student_id = (int) $student_id;
    $teacher_id = (int) $teacher_id;
    mysqli_query($conn, "
        INSERT IGNORE INTO enrollments (student_id, subject_id)
        SELECT $student_id, id FROM subjects WHERE teacher_id = $teacher_id
    ");
}

// Enroll student in one subject (another teacher can add existing students)
function enroll_student_in_subject($student_id, $subject_id) {
    global $conn;
    $student_id = (int) $student_id;
    $subject_id = (int) $subject_id;
    if ($student_id <= 0 || $subject_id <= 0) {
        return false;
    }
    if (!student_enrolled_in_subject($student_id, $subject_id)) {
        return mysqli_query($conn, "INSERT IGNORE INTO enrollments (student_id, subject_id) VALUES ($student_id, $subject_id)");
    }
    return true;
}

// Admin or assigned teacher may manage a subject (enrollment, class settings)
function user_can_manage_subject($subject_id) {
    $subject_id = (int) $subject_id;
    if ($subject_id <= 0) {
        return false;
    }
    if (is_admin()) {
        return true;
    }
    if (is_teacher()) {
        return teacher_owns_subject((int) $_SESSION['user_id'], $subject_id);
    }
    return false;
}

function require_subject_access($subject_id) {
    if (!user_can_manage_subject($subject_id)) {
        json_auth_fail('Unauthorized access to this subject.', 403);
    }
}

/** Block public access to setup scripts on production hosts. */
function require_local_install_script() {
    if (!is_local_env()) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Not found';
        exit();
    }
}

/**
 * All enrollments per student: subject + instructor.
 *
 * @return array<int, list<array{subject_id:int, subject_code:string, subject_name:string, teacher_id:int, teacher_name:string}>>
 */
function student_enrollments_by_ids(array $student_ids) {
    $student_ids = array_values(array_unique(array_filter(array_map('intval', $student_ids))));
    if ($student_ids === []) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($student_ids), '?'));
    $types = str_repeat('i', count($student_ids));
    $rows = db_fetch_all(
        "SELECT e.student_id, e.subject_id, s.subject_code, s.subject_name, s.teacher_id,
                t.full_name AS teacher_name
         FROM enrollments e
         INNER JOIN subjects s ON s.id = e.subject_id
         INNER JOIN users t ON t.id = s.teacher_id
         WHERE e.student_id IN ($placeholders)
         ORDER BY s.subject_code ASC, s.subject_name ASC",
        $types,
        ...$student_ids
    );
    $map = [];
    foreach ($rows as $r) {
        $sid = (int) $r['student_id'];
        $map[$sid][] = [
            'subject_id'   => (int) $r['subject_id'],
            'subject_code' => $r['subject_code'],
            'subject_name' => $r['subject_name'],
            'teacher_id'   => (int) $r['teacher_id'],
            'teacher_name' => $r['teacher_name'],
        ];
    }
    return $map;
}

/** All existing registered students available to search & enroll into a class list (account creation remains Admin-only). */
function list_students_for_enrollment($teacher_id = null) {
    if (!is_admin() && !is_teacher()) {
        return [];
    }
    return db_fetch_all(
        'SELECT u.id, u.full_name, u.username, u.email, u.student_number,
                COALESCE(sec.section_code, u.section) AS section
         FROM users u
         LEFT JOIN sections sec ON sec.id = u.section_id
         WHERE u.role = \'student\'
         ORDER BY u.full_name ASC'
    );
}

/** Active academic sections managed by the registrar. */
function list_sections($include_inactive = false) {
    $where = $include_inactive ? '' : 'WHERE sec.is_active = 1';
    return db_fetch_all(
        "SELECT sec.*, adv.full_name AS adviser_name,
                CONCAT(COALESCE(NULLIF(sec.program,''),'Program not set'), ' · ', COALESCE(NULLIF(sec.year_level,''),'Year not set'), ' · ', sec.section_code, ' · ', sec.school_year) AS section_label,
                (SELECT COUNT(*) FROM users u WHERE u.role='student' AND u.section_id=sec.id) AS student_count,
                (SELECT COUNT(*) FROM subjects s WHERE s.section_id=sec.id) AS class_count
         FROM sections sec
         LEFT JOIN users adv ON adv.id=sec.adviser_id
         $where
         ORDER BY sec.school_year DESC, sec.program ASC, sec.year_level ASC, sec.section_code ASC"
    );
}

function get_student_section($student_id) {
    return db_fetch_one(
        'SELECT sec.id, sec.section_code, sec.program, sec.year_level, sec.school_year,
                CONCAT(COALESCE(NULLIF(sec.program,\'\'),\'Program not set\'), \' · \', COALESCE(NULLIF(sec.year_level,\'\'),\'Year not set\'), \' · \', sec.section_code, \' · \', sec.school_year) AS section_label
         FROM users u LEFT JOIN sections sec ON sec.id=u.section_id
         WHERE u.id=? AND u.role=\'student\' LIMIT 1',
        'i',
        (int) $student_id
    );
}

function list_student_class_offerings($student_id) {
    return db_fetch_all(
        'SELECT s.id, s.subject_code, s.subject_name, s.semester, s.school_year,
                sec.section_code, sec.program, sec.year_level,
                CONCAT(COALESCE(NULLIF(sec.program,\'\'),\'Program not set\'), \' · \', COALESCE(NULLIF(sec.year_level,\'\'),\'Year not set\'), \' · \', sec.section_code, \' · \', sec.school_year) AS section_label,
                t.full_name AS teacher_name
         FROM users u
         JOIN sections sec ON sec.id=u.section_id
         JOIN subjects s ON s.section_id=sec.id AND s.school_year=sec.school_year
         JOIN users t ON t.id=s.teacher_id AND t.role=\'teacher\'
         WHERE u.id=? AND u.role=\'student\'
         ORDER BY s.semester, s.subject_code',
        'i',
        (int) $student_id
    );
}

function sync_student_section_enrollments($student_id, $section_id) {
    $section = db_fetch_one('SELECT section_code,school_year FROM sections WHERE id=? AND is_active=1', 'i', (int) $section_id);
    if (!$section) return false;
    $previous = db_fetch_all(
        'SELECT e.subject_id FROM enrollments e JOIN subjects s ON s.id=e.subject_id
         JOIN sections sec ON sec.id=s.section_id
         WHERE e.student_id=? AND s.school_year=?
           AND (s.section_id IS NULL OR s.section_id<>?)',
        'isi', (int) $student_id, $section['school_year'], (int) $section_id
    );
    foreach ($previous as $row) {
        db_execute('DELETE FROM enrollments WHERE student_id=? AND subject_id=?', 'ii', (int) $student_id, (int) $row['subject_id']);
    }
    return db_execute(
        'INSERT IGNORE INTO enrollments (student_id, subject_id)
         SELECT ?, s.id FROM subjects s WHERE s.section_id=? AND s.school_year=?',
        'iis', (int) $student_id, (int) $section_id, $section['school_year']
    );
}

/** Keep the legacy section label synchronized with the managed section relation. */
function assign_student_section($student_id, $section_id) {
    $student_id = (int) $student_id;
    $section_id = (int) $section_id;
    $section = db_fetch_one('SELECT id, section_code FROM sections WHERE id=? AND is_active=1 LIMIT 1', 'i', $section_id);
    if (!$section || $student_id <= 0) {
        return false;
    }
    db_execute(
        'UPDATE users SET section_id=?, section=? WHERE id=? AND role=\'student\'',
        'isi',
        $section_id,
        $section['section_code'],
        $student_id
    );
    sync_student_section_enrollments($student_id, $section_id);
    return true;
}

/** Add a student to every class offering assigned to the selected section. */
/** Enroll the complete section roster in a class offering. Manual additions remain allowed. */
function sync_class_section_enrollments($subject_id, $section_id, $prune_other_sections = false) {
    $section = db_fetch_one('SELECT school_year FROM sections WHERE id=? AND is_active=1', 'i', (int) $section_id);
    if (!$section) return false;
    if ($prune_other_sections) {
        $previous = db_fetch_all(
            'SELECT e.student_id FROM enrollments e
             JOIN users u ON u.id=e.student_id AND u.role=\'student\'
             WHERE e.subject_id=? AND (u.section_id IS NULL OR u.section_id<>?)',
            'ii', (int) $subject_id, (int) $section_id
        );
        foreach ($previous as $row) {
            db_execute('DELETE FROM enrollments WHERE student_id=? AND subject_id=?', 'ii', (int) $row['student_id'], (int) $subject_id);
        }
    }
    return db_execute(
        'INSERT IGNORE INTO enrollments (student_id, subject_id)
         SELECT u.id, ? FROM users u WHERE u.role=\'student\' AND u.section_id=? AND u.section_id IS NOT NULL',
        'ii',
        (int) $subject_id,
        (int) $section_id
    );
}

/** Generate a unique university-style student number (e.g. 2025-1003, 2023-3005). */
function generate_student_number($section_id = null) {
    $startYear = (int) date('Y');
    $yearDigit = 0;
    $yearOffset = 0;

    if (!empty($section_id) && (int) $section_id > 0) {
        $sec = db_fetch_one('SELECT year_level, school_year FROM sections WHERE id = ? LIMIT 1', 'i', (int) $section_id);
        if ($sec) {
            if (!empty($sec['school_year']) && preg_match('/\b(20\d{2})\b/', (string) $sec['school_year'], $m)) {
                $startYear = (int) $m[1];
            }
            $yl = strtolower(trim((string) ($sec['year_level'] ?? '')));
            if (preg_match('/^([1-4])/', $yl, $ym)) {
                $yearDigit = (int) $ym[1];
                $yearOffset = $yearDigit - 1;
            }
        }
    }

    $entryYear = $startYear - $yearOffset;
    $prefix = $entryYear . '-' . $yearDigit;
    $like = $prefix . '%';

    $rows = db_fetch_all(
        'SELECT student_number FROM users WHERE student_number LIKE ?',
        's',
        $like
    );
    $maxSeq = 0;
    foreach ($rows as $r) {
        $val = (string) ($r['student_number'] ?? '');
        if (strpos($val, $prefix) === 0) {
            $suffix = substr($val, strlen($prefix));
            if (ctype_digit($suffix)) {
                $n = (int) $suffix;
                if ($n > $maxSeq) $maxSeq = $n;
            }
        }
    }

    $seq = $maxSeq + 1;
    while (true) {
        $candidate = $prefix . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
        $exists = db_fetch_one('SELECT id FROM users WHERE LOWER(student_number) = LOWER(?) LIMIT 1', 's', $candidate);
        if (!$exists) {
            return $candidate;
        }
        $seq++;
    }
}

/** Convert '1st Year'..'4th Year' to integer 1..4 (0 if unknown). */
function parse_year_level_num($year_level) {
    $yl = strtolower(trim((string) $year_level));
    if (preg_match('/^([1-4])/', $yl, $m)) {
        return (int) $m[1];
    }
    return 0;
}

/**
 * Academic prerequisite rule: a student may enroll in a class of the same
 * year level or lower (e.g. a 3rd/4th Year irregular retaking a 1st Year class),
 * but a lower-year student cannot enroll in a higher-year class.
 */
function student_eligible_for_subject($student_id, $subject_id) {
    $stu = db_fetch_one(
        'SELECT u.full_name, sec.year_level FROM users u LEFT JOIN sections sec ON sec.id = u.section_id WHERE u.id = ? AND u.role = \'student\' LIMIT 1',
        'i',
        (int) $student_id
    );
    if (!$stu) {
        return ['eligible' => false, 'message' => 'Student not found.'];
    }
    $cls = db_fetch_one(
        'SELECT s.subject_code, s.semester, s.school_year, sec.year_level FROM subjects s LEFT JOIN sections sec ON sec.id = s.section_id WHERE s.id = ? LIMIT 1',
        'i',
        (int) $subject_id
    );
    if (!$cls) {
        return ['eligible' => false, 'message' => 'Class not found.'];
    }
    $stuYr = parse_year_level_num($stu['year_level'] ?? '');
    $clsYr = parse_year_level_num($cls['year_level'] ?? '');
    if ($stuYr > 0 && $clsYr > 0 && $stuYr < $clsYr) {
        return [
            'eligible' => false,
            'message'  => "Cannot enroll {$stu['full_name']} ({$stu['year_level']}) into a {$cls['year_level']} class ({$cls['subject_code']}).",
        ];
    }
    // Block enrolling a student in the same subject across two different sections in the same term
    $dup = db_fetch_one(
        'SELECT sec.section_code
         FROM enrollments e
         JOIN subjects s ON s.id = e.subject_id
         LEFT JOIN sections sec ON sec.id = s.section_id
         WHERE e.student_id = ?
           AND s.id <> ?
           AND s.subject_code = ?
           AND COALESCE(s.semester, \'\') = COALESCE(?, \'\')
           AND COALESCE(s.school_year, \'\') = COALESCE(?, \'\')
         LIMIT 1',
        'iisss',
        (int) $student_id,
        (int) $subject_id,
        (string) ($cls['subject_code'] ?? ''),
        (string) ($cls['semester'] ?? ''),
        (string) ($cls['school_year'] ?? '')
    );
    if ($dup) {
        $otherSec = !empty($dup['section_code']) ? " ({$dup['section_code']})" : '';
        return [
            'eligible' => false,
            'message'  => "{$stu['full_name']} is already enrolled in {$cls['subject_code']}{$otherSec} this term.",
        ];
    }
    return ['eligible' => true, 'message' => ''];
}
?>
