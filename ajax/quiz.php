<?php
require_once __DIR__ . '/../includes/config.php';
require_teacher();

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$teacher_id = (int) $_SESSION['user_id'];

// ── Save Quiz (Create or Update) ──
if ($action === 'save') {
    $id               = (int) ($_POST['id'] ?? 0);
    $title            = clean($_POST['title'] ?? '');
    $category         = clean($_POST['category'] ?? '');
    $time_limit       = max(1, (int) ($_POST['time_limit'] ?? 15));
    $attempts_allowed = max(1, (int) ($_POST['attempts_allowed'] ?? 1));
    $description      = clean($_POST['description'] ?? '');
    $subject_id       = (int) ($_POST['subject_id'] ?? 0);
    $questions        = is_array($_POST['questions'] ?? null) ? $_POST['questions'] : [];

    if (!$title || !$category) {
        jsonResponse(['success' => false, 'message' => 'Title and category are required.']);
    }
    if ($subject_id <= 0 || !teacher_owns_subject($teacher_id, $subject_id)) {
        jsonResponse(['success' => false, 'message' => 'Please select a valid subject.']);
    }

    $valid_questions = [];
    $seq = 0;
    foreach ($questions as $q) {
        $qText = clean($q['text'] ?? '');
        if (!$qText) {
            continue;
        }
        $opts = is_array($q['options'] ?? null) ? $q['options'] : [];
        $optIds = is_array($q['option_ids'] ?? null) ? $q['option_ids'] : [];
        $nonEmptyOpts = [];
        foreach ($opts as $i => $optText) {
            $cleanedOpt = clean($optText);
            if ($cleanedOpt === '') {
                continue;
            }
            $nonEmptyOpts[] = [
                'idx'  => (int) $i,
                'id'   => (int) ($optIds[$i] ?? 0),
                'text' => $cleanedOpt,
            ];
        }
        if (count($nonEmptyOpts) < 2) {
            continue;
        }
        $valid_questions[] = [
            'id'      => (int) ($q['id'] ?? 0),
            'order'   => $seq++,
            'text'    => $qText,
            'options' => $nonEmptyOpts,
            'correct' => (int) ($q['correct'] ?? 0),
        ];
    }
    if (count($valid_questions) === 0) {
        jsonResponse(['success' => false, 'message' => 'Add at least one complete question (2+ options).']);
    }

    if ($id > 0) {
        $owned = db_fetch_one(
            'SELECT id FROM quizzes WHERE id = ? AND teacher_id = ? LIMIT 1',
            'ii',
            $id,
            $teacher_id
        );
        if (!$owned) {
            jsonResponse(['success' => false, 'message' => 'Quiz not found or permission denied.']);
        }
    }

    mysqli_begin_transaction($conn);
    try {
        $attemptCount = 0;
        $existingQIds = [];
        $existingOpts = [];

        if ($id > 0) {
            $attRow = db_fetch_one('SELECT COUNT(*) AS c FROM results WHERE quiz_id = ? FOR UPDATE', 'i', $id);
            $attemptCount = (int) ($attRow['c'] ?? 0);

            foreach (db_fetch_all('SELECT id FROM questions WHERE quiz_id = ?', 'i', $id) as $eq) {
                $eqId = (int) $eq['id'];
                $existingQIds[$eqId] = true;
                $existingOpts[$eqId] = [];
                foreach (db_fetch_all('SELECT id, is_correct FROM options WHERE question_id = ?', 'i', $eqId) as $eo) {
                    $existingOpts[$eqId][(int) $eo['id']] = (int) $eo['is_correct'];
                }
            }

            db_execute(
                'UPDATE quizzes SET title=?, category=?, time_limit=?, attempts_allowed=?, description=?, subject_id=? WHERE id=? AND teacher_id=?',
                'ssiisiii',
                $title,
                $category,
                $time_limit,
                $attempts_allowed,
                $description,
                $subject_id,
                $id,
                $teacher_id
            );
        } else {
            $ins = db_execute(
                'INSERT INTO quizzes (teacher_id, subject_id, title, category, time_limit, attempts_allowed, description) VALUES (?,?,?,?,?,?,?)',
                'iissiis',
                $teacher_id,
                $subject_id,
                $title,
                $category,
                $time_limit,
                $attempts_allowed,
                $description
            );
            $id = (int) ($ins['insert_id'] ?? 0);
            if ($id <= 0) {
                throw new Exception('Could not create quiz.');
            }
        }

        $keptQIds = [];
        $structuralChange = false;

        foreach ($valid_questions as $q) {
            $qId = $q['id'];
            if ($qId > 0 && isset($existingQIds[$qId])) {
                db_execute(
                    'UPDATE questions SET question_text = ?, question_order = ? WHERE id = ? AND quiz_id = ?',
                    'siii',
                    $q['text'],
                    $q['order'],
                    $qId,
                    $id
                );
            } else {
                if ($attemptCount > 0) {
                    $structuralChange = true;
                }
                $res = db_execute(
                    'INSERT INTO questions (quiz_id, question_text, question_order) VALUES (?,?,?)',
                    'isi',
                    $id,
                    $q['text'],
                    $q['order']
                );
                $qId = (int) ($res['insert_id'] ?? 0);
            }
            $keptQIds[$qId] = true;

            $hasCorrect = false;
            foreach ($q['options'] as $opt) {
                if ($opt['idx'] === $q['correct']) {
                    $hasCorrect = true;
                    break;
                }
            }

            $keptOptIds = [];
            foreach ($q['options'] as $pos => $opt) {
                $isCorrect = $hasCorrect ? ($opt['idx'] === $q['correct'] ? 1 : 0) : ($pos === 0 ? 1 : 0);
                $optId = $opt['id'];
                if ($optId > 0 && isset($existingOpts[$qId][$optId])) {
                    if ($attemptCount > 0 && $existingOpts[$qId][$optId] !== $isCorrect) {
                        $structuralChange = true;
                    }
                    db_execute(
                        'UPDATE options SET option_text = ?, is_correct = ? WHERE id = ? AND question_id = ?',
                        'siii',
                        $opt['text'],
                        $isCorrect,
                        $optId,
                        $qId
                    );
                    $keptOptIds[$optId] = true;
                } else {
                    if ($attemptCount > 0) {
                        $structuralChange = true;
                    }
                    $oRes = db_execute(
                        'INSERT INTO options (question_id, option_text, is_correct) VALUES (?,?,?)',
                        'isi',
                        $qId,
                        $opt['text'],
                        $isCorrect
                    );
                    $keptOptIds[(int) ($oRes['insert_id'] ?? 0)] = true;
                }
            }

            if (isset($existingOpts[$qId])) {
                foreach (array_keys($existingOpts[$qId]) as $oldOptId) {
                    if (!isset($keptOptIds[$oldOptId])) {
                        if ($attemptCount > 0) {
                            $structuralChange = true;
                        } else {
                            db_execute('DELETE FROM options WHERE id = ? AND question_id = ?', 'ii', $oldOptId, $qId);
                        }
                    }
                }
            }
        }

        foreach (array_keys($existingQIds) as $oldQId) {
            if (!isset($keptQIds[$oldQId])) {
                if ($attemptCount > 0) {
                    $structuralChange = true;
                } else {
                    db_execute('DELETE FROM options WHERE question_id = ?', 'i', $oldQId);
                    db_execute('DELETE FROM questions WHERE id = ? AND quiz_id = ?', 'ii', $oldQId, $id);
                }
            }
        }

        if ($attemptCount > 0 && $structuralChange) {
            mysqli_rollback($conn);
            jsonResponse([
                'success' => false,
                'message' => 'This quiz already has student attempts. You can edit quiz settings or fix wording typos, but cannot add/remove questions/options or change the answer key.'
            ]);
        }

        mysqli_commit($conn);
        jsonResponse(['success' => true, 'message' => 'Quiz saved successfully!', 'quiz_id' => $id]);
    } catch (Exception $e) {
        mysqli_rollback($conn);
        jsonResponse(['success' => false, 'message' => 'Could not save quiz. Please try again.']);
    }
}

