<?php
// includes/grades_lib.php — Category-based grading (real-world syllabus model)

define('QUIZ_POLICIES', ['highest', 'average', 'latest']);
define('GRADE_SCALES', ['percent', 'gpa', 'letter']);

define('GRADE_MISSING_IS_ZERO', true);
define('GRADE_EXCLUDE_PENDING_FROM_FINAL', true);

define('DEFAULT_QUIZ_CATEGORY_WEIGHT', 100.00);
define('DEFAULT_ASSIGNMENT_CATEGORY_WEIGHT', 0.00);

function mark_quiz_weight_explicit($subject_id) {
    db_execute('UPDATE subjects SET quiz_weight_explicit=1 WHERE id=?', 'i', (int) $subject_id);
}

function effective_grade_weights(array $subject, array $activities) {
    $active_quizzes = 0;
    $active_assignments = 0;
    foreach ($activities as $activity) {
        if (($activity['type'] ?? '') === 'Quiz') $active_quizzes++;
        if (($activity['type'] ?? '') === 'Assignment') $active_assignments++;
    }

    $quiz_weight = (float) ($subject['quiz_category_weight'] ?? DEFAULT_QUIZ_CATEGORY_WEIGHT);
    $assignment_weight = (float) ($subject['assignment_category_weight'] ?? DEFAULT_ASSIGNMENT_CATEGORY_WEIGHT);
    if ($active_assignments === 0 && $assignment_weight > 0 && empty($subject['quiz_weight_explicit'])) {
        $quiz_weight += $assignment_weight;
        $assignment_weight = 0;
    }
    if ($active_quizzes === 0 && $assignment_weight <= 0.0 && $active_assignments > 0) {
        $assignment_weight = $quiz_weight;
        $quiz_weight = 0;
    }
    return [$quiz_weight, $assignment_weight, $active_quizzes, $active_assignments];
}

function apply_quiz_score_policy(array $percentages, $policy) {
    if (empty($percentages)) {
        return 0;
    }
    switch ($policy) {
        case 'average':
            return array_sum($percentages) / count($percentages);
        case 'latest':
            return (float) end($percentages);
        case 'highest':
        default:
            return (float) max($percentages);
    }
}

function validate_category_weights($quiz_weight, $assignment_weight) {
    $total = (float) $quiz_weight + (float) $assignment_weight;
    if ($total <= 0) {
        return true;
    }
    return abs($total - 100) < 0.01;
}

function parse_category_weights_from_request($quiz_raw, $assign_raw) {
    $quiz = max(0, min(100, (float) $quiz_raw));
    $assign = max(0, min(100, (float) $assign_raw));
    return [$quiz, $assign];
}

function get_subject_row($subject_id) {
    return db_fetch_one(
        'SELECT s.id, s.subject_code, s.subject_name, s.semester, s.school_year, s.teacher_id,
                s.section_id, sec.section_code,
                s.quiz_score_policy, s.grade_scale, s.quiz_weight_explicit,
                s.quiz_category_weight, s.assignment_category_weight
         FROM subjects s LEFT JOIN sections sec ON sec.id=s.section_id
         WHERE s.id = ? LIMIT 1',
        'i',
        (int) $subject_id
    );
}

/**
 * Real-world: subject defines category weights (e.g. Quizzes 30%, Assignments 70%).
 * Each item in a category gets an equal share of that category.
 */
function apply_category_weights(array &$activities, array $subject) {
    [$quiz_cat, $assign_cat] = effective_grade_weights($subject, $activities);

    $quiz_keys = [];
    $assign_keys = [];
    foreach ($activities as $key => $act) {
        if (($act['type'] ?? '') === 'Quiz') {
            $quiz_keys[] = $key;
        } else {
            $assign_keys[] = $key;
        }
    }

    $quiz_count = count($quiz_keys);
    $assign_count = count($assign_keys);
    $per_quiz = $quiz_count > 0 ? $quiz_cat / $quiz_count : 0;
    $per_assign = $assign_count > 0 ? $assign_cat / $assign_count : 0;

    foreach ($quiz_keys as $key) {
        $activities[$key]['weight_percentage'] = round($per_quiz, 4);
        $activities[$key]['category_label'] = 'Quizzes';
        $activities[$key]['category_weight'] = $quiz_cat;
    }
    foreach ($assign_keys as $key) {
        $activities[$key]['weight_percentage'] = round($per_assign, 4);
        $activities[$key]['category_label'] = 'Assignments';
        $activities[$key]['category_weight'] = $assign_cat;
    }
}

