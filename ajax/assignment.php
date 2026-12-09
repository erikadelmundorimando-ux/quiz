<?php
require_once __DIR__ . '/../includes/config.php';
require_login(); // Ensure user is logged in
jsonResponse(['success' => false, 'message' => 'Assignments are disabled in this multiple-choice quiz system.'], 410);

$action = $_POST['action'] ?? $_GET['action'] ?? '';

// ============================================================
// TEACHER: Create a new assignment
// ============================================================
function save_validated_upload(array $file, string $destDir): array {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'message' => 'File upload failed. Please try again.'];
    }
    if (($file['size'] ?? 0) > 10 * 1024 * 1024) {
        return ['ok' => false, 'message' => 'File exceeds the 10 MB size limit.'];
    }
    $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    $allowed = ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'txt', 'csv', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'zip', 'rar'];
    if ($ext === '' || !in_array($ext, $allowed, true)) {
        return ['ok' => false, 'message' => 'Unsupported file type (.' . $ext . '). Allowed: PDF, Office docs, images, TXT, CSV, ZIP.'];
    }
    if (!is_dir($destDir)) {
        mkdir($destDir, 0755, true);
    }
    $safeName = time() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', basename((string) $file['name']));
    $saveTo   = rtrim($destDir, '/\\') . DIRECTORY_SEPARATOR . $safeName;
    if (!move_uploaded_file($file['tmp_name'], $saveTo)) {
        return ['ok' => false, 'message' => 'Could not save uploaded file.'];
    }
    return ['ok' => true, 'filename' => $safeName];
}

if ($action === 'create') {
    require_teacher();

    $title             = clean($_POST['title']             ?? '');
    $description       = clean($_POST['description']       ?? '');
    $due_date          = clean($_POST['due_date']           ?? '');
    $max_score         = max(1, intval($_POST['max_score']  ?? 100));
    $subject_id        = intval($_POST['subject_id']        ?? 0);
    $uid               = $_SESSION['user_id'];

    if (!$title) {
        jsonResponse(['success' => false, 'message' => 'Title is required.']);
    }

    if ($subject_id <= 0 || !teacher_owns_subject($uid, $subject_id)) {
        jsonResponse(['success' => false, 'message' => 'Please select a valid subject.']);
    }

    $due_date = $due_date ? "'$due_date'" : "NULL";
    $subject_id_val = $subject_id;

    // Handle file attachment
    $attachment_path = "NULL";
    if (!empty($_FILES['attachment']['name'])) {
        $up = save_validated_upload($_FILES['attachment'], __DIR__ . '/../uploads/assignments');
        if (!$up['ok']) {
            jsonResponse(['success' => false, 'message' => $up['message']]);
        }
        $safeName = mysqli_real_escape_string($conn, $up['filename']);
        $attachment_path = "'$safeName'";
    }

    $query = "INSERT INTO assignments (teacher_id, subject_id, title, description, attachment_path, due_date, max_score) 
              VALUES ($uid, $subject_id_val, '$title', '$description', $attachment_path, $due_date, $max_score)";
    
    if (mysqli_query($conn, $query)) {
        jsonResponse(['success' => true, 'message' => 'Assignment created!', 'id' => mysqli_insert_id($conn)]);
    } else {
        jsonResponse(['success' => false, 'message' => 'Error: ' . mysqli_error($conn)]);
    }
}