if ($action === 'delete') {
    $id = (int) ($_POST['id'] ?? 0);
    $res = db_execute('DELETE FROM quizzes WHERE id = ? AND teacher_id = ?', 'ii', $id, $teacher_id);
    if ($res && $res['affected'] > 0) {
        jsonResponse(['success' => true, 'message' => 'Quiz deleted successfully.']);
    }
    jsonResponse(['success' => false, 'message' => 'Quiz not found or permission denied.']);
}

if ($action === 'toggle_active') {
    $id = (int) ($_POST['id'] ?? 0);
    $active = (int) ($_POST['is_active'] ?? 0) === 1 ? 1 : 0;
    $res = db_execute(
        'UPDATE quizzes SET is_active = ? WHERE id = ? AND teacher_id = ?',
        'iii',
        $active,
        $id,
        $teacher_id
    );
    if ($res && $res['affected'] > 0) {
        jsonResponse(['success' => true, 'message' => $active ? 'Quiz is now visible to students.' : 'Quiz hidden from students.']);
    }
    jsonResponse(['success' => false, 'message' => 'Quiz not found or permission denied.']);
}

if ($action === 'get' && isset($_GET['id'])) {
    $id = (int) $_GET['id'];
    $quiz = db_fetch_one('SELECT * FROM quizzes WHERE id = ? AND teacher_id = ?', 'ii', $id, $teacher_id);
    if (!$quiz) {
        jsonResponse(['success' => false, 'message' => 'Quiz not found.']);
    }

    $questions = db_fetch_all('SELECT * FROM questions WHERE quiz_id = ? ORDER BY question_order', 'i', $id);
    foreach ($questions as &$q) {
        $q['options'] = db_fetch_all('SELECT * FROM options WHERE question_id = ?', 'i', (int) $q['id']);
    }
    unset($q);
    $quiz['questions'] = $questions;
    jsonResponse(['success' => true, 'quiz' => $quiz]);
}

