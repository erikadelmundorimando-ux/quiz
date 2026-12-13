<?php
require_once __DIR__ . '/../includes/config.php';

if (!is_teacher() && !is_admin()) {
    jsonResponse(['success' => false, 'message' => 'Unauthorized!']);
}

$action = $_POST['action'] ?? '';

if ($action === 'delete_student') {
    $id = (int) ($_POST['id'] ?? 0);

    if (!is_admin()) {
        jsonResponse(['success' => false, 'message' => 'Only admins can delete student accounts. Manage your own class roster from My Classes.']);
    }

    $res = db_execute('DELETE FROM users WHERE id = ? AND role = \'student\'', 'i', $id);
    if ($res && $res['affected'] > 0) {
        jsonResponse(['success' => true, 'message' => 'Student deleted successfully.']);
    }
    jsonResponse(['success' => false, 'message' => 'Student not found or already deleted.']);
}

if ($action === 'delete_teacher') {
    if (!is_admin()) {
        jsonResponse(['success' => false, 'message' => 'Unauthorized! Only admins can delete teachers.']);
    }

    $id = (int) ($_POST['id'] ?? 0);
    if ($id === (int) $_SESSION['user_id']) {
        jsonResponse(['success' => false, 'message' => 'You cannot delete your own account.']);
    }

    $owned_subjects = (int) (db_fetch_one('SELECT COUNT(*) AS c FROM subjects WHERE teacher_id = ?', 'i', $id)['c'] ?? 0);
    $owned_quizzes  = (int) (db_fetch_one('SELECT COUNT(*) AS c FROM quizzes WHERE teacher_id = ?', 'i', $id)['c'] ?? 0);
    if ($owned_subjects > 0 || $owned_quizzes > 0) {
        $parts = [];
        if ($owned_subjects > 0) {
            $parts[] = $owned_subjects . ' class' . ($owned_subjects === 1 ? '' : 'es');
        }
        if ($owned_quizzes > 0) {
            $parts[] = $owned_quizzes . ' quiz' . ($owned_quizzes === 1 ? '' : 'zes');
        }
        jsonResponse([
            'success' => false,
            'message' => 'Cannot delete this teacher because they are assigned to ' . implode(' and ', $parts) . '. Reassign or remove those first.'
        ]);
    }

    db_execute('UPDATE sections SET adviser_id = NULL WHERE adviser_id = ?', 'i', $id);
    db_execute('UPDATE users SET teacher_id = NULL WHERE teacher_id = ?', 'i', $id);

    $res = db_execute('DELETE FROM users WHERE id = ? AND role = \'teacher\'', 'i', $id);
    if ($res && $res['affected'] > 0) {
        jsonResponse(['success' => true, 'message' => 'Teacher deleted.']);
    }
    jsonResponse(['success' => false, 'message' => 'Teacher not found or already deleted.']);
}

