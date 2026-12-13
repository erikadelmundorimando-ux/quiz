<?php
// student/assignments.php — retired (system is purely multiple-choice quizzes)
require_once __DIR__ . '/../includes/config.php';
require_student();
header('Location: ' . BASE_URL . '/student/quizzes.php');
exit;