function call_gemini_json(string $prompt, array $responseSchema): array {
    require_once __DIR__ . '/../includes/api_config.php';

    if (!defined('GEMINI_API_KEY') || GEMINI_API_KEY === '' || GEMINI_API_KEY === 'YOUR_GEMINI_API_KEY_HERE') {
        return [
            'ok'      => false,
            'message' => 'Gemini API key is not configured. Add your key in includes/api_config.php.',
        ];
    }

    $payload = [
        'contents' => [
            ['parts' => [['text' => $prompt]]]
        ],
        'generationConfig' => [
            'temperature'      => 0.7,
            'responseMimeType' => 'application/json',
            'responseSchema'   => $responseSchema,
        ],
    ];

    $modelsToTry = array_values(array_unique([
        GEMINI_MODEL,
        'gemini-flash-lite-latest',
        'gemini-3.5-flash-lite',
        'gemini-flash-latest',
        'gemini-3.5-flash',
    ]));
    $rawResponse = false;
    $curlErr     = '';
    $httpCode    = 0;

    foreach ($modelsToTry as $modelName) {
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($modelName)
             . ':generateContent';

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'X-goog-api-key: ' . GEMINI_API_KEY,
            ],
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
            CURLOPT_HTTP_VERSION   => CURL_HTTP_VERSION_1_1,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $rawResponse = curl_exec($ch);
        $curlErr     = curl_error($ch);
        $httpCode    = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($rawResponse !== false && $httpCode >= 200 && $httpCode < 300) {
            break;
        }
        if ($rawResponse !== false && !in_array($httpCode, [429, 500, 503], true)) {
            break;
        }
    }

    if ($rawResponse === false) {
        return ['ok' => false, 'message' => 'Failed to reach Gemini API: ' . $curlErr];
    }

    $decoded = json_decode($rawResponse, true);
    if ($httpCode < 200 || $httpCode >= 300) {
        $apiErr = $decoded['error']['message'] ?? ("HTTP {$httpCode}");
        return ['ok' => false, 'message' => 'Gemini API error: ' . $apiErr];
    }

    $textJson = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? '';
    $data = json_decode($textJson, true);
    if (!is_array($data)) {
        return ['ok' => false, 'message' => 'Gemini returned an unexpected response format.'];
    }

    return ['ok' => true, 'data' => $data];
}

function resolve_teacher_subject_label(int $teacher_id, int $subject_id, string $fallback = ''): string {
    if ($subject_id > 0) {
        $subj = db_fetch_one(
            'SELECT subject_code, subject_name FROM subjects WHERE id = ? AND teacher_id = ? LIMIT 1',
            'ii',
            $subject_id,
            $teacher_id
        );
        if ($subj) {
            return $subj['subject_code'] . ' - ' . $subj['subject_name'];
        }
    }
    $first = db_fetch_one(
        'SELECT subject_code, subject_name FROM subjects WHERE teacher_id = ? ORDER BY subject_name ASC LIMIT 1',
        'i',
        $teacher_id
    );
    if ($first) {
        return $first['subject_code'] . ' - ' . $first['subject_name'];
    }
    return $fallback;
}