function get_subject_weight_total($subject_id) {
    $subject = get_subject_row($subject_id);
    if (!$subject) {
        return [
            'quiz_weight' => 0,
            'assignment_weight' => 0,
            'total' => 0,
            'is_valid' => true,
            'quiz_count' => 0,
            'assignment_count' => 0,
            'per_quiz_weight' => 0,
            'per_assignment_weight' => 0,
        ];
    }

    $quiz_count = (int) (db_fetch_one(
        'SELECT COUNT(*) AS c FROM quizzes WHERE subject_id = ? AND is_active = 1',
        'i',
        (int) $subject_id
    )['c'] ?? 0);

    $assign_count = (int) (db_fetch_one(
        'SELECT COUNT(*) AS c FROM assignments WHERE subject_id = ? AND is_active = 1',
        'i',
        (int) $subject_id
    )['c'] ?? 0);

    [$quiz_w, $assign_w] = effective_grade_weights($subject, array_merge(
        array_fill(0, $quiz_count, ['type' => 'Quiz']),
        array_fill(0, $assign_count, ['type' => 'Assignment'])
    ));
    $total = $quiz_w + $assign_w;

    return [
        'quiz_weight' => $quiz_w,
        'assignment_weight' => $assign_w,
        'total' => $total,
        'is_valid' => validate_category_weights($quiz_w, $assign_w),
        'quiz_count' => $quiz_count,
        'assignment_count' => $assign_count,
        'per_quiz_weight' => $quiz_count > 0 ? round($quiz_w / $quiz_count, 2) : 0,
        'per_assignment_weight' => $assign_count > 0 ? round($assign_w / $assign_count, 2) : 0,
    ];
}

function percent_to_gpa($pct) {
    $pct = (float) $pct;
    if ($pct >= 97) return '1.00';
    if ($pct >= 93) return '1.25';
    if ($pct >= 90) return '1.50';
    if ($pct >= 87) return '1.75';
    if ($pct >= 83) return '2.00';
    if ($pct >= 80) return '2.25';
    if ($pct >= 77) return '2.50';
    if ($pct >= 75) return '2.75';
    if ($pct >= 70) return '3.00';
    if ($pct >= 65) return '3.50';
    if ($pct >= 60) return '4.00';
    return '5.00';
}

function percent_to_letter($pct) {
    $pct = (float) $pct;
    if ($pct >= 90) return 'A';
    if ($pct >= 85) return 'B+';
    if ($pct >= 80) return 'B';
    if ($pct >= 75) return 'C+';
    if ($pct >= 70) return 'C';
    if ($pct >= 65) return 'D';
    if ($pct >= 60) return 'P';
    return 'F';
}

function format_grade_display($percent, $scale = 'percent') {
    $percent = round((float) $percent, 2);
    switch ($scale) {
        case 'gpa':
            return percent_to_gpa($percent) . ' (' . $percent . '%)';
        case 'letter':
            return percent_to_letter($percent) . ' (' . $percent . '%)';
        default:
            return number_format($percent, 2) . '%';
    }
}

function grade_status_label($status) {
    switch ($status) {
        case 'graded':
            return 'Graded';
        case 'pending':
            return 'Pending';
        case 'missing':
        default:
            return 'Missing';
    }
}

function grade_status_badge_class($status) {
    switch ($status) {
        case 'graded':
            return 'bg-success';
        case 'pending':
            return 'bg-warning text-dark';
        default:
            return 'bg-secondary';
    }
}

/**
 * Final grade = Σ (activity score % × effective weight %).
 * Effective weight = category weight ÷ number of items in that category.
 */
