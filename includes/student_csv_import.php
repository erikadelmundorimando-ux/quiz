<?php
// includes/student_csv_import.php
// Shared, edge-case-hardened CSV student importer for Admin (by Section) and Class List (by Subject).

function csv_clean_cell($val): string {
    $s = (string) $val;
    // Strip UTF-8 BOM, non-breaking spaces, and zero-width spaces
    $s = preg_replace('/^\xEF\xBB\xBF/', '', $s);
    $s = str_replace(["\xC2\xA0", "\xE2\x80\x8B", "\xE2\x80\x8C", "\xE2\x80\x8D", "\xEF\xBB\xBF"], ' ', $s);
    $s = preg_replace('/\s+/u', ' ', trim($s));
    return (string) $s;
}

function csv_has_formula_prefix(string $val): bool {
    return $val !== '' && in_array($val[0], ['=', '+', '-', '@'], true);
}

function csv_detect_delimiter(string $line): string {
    $line = preg_replace('/^\xEF\xBB\xBF/', '', $line);
    $counts = [
        ','  => substr_count($line, ','),
        ';'  => substr_count($line, ';'),
        "\t" => substr_count($line, "\t"),
    ];
    arsort($counts);
    $top = array_key_first($counts);
    return ($counts[$top] > 0) ? $top : ',';
}

function csv_map_headers(array $row): ?array {
    $aliases = [
        'first_name'     => ['first_name', 'firstname', 'first name', 'fname', 'given_name', 'given name'],
        'last_name'      => ['last_name', 'lastname', 'last name', 'lname', 'surname', 'family_name', 'family name'],
        'student_number' => ['student_number', 'student number', 'student_id', 'student id', 'id_number', 'id number', 'id#', 'student_no', 'student no'],
        'email'          => ['email', 'email_address', 'email address', 'e-mail'],
        'username'       => ['username', 'user_name', 'user name', 'user'],
        'password'       => ['password', 'pass', 'initial_password', 'initial password'],
        'year_level'     => ['year_level', 'year level', 'year', 'yr', 'yr_level', 'level'],
        'section'        => ['section', 'section_code', 'section code', 'block', 'class_section'],
    ];

    $map = [];
    foreach ($row as $idx => $cell) {
        $norm = strtolower(csv_clean_cell($cell));
        foreach ($aliases as $field => $names) {
            if (in_array($norm, $names, true) && !isset($map[$field])) {
                $map[$field] = $idx;
                break;
            }
        }
    }

    // Treat as a header row if at least 3 known columns match
    return count($map) >= 3 ? $map : null;
}