function infer_quiz_category_from_text(string $text): string {
    $t = strtolower($text);
    if (preg_match('/\b(sql|database|dbms|rdbms|mysql|postgres|nosql|normalization)\b/', $t)) return 'Database';
    if (preg_match('/\b(html|css|web|http|rest|api|frontend|backend|javascript|php|react)\b/', $t)) return 'Web Development';
    if (preg_match('/\b(network|tcp|ip|osi|routing|subnet|dns|firewall|cyber)\b/', $t)) return 'Networking';
    if (preg_match('/\b(program|code|coding|java|python|c\+\+|oop|algorithm|data structure|integrative|event|software|it\s*\d|cs\s*\d)\b/', $t)) return 'Programming';
    return 'General';
}

function map_to_opentdb_category(string $text): int {
    $t = strtolower($text);
    if (preg_match('/\b(math|calculus|algebra|statistics|geometry|discrete)\b/', $t)) return 19; // Science: Mathematics
    if (preg_match('/\b(physics|chemistry|biology|science|anatomy|ecology)\b/', $t)) return 17; // Science & Nature
    if (preg_match('/\b(history|rizal|philippine|world war|civilization)\b/', $t)) return 23; // History
    if (preg_match('/\b(geography|earth|climate|map)\b/', $t)) return 22; // Geography
    if (preg_match('/\b(program|web|database|sql|network|computer|it\s*\d|cs\s*\d|software|code|html|css|php|javascript|python|java|integrative|event)\b/', $t)) return 18; // Science: Computers
    return 9; // General Knowledge
}