// ============================================================
// TEACHER: Update assignment
// ============================================================
if ($action === 'update') {
    require_teacher();

    $id                = intval($_POST['id']                ?? 0);
    $title             = clean($_POST['title']              ?? '');
    $description       = clean($_POST['description']        ?? '');
    $due_date          = clean($_POST['due_date']           ?? '');
    $max_score         = max(1, intval($_POST['max_score']  ?? 100));
    $subject_id        = intval($_POST['subject_id']        ?? 0);
    $remove_file       = ($_POST['remove_file'] ?? '0') === '1';
    $uid               = $_SESSION['user_id'];

    if (!$title) {
        jsonResponse(['success' => false, 'message' => 'Title is required.']);
    }
    if ($subject_id <= 0 || !teacher_owns_subject($uid, $subject_id)) {
        jsonResponse(['success' => false, 'message' => 'Please select a valid subject.']);
    }

    // Get current attachment
    $curQuery = "SELECT attachment_path FROM assignments WHERE id = $id AND teacher_id = $uid";
    $curRes = mysqli_query($conn, $curQuery);
    $row = mysqli_fetch_assoc($curRes);
    
    if (!$row) jsonResponse(['success' => false, 'message' => 'Not found.']);
    
    $attachment_path = $row['attachment_path'];

    // Handle file replacement
    if (!empty($_FILES['attachment']['name'])) {
        $up = save_validated_upload($_FILES['attachment'], __DIR__ . '/../uploads/assignments');
        if (!$up['ok']) {
            jsonResponse(['success' => false, 'message' => $up['message']]);
        }
        $attachment_path = mysqli_real_escape_string($conn, $up['filename']);
    } elseif ($remove_file) {
        $attachment_path = null;
    }

    $final_path = $attachment_path ? "'$attachment_path'" : "NULL";
    $final_due  = $due_date ? "'$due_date'" : "NULL";

    $updateQuery = "UPDATE assignments 
                    SET title = '$title', description = '$description', 
                        subject_id = $subject_id,
                        attachment_path = $final_path, due_date = $final_due, max_score = $max_score 
                    WHERE id = $id AND teacher_id = $uid";
    
    if (mysqli_query($conn, $updateQuery)) {
        jsonResponse(['success' => true, 'message' => 'Assignment updated!']);
    } else {
        jsonResponse(['success' => false, 'message' => 'Error: ' . mysqli_error($conn)]);
    }
}

// ============================================================
// TEACHER: Delete assignment
// ============================================================
if ($action === 'delete') {
    require_teacher();
    $id = intval($_POST['id'] ?? 0);
    $uid = $_SESSION['user_id'];

    $deleteQuery = "DELETE FROM assignments WHERE id = $id AND teacher_id = $uid";
    if (mysqli_query($conn, $deleteQuery) && mysqli_affected_rows($conn) > 0) {
        jsonResponse(['success' => true]);
    } else {
        jsonResponse(['success' => false, 'message' => 'Permission denied.']);
    }
}

