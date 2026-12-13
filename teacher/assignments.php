<?php
// teacher/assignments.php — retired (system is purely multiple-choice quizzes)
require_once __DIR__ . '/../includes/config.php';
require_teacher();
header('Location: ' . BASE_URL . '/teacher/quizzes.php');
exit;