function calculate_course_grade(array $activities, array &$student_activities) {
    $final_sum = 0;
    $weight_total = 0;
    $provisional_sum = 0;
    $provisional_weight = 0;
    $has_pending = false;
    $has_missing = false;
    $graded_count = 0;
    $pending_count = 0;
    $missing_count = 0;

    foreach ($activities as $key => $act) {
        $w = (float) ($act['weight_percentage'] ?? 0);
        if ($w <= 0) {
            continue;
        }
        $weight_total += $w;

        $cell = $student_activities[$key] ?? ['status' => 'missing', 'pct' => 0];
        $status = $cell['status'] ?? 'missing';

        if ($status === 'pending') {
            $has_pending = true;
            $pending_count++;
            if (GRADE_EXCLUDE_PENDING_FROM_FINAL) {
                continue;
            }
            $pct = 0.0;
        } elseif ($status === 'missing') {
            $has_missing = true;
            $missing_count++;
            $pct = 0.0;
        } else {
            $graded_count++;
            $pct = (float) ($cell['pct'] ?? 0);
            $provisional_sum += $pct * ($w / 100);
            $provisional_weight += $w;
        }

        $contribution = $pct * ($w / 100);
        $final_sum += $contribution;

        if (isset($student_activities[$key])) {
            $student_activities[$key]['contribution'] = $contribution;
        }
    }

    $total_grade = round($final_sum, 2);
    $provisional_grade = $provisional_weight > 0
        ? round(($provisional_sum / $provisional_weight) * 100, 2)
        : null;

    $is_complete = !$has_pending && !$has_missing && abs($weight_total - 100.0) < 0.01;

    return [
        'total_grade' => $total_grade,
        'provisional_grade' => $provisional_grade,
        'is_complete' => $is_complete,
        'has_pending' => $has_pending,
        'has_missing' => $has_missing,
        'weight_total' => $weight_total,
        'graded_count' => $graded_count,
        'pending_count' => $pending_count,
        'missing_count' => $missing_count,
    ];
}

function empty_activity_cell($act) {
    $isQuiz = ($act['type'] ?? '') === 'Quiz';
    return [
        'status' => 'missing',
        'status_label' => 'Missing',
        'pct' => 0,
        'score' => null,
        'max' => $isQuiz ? 100 : (float) ($act['max_score'] ?? 100),
        'contribution' => 0,
        'attempts' => 0,
    ];
}