function call_opentdb_backup(string $subject_label, string $category, string $topic, string $difficulty, int $amount): array {
    $combined = trim($subject_label . ' ' . $category . ' ' . $topic);
    $otdbCat = map_to_opentdb_category($combined);
    $diffMap = ['easy' => 'easy', 'medium' => 'medium', 'hard' => 'hard'];
    $otdbDiff = $diffMap[strtolower($difficulty)] ?? '';

    $urls = [];
    if ($otdbDiff !== '') {
        $urls[] = "https://opentdb.com/api.php?amount={$amount}&category={$otdbCat}&difficulty={$otdbDiff}&type=multiple";
    }
    $urls[] = "https://opentdb.com/api.php?amount={$amount}&category={$otdbCat}&type=multiple";
    if ($otdbCat !== 9) {
        $urls[] = "https://opentdb.com/api.php?amount={$amount}&category=9&type=multiple";
    }

    $results = [];
    $lastErr = 'Backup API (Open Trivia DB) did not return questions.';
    foreach ($urls as $url) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
            CURLOPT_HTTP_VERSION   => CURL_HTTP_VERSION_1_1,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $raw  = curl_exec($ch);
        $err  = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false) {
            $lastErr = 'Failed to reach Open Trivia DB backup API: ' . $err;
            continue;
        }
        $dec = json_decode($raw, true);
        if ($code >= 200 && $code < 300 && isset($dec['response_code']) && (int) $dec['response_code'] === 0 && !empty($dec['results'])) {
            $results = $dec['results'];
            break;
        }
    }

    if (empty($results)) {
        return ['ok' => false, 'message' => $lastErr];
    }

    $questions = [];
    foreach ($results as $item) {
        $qText = html_entity_decode((string) ($item['question'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $correct = html_entity_decode((string) ($item['correct_answer'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $incorrect = is_array($item['incorrect_answers'] ?? null) ? $item['incorrect_answers'] : [];
        if ($qText === '' || $correct === '' || count($incorrect) < 1) {
            continue;
        }
        $allOpts = [['option_text' => $correct, 'is_correct' => 1]];
        foreach (array_slice($incorrect, 0, 3) as $inc) {
            $allOpts[] = [
                'option_text' => html_entity_decode((string) $inc, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'is_correct'  => 0,
            ];
        }
        shuffle($allOpts);
        $questions[] = [
            'question_text' => $qText,
            'options'       => $allOpts,
        ];
    }

    if (empty($questions)) {
        return ['ok' => false, 'message' => 'Backup API returned no usable questions.'];
    }

    $allowedCats = ['Programming', 'Web Development', 'Database', 'Networking', 'General'];
    $suggestedCat = in_array($category, $allowedCats, true) ? $category : infer_quiz_category_from_text($combined);
    $titleTopic = $topic !== '' ? $topic : ($subject_label !== '' ? $subject_label : 'General Knowledge');

    return [
        'ok'                    => true,
        'suggested_title'       => $titleTopic . ' Quiz',
        'suggested_category'    => $suggestedCat,
        'suggested_description' => "Practice multiple-choice assessment for {$subject_label} ({$difficulty} level).",
        'questions'             => $questions,
    ];
}

function fallback_subject_suggestions(string $subject_label): array {
    $cat = infer_quiz_category_from_text($subject_label);
    return [
        [
            'title'       => "{$subject_label}: Core Concepts Check",
            'topic'       => "Core Fundamentals of {$subject_label}",
            'category'    => $cat,
            'description' => "Assess students' mastery of foundational concepts in {$subject_label}.",
        ],
        [
            'title'       => "{$subject_label}: Applied Problem Solving",
            'topic'       => "Practical Applications in {$subject_label}",
            'category'    => $cat,
            'description' => "Evaluate applied understanding and real-world problem solving for {$subject_label}.",
        ],
        [
            'title'       => "{$subject_label}: Comprehensive Review Quiz",
            'topic'       => "Midterm & Final Review for {$subject_label}",
            'category'    => $cat,
            'description' => "Comprehensive review quiz covering key lessons in {$subject_label}.",
        ],
    ];
}

if ($action === 'suggest_quiz') {
    $subject_id = (int) ($_POST['subject_id'] ?? 0);
    $subject_label = resolve_teacher_subject_label($teacher_id, $subject_id, 'General Education');

    $prompt = "Suggest 3 distinct quiz ideas for a college teacher teaching the subject \"{$subject_label}\". "
            . "For each idea, provide: title (concise quiz title), topic (specific lesson/topic), "
            . "category (must be exactly one of: Programming, Web Development, Database, Networking, General), "
            . "and description (1 short sentence for students).";

    $schema = [
        'type'  => 'ARRAY',
        'items' => [
            'type'       => 'OBJECT',
            'properties' => [
                'title'       => ['type' => 'STRING'],
                'topic'       => ['type' => 'STRING'],
                'category'    => ['type' => 'STRING'],
                'description' => ['type' => 'STRING'],
            ],
            'required' => ['title', 'topic', 'category', 'description'],
        ],
    ];

    $ai = call_gemini_json($prompt, $schema);
    if (!$ai['ok']) {
        jsonResponse([
            'success'       => true,
            'subject_label' => $subject_label,
            'suggestions'   => fallback_subject_suggestions($subject_label),
            'source'        => 'fallback',
        ]);
    }

    $allowedCats = ['Programming', 'Web Development', 'Database', 'Networking', 'General'];
    $suggestions = [];
    foreach (array_slice($ai['data'], 0, 4) as $item) {
        $title = trim((string) ($item['title'] ?? ''));
        $topic = trim((string) ($item['topic'] ?? ''));
        $cat   = trim((string) ($item['category'] ?? 'General'));
        $desc  = trim((string) ($item['description'] ?? ''));
        if ($title === '' || $topic === '') {
            continue;
        }
        if (!in_array($cat, $allowedCats, true)) {
            $cat = 'General';
        }
        $suggestions[] = [
            'title'       => $title,
            'topic'       => $topic,
            'category'    => $cat,
            'description' => $desc,
        ];
    }

    if (count($suggestions) === 0) {
        jsonResponse(['success' => false, 'message' => 'Could not generate quiz suggestions.']);
    }

    jsonResponse([
        'success'       => true,
        'subject_label' => $subject_label,
        'suggestions'   => $suggestions,
    ]);
}

if ($action === 'generate_ai') {
    $subject_id = (int) ($_POST['subject_id'] ?? 0);
    $category   = clean($_POST['category'] ?? '');
    $topic      = clean($_POST['topic'] ?? '');
    $difficulty = clean($_POST['difficulty'] ?? 'Medium');
    $amount     = max(1, min(15, (int) ($_POST['amount'] ?? 5)));
    $api_source = strtolower(trim((string) ($_POST['api_source'] ?? 'auto')));
    if (!in_array($api_source, ['auto', 'gemini', 'opentdb'], true)) {
        $api_source = 'auto';
    }

    $subject_label = resolve_teacher_subject_label($teacher_id, $subject_id, $category ?: 'General Education');
    if ($topic === '' && $subject_label === '') {
        jsonResponse(['success' => false, 'message' => 'Please select a subject or enter a topic.']);
    }

    // Direct backup API mode (Open Trivia DB)
    if ($api_source === 'opentdb') {
        $bk = call_opentdb_backup($subject_label, $category, $topic, $difficulty, $amount);
        if (!$bk['ok']) {
            jsonResponse(['success' => false, 'message' => $bk['message']]);
        }
        jsonResponse([
            'success'               => true,
            'source'                => 'opentdb',
            'suggested_title'       => $bk['suggested_title'],
            'suggested_category'    => $bk['suggested_category'],
            'suggested_description' => $bk['suggested_description'],
            'questions'             => $bk['questions'],
            'message'               => 'Generated ' . count($bk['questions']) . ' questions using Open Trivia DB (Backup API).'
        ]);
    }

    $topicClause = $topic !== ''
        ? "focusing on \"{$topic}\""
        : "picking an essential core topic from this subject";

    $prompt = "Create a {$difficulty}-level quiz for the college subject \"{$subject_label}\", {$topicClause}. "
            . "Return suggested_title (a concise quiz title), suggested_category (must be exactly one of: Programming, Web Development, Database, Networking, General), "
            . "suggested_description (1 short sentence describing the quiz for students), and {$amount} multiple-choice questions. "
            . "Each question must have exactly 4 distinct options and exactly 1 correct answer (correct_index from 0 to 3).";

    $schema = [
        'type'       => 'OBJECT',
        'properties' => [
            'suggested_title'       => ['type' => 'STRING'],
            'suggested_category'    => ['type' => 'STRING'],
            'suggested_description' => ['type' => 'STRING'],
            'questions'             => [
                'type'  => 'ARRAY',
                'items' => [
                    'type'       => 'OBJECT',
                    'properties' => [
                        'question'      => ['type' => 'STRING'],
                        'options'       => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                        'correct_index' => ['type' => 'INTEGER'],
                    ],
                    'required' => ['question', 'options', 'correct_index'],
                ],
            ],
        ],
        'required' => ['suggested_title', 'suggested_category', 'suggested_description', 'questions'],
    ];

    $ai = call_gemini_json($prompt, $schema);
    if (!$ai['ok']) {
        if ($api_source === 'auto') {
            $bk = call_opentdb_backup($subject_label, $category, $topic, $difficulty, $amount);
            if ($bk['ok']) {
                jsonResponse([
                    'success'               => true,
                    'source'                => 'opentdb_fallback',
                    'suggested_title'       => $bk['suggested_title'],
                    'suggested_category'    => $bk['suggested_category'],
                    'suggested_description' => $bk['suggested_description'],
                    'questions'             => $bk['questions'],
                    'message'               => 'Gemini API was temporarily busy — generated ' . count($bk['questions']) . ' questions using Open Trivia DB (Backup API).'
                ]);
            }
        }
        jsonResponse(['success' => false, 'message' => $ai['message']]);
    }

    $payloadData = $ai['data'];
    $items = $payloadData['questions'] ?? [];
    if (!is_array($items) || count($items) === 0) {
        jsonResponse(['success' => false, 'message' => 'No valid questions were generated. Try a more specific topic.']);
    }

    $questions = [];
    foreach ($items as $item) {
        $qText = trim((string) ($item['question'] ?? ''));
        $opts  = $item['options'] ?? [];
        $cIdx  = (int) ($item['correct_index'] ?? 0);
        if ($qText === '' || !is_array($opts) || count($opts) < 2) {
            continue;
        }
        $opts = array_slice(array_values($opts), 0, 4);
        if ($cIdx < 0 || $cIdx >= count($opts)) {
            $cIdx = 0;
        }
        $formattedOpts = [];
        foreach ($opts as $i => $optText) {
            $formattedOpts[] = [
                'option_text' => trim((string) $optText),
                'is_correct'  => ($i === $cIdx) ? 1 : 0,
            ];
        }
        $questions[] = [
            'question_text' => $qText,
            'options'       => $formattedOpts,
        ];
    }

    if (count($questions) === 0) {
        jsonResponse(['success' => false, 'message' => 'No valid questions were generated. Try a more specific topic.']);
    }

    $allowedCats = ['Programming', 'Web Development', 'Database', 'Networking', 'General'];
    $suggestedCat = trim((string) ($payloadData['suggested_category'] ?? 'General'));
    if (!in_array($suggestedCat, $allowedCats, true)) {
        $suggestedCat = 'General';
    }

    jsonResponse([
        'success'               => true,
        'suggested_title'       => trim((string) ($payloadData['suggested_title'] ?? '')),
        'suggested_category'    => $suggestedCat,
        'suggested_description' => trim((string) ($payloadData['suggested_description'] ?? '')),
        'questions'             => $questions,
        'message'               => 'Generated ' . count($questions) . ' questions with Gemini AI.'
    ]);
}

jsonResponse(['success' => false, 'message' => 'Invalid action.']);
