<?php
// ajax/assignment.php — retired (system is purely multiple-choice quizzes)
require_once __DIR__ . '/../includes/config.php';
require_login();
jsonResponse(['success' => false, 'message' => 'Assignments are disabled in this multiple-choice quiz system.'], 410);
