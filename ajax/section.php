<?php
require_once __DIR__ . '/../includes/config.php';
require_admin();

$action = $_POST['action'] ?? '';

if ($action === 'save') {
    $id = (int) ($_POST['id'] ?? 0);
    $code = strtoupper(clean($_POST['section_code'] ?? ''));
    $program = clean($_POST['program'] ?? '');
    $year_level = clean($_POST['year_level'] ?? '');
    $school_year = clean($_POST['school_year'] ?? '');
    $adviser_id = (int) ($_POST['adviser_id'] ?? 0);
    if ($code === '' || $program === '' || $year_level === '' || $school_year === '') {
        jsonResponse(['success' => false, 'message' => 'Program, year level, section code, and school year are required.']);
    }
    if ($adviser_id > 0 && !db_fetch_one('SELECT id FROM users WHERE id=? AND role=\'teacher\'', 'i', $adviser_id)) {
        jsonResponse(['success' => false, 'message' => 'Selected adviser is not valid.']);
    }
    $conflict = db_fetch_one(
        'SELECT id FROM sections WHERE COALESCE(program,\'\')=? AND COALESCE(year_level,\'\')=? AND section_code=? AND school_year=? AND id<>? LIMIT 1',
        'ssssi', $program, $year_level, $code, $school_year, $id
    );
    if ($conflict) {
        jsonResponse(['success' => false, 'message' => 'That section already exists for this school year.']);
    }
    $adviser = $adviser_id > 0 ? $adviser_id : null;
    if ($id > 0) {
        $existing = db_fetch_one('SELECT id, school_year FROM sections WHERE id=?', 'i', $id);
        if (!$existing) {
            jsonResponse(['success' => false, 'message' => 'Section not found.']);
        }
        db_execute(
            'UPDATE sections SET section_code=?,program=?,year_level=?,school_year=?,adviser_id=? WHERE id=?',
            'ssssii', $code, $program, $year_level, $school_year, $adviser, $id
        );
        db_execute('UPDATE subjects SET school_year=? WHERE section_id=?', 'si', $school_year, $id);
        db_execute('UPDATE users SET section=? WHERE section_id=? AND role=\'student\'', 'si', $code, $id);
        if ((string) ($existing['school_year'] ?? '') !== $school_year) {
            $students = db_fetch_all('SELECT id FROM users WHERE role=\'student\' AND section_id=?', 'i', $id);
            foreach ($students as $student) {
                sync_student_section_enrollments((int) $student['id'], $id);
            }
        }
    } else {
        $r = db_execute(
            'INSERT INTO sections (section_code,program,year_level,school_year,adviser_id) VALUES (?,?,?,?,?)',
            'ssssi', $code, $program, $year_level, $school_year, $adviser
        );
        $id = (int) ($r['insert_id'] ?? 0);
    }
    jsonResponse(['success' => true, 'message' => 'Section saved.', 'section_id' => $id]);
}

if ($action === 'toggle') {
    $id = (int) ($_POST['id'] ?? 0);
    $section = db_fetch_one('SELECT is_active FROM sections WHERE id=?', 'i', $id);
    if (!$section) jsonResponse(['success' => false, 'message' => 'Section not found.']);
    db_execute('UPDATE sections SET is_active=? WHERE id=?', 'ii', empty($section['is_active']) ? 1 : 0, $id);
    jsonResponse(['success' => true, 'message' => 'Section status updated.']);
}

jsonResponse(['success' => false, 'message' => 'Invalid action.']);