function compute_subject_grades($subject_id) {
    $subject = get_subject_row($subject_id);
    if (!$subject) {
        return ['activities' => [], 'students' => [], 'weight_info' => null, 'subject' => null];
    }

    $policy = in_array($subject['quiz_score_policy'] ?? '', QUIZ_POLICIES, true)
        ? $subject['quiz_score_policy'] : 'highest';
    $scale = in_array($subject['grade_scale'] ?? '', GRADE_SCALES, true)
        ? $subject['grade_scale'] : 'percent';

    $activities = [];

    $quizzes = db_fetch_all(
        'SELECT id, title FROM quizzes WHERE subject_id = ? AND is_active = 1 ORDER BY created_at ASC',
        'i',
        (int) $subject_id
    );
    foreach ($quizzes as $q) {
        $q['type'] = 'Quiz';
        $activities['q_' . $q['id']] = $q;
    }

    $assignments = db_fetch_all(
        'SELECT id, title, max_score FROM assignments WHERE subject_id = ? AND is_active = 1 ORDER BY created_at ASC',
        'i',
        (int) $subject_id
    );
    foreach ($assignments as $a) {
        $a['type'] = 'Assignment';
        $activities['a_' . $a['id']] = $a;
    }

    apply_category_weights($activities, $subject);
    [$effective_quiz_weight, $effective_assignment_weight, $active_quiz_count, $active_assignment_count] = effective_grade_weights($subject, $activities);
    $total_weight = $effective_quiz_weight + $effective_assignment_weight;
    $weight_info = [
        'total'                 => $total_weight,
        'quiz_weight'           => $effective_quiz_weight,
        'assignment_weight'     => $effective_assignment_weight,
        'quiz_count'            => $active_quiz_count,
        'assignment_count'      => $active_assignment_count,
        'per_quiz_weight'       => $active_quiz_count ? round($effective_quiz_weight / $active_quiz_count, 2) : 0,
        'per_assignment_weight' => $active_assignment_count ? round($effective_assignment_weight / $active_assignment_count, 2) : 0,
        'is_valid'              => abs($total_weight - 100.0) < 0.01,
        'quiz_policy'           => $policy,
        'grade_scale'           => $scale,
    ];

    $students = [];
    $enrolled = db_fetch_all(
        'SELECT u.id, u.full_name, u.username, u.student_number, u.section
         FROM users u
         JOIN enrollments e ON e.student_id = u.id
         WHERE e.subject_id = ? AND u.role = \'student\'
         ORDER BY u.full_name ASC',
        'i',
        (int) $subject_id
    );

    foreach ($enrolled as $r) {
        $sid = (int) $r['id'];
        $students[$sid] = $r;
        $students[$sid]['activities'] = [];
        foreach ($activities as $key => $act) {
            $students[$sid]['activities'][$key] = empty_activity_cell($act);
        }
    }

    $quiz_attempts = [];
    $qr_rows = db_fetch_all(
        'SELECT r.student_id, r.quiz_id, r.score, r.total_questions
         FROM results r
         JOIN quizzes q ON q.id = r.quiz_id
         WHERE q.subject_id = ? AND q.is_active = 1
         ORDER BY r.submitted_at ASC, r.id ASC',
        'i',
        (int) $subject_id
    );
    foreach ($qr_rows as $qr) {
        $sid = (int) $qr['student_id'];
        $qid = (int) $qr['quiz_id'];
        if (!isset($students[$sid])) {
            continue;
        }
        $pct = $qr['total_questions'] > 0 ? ($qr['score'] / $qr['total_questions']) * 100 : 0;
        $quiz_attempts[$sid][$qid][] = $pct;
    }
    foreach ($quiz_attempts as $sid => $byQuiz) {
        foreach ($byQuiz as $qid => $pcts) {
            $key = 'q_' . $qid;
            if (!isset($activities[$key])) {
                continue;
            }
            $final_pct = apply_quiz_score_policy($pcts, $policy);
            $students[$sid]['activities'][$key] = [
                'status' => 'graded',
                'status_label' => 'Graded',
                'pct' => round($final_pct, 2),
                'score' => round($final_pct, 1),
                'max' => 100,
                'contribution' => 0,
                'attempts' => count($pcts),
            ];
        }
    }

    $ar_rows = db_fetch_all(
        'SELECT s.student_id, s.assignment_id, s.score, s.submitted_at
         FROM assignment_submissions s
         JOIN assignments a ON a.id = s.assignment_id
         WHERE a.subject_id = ? AND a.is_active = 1',
        'i',
        (int) $subject_id
    );
    foreach ($ar_rows as $ar) {
        $sid = (int) $ar['student_id'];
        $aid = (int) $ar['assignment_id'];
        $key = 'a_' . $aid;
        if (!isset($students[$sid], $activities[$key])) {
            continue;
        }
        $a_max = (float) $activities[$key]['max_score'];
        if ($ar['score'] === null || $ar['score'] === '') {
            $students[$sid]['activities'][$key] = [
                'status' => 'pending',
                'status_label' => 'Pending',
                'pct' => 0,
                'score' => null,
                'max' => $a_max,
                'contribution' => 0,
                'submitted_at' => $ar['submitted_at'],
            ];
        } else {
            $score = (float) $ar['score'];
            $pct = $a_max > 0 ? ($score / $a_max) * 100 : 0;
            $students[$sid]['activities'][$key] = [
                'status' => 'graded',
                'status_label' => 'Graded',
                'pct' => round($pct, 2),
                'score' => $score,
                'max' => $a_max,
                'contribution' => 0,
            ];
        }
    }

    foreach ($students as $sid => $student) {
        $calc = calculate_course_grade($activities, $students[$sid]['activities']);
        $calc['is_complete'] = $calc['is_complete']
            && !$calc['has_missing']
            && !empty($weight_info['is_valid'])
            && abs((float) $calc['weight_total'] - 100.0) < 0.01;
        $students[$sid] = array_merge($students[$sid], $calc);

        $display_pct = $calc['is_complete'] ? $calc['total_grade'] : ($calc['provisional_grade'] ?? $calc['total_grade']);
        $students[$sid]['grade_display'] = format_grade_display($display_pct, $scale);
        $students[$sid]['display_grade'] = $display_pct;
        $students[$sid]['passing'] = $display_pct >= PASS_MIN;
    }

    return [
        'activities' => $activities,
        'students' => $students,
        'weight_info' => $weight_info,
        'subject' => $subject,
    ];
}

