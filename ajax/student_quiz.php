<?php
require_once __DIR__ . '/../includes/config.php';
require_student();

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$student_id = (int) $_SESSION['user_id'];

function quiz_attempt_count($quiz_id, $student_id) {
    $row = db_fetch_one(
        'SELECT COUNT(*) AS c FROM results WHERE quiz_id = ? AND student_id = ?',
        'ii',
        (int) $quiz_id,
        (int) $student_id
    );
    return (int) ($row['c'] ?? 0);
}

function load_active_quiz($quiz_id) {
    return db_fetch_one(
        'SELECT * FROM quizzes WHERE id = ? AND is_active = 1 LIMIT 1',
        'i',
        (int) $quiz_id
    );
}

if ($action === 'submit') {
    $quiz_id    = (int) ($_POST['quiz_id'] ?? 0);
    $answers    = $_POST['answers'] ?? [];
    $time_taken = (int) ($_POST['time_taken'] ?? 0);

    $quiz = load_active_quiz($quiz_id);
    if (!$quiz) {
        jsonResponse(['success' => false, 'message' => 'Quiz not found or is no longer available.']);
    }

    if (!student_can_take_quiz($student_id, $quiz_id)) {
        jsonResponse(['success' => false, 'message' => 'You are not enrolled in this subject.']);
    }

    if (!is_array($answers)) {
        $answers = [];
    }

    $optRows = db_fetch_all(
        'SELECT q.id AS question_id, o.id AS option_id, o.is_correct
         FROM questions q
         JOIN options o ON o.question_id = q.id
         WHERE q.quiz_id = ?',
        'i',
        $quiz_id
    );

    $correctMap = [];
    $validOpts = [];
    foreach ($optRows as $row) {
        $qIdKey = (int) $row['question_id'];
        $oIdKey = (int) $row['option_id'];
        $validOpts[$qIdKey][$oIdKey] = true;
        if ((int) $row['is_correct'] === 1) {
            $correctMap[$qIdKey] = $oIdKey;
        }
    }

    $max_seconds = max(60, (int) $quiz['time_limit'] * 60);
    if (isset($_SESSION['quiz_attempt_started'][$quiz_id])) {
        $elapsed = max(0, time() - (int) $_SESSION['quiz_attempt_started'][$quiz_id]);
        $time_taken = min($elapsed, $max_seconds);
    } else {
        $time_taken = min(max(0, (int) $time_taken), $max_seconds);
    }

    $total = count($correctMap);
    if ($total <= 0) {
        jsonResponse(['success' => false, 'message' => 'This quiz currently has no valid questions. Please contact your instructor.']);
    }
    $score = 0;
    foreach ($correctMap as $qId => $correctOptId) {
        if (isset($answers[$qId]) && (int) $answers[$qId] === (int) $correctOptId) {
            $score++;
        }
    }

    mysqli_begin_transaction($conn);
    try {
        $lock = db_fetch_one(
            'SELECT e.id FROM enrollments e
             JOIN quizzes q ON q.subject_id = e.subject_id
             WHERE e.student_id = ? AND q.id = ? AND q.is_active = 1
             LIMIT 1 FOR UPDATE',
            'ii',
            $student_id,
            $quiz_id
        );
        if (!$lock) {
            mysqli_rollback($conn);
            jsonResponse(['success' => false, 'message' => 'You are not enrolled in this subject.']);
        }
        if (quiz_attempt_count($quiz_id, $student_id) >= (int) $quiz['attempts_allowed']) {
            mysqli_rollback($conn);
            jsonResponse(['success' => false, 'message' => 'No attempts remaining for this quiz.']);
        }

        $res = db_execute(
            'INSERT INTO results (student_id, quiz_id, score, total_questions, time_taken) VALUES (?, ?, ?, ?, ?)',
            'iiiii',
            $student_id,
            $quiz_id,
            $score,
            $total,
            $time_taken
        );
        if (!$res || $res['insert_id'] <= 0) {
            throw new Exception('Could not save result.');
        }
        $result_id = (int) $res['insert_id'];

        foreach ($answers as $qId => $optId) {
            $qIdInt = (int) $qId;
            $optIdInt = (int) $optId;
            if (!isset($correctMap[$qIdInt]) || !isset($validOpts[$qIdInt][$optIdInt])) {
                continue;
            }
            db_execute(
                'INSERT INTO student_answers (result_id, question_id, selected_option_id) VALUES (?, ?, ?)',
                'iii',
                $result_id,
                $qIdInt,
                $optIdInt
            );
        }

        mysqli_commit($conn);
        unset($_SESSION['quiz_attempt_started'][$quiz_id]);
    } catch (Exception $e) {
        mysqli_rollback($conn);
        jsonResponse(['success' => false, 'message' => 'Could not save your result. Please try again.']);
    }

    $percentage = $total > 0 ? round(($score / $total) * 100) : 0;
    jsonResponse([
        'success'    => true,
        'score'      => $score,
        'total'      => $total,
        'percentage' => $percentage,
        'passed'     => $percentage >= PASS_MIN,
        'result_id'  => $result_id,
    ]);
}