if ($action === 'update_teacher') {
    if (!is_admin()) {
        jsonResponse(['success' => false, 'message' => 'Unauthorized! Only admins can edit teachers.']);
    }

    $id = (int) ($_POST['id'] ?? 0);
    if ($id <= 0 || !db_fetch_one('SELECT id FROM users WHERE id = ? AND role = \'teacher\' LIMIT 1', 'i', $id)) {
        jsonResponse(['success' => false, 'message' => 'Teacher not found.']);
    }
    $first_name = clean($_POST['first_name'] ?? '');
    $last_name  = clean($_POST['last_name'] ?? '');
    $full_name  = trim($first_name . ' ' . $last_name);
    $email      = clean($_POST['email'] ?? '');
    $username   = clean($_POST['username'] ?? '');
    $password   = $_POST['password'] ?? '';

    if ($full_name === '' || $email === '' || $username === '') {
        jsonResponse(['success' => false, 'message' => 'All fields except password are required!']);
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        jsonResponse(['success' => false, 'message' => 'Please enter a valid email address.']);
    }
    if (preg_match('/\s/', $username)) {
        jsonResponse(['success' => false, 'message' => 'Username cannot contain spaces.']);
    }

    $conflict = db_fetch_one(
        'SELECT id FROM users WHERE (username = ? OR email = ?) AND id != ? LIMIT 1',
        'ssi',
        $username,
        $email,
        $id
    );
    if ($conflict) {
        jsonResponse(['success' => false, 'message' => 'Username or Email is already taken by another user.']);
    }

    if ($password !== '' && strlen($password) < 6) {
        jsonResponse(['success' => false, 'message' => 'Password must be at least 6 characters.']);
    }

    if ($password !== '') {
        $hashed = password_hash($password, PASSWORD_DEFAULT);
        db_execute(
            'UPDATE users SET full_name = ?, email = ?, username = ?, password = ? WHERE id = ? AND role = \'teacher\'',
            'ssssi',
            $full_name,
            $email,
            $username,
            $hashed,
            $id
        );
    } else {
        db_execute(
            'UPDATE users SET full_name = ?, email = ?, username = ? WHERE id = ? AND role = \'teacher\'',
            'sssi',
            $full_name,
            $email,
            $username,
            $id
        );
    }
    jsonResponse(['success' => true, 'message' => 'Teacher updated.']);
}