/**
 * Final grades per enrolled subject (optionally only classes of one teacher).
 */
function compute_student_course_grades_list($student_id, $teacher_id = null) {
    $student_id = (int) $student_id;
    $teacher_id = $teacher_id !== null ? (int) $teacher_id : null;

    if ($teacher_id > 0) {
        $rows = db_fetch_all(
            'SELECT s.id, s.subject_code, s.subject_name, s.semester, s.school_year
             FROM subjects s
             JOIN enrollments e ON e.subject_id = s.id AND e.student_id = ?
             WHERE s.teacher_id = ?
             ORDER BY s.school_year DESC, s.semester DESC, s.subject_name ASC',
            'ii',
            $student_id,
            $teacher_id
        );
    } else {
        $rows = db_fetch_all(
            'SELECT s.id, s.subject_code, s.subject_name, s.semester, s.school_year
             FROM subjects s
             JOIN enrollments e ON e.subject_id = s.id AND e.student_id = ?
             ORDER BY s.school_year DESC, s.semester DESC, s.subject_name ASC',
            'i',
            $student_id
        );
    }

    $list = [];
    foreach ($rows as $row) {
        $grades = compute_student_subject_grades($student_id, (int) $row['id']);
        if (!$grades) {
            continue;
        }
        $list[] = array_merge($row, [
            'grade_data' => $grades,
            'final_pct' => (float) ($grades['display_grade'] ?? $grades['total_grade'] ?? 0),
            'grade_display' => $grades['grade_display'],
            'passing' => !empty($grades['passing']),
            'is_complete' => !empty($grades['is_complete']),
        ]);
    }
    return $list;
}

function average_course_grades(array $course_list) {
    $sum = 0;
    $n = 0;
    foreach ($course_list as $c) {
        $wi = $c['grade_data']['weight_info'] ?? null;
        $activityTotal = (int) ($wi['quiz_count'] ?? 0) + (int) ($wi['assignment_count'] ?? 0);
        if (!$wi || ($wi['total'] ?? 0) <= 0 || $activityTotal === 0) {
            continue;
        }
        $sum += (float) $c['final_pct'];
        $n++;
    }
    return $n > 0 ? round($sum / $n, 1) : null;
}

function compute_student_subject_grades($student_id, $subject_id) {
    $full = compute_subject_grades($subject_id);
    $student_id = (int) $student_id;
    if (!isset($full['students'][$student_id])) {
        return null;
    }

    $stu = $full['students'][$student_id];
    $activities = [];

    foreach ($full['activities'] as $key => $act) {
        $row = array_merge(empty_activity_cell($act), $act);
        if (isset($stu['activities'][$key])) {
            $row = array_merge($row, $stu['activities'][$key]);
        }
        $row['status_label'] = grade_status_label($row['status'] ?? 'missing');
        $activities[$key] = $row;
    }

    return [
        'activities' => $activities,
        'total_grade' => $stu['total_grade'],
        'provisional_grade' => $stu['provisional_grade'] ?? null,
        'is_complete' => $stu['is_complete'] ?? false,
        'has_pending' => $stu['has_pending'] ?? false,
        'has_missing' => $stu['has_missing'] ?? false,
        'grade_display' => $stu['grade_display'],
        'display_grade' => $stu['display_grade'] ?? $stu['total_grade'],
        'passing' => $stu['passing'] ?? false,
        'weight_info' => $full['weight_info'],
        'subject' => $full['subject'],
    ];
}
