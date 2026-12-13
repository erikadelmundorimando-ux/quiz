<?php
// ajax/subject.php — Enrollment & class settings (teacher + admin)
require_once __DIR__ . '/../includes/config.php';
require_login();

if (!is_teacher() && !is_admin()) {
    jsonResponse(['success' => false, 'message' => 'Unauthorized.']);
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$uid = (int) $_SESSION['user_id'];

// Teacher may only update grading settings on assigned subjects (not create/delete subjects)
if ($action === 'update_settings') {
    $id = (int) ($_POST['id'] ?? 0);
    require_subject_access($id);

    $quiz_policy = $_POST['quiz_score_policy'] ?? 'highest';
    $grade_scale = $_POST['grade_scale'] ?? 'percent';
    list($quiz_cat, $assign_cat) = parse_category_weights_from_request(
        $_POST['quiz_category_weight'] ?? DEFAULT_QUIZ_CATEGORY_WEIGHT,
        $_POST['assignment_category_weight'] ?? DEFAULT_ASSIGNMENT_CATEGORY_WEIGHT
    );
    if (!in_array($quiz_policy, QUIZ_POLICIES, true)) {
        $quiz_policy = 'highest';
    }
    if (!in_array($grade_scale, GRADE_SCALES, true)) {
        $grade_scale = 'percent';
    }
    if (abs($quiz_cat + $assign_cat - 100) >= 0.01 || $assign_cat != 0.0) {
        jsonResponse(['success' => false, 'message' => 'Quiz grade weight must be 100%.']);
    }

    db_execute(
        'UPDATE subjects SET quiz_score_policy=?, grade_scale=?, quiz_category_weight=?, assignment_category_weight=? WHERE id=?',
        'ssddi',
        $quiz_policy,
        $grade_scale,
        $quiz_cat,
        $assign_cat,
        $id
    );
    mark_quiz_weight_explicit($id);
    jsonResponse(['success' => true, 'message' => 'Class settings saved.']);
}

if ($action === 'get_enrollments') {
    $subject_id = (int) ($_GET['subject_id'] ?? 0);
    require_subject_access($subject_id);

    $clsRow = db_fetch_one(
        'SELECT s.subject_code, s.semester, s.school_year, sec.year_level FROM subjects s LEFT JOIN sections sec ON sec.id = s.section_id WHERE s.id = ? LIMIT 1',
        'i',
        $subject_id
    );
    $classYearNum = parse_year_level_num($clsRow['year_level'] ?? '');

    $enrolled_rows = db_fetch_all(
        'SELECT student_id FROM enrollments WHERE subject_id = ?',
        'i',
        $subject_id
    );
    $enrolled_ids = array_map(static function ($r) {
        return (int) $r['student_id'];
    }, $enrolled_rows);
    $enrolled_set = array_flip($enrolled_ids);

    // Students already enrolled in the SAME subject in a DIFFERENT section this term
    $same_subj_other_sec = [];
    if (!empty($clsRow['subject_code'])) {
        $otherRows = db_fetch_all(
            'SELECT DISTINCT e.student_id
             FROM enrollments e
             JOIN subjects s ON s.id = e.subject_id
             WHERE s.id <> ?
               AND s.subject_code = ?
               AND COALESCE(s.semester, \'\') = COALESCE(?, \'\')
               AND COALESCE(s.school_year, \'\') = COALESCE(?, \'\')',
            'isss',
            $subject_id,
            (string) $clsRow['subject_code'],
            (string) ($clsRow['semester'] ?? ''),
            (string) ($clsRow['school_year'] ?? '')
        );
        foreach ($otherRows as $or) {
            $same_subj_other_sec[(int) $or['student_id']] = true;
        }
    }

    $raw_students = db_fetch_all(
        'SELECT u.id, u.full_name, u.username, u.email, u.student_number,
                COALESCE(sec.section_code, u.section) AS section,
                sec.year_level
         FROM users u
         LEFT JOIN sections sec ON sec.id = u.section_id
         WHERE u.role = \'student\'
         ORDER BY u.full_name ASC'
    );

    // Only show students from the same year level or higher, and NOT already enrolled in this same subject in another section
    $all_students = [];
    foreach ($raw_students as $row) {
        $row['id'] = (int) $row['id'];
        if (!isset($enrolled_set[$row['id']])) {
            $stuYearNum = parse_year_level_num($row['year_level'] ?? '');
            if ($classYearNum > 0 && $stuYearNum > 0 && $stuYearNum < $classYearNum) {
                continue;
            }
            if (isset($same_subj_other_sec[$row['id']])) {
                continue;
            }
        }
        $all_students[] = $row;
    }

    $enrollment_map = student_enrollments_by_ids(array_column($all_students, 'id'));
    foreach ($all_students as &$row) {
        $list = $enrollment_map[$row['id']] ?? [];
        foreach ($list as &$en) {
            $en['in_this_class'] = ((int) $en['subject_id'] === $subject_id);
        }
        unset($en);
        $row['enrollments'] = $list;
    }
    unset($row);

    jsonResponse([
        'success' => true,
        'students' => $all_students,
        'enrolled' => $enrolled_ids,
        'class_year_level' => (string) ($clsRow['year_level'] ?? ''),
    ]);
}

if ($action === 'save_enrollments') {
    $subject_id = (int) ($_POST['subject_id'] ?? 0);
    require_subject_access($subject_id);

    $student_ids = isset($_POST['student_ids']) && is_array($_POST['student_ids']) ? $_POST['student_ids'] : [];

    // Validate year-level eligibility before mutating enrollments
    foreach ($student_ids as $sid) {
        $sid = (int) $sid;
        if ($sid > 0) {
            $check = student_eligible_for_subject($sid, $subject_id);
            if (!$check['eligible']) {
                jsonResponse(['success' => false, 'message' => $check['message']]);
            }
        }
    }

    mysqli_begin_transaction($conn);
    try {
        db_execute('DELETE FROM enrollments WHERE subject_id = ?', 'i', $subject_id);
        foreach ($student_ids as $sid) {
            $sid = (int) $sid;
            if ($sid > 0) {
                $validStu = db_fetch_one('SELECT id FROM users WHERE id = ? AND role = \'student\' LIMIT 1', 'i', $sid);
                if ($validStu) {
                    enroll_student_in_subject($sid, $subject_id);
                }
            }
        }
        $class = db_fetch_one('SELECT section_id FROM subjects WHERE id=?', 'i', $subject_id);
        if (!empty($class['section_id'])) {
            sync_class_section_enrollments($subject_id, (int) $class['section_id'], false);
        }
        mysqli_commit($conn);
        jsonResponse(['success' => true, 'message' => 'Class list updated. Students assigned to the class section remain enrolled automatically.']);
    } catch (Exception $e) {
        mysqli_rollback($conn);
        jsonResponse(['success' => false, 'message' => 'Could not save enrollments.']);
    }
}

if ($action === 'enroll_student') {
    $subject_id = (int) ($_POST['subject_id'] ?? 0);
    $student_id = (int) ($_POST['student_id'] ?? 0);
    require_subject_access($subject_id);

    $stu = db_fetch_one('SELECT id, full_name FROM users WHERE id = ? AND role = \'student\' LIMIT 1', 'i', $student_id);
    if (!$stu) {
        jsonResponse(['success' => false, 'message' => 'Student not found.']);
    }
    $check = student_eligible_for_subject($student_id, $subject_id);
    if (!$check['eligible']) {
        jsonResponse(['success' => false, 'message' => $check['message']]);
    }
    if (student_enrolled_in_subject($student_id, $subject_id)) {
        jsonResponse(['success' => false, 'message' => $stu['full_name'] . ' is already in this class.']);
    }
    if (enroll_student_in_subject($student_id, $subject_id)) {
        jsonResponse(['success' => true, 'message' => $stu['full_name'] . ' has been added to this class.']);
    }
    jsonResponse(['success' => false, 'message' => 'Could not enroll student.']);
}

if ($action === 'register_and_enroll') {
    require_admin();
    $subject_id = (int) ($_POST['subject_id'] ?? 0);
    require_subject_access($subject_id);

    $first_name = clean($_POST['first_name'] ?? '');
    $last_name  = clean($_POST['last_name'] ?? '');
    $full_name  = trim($first_name . ' ' . $last_name);
    $email      = clean($_POST['email'] ?? '');
    $username   = clean($_POST['username'] ?? '');
    $password   = $_POST['password'] ?? '';
    $student_number = clean($_POST['student_number'] ?? '');
    $section    = clean($_POST['section'] ?? '');

    if (!$full_name || !$email || !$username || !$password) {
        jsonResponse(['success' => false, 'message' => 'Name, email, username, and password are required.']);
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        jsonResponse(['success' => false, 'message' => 'Please enter a valid email address.']);
    }
    if (preg_match('/\s/', $username)) {
        jsonResponse(['success' => false, 'message' => 'Username cannot contain spaces.']);
    }
    if (strlen($password) < 6) {
        jsonResponse(['success' => false, 'message' => 'Password must be at least 6 characters.']);
    }

    $existing = db_fetch_one(
        'SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1',
        'ss',
        $username,
        $email
    );
    if ($existing) {
        jsonResponse(['success' => false, 'message' => 'Username or email already exists. Use the Existing Student tab to enroll them.']);
    }

    $sn = $student_number !== '' ? $student_number : null;
    if ($sn !== null) {
        $sn_existing = db_fetch_one('SELECT id FROM users WHERE student_number = ? LIMIT 1', 's', $sn);
        if ($sn_existing) {
            jsonResponse(['success' => false, 'message' => 'Student Number is already assigned to another student.']);
        }
    }
    $sec = $section !== '' ? $section : null;
    $classSec = db_fetch_one(
        'SELECT s.section_id, sec.section_code FROM subjects s LEFT JOIN sections sec ON sec.id = s.section_id WHERE s.id = ? LIMIT 1',
        'i',
        $subject_id
    );
    $section_id = !empty($classSec['section_id']) ? (int) $classSec['section_id'] : null;
    if ($sec === null && !empty($classSec['section_code'])) {
        $sec = $classSec['section_code'];
    }
    if ($sn === null) {
        $sn = generate_student_number($section_id);
    }
    $hashed = password_hash($password, PASSWORD_DEFAULT);
    $teacher_id = null;
    if (is_teacher()) {
        $teacher_id = $uid;
    }

    if ($teacher_id !== null) {
        $res = db_execute(
            'INSERT INTO users (full_name, student_number, section, section_id, email, username, password, role, teacher_id) VALUES (?, ?, ?, ?, ?, ?, ?, \'student\', ?)',
            'sssisssi',
            $full_name,
            $sn,
            $sec,
            $section_id,
            $email,
            $username,
            $hashed,
            $teacher_id
        );
    } else {
        $res = db_execute(
            'INSERT INTO users (full_name, student_number, section, section_id, email, username, password, role, teacher_id) VALUES (?, ?, ?, ?, ?, ?, ?, \'student\', NULL)',
            'sssisss',
            $full_name,
            $sn,
            $sec,
            $section_id,
            $email,
            $username,
            $hashed
        );
    }

    $new_id = (int) ($res['insert_id'] ?? 0);
    if ($new_id <= 0) {
        jsonResponse(['success' => false, 'message' => 'Could not create student account.']);
    }

    enroll_student_in_subject($new_id, $subject_id);
    if ($section_id) {
        sync_student_section_enrollments($new_id, $section_id);
    }
    jsonResponse(['success' => true, 'message' => $full_name . ' registered and added to this class.']);
}

if ($action === 'import_students_csv') {
    $subject_id = (int) ($_POST['subject_id'] ?? 0);
    require_subject_access($subject_id);
    require_once __DIR__ . '/../includes/student_csv_import.php';

    $file = $_FILES['csv_file'] ?? [];
    $result = import_students_from_csv($file, [
        'mode'             => 'subject_class',
        'subject_id'       => $subject_id,
        'teacher_id'       => is_teacher() ? $uid : null,
        'allow_create_new' => is_admin(),
        'default_password' => '123456',
    ]);
    jsonResponse($result);
}

jsonResponse(['success' => false, 'message' => 'Invalid action.']);
