<?php
require_once __DIR__ . '/../includes/config.php';

$action = $_GET['action'] ?? $_POST['action'] ?? '';

if ($action === 'weight_check') {
    require_teacher();
    $subject_id = (int) ($_GET['subject_id'] ?? $_POST['subject_id'] ?? 0);
    $uid = (int) $_SESSION['user_id'];

    if (!is_admin() && !teacher_owns_subject($uid, $subject_id)) {
        jsonResponse(['success' => false, 'message' => 'Unauthorized.']);
    }

    $info = get_subject_weight_total($subject_id);
    jsonResponse([
        'success' => true,
        'total' => round($info['total'], 2),
        'quiz_weight' => round($info['quiz_weight'], 2),
        'assignment_weight' => round($info['assignment_weight'], 2),
        'is_valid' => $info['is_valid'],
        'quiz_count' => $info['quiz_count'],
        'assignment_count' => $info['assignment_count'],
        'per_quiz_weight' => $info['per_quiz_weight'],
        'per_assignment_weight' => $info['per_assignment_weight'],
        'message' => $info['is_valid']
            ? ($info['total'] == 0
                ? 'Set category weights in My Classes → Settings.'
                : 'Category weights total 100%.')
            : 'Warning: Quizzes + Assignments total ' . round($info['total'], 1) . '% (must be 100%). Set in My Classes → Settings.',
    ]);
}

jsonResponse(['success' => false, 'message' => 'Invalid action.']);