if ($action === 'update_student') {
    if (!is_admin()) {
        jsonResponse(['success' => false, 'message' => 'Unauthorized! Only admins can edit student accounts.']);
    }
    $id = (int) ($_POST['id'] ?? 0);
    $existing_student = $id > 0 ? db_fetch_one('SELECT id, section_id FROM users WHERE id = ? AND role = \'student\' LIMIT 1', 'i', $id) : null;
    if (!$existing_student) {
        jsonResponse(['success' => false, 'message' => 'Student not found.']);
    }
    $old_section_id = (int) ($existing_student['section_id'] ?? 0);
    $first_name = clean($_POST['first_name'] ?? '');
    $last_name  = clean($_POST['last_name'] ?? '');
    $full_name  = trim($first_name . ' ' . $last_name);
    $email      = clean($_POST['email'] ?? '');
    $username   = clean($_POST['username'] ?? '');
    $password   = $_POST['password'] ?? '';
    $student_number = clean($_POST['student_number'] ?? '');
    $section    = clean($_POST['section'] ?? '');
    $section_id = (int) ($_POST['section_id'] ?? 0);
    $sn = $student_number !== '' ? $student_number : null;
    $managed_section = $section_id > 0 ? db_fetch_one('SELECT section_code FROM sections WHERE id=? AND is_active=1', 'i', $section_id) : null;
    if (is_admin() && !$managed_section) {
        jsonResponse(['success' => false, 'message' => 'Please select an active section.']);
    }
    $sec = $managed_section['section_code'] ?? ($section !== '' ? $section : null);

    if ($full_name === '' || $email === '' || $username === '') {
        jsonResponse(['success' => false, 'message' => 'First Name, Last Name, Email, and Username are required!']);
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        jsonResponse(['success' => false, 'message' => 'Please enter a valid email address.']);
    }
    if (preg_match('/\s/', $username)) {
        jsonResponse(['success' => false, 'message' => 'Username cannot contain spaces.']);
    }

    if (is_teacher() && !is_admin() && !teacher_can_access_student((int) $_SESSION['user_id'], $id)) {
        jsonResponse(['success' => false, 'message' => 'Unauthorized! You can only edit your own students.']);
    }

    $conflict = db_fetch_one(
        'SELECT id, username, email FROM users WHERE (username = ? OR email = ?) AND id != ? LIMIT 1',
        'ssi',
        $username,
        $email,
        $id
    );
    if ($conflict) {
        jsonResponse(['success' => false, 'message' => 'Username or Email is already taken by another user.']);
    }
    if ($sn !== null) {
        $sn_conflict = db_fetch_one(
            'SELECT id FROM users WHERE student_number = ? AND id != ? LIMIT 1',
            'si',
            $sn,
            $id
        );
        if ($sn_conflict) {
            jsonResponse(['success' => false, 'message' => 'Student Number is already assigned to another student.']);
        }
    }

    if ($password !== '' && strlen($password) < 6) {
        jsonResponse(['success' => false, 'message' => 'Password must be at least 6 characters.']);
    }

    if (is_admin()) {
        $has_teacher_field = array_key_exists('teacher_id', $_POST);
        $teacher_id = $has_teacher_field ? (int) $_POST['teacher_id'] : 0;
        if ($password !== '') {
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            if ($has_teacher_field) {
                if ($teacher_id > 0) {
                    db_execute(
                        'UPDATE users SET full_name=?, student_number=?, section=?, email=?, username=?, password=?, teacher_id=? WHERE id=? AND role=\'student\'',
                        'ssssssii',
                        $full_name, $sn, $sec, $email, $username, $hashed, $teacher_id, $id
                    );
                } else {
                    db_execute(
                        'UPDATE users SET full_name=?, student_number=?, section=?, email=?, username=?, password=?, teacher_id=NULL WHERE id=? AND role=\'student\'',
                        'ssssssi',
                        $full_name, $sn, $sec, $email, $username, $hashed, $id
                    );
                }
            } else {
                db_execute(
                    'UPDATE users SET full_name=?, student_number=?, section=?, email=?, username=?, password=? WHERE id=? AND role=\'student\'',
                    'ssssssi',
                    $full_name, $sn, $sec, $email, $username, $hashed, $id
                );
            }
        } else {
            if ($has_teacher_field) {
                if ($teacher_id > 0) {
                    db_execute(
                        'UPDATE users SET full_name=?, student_number=?, section=?, email=?, username=?, teacher_id=? WHERE id=? AND role=\'student\'',
                        'sssssii',
                        $full_name, $sn, $sec, $email, $username, $teacher_id, $id
                    );
                } else {
                    db_execute(
                        'UPDATE users SET full_name=?, student_number=?, section=?, email=?, username=?, teacher_id=NULL WHERE id=? AND role=\'student\'',
                        'sssssi',
                        $full_name, $sn, $sec, $email, $username, $id
                    );
                }
            } else {
                db_execute(
                    'UPDATE users SET full_name=?, student_number=?, section=?, email=?, username=? WHERE id=? AND role=\'student\'',
                    'sssssi',
                    $full_name, $sn, $sec, $email, $username, $id
                );
            }
        }
    } else {
        if ($password !== '') {
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            db_execute(
                'UPDATE users SET full_name=?, student_number=?, email=?, username=?, password=? WHERE id=? AND role=\'student\'',
                'sssssi',
                $full_name, $sn, $email, $username, $hashed, $id
            );
        } else {
            db_execute(
                'UPDATE users SET full_name=?, student_number=?, email=?, username=? WHERE id=? AND role=\'student\'',
                'ssssi',
                $full_name, $sn, $email, $username, $id
            );
        }
    }

    if (is_admin() && $section_id > 0 && $section_id !== $old_section_id) {
        assign_student_section($id, $section_id);
        jsonResponse(['success' => true, 'message' => 'Student updated successfully. Section classes were synchronized.']);
    }
    jsonResponse(['success' => true, 'message' => 'Student updated successfully.']);
}

if ($action === 'import_students_csv') {
    require_admin();
    require_once __DIR__ . '/../includes/student_csv_import.php';

    $section_id = (int) ($_POST['section_id'] ?? 0);
    $file = $_FILES['csv_file'] ?? [];
    $result = import_students_from_csv($file, [
        'mode'             => 'admin_section',
        'section_id'       => $section_id,
        'teacher_id'       => null,
        'default_password' => '123456',
    ]);
    jsonResponse($result);
}

if ($action === 'import_teachers_csv') {
    require_admin();
    require_once __DIR__ . '/../includes/student_csv_import.php';

    $file = $_FILES['csv_file'] ?? [];
    $result = import_teachers_from_csv($file, [
        'default_password' => '123456',
    ]);
    jsonResponse($result);
}

jsonResponse(['success' => false, 'message' => 'Invalid action.']);
