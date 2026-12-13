<?php
// ajax/admin_subject.php — Registrar: create subjects and assign instructors
require_once __DIR__ . '/../includes/config.php';
require_admin();

$action = $_POST['action'] ?? $_GET['action'] ?? '';

if ($action === 'save_subject') {
    $id = (int) ($_POST['id'] ?? 0);
    $subject_code = clean($_POST['subject_code'] ?? '');
    $subject_name = clean($_POST['subject_name'] ?? '');
    $semester = clean($_POST['semester'] ?? '');
    $school_year = clean($_POST['school_year'] ?? '');
    $teacher_id = (int) ($_POST['teacher_id'] ?? 0);
    $section_id = (int) ($_POST['section_id'] ?? 0);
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

    $valid_semesters = ['1st Semester', '2nd Semester', 'Summer'];
    if (!$subject_code || !$subject_name || !$school_year || !in_array($semester, $valid_semesters, true)) {
        jsonResponse(['success' => false, 'message' => 'Please complete all subject fields.']);
    }
    if ($teacher_id <= 0) {
        jsonResponse(['success' => false, 'message' => 'Please assign an instructor to this subject.']);
    }
    $section = $section_id > 0 ? db_fetch_one('SELECT id, school_year FROM sections WHERE id=? AND is_active=1', 'i', $section_id) : null;
    if (!$section) {
        jsonResponse(['success' => false, 'message' => 'Please select an active section.']);
    }
    if ($section['school_year'] !== $school_year) {
        jsonResponse(['success' => false, 'message' => 'Class school year must match the selected section school year.']);
    }

    $teacher = db_fetch_one('SELECT id FROM users WHERE id = ? AND role = \'teacher\' LIMIT 1', 'i', $teacher_id);
    if (!$teacher) {
        jsonResponse(['success' => false, 'message' => 'Selected instructor is not valid.']);
    }

    $maxSubjectsPerTerm = 3;
    $teacherLoadRow = db_fetch_one(
        'SELECT COUNT(*) AS c FROM subjects WHERE teacher_id = ? AND semester = ? AND school_year = ? AND id != ?',
        'issi',
        $teacher_id,
        $semester,
        $school_year,
        $id
    );
    if ((int) ($teacherLoadRow['c'] ?? 0) >= $maxSubjectsPerTerm) {
        jsonResponse([
            'success' => false,
            'message' => "This instructor already has {$maxSubjectsPerTerm} assigned subjects for {$semester} ({$school_year}). Maximum load is {$maxSubjectsPerTerm} subjects per instructor."
        ]);
    }

    $dup_offering = db_fetch_one(
        'SELECT id FROM subjects WHERE subject_code = ? AND section_id = ? AND semester = ? AND school_year = ? AND id != ? LIMIT 1',
        'sissi',
        $subject_code,
        $section_id,
        $semester,
        $school_year,
        $id
    );
    if ($dup_offering) {
        jsonResponse(['success' => false, 'message' => 'A class offering for this subject, section, semester, and school year already exists.']);
    }

    $catalog = db_fetch_one('SELECT id FROM subject_catalog WHERE subject_code=? LIMIT 1', 's', $subject_code);
    if ($catalog) {
        $catalog_id = (int) $catalog['id'];
        db_execute('UPDATE subject_catalog SET subject_name=? WHERE id=?', 'si', $subject_name, $catalog_id);
    } else {
        $catalog_insert = db_execute(
            'INSERT INTO subject_catalog (subject_code,subject_name) VALUES (?,?)',
            'ss', $subject_code, $subject_name
        );
        $catalog_id = (int) ($catalog_insert['insert_id'] ?? 0);
    }

    $old_section_id = 0;
    if ($id > 0) {
        $existing_class = db_fetch_one('SELECT id, section_id FROM subjects WHERE id = ? LIMIT 1', 'i', $id);
        if (!$existing_class) {
            jsonResponse(['success' => false, 'message' => 'Class offering not found.']);
        }
        $old_section_id = (int) ($existing_class['section_id'] ?? 0);
        db_execute(
            'UPDATE subjects SET catalog_subject_id=?, subject_code=?, subject_name=?, semester=?, school_year=?, teacher_id=?, section_id=?, quiz_score_policy=?, grade_scale=?, quiz_category_weight=?, assignment_category_weight=? WHERE id=?',
            'issssiissddi',
            $catalog_id,
            $subject_code,
            $subject_name,
            $semester,
            $school_year,
            $teacher_id,
            $section_id,
            $quiz_policy,
            $grade_scale,
            $quiz_cat,
            $assign_cat,
            $id
        );
        // Keep quizzes attached to this class aligned with the assigned instructor
        db_execute('UPDATE quizzes SET teacher_id = ? WHERE subject_id = ?', 'ii', $teacher_id, $id);
        $saved_id = $id;
    } else {
        $ins = db_execute(
            'INSERT INTO subjects (catalog_subject_id, subject_code, subject_name, semester, school_year, teacher_id, section_id, quiz_score_policy, grade_scale, quiz_category_weight, assignment_category_weight) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            'issssiissdd',
            $catalog_id,
            $subject_code,
            $subject_name,
            $semester,
            $school_year,
            $teacher_id,
            $section_id,
            $quiz_policy,
            $grade_scale,
            $quiz_cat,
            $assign_cat
        );
        $saved_id = (int) ($ins['insert_id'] ?? 0);
    }

    if ($saved_id > 0) {
        mark_quiz_weight_explicit($saved_id);
        $prune_old_section = ($old_section_id > 0 && $old_section_id !== $section_id);
        sync_class_section_enrollments($saved_id, $section_id, $prune_old_section);
        jsonResponse(['success' => true, 'message' => 'Class offering saved. Section students were enrolled automatically.', 'subject_id' => $saved_id]);
    }
    jsonResponse(['success' => false, 'message' => 'Could not save subject.']);
}

if ($action === 'delete_subject') {
    $id = (int) ($_POST['id'] ?? 0);
    if ($id <= 0) {
        jsonResponse(['success' => false, 'message' => 'Invalid subject.']);
    }
    $res = db_execute('DELETE FROM subjects WHERE id = ?', 'i', $id);
    if ($res && $res['affected'] > 0) {
        jsonResponse(['success' => true, 'message' => 'Subject removed.']);
    }
    jsonResponse(['success' => false, 'message' => 'Subject not found or could not be deleted.']);
}

jsonResponse(['success' => false, 'message' => 'Invalid action.']);