function import_students_from_csv(array $file, array $options): array {
    $mode            = $options['mode'] ?? 'admin_section'; // 'admin_section' | 'subject_class'
    $section_id      = (int) ($options['section_id'] ?? 0);
    $subject_id      = (int) ($options['subject_id'] ?? 0);
    $teacher_id      = isset($options['teacher_id']) && $options['teacher_id'] !== null ? (int) $options['teacher_id'] : null;
    $allowCreateNew  = array_key_exists('allow_create_new', $options) ? (bool) $options['allow_create_new'] : true;
    $defaultPassword = (string) ($options['default_password'] ?? '123456');
    $maxRows         = 300;
    $maxBytes        = 2 * 1024 * 1024; // 2 MB

    // 1. Upload & file validation
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['success' => false, 'message' => 'Please select a valid CSV file to upload.'];
    }
    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0) {
        return ['success' => false, 'message' => 'The uploaded CSV file is empty.'];
    }
    if ($size > $maxBytes) {
        return ['success' => false, 'message' => 'CSV file exceeds the 2 MB size limit.'];
    }
    $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($ext, ['csv', 'txt'], true)) {
        return ['success' => false, 'message' => 'Invalid file type (.' . $ext . '). Please upload a .csv file.'];
    }

    $raw = @file_get_contents($file['tmp_name']);
    if ($raw === false || trim($raw) === '') {
        return ['success' => false, 'message' => 'Could not read the uploaded CSV file.'];
    }

    // 2. Reject binary / .xlsx files renamed to .csv
    if (substr($raw, 0, 4) === "PK\x03\x04" || strpos($raw, "\0") !== false) {
        return [
            'success' => false,
            'message' => 'This looks like an Excel (.xlsx) or binary file. Please use Save As -> CSV (Comma delimited) first.'
        ];
    }

    // 3. Normalize encoding (Windows-1252 / Latin-1 -> UTF-8 for accented names like Ñ)
    if (function_exists('mb_check_encoding') && !mb_check_encoding($raw, 'UTF-8')) {
        $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
    }
    // Strip leading UTF-8 BOM and normalize line endings
    $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
    $raw = str_replace(["\r\n", "\r"], "\n", $raw);

    // 4. Validate target section / subject before processing rows
    $section_code = null;
    $activeSectionsByCode = [];
    $activeSectionsByYearCode = [];
    $ambiguousSectionCodes = [];
    $normYear = static function (string $y): string {
        $t = strtolower(trim($y));
        if ($t === '1' || $t === '1st' || $t === '1st year' || $t === 'first year') return '1st year';
        if ($t === '2' || $t === '2nd' || $t === '2nd year' || $t === 'second year') return '2nd year';
        if ($t === '3' || $t === '3rd' || $t === '3rd year' || $t === 'third year') return '3rd year';
        if ($t === '4' || $t === '4th' || $t === '4th year' || $t === 'fourth year') return '4th year';
        return $t;
    };
    foreach (db_fetch_all('SELECT id, section_code, year_level FROM sections WHERE is_active = 1 ORDER BY id DESC') as $asRow) {
        $key = strtolower(trim((string) $asRow['section_code']));
        $yrKey = $normYear((string) ($asRow['year_level'] ?? ''));
        if ($key === '') continue;
        $rec = ['id' => (int) $asRow['id'], 'code' => $asRow['section_code'], 'year_level' => (string) ($asRow['year_level'] ?? ''), 'year_norm' => $yrKey];
        if (isset($activeSectionsByCode[$key])) {
            $ambiguousSectionCodes[$key] = true;
        } else {
            $activeSectionsByCode[$key] = $rec;
        }
        if ($yrKey !== '' && !isset($activeSectionsByYearCode[$yrKey . '|' . $key])) {
            $activeSectionsByYearCode[$yrKey . '|' . $key] = $rec;
        }
    }
    if ($mode === 'admin_section') {
        if ($section_id > 0) {
            $secRow = db_fetch_one('SELECT id, section_code FROM sections WHERE id = ? AND is_active = 1 LIMIT 1', 'i', $section_id);
            if (!$secRow) {
                return ['success' => false, 'message' => 'Selected default college section is inactive or does not exist.'];
            }
            $section_code = $secRow['section_code'];
        }
    } elseif ($mode === 'subject_class') {
        if ($subject_id <= 0) {
            return ['success' => false, 'message' => 'Invalid target subject.'];
        }
        $classSec = db_fetch_one(
            'SELECT s.section_id, sec.section_code FROM subjects s LEFT JOIN sections sec ON sec.id = s.section_id WHERE s.id = ? LIMIT 1',
            'i',
            $subject_id
        );
        if (!$classSec) {
            return ['success' => false, 'message' => 'Target class offering not found.'];
        }
        $section_id = !empty($classSec['section_id']) ? (int) $classSec['section_id'] : 0;
        $section_code = !empty($classSec['section_code']) ? $classSec['section_code'] : null;
    }

    // 5. Detect delimiter from first non-empty line & parse via fgetcsv
    $firstLine = '';
    foreach (explode("\n", $raw) as $ln) {
        if (trim($ln) !== '') {
            $firstLine = $ln;
            break;
        }
    }
    if ($firstLine === '') {
        return ['success' => false, 'message' => 'The uploaded CSV file contains no data rows.'];
    }
    $delimiter = csv_detect_delimiter($firstLine);

    $stream = fopen('php://temp', 'r+');
    fwrite($stream, $raw);
    rewind($stream);

    $rows = [];
    $lineNo = 0;
    while (($parsed = fgetcsv($stream, 0, $delimiter)) !== false) {
        $lineNo++;
        // Skip completely blank lines
        $nonEmpty = false;
        foreach ($parsed as $cell) {
            if (csv_clean_cell($cell) !== '') {
                $nonEmpty = true;
                break;
            }
        }
        if (!$nonEmpty) {
            continue;
        }
        $rows[] = ['line' => $lineNo, 'cells' => $parsed];
        if (count($rows) > $maxRows + 1) {
            fclose($stream);
            return ['success' => false, 'message' => "Too many rows. Maximum {$maxRows} students per CSV import."];
        }
    }
    fclose($stream);

    if (count($rows) === 0) {
        return ['success' => false, 'message' => 'No valid rows found in CSV file.'];
    }

    // 6. Header detection (or default positional layout)
    $rawHeaderCells = array_map(fn($c) => strtolower(trim(preg_replace('/\s+/', '_', csv_clean_cell($c)))), $rows[0]['cells']);
    $headerMap = csv_map_headers($rows[0]['cells']);
    if ($headerMap !== null) {
        array_shift($rows);
        // Guard: reject Teacher/Staff CSVs uploaded to Student Import
        $teacherOnlyCols = ['teacher_id', 'faculty_id', 'employee_id', 'department'];
        foreach ($teacherOnlyCols as $tc) {
            if (in_array($tc, $rawHeaderCells, true)) {
                return ['success' => false, 'message' => 'Wrong CSV file: this looks like a Teacher CSV. Please upload a Student CSV instead.'];
            }
        }
        $hasStudentCol = isset($headerMap['section']) || isset($headerMap['year_level']) || isset($headerMap['student_number']);
        if (!$hasStudentCol) {
            return ['success' => false, 'message' => 'Wrong CSV format: a Student CSV must include at least a "section", "year_level", or "student_number" column. (Do not upload a Teacher CSV here.)'];
        }
        $roleColIdx = array_search('role', $rawHeaderCells, true);
        if ($roleColIdx !== false) {
            foreach ($rows as $rCheck) {
                $rv = strtolower(csv_clean_cell($rCheck['cells'][$roleColIdx] ?? ''));
                if ($rv !== '' && $rv !== 'student') {
                    return ['success' => false, 'message' => "Wrong CSV file: found role '{$rv}'. Only student records can be imported here."];
                }
            }
        }
    } else {
        return ['success' => false, 'message' => 'Invalid CSV: missing header row. Use the Student CSV template (first_name, last_name, student_number, year_level, section, email, username, password).'];
    }

    if ($mode === 'admin_section' && $section_id <= 0 && !isset($headerMap['section'])) {
        return ['success' => false, 'message' => 'Please select a default college section or include a "section" column in your CSV.'];
    }

    if (count($rows) === 0) {
        return ['success' => false, 'message' => 'CSV contains only a header row and no student records.'];
    }

    // Hash the default password once for high performance across large batches
    $defaultPasswordHash = password_hash($defaultPassword, PASSWORD_DEFAULT);

    $imported = 0;
    $enrolledExisting = 0;
    $alreadyEnrolled = 0;
    $defaultPwCount = 0;
    $skippedAll = [];
    $seenUsernames = [];
    $seenEmails = [];
    $seenStudentNumbers = [];

    foreach ($rows as $entry) {
        $ln = $entry['line'];
        $c  = $entry['cells'];

        $get = function (string $field) use ($headerMap, $c): string {
            if (!isset($headerMap[$field])) {
                return '';
            }
            $idx = $headerMap[$field];
            return isset($c[$idx]) ? csv_clean_cell($c[$idx]) : '';
        };

        $firstName     = $get('first_name');
        $lastName      = $get('last_name');
        $studentNumber = $get('student_number');
        $email         = strtolower($get('email'));
        $username      = $get('username');
        $password      = $get('password');
        $rowYearLevel  = $get('year_level');
        $rowSection    = $get('section');

        // Required fields
        if ($firstName === '' || $lastName === '' || $email === '' || $username === '') {
            $skippedAll[] = "Row {$ln}: Missing required field(s) (first_name, last_name, email, username).";
            continue;
        }

        // Formula injection guard
        if (csv_has_formula_prefix($firstName) || csv_has_formula_prefix($lastName) || csv_has_formula_prefix($username) || csv_has_formula_prefix($studentNumber) || csv_has_formula_prefix($rowSection) || csv_has_formula_prefix($rowYearLevel)) {
            $skippedAll[] = "Row {$ln}: Field cannot start with =, +, -, or @.";
            continue;
        }

        // Excel scientific notation guard on student_number
        if ($studentNumber !== '' && preg_match('/^\d+(\.\d+)?E\+\d+$/i', $studentNumber)) {
            $skippedAll[] = "Row {$ln}: Student ID '{$studentNumber}' looks corrupted by Excel scientific notation. Format column as Text.";
            continue;
        }

        // Email & username format validation
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $skippedAll[] = "Row {$ln}: Invalid email format ('{$email}').";
            continue;
        }
        if (preg_match('/\s|[\x00-\x1F]/', $username)) {
            $skippedAll[] = "Row {$ln}: Username '{$username}' cannot contain spaces or control characters.";
            continue;
        }

        $fullName = trim($firstName . ' ' . $lastName);
        if (strlen($fullName) > 100 || strlen($username) > 50 || strlen($email) > 100 || strlen($studentNumber) > 50) {
            $skippedAll[] = "Row {$ln}: One or more fields exceed database column length limits.";
            continue;
        }

        // Password: blank -> default 123456; non-blank < 6 -> reject
        $usedDefaultPw = false;
        if ($password === '') {
            $hashed = $defaultPasswordHash;
            $usedDefaultPw = true;
        } elseif (strlen($password) < 6) {
            $skippedAll[] = "Row {$ln}: Password for '{$username}' must be at least 6 characters (or leave blank for default {$defaultPassword}).";
            continue;
        } else {
            $hashed = password_hash($password, PASSWORD_DEFAULT);
        }

        // In-file duplicate check (case-insensitive)
        $userKey = strtolower($username);
        if (isset($seenUsernames[$userKey])) {
            $skippedAll[] = "Row {$ln}: Duplicate username '{$username}' within the same CSV (already on row {$seenUsernames[$userKey]}).";
            continue;
        }
        if (isset($seenEmails[$email])) {
            $skippedAll[] = "Row {$ln}: Duplicate email '{$email}' within the same CSV (already on row {$seenEmails[$email]}).";
            continue;
        }
        $seenUsernames[$userKey] = $ln;
        $seenEmails[$email] = $ln;

        // Database duplicate / collision check
        $matches = db_fetch_all(
            'SELECT id, username, email, role FROM users WHERE LOWER(username) = ? OR LOWER(email) = ?',
            'ss',
            $userKey,
            $email
        );

        if (count($matches) > 1) {
            $skippedAll[] = "Row {$ln}: Username '{$username}' and email '{$email}' belong to two different existing accounts.";
            continue;
        }

        if (count($matches) === 1) {
            $existing = $matches[0];
            if (($existing['role'] ?? '') !== 'student') {
                $skippedAll[] = "Row {$ln}: Username/email belongs to an existing {$existing['role']} account.";
                continue;
            }
            if ($mode === 'admin_section') {
                $skippedAll[] = "Row {$ln}: Student '{$existing['username']}' ({$existing['email']}) already exists (skipped to protect existing section).";
                continue;
            }
            // mode === 'subject_class': enroll existing student idempotently
            $existingId = (int) $existing['id'];
            $elig = student_eligible_for_subject($existingId, $subject_id);
            if (!$elig['eligible']) {
                $skippedAll[] = "Row {$ln}: {$elig['message']}";
                continue;
            }
            if (student_enrolled_in_subject($existingId, $subject_id)) {
                $alreadyEnrolled++;
            } else {
                enroll_student_in_subject($existingId, $subject_id);
                $enrolledExisting++;
            }
            continue;
        }

        if (!$allowCreateNew) {
            $skippedAll[] = "Row {$ln}: Student '{$username}' ({$email}) does not exist yet — ask the administrator to register new accounts.";
            continue;
        }

        // Insert new student account
        $snParam  = $studentNumber !== '' ? $studentNumber : null;
        if ($snParam !== null) {
            $snKey = strtolower($snParam);
            if (isset($seenStudentNumbers[$snKey])) {
                $skippedAll[] = "Row {$ln}: Duplicate Student ID '{$snParam}' within the same CSV (already on row {$seenStudentNumbers[$snKey]}).";
                continue;
            }
            $snExists = db_fetch_one('SELECT id FROM users WHERE LOWER(student_number) = ? LIMIT 1', 's', $snKey);
            if ($snExists) {
                $skippedAll[] = "Row {$ln}: Student ID '{$snParam}' is already assigned to an existing student.";
                continue;
            }
            $seenStudentNumbers[$snKey] = $ln;
        }
        $rowSectionId = $section_id;
        $rowSectionCode = $section_code;
        if ($mode === 'admin_section') {
            if ($rowSection !== '') {
                $secKey = strtolower($rowSection);
                $yrNorm = $rowYearLevel !== '' ? $normYear($rowYearLevel) : '';
                if ($yrNorm !== '' && isset($activeSectionsByYearCode[$yrNorm . '|' . $secKey])) {
                    $matchedSec = $activeSectionsByYearCode[$yrNorm . '|' . $secKey];
                } else {
                    if (!empty($ambiguousSectionCodes[$secKey])) {
                        $skippedAll[] = "Row {$ln}: Section '{$rowSection}' matches multiple active sections. Specify year_level or pick a Default Section.";
                        continue;
                    }
                    $matchedSec = $activeSectionsByCode[$secKey] ?? null;
                    if ($matchedSec && $yrNorm !== '' && $matchedSec['year_norm'] !== '' && $matchedSec['year_norm'] !== $yrNorm) {
                        $skippedAll[] = "Row {$ln}: Section '{$rowSection}' belongs to {$matchedSec['year_level']}, not '{$rowYearLevel}'.";
                        continue;
                    }
                }
                if (!$matchedSec) {
                    $skippedAll[] = "Row {$ln}: Section '{$rowSection}' does not exist or is inactive. Create it on the Sections page first.";
                    continue;
                }
                $rowSectionId = $matchedSec['id'];
                $rowSectionCode = $matchedSec['code'];
            } elseif ($rowSectionId <= 0) {
                $skippedAll[] = "Row {$ln}: Missing section. Add a section value in the CSV or choose a default section.";
                continue;
            }
        }
        $secIdVal = $rowSectionId > 0 ? $rowSectionId : null;
        $secLabel = $rowSectionCode;
        if ($snParam === null) {
            $snParam = generate_student_number($secIdVal);
        }

        if ($teacher_id !== null) {
            $ins = db_execute(
                'INSERT INTO users (full_name, student_number, section, section_id, email, username, password, role, teacher_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?, \'student\', ?)',
                'sssisssi',
                $fullName,
                $snParam,
                $secLabel,
                $secIdVal,
                $email,
                $username,
                $hashed,
                $teacher_id
            );
        } else {
            $ins = db_execute(
                'INSERT INTO users (full_name, student_number, section, section_id, email, username, password, role, teacher_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?, \'student\', NULL)',
                'sssisss',
                $fullName,
                $snParam,
                $secLabel,
                $secIdVal,
                $email,
                $username,
                $hashed
            );
        }

        $newId = (int) ($ins['insert_id'] ?? 0);
        if (!$ins || $newId <= 0) {
            $skippedAll[] = "Row {$ln}: Database error while saving '{$username}'.";
            continue;
        }

        if ($mode === 'admin_section' && $rowSectionId > 0) {
            assign_student_section($newId, $rowSectionId);
        } elseif ($mode === 'subject_class' && $subject_id > 0) {
            enroll_student_in_subject($newId, $subject_id);
            if ($rowSectionId > 0) {
                sync_student_section_enrollments($newId, $rowSectionId);
            }
        }

        $imported++;
        if ($usedDefaultPw) {
            $defaultPwCount++;
        }
    }

    $skippedCount = count($skippedAll);
    $displayedSkipped = array_slice($skippedAll, 0, 15);
    if ($skippedCount > 15) {
        $displayedSkipped[] = '...and ' . ($skippedCount - 15) . ' more skipped row(s).';
    }

    $parts = [];
    if ($imported > 0) $parts[] = "{$imported} new student(s) imported";
    if ($enrolledExisting > 0) $parts[] = "{$enrolledExisting} existing student(s) enrolled";
    if ($alreadyEnrolled > 0) $parts[] = "{$alreadyEnrolled} already enrolled";
    if ($skippedCount > 0) $parts[] = "{$skippedCount} skipped";
    if (empty($parts)) $parts[] = 'No students were imported';

    return [
        'success'            => ($imported > 0 || $enrolledExisting > 0 || $alreadyEnrolled > 0),
        'message'            => implode(', ', $parts) . '.',
        'imported'           => $imported,
        'enrolled_existing'  => $enrolledExisting,
        'already_enrolled'   => $alreadyEnrolled,
        'skipped_count'      => $skippedCount,
        'skipped'            => $displayedSkipped,
        'default_pw_count'   => $defaultPwCount,
        'default_password'   => $defaultPassword,
    ];
}