// ============================================================
// TEACHER: View submissions
// ============================================================
if ($action === 'submissions') {
    require_teacher();
    $id = intval($_GET['id'] ?? 0);
    $uid = $_SESSION['user_id'];

    $check = mysqli_query($conn, "
        SELECT a.max_score, a.subject_id, sub.subject_code, sub.subject_name
        FROM assignments a
        JOIN subjects sub ON sub.id = a.subject_id
        WHERE a.id = $id AND a.teacher_id = $uid AND sub.teacher_id = $uid
    ");
    $a = mysqli_fetch_assoc($check);
    if (!$a) {
        jsonResponse(['success' => false, 'message' => 'Assignment not found, or it is linked to a class you do not teach. Edit the assignment and select your subject.']);
    }

    $max = $a['max_score'];
    $subject_id = (int) $a['subject_id'];
    $rows = [];
    $res = mysqli_query($conn, "
        SELECT u.id AS student_id, u.full_name AS student_name, s.id AS submission_id,
               s.score, s.remarks, s.submitted_at, s.answer_text, s.file_path, s.answer_link, $max AS max_score
        FROM users u
        JOIN enrollments e ON e.student_id = u.id AND e.subject_id = $subject_id
        LEFT JOIN assignment_submissions s ON s.assignment_id = $id AND s.student_id = u.id
        WHERE u.role = 'student'
        ORDER BY u.full_name ASC
    ");
    
    while ($row = mysqli_fetch_assoc($res)) {
        $rows[] = $row;
    }
    jsonResponse([
        'success' => true,
        'submissions' => $rows,
        'subject_code' => $a['subject_code'],
        'subject_name' => $a['subject_name'],
    ]);
}

// ============================================================
// TEACHER: Grade submission
// ============================================================
if ($action === 'grade') {
    require_teacher();
    $sub_id  = intval($_POST['submission_id'] ?? 0);
    $score   = intval($_POST['score']         ?? 0);
    $remarks = clean($_POST['remarks']        ?? '');
    $uid     = $_SESSION['user_id'];

    $chk = mysqli_query($conn, "
        SELECT s.id, a.max_score FROM assignment_submissions s
        JOIN assignments a ON a.id = s.assignment_id
        WHERE s.id = $sub_id AND a.teacher_id = $uid
        LIMIT 1
    ");
    $sub = mysqli_fetch_assoc($chk);
    if (!$sub) {
        jsonResponse(['success' => false, 'message' => 'Submission not found or permission denied.']);
    }
    if ($score < 0 || $score > (int) $sub['max_score']) {
        jsonResponse(['success' => false, 'message' => 'Score must be between 0 and ' . $sub['max_score'] . '.']);
    }

    $query = "UPDATE assignment_submissions SET score = $score, remarks = '$remarks' WHERE id = $sub_id";
    if (mysqli_query($conn, $query)) {
        jsonResponse(['success' => true, 'message' => 'Grade saved successfully.']);
    } else {
        jsonResponse(['success' => false, 'message' => 'Failed to grade.']);
    }
}

// ============================================================
// STUDENT: Submit assignment
// ============================================================
if ($action === 'submit') {
    require_student();
    $assignment_id = intval($_POST['assignment_id'] ?? 0);
    $answer_text   = clean($_POST['answer_text']   ?? '');
    $answer_link   = clean($_POST['answer_link']   ?? '');
    $uid           = $_SESSION['user_id'];

    $a_chk = mysqli_query($conn, "
        SELECT a.id, a.subject_id FROM assignments a
        JOIN enrollments e ON e.subject_id = a.subject_id AND e.student_id = $uid
        WHERE a.id = $assignment_id AND a.is_active = 1
        LIMIT 1
    ");
    if (!mysqli_fetch_assoc($a_chk)) {
        jsonResponse(['success' => false, 'message' => 'Assignment not found or you are not enrolled in this subject.']);
    }

    // Check if already submitted
    $check = mysqli_query($conn, "SELECT id FROM assignment_submissions WHERE assignment_id = $assignment_id AND student_id = $uid");
    if (mysqli_num_rows($check) > 0) {
        jsonResponse(['success' => false, 'message' => 'Already submitted.']);
    }

    if (!$answer_text && !$answer_link && empty($_FILES['student_file']['name'])) {
        jsonResponse(['success' => false, 'message' => 'Please provide an answer (text, file, or link).']);
    }

    if ($answer_link !== '' && !preg_match('#^https?://#i', $answer_link)) {
        jsonResponse(['success' => false, 'message' => 'Submitted link must start with http:// or https://.']);
    }

    // Handle student file upload
    $file_path = "NULL";
    if (!empty($_FILES['student_file']['name'])) {
        $up = save_validated_upload($_FILES['student_file'], __DIR__ . '/../uploads/submissions');
        if (!$up['ok']) {
            jsonResponse(['success' => false, 'message' => $up['message']]);
        }
        $safeName = mysqli_real_escape_string($conn, $up['filename']);
        $file_path = "'$safeName'";
    }

    $query = "INSERT INTO assignment_submissions (assignment_id, student_id, answer_text, file_path, answer_link)
              VALUES ($assignment_id, $uid, '$answer_text', $file_path, '$answer_link')";
    
    if (mysqli_query($conn, $query)) {
        jsonResponse(['success' => true, 'message' => 'Submitted successfully!']);
    } else {
        jsonResponse(['success' => false, 'message' => 'Error: ' . mysqli_error($conn)]);
    }
}

if ($action === 'toggle_active') {
    require_teacher();
    $id = (int) ($_POST['id'] ?? 0);
    $active = (int) ($_POST['is_active'] ?? 0) === 1 ? 1 : 0;
    $uid = (int) $_SESSION['user_id'];
    $res = db_execute(
        'UPDATE assignments SET is_active = ? WHERE id = ? AND teacher_id = ?',
        'iii',
        $active,
        $id,
        $uid
    );
    if ($res && $res['affected'] > 0) {
        jsonResponse(['success' => true, 'message' => $active ? 'Assignment is now visible.' : 'Assignment hidden from students.']);
    }
    jsonResponse(['success' => false, 'message' => 'Assignment not found or permission denied.']);
}

jsonResponse(['success' => false, 'message' => 'Invalid action.']);
