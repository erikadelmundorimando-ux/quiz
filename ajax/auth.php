<?php
require_once __DIR__ . '/../includes/config.php';

$action = $_GET['action'] ?? $_POST['action'] ?? 'login';

if ($action === 'logout') {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

if ($action === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '') {
        jsonResponse(['success' => false, 'message' => 'Username is required.']);
    }

    $user = db_fetch_one(
        'SELECT id, username, full_name, password, role FROM users WHERE username = ? LIMIT 1',
        's',
        $username
    );

    if ($user && password_verify($password, $user['password'])) {
        session_regenerate_id(true);
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $detectedRole = in_array($user['role'] ?? '', ['admin', 'teacher', 'student'], true) ? $user['role'] : 'student';
        $_SESSION['user_id']   = $user['id'];
        $_SESSION['username']  = $user['username'];
        $_SESSION['full_name'] = $user['full_name'];
        $_SESSION['role']      = $detectedRole;

        jsonResponse([
            'success'  => true,
            'redirect' => BASE_URL . '/' . $detectedRole . '/dashboard.php',
        ]);
    }
    jsonResponse(['success' => false, 'message' => 'Invalid username or password!']);
}

if ($action === 'register' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_admin()) {
        jsonResponse(['success' => false, 'message' => 'Unauthorized! Only administrators can register new accounts.']);
    }

    $first_name = clean($_POST['first_name'] ?? '');
    $last_name  = clean($_POST['last_name'] ?? '');
    $full_name  = trim($first_name . ' ' . $last_name);
    $email      = clean($_POST['email'] ?? '');
    $username   = clean($_POST['username'] ?? '');
    $password   = $_POST['password'] ?? '';
    $student_number = clean($_POST['student_number'] ?? '');
    $section    = clean($_POST['section'] ?? '');
    $section_id = (int) ($_POST['section_id'] ?? 0);

    if ($full_name === '' || $username === '' || $email === '') {
        jsonResponse(['success' => false, 'message' => 'Full name, username, and email are required.']);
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

    $role = 'student';
    $teacher_id = null;
    if (is_admin()) {
        $req_role = $_POST['role'] ?? 'student';
        if (in_array($req_role, ['student', 'teacher', 'admin'], true)) {
            $role = $req_role;
        }
        if ($role === 'student' && !empty($_POST['teacher_id'])) {
            $tid = (int) $_POST['teacher_id'];
            if ($tid > 0 && db_fetch_one('SELECT id FROM users WHERE id = ? AND role = \'teacher\' LIMIT 1', 'i', $tid)) {
                $teacher_id = $tid;
            }
        }
    } elseif (is_teacher()) {
        $teacher_id = (int) $_SESSION['user_id'];
        $section_id = 0;
        $section = '';
        $owned_subject_ids = [];
        $requested_subjects = $_POST['subject_ids'] ?? [];
        foreach (is_array($requested_subjects) ? $requested_subjects : [] as $subject_id) {
            $subject_id = (int) $subject_id;
            if ($subject_id > 0 && teacher_owns_subject($teacher_id, $subject_id)) {
                $owned_subject_ids[] = $subject_id;
            }
        }
        $owned_subject_ids = array_values(array_unique($owned_subject_ids));
        if (!$owned_subject_ids) {
            jsonResponse(['success' => false, 'message' => 'Choose at least one of your classes for this student. Section assignment is managed by the admin.']);
        }
    }

    $existing = db_fetch_one(
        'SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1',
        'ss',
        $username,
        $email
    );
    if ($existing) {
        jsonResponse(['success' => false, 'message' => 'Username or Email already taken!']);
    }

    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
    $sn = $student_number !== '' ? $student_number : null;
    if ($sn !== null) {
        $sn_existing = db_fetch_one(
            'SELECT id FROM users WHERE student_number = ? LIMIT 1',
            's',
            $sn
        );
        if ($sn_existing) {
            jsonResponse(['success' => false, 'message' => 'Student Number is already registered!']);
        }
    }
    if ($role === 'student' && $section_id <= 0 && $section !== '') {
        $managed = db_fetch_one('SELECT id,section_code FROM sections WHERE section_code=? AND is_active=1 ORDER BY id DESC LIMIT 1', 's', $section);
        $section_id = (int) ($managed['id'] ?? 0);
    }
    if ($role === 'student' && is_admin() && $section_id <= 0) {
        jsonResponse(['success' => false, 'message' => 'Please assign the student to a managed section.']);
    }
    $section_row = $section_id > 0 ? db_fetch_one('SELECT section_code FROM sections WHERE id=? AND is_active=1', 'i', $section_id) : null;
    if ($role === 'student' && is_admin() && !$section_row) {
        jsonResponse(['success' => false, 'message' => 'Selected section is inactive or does not exist.']);
    }
    $sec = $section_row['section_code'] ?? ($section !== '' ? $section : null);
    if ($role === 'student' && $sn === null) {
        $sn = generate_student_number($section_id > 0 ? $section_id : null);
    }

    if ($teacher_id !== null) {
        $res = db_execute(
            'INSERT INTO users (full_name, student_number, section, section_id, email, username, password, role, teacher_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            'sssissssi',
            $full_name,
            $sn,
            $sec,
            $section_id ?: null,
            $email,
            $username,
            $hashedPassword,
            $role,
            $teacher_id
        );
    } else {
        $res = db_execute(
            'INSERT INTO users (full_name, student_number, section, section_id, email, username, password, role, teacher_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NULL)',
            'sssissss',
            $full_name,
            $sn,
            $sec,
            $section_id ?: null,
            $email,
            $username,
            $hashedPassword,
            $role
        );
    }

    if (!$res || $res['insert_id'] <= 0) {
        jsonResponse(['success' => false, 'message' => 'Database error while creating account.']);
    }

    $new_user_id = (int) $res['insert_id'];

    if ($role === 'student') {
            if ($section_id > 0) {
                sync_student_section_enrollments($new_user_id, $section_id);
            }
            if (is_teacher()) {
                $tid = (int) $_SESSION['user_id'];
                foreach ($owned_subject_ids as $sid) {
                    enroll_student_in_subject($new_user_id, $sid);
                }
            } elseif (is_admin() && isset($_POST['subject_ids']) && is_array($_POST['subject_ids'])) {
            foreach ($_POST['subject_ids'] as $sid) {
                $sid = (int) $sid;
                if ($sid > 0) {
                    enroll_student_in_subject($new_user_id, $sid);
                }
            }
        }
    }

    jsonResponse(['success' => true, 'message' => 'Registration successful!', 'user_id' => $new_user_id]);
}

jsonResponse(['success' => false, 'message' => 'Invalid action.']);