function import_teachers_from_csv(array $file, array $options = []): array {
    $defaultPassword = (string) ($options['default_password'] ?? '123456');
    $maxRows         = 300;
    $maxBytes        = 2 * 1024 * 1024; // 2 MB

    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['success' => false, 'message' => 'Please select a valid CSV file to upload.'];
    }
    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0) {
        return ['success' => false, 'message' => 'The uploaded CSV file is empty.'];
    }
    if ($size > $maxBytes) {
        return ['success' => false, 'message' => 'CSV file exceeds the 2 MB size limit.'];
    }
    $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($ext, ['csv', 'txt'], true)) {
        return ['success' => false, 'message' => 'Invalid file type (.' . $ext . '). Please upload a .csv file.'];
    }

    $raw = @file_get_contents($file['tmp_name']);
    if ($raw === false || trim($raw) === '') {
        return ['success' => false, 'message' => 'Could not read the uploaded CSV file.'];
    }
    if (substr($raw, 0, 4) === "PK\x03\x04" || strpos($raw, "\0") !== false) {
        return [
            'success' => false,
            'message' => 'This looks like an Excel (.xlsx) or binary file. Please use Save As -> CSV (Comma delimited) first.'
        ];
    }

    if (function_exists('mb_check_encoding') && !mb_check_encoding($raw, 'UTF-8')) {
        $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
    }
    $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
    $raw = str_replace(["\r\n", "\r"], "\n", $raw);

    $firstLine = '';
    foreach (explode("\n", $raw) as $ln) {
        if (trim($ln) !== '') {
            $firstLine = $ln;
            break;
        }
    }
    if ($firstLine === '') {
        return ['success' => false, 'message' => 'The uploaded CSV file contains no data rows.'];
    }
    $delimiter = csv_detect_delimiter($firstLine);

    $stream = fopen('php://temp', 'r+');
    fwrite($stream, $raw);
    rewind($stream);

    $rows = [];
    $lineNo = 0;
    while (($parsed = fgetcsv($stream, 0, $delimiter)) !== false) {
        $lineNo++;
        $nonEmpty = false;
        foreach ($parsed as $cell) {
            if (csv_clean_cell($cell) !== '') {
                $nonEmpty = true;
                break;
            }
        }
        if (!$nonEmpty) continue;
        $rows[] = ['line' => $lineNo, 'cells' => $parsed];
        if (count($rows) > $maxRows + 1) {
            fclose($stream);
            return ['success' => false, 'message' => "Too many rows. Maximum {$maxRows} teachers per CSV import."];
        }
    }
    fclose($stream);

    if (count($rows) === 0) {
        return ['success' => false, 'message' => 'No valid rows found in CSV file.'];
    }

    $rawHeaderCells = array_map(fn($c) => strtolower(trim(preg_replace('/\s+/', '_', csv_clean_cell($c)))), $rows[0]['cells']);
    $headerMap = csv_map_headers($rows[0]['cells']);
    if ($headerMap !== null) {
        array_shift($rows);
        // Guard: reject Student CSVs uploaded to Teacher Import
        if (isset($headerMap['student_number']) || isset($headerMap['section']) || isset($headerMap['year_level'])) {
            return ['success' => false, 'message' => 'Wrong CSV file: this looks like a Student CSV (contains student_number, year_level, or section). Please upload a Teacher CSV instead.'];
        }
        $roleColIdx = array_search('role', $rawHeaderCells, true);
        if ($roleColIdx !== false) {
            foreach ($rows as $rCheck) {
                $rv = strtolower(csv_clean_cell($rCheck['cells'][$roleColIdx] ?? ''));
                if ($rv !== '' && $rv !== 'teacher') {
                    return ['success' => false, 'message' => "Wrong CSV file: found role '{$rv}'. Only teacher records can be imported here."];
                }
            }
        }
    } else {
        return ['success' => false, 'message' => 'Invalid CSV: missing header row. Use the Teacher CSV template (first_name, last_name, email, username, password).'];
    }

    if (count($rows) === 0) {
        return ['success' => false, 'message' => 'CSV contains only a header row and no teacher records.'];
    }

    $defaultPasswordHash = password_hash($defaultPassword, PASSWORD_DEFAULT);
    $imported = 0;
    $defaultPwCount = 0;
    $skippedAll = [];
    $seenUsernames = [];
    $seenEmails = [];

    foreach ($rows as $entry) {
        $ln = $entry['line'];
        $c  = $entry['cells'];

        $get = function (string $field) use ($headerMap, $c): string {
            if (!isset($headerMap[$field])) return '';
            $idx = $headerMap[$field];
            return isset($c[$idx]) ? csv_clean_cell($c[$idx]) : '';
        };

        $firstName = $get('first_name');
        $lastName  = $get('last_name');
        $email     = strtolower($get('email'));
        $username  = $get('username');
        $password  = $get('password');

        if ($firstName === '' || $lastName === '' || $email === '' || $username === '') {
            $skippedAll[] = "Row {$ln}: Missing required field(s) (first_name, last_name, email, username).";
            continue;
        }
        if (csv_has_formula_prefix($firstName) || csv_has_formula_prefix($lastName) || csv_has_formula_prefix($username)) {
            $skippedAll[] = "Row {$ln}: Field cannot start with =, +, -, or @.";
            continue;
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $skippedAll[] = "Row {$ln}: Invalid email format ('{$email}').";
            continue;
        }
        if (preg_match('/\s|[\x00-\x1F]/', $username)) {
            $skippedAll[] = "Row {$ln}: Username '{$username}' cannot contain spaces or control characters.";
            continue;
        }

        $fullName = trim($firstName . ' ' . $lastName);
        if (strlen($fullName) > 100 || strlen($username) > 50 || strlen($email) > 100) {
            $skippedAll[] = "Row {$ln}: One or more fields exceed database column length limits.";
            continue;
        }

        $usedDefaultPw = false;
        if ($password === '') {
            $hashed = $defaultPasswordHash;
            $usedDefaultPw = true;
        } elseif (strlen($password) < 6) {
            $skippedAll[] = "Row {$ln}: Password for '{$username}' must be at least 6 characters (or leave blank for default {$defaultPassword}).";
            continue;
        } else {
            $hashed = password_hash($password, PASSWORD_DEFAULT);
        }

        $userKey = strtolower($username);
        if (isset($seenUsernames[$userKey])) {
            $skippedAll[] = "Row {$ln}: Duplicate username '{$username}' within the same CSV (already on row {$seenUsernames[$userKey]}).";
            continue;
        }
        if (isset($seenEmails[$email])) {
            $skippedAll[] = "Row {$ln}: Duplicate email '{$email}' within the same CSV (already on row {$seenEmails[$email]}).";
            continue;
        }
        $seenUsernames[$userKey] = $ln;
        $seenEmails[$email] = $ln;

        $exists = db_fetch_one(
            'SELECT id, username, email FROM users WHERE LOWER(username) = ? OR LOWER(email) = ? LIMIT 1',
            'ss',
            $userKey,
            $email
        );
        if ($exists) {
            $skippedAll[] = "Row {$ln}: Username '{$username}' or email '{$email}' already exists.";
            continue;
        }

        $ins = db_execute(
            'INSERT INTO users (full_name, email, username, password, role, teacher_id)
             VALUES (?, ?, ?, ?, \'teacher\', NULL)',
            'ssss',
            $fullName,
            $email,
            $username,
            $hashed
        );
        if (!$ins || ($ins['insert_id'] ?? 0) <= 0) {
            $skippedAll[] = "Row {$ln}: Database error while saving '{$username}'.";
            continue;
        }

        $imported++;
        if ($usedDefaultPw) {
            $defaultPwCount++;
        }
    }

    $skippedCount = count($skippedAll);
    $displayedSkipped = array_slice($skippedAll, 0, 15);
    if ($skippedCount > 15) {
        $displayedSkipped[] = '...and ' . ($skippedCount - 15) . ' more skipped row(s).';
    }

    $parts = [];
    if ($imported > 0) $parts[] = "{$imported} new teacher(s) imported";
    if ($skippedCount > 0) $parts[] = "{$skippedCount} skipped";
    if (empty($parts)) $parts[] = 'No teachers were imported';

    return [
        'success'          => ($imported > 0),
        'message'          => implode(', ', $parts) . '.',
        'imported'         => $imported,
        'skipped_count'    => $skippedCount,
        'skipped'          => $displayedSkipped,
        'default_pw_count' => $defaultPwCount,
        'default_password' => $defaultPassword,
    ];
}