if ($action === 'get_info' && isset($_GET['id'])) {
    $quiz_id = (int) $_GET['id'];
    $quiz = load_active_quiz($quiz_id);

    if (!$quiz) {
        jsonResponse(['success' => false, 'message' => 'Quiz not found.']);
    }
    if (!student_can_take_quiz($student_id, $quiz_id)) {
        jsonResponse(['success' => false, 'message' => 'You are not enrolled in this subject.']);
    }

    $attempts = db_fetch_all(
        'SELECT * FROM results WHERE quiz_id = ? AND student_id = ? ORDER BY submitted_at ASC, id ASC',
        'ii',
        $quiz_id,
        $student_id
    );

    $subj = db_fetch_one(
        'SELECT s.quiz_score_policy FROM subjects s
         JOIN quizzes q ON q.subject_id = s.id WHERE q.id = ? LIMIT 1',
        'i',
        $quiz_id
    );
    $policy = in_array($subj['quiz_score_policy'] ?? '', QUIZ_POLICIES, true)
        ? $subj['quiz_score_policy'] : 'highest';

    $pcts = [];
    foreach ($attempts as $att) {
        $pcts[] = ($att['total_questions'] ?? 0) > 0
            ? ((float) $att['score'] / (float) $att['total_questions']) * 100
            : 0;
    }
    $standing_score = count($pcts) > 0 ? round(apply_quiz_score_policy($pcts, $policy), 2) : null;

    $policy_labels = [
        'highest' => 'Highest attempt',
        'average' => 'Average of attempts',
        'latest' => 'Latest attempt',
    ];

    jsonResponse([
        'success' => true,
        'quiz' => [
            'id' => $quiz['id'],
            'title' => $quiz['title'],
            'time_limit' => $quiz['time_limit'],
            'attempts_allowed' => $quiz['attempts_allowed'],
            'question_count' => (int) db_fetch_one(
                'SELECT COUNT(*) AS c FROM questions WHERE quiz_id = ?',
                'i',
                $quiz_id
            )['c'],
        ],
        'attempts' => $attempts,
        'quiz_score_policy' => $policy,
        'policy_label' => $policy_labels[$policy] ?? 'Highest attempt',
        'standing_score' => $standing_score,
    ]);
}

if ($action === 'take' && isset($_GET['id'])) {
    $quiz_id = (int) $_GET['id'];
    $quiz = load_active_quiz($quiz_id);

    if (!$quiz) {
        jsonResponse(['success' => false, 'message' => 'Quiz not found.']);
    }
    if (!student_can_take_quiz($student_id, $quiz_id)) {
        jsonResponse(['success' => false, 'message' => 'You are not enrolled in this subject.']);
    }
    if (quiz_attempt_count($quiz_id, $student_id) >= (int) $quiz['attempts_allowed']) {
        jsonResponse(['success' => false, 'message' => 'No attempts remaining for this quiz.']);
    }

    $questions = db_fetch_all(
        'SELECT * FROM questions WHERE quiz_id = ? ORDER BY RAND()',
        'i',
        $quiz_id
    );
    foreach ($questions as &$q) {
        $q['options'] = db_fetch_all(
            'SELECT id, option_text FROM options WHERE question_id = ? ORDER BY RAND()',
            'i',
            (int) $q['id']
        );
    }
    unset($q);

    if (count($questions) === 0) {
        jsonResponse(['success' => false, 'message' => 'This quiz has no questions yet. Ask your instructor to add questions.']);
    }

    $_SESSION['quiz_attempt_started'][$quiz_id] = time();
    $quiz['questions'] = $questions;
    jsonResponse(['success' => true, 'quiz' => $quiz]);
}

if ($action === 'review' && isset($_GET['result_id'])) {
    $result_id = (int) $_GET['result_id'];

    $result = db_fetch_one(
        'SELECT r.*, q.title, q.category FROM results r
         JOIN quizzes q ON q.id = r.quiz_id
         WHERE r.id = ? AND r.student_id = ?',
        'ii',
        $result_id,
        $student_id
    );
    if (!$result) {
        jsonResponse(['success' => false, 'message' => 'Result not found.']);
    }

    $result['answers'] = db_fetch_all(
        'SELECT qs.id AS question_id, sa.selected_option_id, qs.question_text,
                o.option_text AS selected_text, co.id AS correct_option_id, co.option_text AS correct_text
         FROM questions qs
         LEFT JOIN student_answers sa ON sa.question_id = qs.id AND sa.result_id = ?
         LEFT JOIN options o ON o.id = sa.selected_option_id
         JOIN options co ON co.question_id = qs.id AND co.is_correct = 1
         WHERE qs.quiz_id = ?
         ORDER BY qs.question_order ASC, qs.id ASC',
        'ii',
        $result_id,
        (int) $result['quiz_id']
    );

    jsonResponse(['success' => true, 'result' => $result]);
}

jsonResponse(['success' => false, 'message' => 'Invalid action.']);
