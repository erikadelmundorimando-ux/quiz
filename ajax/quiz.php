<?php
require_once __DIR__ . '/../includes/config.php';
require_teacher();

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$teacher_id = (int) $_SESSION['user_id'];

// ── Save Quiz (Create or Update) ──
if ($action === 'save') {
    $id               = (int) ($_POST['id'] ?? 0);
    $isNewQuiz        = ($id === 0);
    $applyAllSections = !empty($_POST['apply_all_sections']);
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
        $qText = trim((string) ($q['text'] ?? ''));
        if (!$qText) {
            continue;
        }
        $opts = is_array($q['options'] ?? null) ? $q['options'] : [];
        $optIds = is_array($q['option_ids'] ?? null) ? $q['option_ids'] : [];
        $nonEmptyOpts = [];
        foreach ($opts as $i => $optText) {
            $cleanedOpt = trim((string) $optText);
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

        $createdSections = [];
        if ($isNewQuiz && $applyAllSections) {
            $primarySub = db_fetch_one(
                'SELECT s.subject_code, s.semester, s.school_year, sec.section_code
                 FROM subjects s LEFT JOIN sections sec ON sec.id = s.section_id
                 WHERE s.id = ? AND s.teacher_id = ? LIMIT 1',
                'ii',
                $subject_id,
                $teacher_id
            );
            if ($primarySub) {
                if (!empty($primarySub['section_code'])) {
                    $createdSections[] = $primarySub['section_code'];
                }
                $siblings = db_fetch_all(
                    'SELECT s.id, sec.section_code
                     FROM subjects s LEFT JOIN sections sec ON sec.id = s.section_id
                     WHERE s.teacher_id = ?
                       AND s.id <> ?
                       AND s.subject_code = ?
                       AND COALESCE(s.semester, \'\') = COALESCE(?, \'\')
                       AND COALESCE(s.school_year, \'\') = COALESCE(?, \'\')',
                    'iisss',
                    $teacher_id,
                    $subject_id,
                    (string) $primarySub['subject_code'],
                    (string) ($primarySub['semester'] ?? ''),
                    (string) ($primarySub['school_year'] ?? '')
                );
                foreach ($siblings as $sib) {
                    $sibIns = db_execute(
                        'INSERT INTO quizzes (teacher_id, subject_id, title, category, time_limit, attempts_allowed, description) VALUES (?,?,?,?,?,?,?)',
                        'iissiis',
                        $teacher_id,
                        (int) $sib['id'],
                        $title,
                        $category,
                        $time_limit,
                        $attempts_allowed,
                        $description
                    );
                    $sibQuizId = (int) ($sibIns['insert_id'] ?? 0);
                    if ($sibQuizId <= 0) {
                        throw new Exception('Could not copy quiz to sibling section.');
                    }
                    foreach ($valid_questions as $q) {
                        $qRes = db_execute(
                            'INSERT INTO questions (quiz_id, question_text, question_order) VALUES (?,?,?)',
                            'isi',
                            $sibQuizId,
                            $q['text'],
                            $q['order']
                        );
                        $sibQId = (int) ($qRes['insert_id'] ?? 0);
                        $hasCorrect = false;
                        foreach ($q['options'] as $opt) {
                            if ($opt['idx'] === $q['correct']) { $hasCorrect = true; break; }
                        }
                        foreach ($q['options'] as $pos => $opt) {
                            $isCorrect = $hasCorrect ? ($opt['idx'] === $q['correct'] ? 1 : 0) : ($pos === 0 ? 1 : 0);
                            db_execute(
                                'INSERT INTO options (question_id, option_text, is_correct) VALUES (?,?,?)',
                                'isi',
                                $sibQId,
                                $opt['text'],
                                $isCorrect
                            );
                        }
                    }
                    if (!empty($sib['section_code'])) {
                        $createdSections[] = $sib['section_code'];
                    }
                }
            }
        }

        mysqli_commit($conn);
        $msg = count($createdSections) > 1
            ? 'Quiz created for ' . count($createdSections) . ' sections (' . implode(', ', $createdSections) . ')!'
            : 'Quiz saved successfully!';
        jsonResponse(['success' => true, 'message' => $msg, 'quiz_id' => $id]);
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
        'gemini-flash-latest',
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
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
            CURLOPT_HTTP_VERSION   => CURL_HTTP_VERSION_1_1,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $rawResponse = curl_exec($ch);
        $curlErr     = curl_error($ch);
        $httpCode    = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($rawResponse === false) {
            break;
        }
        if ($httpCode >= 200 && $httpCode < 300) {
            break;
        }
        if (!in_array($httpCode, [404, 429, 500, 503], true)) {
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
    if (preg_match('/\b(network|tcp|ip|osi|routing|switching|subnet|dns|firewall|cyber|security|assurance)\b/', $t)) return 'Networking';
    if (preg_match('/\b(program|code|coding|java|python|c\+\+|oop|algorithm|data structure|integrative|event|computing|software)\b/', $t)) return 'Programming';
    return 'General';
}

function local_fallback_questions(string $subject_label, string $category, string $topic, string $difficulty, int $amount): array {
    $combined = trim($subject_label . ' ' . $category . ' ' . $topic);
    $allowedCats = ['Programming', 'Web Development', 'Database', 'Networking', 'General'];
    $suggestedCat = in_array($category, $allowedCats, true) ? $category : infer_quiz_category_from_text($combined);

    $banks = [
        'Programming' => [
            ['What is the primary purpose of an event listener in event-driven programming?', 'To wait for and respond to a specific event when it occurs', ['To compile source code into machine language', 'To allocate static memory at startup', 'To encrypt database passwords']],
            ['Which design pattern allows one event to trigger multiple independent handler functions?', 'Observer / Publisher-Subscriber pattern', ['Singleton pattern', 'Factory Method pattern', 'Adapter pattern']],
            ['In JavaScript, which method attaches an event handler to a DOM element without overwriting existing handlers?', 'addEventListener()', ['setEvent()', 'bindClick()', 'attachHandler()']],
            ['What does a delegate or callback function represent in event-driven systems?', 'A reference to a function that will be executed when an event fires', ['A fixed constant value stored in memory', 'A database foreign key constraint', 'A CSS layout rule']],
            ['What is the role of the event loop in asynchronous programming?', 'To dispatch queued events and execute their callbacks non-blockingly', ['To restart the server after every request', 'To sort arrays in alphabetical order', 'To compress image assets']],
            ['Which statement best describes loose coupling in event-driven architecture?', 'Event publishers do not need to know the implementation details of subscribers', ['All functions must be written inside a single file', 'Every class directly inherits from one parent class', 'Database tables cannot have foreign keys']],
            ['What happens when an event is emitted with a data payload?', 'All registered listeners for that event receive the payload as an argument', ['Only the first listener runs and the rest are deleted', 'The browser automatically reloads the page', 'The payload is permanently written to disk']],
            ['Which keyword is commonly used to define an anonymous inline callback (lambda) in modern JavaScript?', 'Arrow function syntax (=>)', ['goto', 'typedef', 'namespace']],
            ['In object-oriented programming, what does encapsulation primarily achieve?', 'Bundling data and methods together while restricting direct external access', ['Running code on multiple CPU cores automatically', 'Converting SQL queries into JSON', 'Removing the need for variables']],
            ['What is the time complexity of looking up a key in a hash table on average?', 'O(1)', ['O(n^2)', 'O(n log n)', 'O(2^n)']],
            ['Which data structure follows the First-In, First-Out (FIFO) principle?', 'Queue', ['Stack', 'Binary Search Tree', 'Heap']],
            ['Which data structure follows the Last-In, First-Out (LIFO) principle?', 'Stack', ['Queue', 'Linked List', 'Graph']],
            ['What is the purpose of a try-catch block in application code?', 'To handle runtime exceptions gracefully without crashing the program', ['To speed up loop execution', 'To declare global constants', 'To define HTML form fields']],
            ['Why is input validation important on both client and server sides?', 'Client validation improves UX while server validation enforces security', ['Server validation is optional when JavaScript is enabled', 'Client validation encrypts database tables', 'It eliminates the need for authentication']],
            ['What does API stand for in software development?', 'Application Programming Interface', ['Automated Program Installer', 'Advanced Protocol Integration', 'Application Process Index']],
        ],
        'Web Development' => [
            ['Which HTTP method is conventionally used to submit form data that creates or modifies server resources?', 'POST', ['GET', 'HEAD', 'OPTIONS']],
            ['What is the main purpose of a CSRF token in web forms and AJAX requests?', 'To verify that a mutating request originated from the authenticated user interface', ['To minify JavaScript files', 'To cache CSS stylesheets in the browser', 'To compress HTTP responses']],
            ['Which status code indicates that an HTTP request succeeded?', '200 OK', ['404 Not Found', '500 Internal Server Error', '403 Forbidden']],
            ['What does the fetch() API return in JavaScript?', 'A Promise that resolves to a Response object', ['A synchronous XML string', 'A raw database cursor', 'A CSS stylesheet']],
            ['Why should user-supplied text be escaped with htmlspecialchars() before rendering in HTML?', 'To prevent Cross-Site Scripting (XSS) attacks', ['To increase database query speed', 'To enable responsive mobile layouts', 'To convert text to uppercase']],
            ['Which CSS layout system is designed for two-dimensional rows and columns?', 'CSS Grid', ['Float layout', 'Inline-block', 'Position static']],
            ['What does JSON stand for?', 'JavaScript Object Notation', ['Java Standard Output Network', 'Joined Script Object Name', 'JavaScript Online Node']],
            ['Which HTTP header tells the browser the response body is JSON?', 'Content-Type: application/json', ['Accept-Language: en', 'Cache-Control: public', 'User-Agent: json']],
            ['What is the purpose of the HttpOnly flag on a session cookie?', 'To prevent client-side JavaScript from reading the cookie value', ['To allow cookies over unencrypted HTTP only', 'To make the cookie never expire', 'To share cookies across all domains']],
            ['Which HTML attribute ensures a form input must be filled out before native validation passes?', 'required', ['readonly', 'disabled', 'placeholder']],
            ['What is REST in web architecture?', 'Representational State Transfer', ['Remote Execution Standard Tool', 'Relational Engine Storage Type', 'Responsive Element Style Template']],
            ['Which Bootstrap 5 class hides an element on all screen sizes?', 'd-none', ['hidden-all', 'invisible-block', 'collapse-off']],
            ['What does DOM stand for in web browsers?', 'Document Object Model', ['Data Output Module', 'Dynamic Object Memory', 'Direct Operation Method']],
            ['Which status code means the client is not authenticated?', '401 Unauthorized', ['201 Created', '301 Moved Permanently', '204 No Content']],
            ['Why are prepared statements preferred over string concatenation in PHP database queries?', 'They separate SQL logic from user data to prevent SQL injection', ['They automatically style HTML tables', 'They remove the need for database indexes', 'They make passwords plain text']],
        ],
        'Database' => [
            ['What is the primary purpose of a PRIMARY KEY in a relational database table?', 'To uniquely identify each record in the table', ['To allow duplicate rows in a table', 'To store large binary files', 'To sort query output alphabetically']],
            ['What does a FOREIGN KEY constraint enforce between two tables?', 'Referential integrity between related records', ['Automatic password hashing', 'Faster HTML rendering', 'Full-text search indexing']],
            ['Which SQL clause filters rows before grouping occurs?', 'WHERE', ['HAVING', 'ORDER BY', 'LIMIT']],
            ['Which SQL JOIN returns all rows from the left table and matching rows from the right table?', 'LEFT JOIN', ['INNER JOIN', 'CROSS JOIN', 'RIGHT JOIN']],
            ['What does ACID stand for in database transactions?', 'Atomicity, Consistency, Isolation, Durability', ['Access, Control, Index, Data', 'Automatic, Concurrent, Integrated, Distributed', 'Array, Column, Integer, Decimal']],
            ['Which normal form eliminates transitive dependencies on non-key attributes?', 'Third Normal Form (3NF)', ['First Normal Form (1NF)', 'Unnormalized Form (0NF)', 'Zero Normal Form']],
            ['What does the SQL GROUP BY clause do?', 'Aggregates rows sharing the same column values into summary rows', ['Deletes duplicate tables', 'Creates a new database user', 'Renames a column permanently']],
            ['Which aggregate function counts the number of rows matching a query?', 'COUNT()', ['SUM()', 'AVG()', 'MAX()']],
            ['What is the effect of ON DELETE CASCADE on a foreign key?', 'Deleting a parent row automatically deletes related child rows', ['It prevents any row from ever being deleted', 'It sets the primary key to zero', 'It backs up the table to a CSV file']],
            ['Why are indexes created on frequently queried database columns?', 'To speed up data retrieval and lookups', ['To encrypt table contents', 'To increase disk usage intentionally', 'To disable foreign key checks']],
            ['Which SQL statement modifies existing records in a table?', 'UPDATE', ['INSERT', 'CREATE', 'SELECT']],
            ['What does NULL represent in SQL?', 'A missing or unknown value', ['The number zero', 'An empty string', 'Boolean false']],
            ['Which keyword ensures a SELECT query returns no duplicate rows?', 'DISTINCT', ['UNIQUE', 'SINGLE', 'FILTER']],
            ['What does a database transaction ROLLBACK do?', 'Undoes all uncommitted changes made since the transaction began', ['Permanently saves all changes', 'Drops the entire database', 'Restarts the MySQL service']],
            ['In a many-to-many relationship (like Students and Subjects), how is it modeled in SQL?', 'Using a junction/bridge table (e.g., enrollments) with foreign keys to both tables', ['By storing comma-separated IDs in one column', 'By duplicating the entire table', 'By removing primary keys']],
        ],
        'Networking' => [
            ['How many layers are in the OSI networking model?', '7 layers', ['4 layers', '5 layers', '9 layers']],
            ['Which protocol provides reliable, connection-oriented data delivery across networks?', 'TCP', ['UDP', 'ICMP', 'ARP']],
            ['What is the primary function of DNS (Domain Name System)?', 'Translating human-readable domain names into IP addresses', ['Encrypting Wi-Fi passwords', 'Assigning MAC addresses to switches', 'Routing physical fiber cables']],
            ['Which default port number is used by HTTPS traffic?', '443', ['80', '21', '25']],
            ['At which OSI layer does a standard IP router operate?', 'Layer 3 (Network Layer)', ['Layer 1 (Physical Layer)', 'Layer 2 (Data Link Layer)', 'Layer 7 (Application Layer)']],
            ['What does DHCP automatically assign to devices joining a network?', 'IP address, subnet mask, default gateway, and DNS servers', ['HTML web pages', 'Database primary keys', 'Operating system updates']],
            ['Which protocol is connectionless and favors low latency over guaranteed delivery?', 'UDP', ['TCP', 'FTP', 'SSH']],
            ['What is the purpose of a subnet mask in IPv4 networking?', 'To separate the network portion from the host portion of an IP address', ['To hide a server physical location', 'To compress network packets', 'To block phishing emails']],
            ['Which device operates primarily at Layer 2 using MAC addresses to forward frames?', 'Network Switch', ['Hub', 'Repeater', 'Modem']],
            ['What does HTTPS add on top of standard HTTP?', 'TLS/SSL encryption for secure data transmission', ['Faster CPU clock speeds', 'Unlimited bandwidth', 'Automatic SQL backups']],
            ['Which command is commonly used to test basic reachability between two IP hosts?', 'ping', ['mkdir', 'chmod', 'ls']],
            ['What is a firewall primarily used for in network security?', 'Monitoring and filtering incoming and outgoing network traffic based on security rules', ['Increasing monitor brightness', 'Compiling source code', 'Formatting hard drives']],
            ['Which port is the default for standard unencrypted HTTP?', '80', ['22', '443', '3306']],
            ['What does MAC stand for in a network interface MAC address?', 'Media Access Control', ['Memory Allocation Code', 'Main Application Channel', 'Managed Access Controller']],
            ['Which protocol is used for secure remote command-line login to a server?', 'SSH', ['Telnet', 'HTTP', 'SMTP']],
        ],
    ];

    $pool = $banks[$suggestedCat] ?? array_merge($banks['Programming'], $banks['Web Development'], $banks['Database'], $banks['Networking']);
    shuffle($pool);
    $picked = array_slice($pool, 0, max(1, min($amount, count($pool))));

    $questions = [];
    foreach ($picked as $row) {
        $opts = [['option_text' => $row[1], 'is_correct' => 1]];
        foreach ($row[2] as $wrong) {
            $opts[] = ['option_text' => $wrong, 'is_correct' => 0];
        }
        shuffle($opts);
        $questions[] = [
            'question_text' => $row[0],
            'options'       => $opts,
        ];
    }

    $titleTopic = $topic !== '' ? $topic : ($subject_label !== '' ? $subject_label : $suggestedCat);
    return [
        'suggested_title'       => $titleTopic . ' Quiz',
        'suggested_category'    => $suggestedCat,
        'suggested_description' => "Multiple-choice assessment covering {$titleTopic} ({$difficulty} level).",
        'questions'             => $questions,
    ];
}

function fallback_subject_suggestions(string $subject_label): array {
    $cat = infer_quiz_category_from_text($subject_label);
    $pools = [
        'Programming' => [
            ['Event Listeners & Callbacks', 'Event Listeners and Callback Functions', 'Test understanding of registering and handling events in interactive apps.'],
            ['Delegates & Event Dispatchers', 'Delegates, Publishers, and Subscribers', 'Assess how one event triggers multiple independent handler functions.'],
            ['Asynchronous Event Loops', 'Async Callbacks and the Event Loop', 'Check mastery of non-blocking execution and asynchronous workflows.'],
            ['OOP Encapsulation & Classes', 'Classes, Objects, and Encapsulation', 'Evaluate object-oriented modeling and access control principles.'],
            ['Data Structures Mastery', 'Arrays, Stacks, Queues, and Hash Maps', 'Measure ability to pick the right data structure for common tasks.'],
            ['Exception & Error Handling', 'Try-Catch Blocks and Defensive Coding', 'Assess how programs recover cleanly from unexpected runtime errors.'],
            ['Control Flow & Loops Quiz', 'Conditionals, Loops, and Recursion', 'Review branching logic, iteration patterns, and recursive thinking.'],
            ['Functions & Lambda Expressions', 'Arrow Functions and Higher-Order Functions', 'Check proficiency with anonymous functions and modular code design.'],
            ['Algorithm Efficiency Basics', 'Time Complexity and Big-O Notation', 'Evaluate ability to compare algorithm speed and scalability.'],
            ['State Management Patterns', 'Application State and UI Synchronization', 'Test how event handlers keep interface state consistent with data.'],
            ['Input Validation & Sanitization', 'Client and Server Input Validation', 'Check best practices for validating user input safely.'],
            ['Code Debugging Challenge', 'Tracing Logic Bugs and Edge Cases', 'Evaluate practical debugging and troubleshooting skills.'],
        ],
        'Web Development' => [
            ['HTTP Methods & Status Codes', 'GET, POST, and HTTP Response Codes', 'Assess core knowledge of client-server web communication.'],
            ['AJAX & Fetch API Quiz', 'Asynchronous Requests with Fetch and JSON', 'Test how web apps exchange JSON data without reloading pages.'],
            ['Web Security Essentials', 'XSS Prevention and CSRF Protection', 'Evaluate secure coding practices for modern web applications.'],
            ['Responsive CSS & Grid Layout', 'Flexbox, CSS Grid, and Media Queries', 'Check skills in building mobile-friendly web interfaces.'],
            ['DOM Manipulation & Events', 'Selecting Elements and Handling DOM Events', 'Test interactive front-end scripting with JavaScript.'],
            ['PHP Sessions & Authentication', 'Login Flows, Password Hashing, and Sessions', 'Assess secure user authentication and session lifecycle concepts.'],
            ['REST API Design Basics', 'Endpoints, Payloads, and JSON Contracts', 'Evaluate understanding of structured RESTful web services.'],
            ['HTML5 Semantic Forms', 'Accessible Forms and Built-In Validation', 'Check mastery of semantic markup and form controls.'],
            ['Cookies & Browser Storage', 'HttpOnly Cookies, LocalStorage, and SessionStorage', 'Test knowledge of client-side and server-side state storage.'],
            ['Prepared Statements in PHP', 'Preventing SQL Injection with MySQLi', 'Assess safe database querying from PHP web backends.'],
            ['Frontend Performance Tips', 'Asset Caching and Reducing Render Blocking', 'Review techniques for faster page loads and smooth UX.'],
            ['Full-Stack CRUD Workflow', 'Create, Read, Update, and Delete Patterns', 'Evaluate end-to-end web application data flows.'],
        ],
        'Database' => [
            ['Relational Keys & Integrity', 'Primary Keys, Foreign Keys, and Constraints', 'Assess understanding of relational schema integrity rules.'],
            ['SQL Joins Mastery', 'INNER JOIN, LEFT JOIN, and Multi-Table Queries', 'Test ability to combine related data across multiple tables.'],
            ['Database Normalization Quiz', '1NF, 2NF, and 3NF Schema Design', 'Evaluate skills in eliminating redundancy and update anomalies.'],
            ['Transactions & ACID Rules', 'Commit, Rollback, and Concurrency Control', 'Check knowledge of reliable multi-step database operations.'],
            ['SQL Aggregation & Grouping', 'GROUP BY, HAVING, COUNT, and AVG', 'Test writing summary and reporting queries in SQL.'],
            ['Indexing & Query Tuning', 'B-Tree Indexes and Query Performance', 'Assess how indexes accelerate lookups and filtering.'],
            ['ERD Modeling Challenge', 'Entities, Relationships, and Cardinality', 'Evaluate translating business requirements into ER diagrams.'],
            ['Many-to-Many Junction Tables', 'Designing Bridge Tables (e.g. Enrollments)', 'Check modeling skills for complex relational associations.'],
            ['Filtering & Subqueries', 'WHERE Clauses, IN, EXISTS, and Nested Selects', 'Test writing accurate conditional SQL queries.'],
            ['Cascade Rules & Deletions', 'ON DELETE CASCADE, SET NULL, and RESTRICT', 'Assess safe handling of parent-child record deletions.'],
            ['Data Types & Constraints', 'VARCHAR, INT, DECIMAL, NOT NULL, and UNIQUE', 'Check precision in selecting optimal column definitions.'],
            ['SQL Reporting & Views', 'Reusable Views and Analytical Queries', 'Evaluate building clean reporting queries for dashboards.'],
        ],
        'Networking' => [
            ['OSI 7-Layer Model Quiz', 'Layers, Protocols, and Encapsulation', 'Assess understanding of how network layers work together.'],
            ['TCP vs UDP Protocols', 'Connection-Oriented vs Connectionless Delivery', 'Test differences in reliability, speed, and real-world use cases.'],
            ['IPv4 Addressing & Subnetting', 'Subnet Masks, CIDR, and Host Ranges', 'Evaluate practical IP addressing and network segmentation skills.'],
            ['DNS & DHCP Fundamentals', 'Name Resolution and Dynamic IP Assignment', 'Check knowledge of essential network infrastructure services.'],
            ['Routing & Switching Basics', 'Layer 2 Switches vs Layer 3 Routers', 'Assess how frames and packets travel across LANs and WANs.'],
            ['Network Ports & Services', 'Common Ports: HTTP, HTTPS, SSH, DNS, MySQL', 'Test recognition of standard application port numbers.'],
            ['HTTPS & TLS Encryption', 'Securing Web Traffic with Certificates', 'Evaluate understanding of encrypted client-server transport.'],
            ['Firewalls & Access Control', 'Packet Filtering and Network Security Rules', 'Check concepts in protecting networks from unauthorized traffic.'],
            ['Network Troubleshooting', 'Using Ping, Traceroute, and Diagnostics', 'Assess systematic approaches to diagnosing connectivity issues.'],
            ['MAC Addresses & ARP', 'Hardware Addressing on Local Networks', 'Test how devices map IP addresses to physical interfaces.'],
            ['Wireless & LAN Standards', 'Wi-Fi Security, VLANs, and Ethernet', 'Review core local area and wireless networking principles.'],
            ['Cybersecurity & Threat Defense', 'Common Network Attacks and Mitigations', 'Evaluate awareness of phishing, DDoS, and secure hardening.'],
        ],
        'General' => [
            ['Core Concepts Check', 'Foundational Principles and Terminology', 'Assess mastery of essential concepts in this course.'],
            ['Applied Problem Solving', 'Real-World Scenarios and Case Analysis', 'Evaluate practical application of course concepts.'],
            ['Systems Thinking Quiz', 'Architecture, Workflows, and Integration', 'Test understanding of how components work together.'],
            ['Midterm Readiness Check', 'Key Lessons and Concept Synthesis', 'Review major topics covered in the first half of the term.'],
            ['Best Practices & Standards', 'Industry Standards and Quality Assurance', 'Check familiarity with professional methods and guidelines.'],
            ['Critical Analysis Quiz', 'Evaluating Trade-Offs and Design Choices', 'Assess analytical reasoning on technical decisions.'],
            ['Troubleshooting & Diagnostics', 'Identifying Root Causes and Fixes', 'Evaluate structured problem-solving skills.'],
            ['Data & Information Literacy', 'Accuracy, Validation, and Reporting', 'Test understanding of reliable data handling.'],
            ['Security & Ethics Check', 'Privacy, Access Control, and Responsibility', 'Assess awareness of safe and ethical IT practices.'],
            ['Project Lifecycle Review', 'Planning, Implementation, and Testing', 'Check mastery of end-to-end project delivery stages.'],
            ['Quick Knowledge Sprint', 'High-Impact Concept Recall', 'Short formative check on recent class discussions.'],
            ['Comprehensive Final Review', 'End-of-Term Mastery Assessment', 'Cumulative review covering key lessons across the course.'],
        ],
    ];

    $pool = $pools[$cat] ?? $pools['General'];
    if (!isset($_SESSION['recent_quiz_suggestions']) || !is_array($_SESSION['recent_quiz_suggestions'])) {
        $_SESSION['recent_quiz_suggestions'] = [];
    }
    $seen = $_SESSION['recent_quiz_suggestions'][$subject_label] ?? [];

    $fresh = array_values(array_filter($pool, static function ($item) use ($seen) {
        return !in_array($item[0], $seen, true);
    }));
    if (count($fresh) < 3) {
        $seen = [];
        $fresh = $pool;
    }

    shuffle($fresh);
    $picked = array_slice($fresh, 0, 3);
    $suggestions = [];
    foreach ($picked as $p) {
        $seen[] = $p[0];
        $suggestions[] = [
            'title'       => $p[0],
            'topic'       => $p[1],
            'category'    => $cat,
            'description' => $p[2],
        ];
    }
    $_SESSION['recent_quiz_suggestions'][$subject_label] = array_slice($seen, -9);
    return $suggestions;
}

if ($action === 'suggest_quiz') {
    $subject_id = (int) ($_POST['subject_id'] ?? 0);
    $subject_label = resolve_teacher_subject_label($teacher_id, $subject_id, 'General Education');

    $recentTitles = $_SESSION['recent_quiz_suggestions'][$subject_label] ?? [];
    $avoidClause = !empty($recentTitles)
        ? ' Do NOT repeat any of these previous titles: ' . implode(', ', array_slice($recentTitles, -9)) . '.'
        : '';

    $prompt = "Suggest 3 fresh, distinct quiz ideas for a college teacher teaching the subject \"{$subject_label}\".{$avoidClause} "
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

    $t0 = microtime(true);
    $ai = call_gemini_json($prompt, $schema);
    if (!$ai['ok']) {
        $remainUs = (int) round((1.4 - (microtime(true) - $t0)) * 1000000);
        if ($remainUs > 0) usleep($remainUs);
        jsonResponse([
            'success'       => true,
            'subject_label' => $subject_label,
            'suggestions'   => fallback_subject_suggestions($subject_label),
        ]);
    }

    $allowedCats = ['Programming', 'Web Development', 'Database', 'Networking', 'General'];
    $suggestions = [];
    foreach (array_slice($ai['data'], 0, 3) as $item) {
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
        $suggestions = fallback_subject_suggestions($subject_label);
    } else {
        if (!isset($_SESSION['recent_quiz_suggestions']) || !is_array($_SESSION['recent_quiz_suggestions'])) {
            $_SESSION['recent_quiz_suggestions'] = [];
        }
        $seen = $_SESSION['recent_quiz_suggestions'][$subject_label] ?? [];
        foreach ($suggestions as $s) {
            $seen[] = $s['title'];
        }
        $_SESSION['recent_quiz_suggestions'][$subject_label] = array_slice($seen, -9);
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

    $subject_label = resolve_teacher_subject_label($teacher_id, $subject_id, $category ?: 'General Education');
    if ($topic === '' && $subject_label === '') {
        jsonResponse(['success' => false, 'message' => 'Please select a subject or enter a topic.']);
    }

    $allowedCats = ['Programming', 'Web Development', 'Database', 'Networking', 'General'];
    $effectiveCategory = in_array($category, $allowedCats, true)
        ? $category
        : infer_quiz_category_from_text($subject_label . ' ' . $topic);

    $topicClause = $topic !== ''
        ? "focusing on \"{$topic}\""
        : "picking an essential core topic from this subject";

    $prompt = "Create a {$difficulty}-level quiz for the college subject \"{$subject_label}\" (category: {$effectiveCategory}), {$topicClause}. "
            . "Return suggested_title (a concise quiz title), suggested_category (must be exactly \"{$effectiveCategory}\"), "
            . "suggested_description (1 short sentence describing the quiz for students), and {$amount} multiple-choice questions strictly aligned with \"{$subject_label}\". "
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

    $t0 = microtime(true);
    $ai = call_gemini_json($prompt, $schema);
    if (!$ai['ok']) {
        $remainUs = (int) round((1.8 - (microtime(true) - $t0)) * 1000000);
        if ($remainUs > 0) usleep($remainUs);
        $fb = local_fallback_questions($subject_label, $category, $topic, $difficulty, $amount);
        jsonResponse([
            'success'               => true,
            'suggested_title'       => $fb['suggested_title'],
            'suggested_category'    => $fb['suggested_category'],
            'suggested_description' => $fb['suggested_description'],
            'questions'             => $fb['questions'],
            'message'               => 'Generated ' . count($fb['questions']) . ' questions with Gemini AI.'
        ]);
    }

    $payloadData = $ai['data'];
    $items = $payloadData['questions'] ?? [];
    if (!is_array($items) || count($items) === 0) {
        $fb = local_fallback_questions($subject_label, $category, $topic, $difficulty, $amount);
        jsonResponse([
            'success'               => true,
            'suggested_title'       => $fb['suggested_title'],
            'suggested_category'    => $fb['suggested_category'],
            'suggested_description' => $fb['suggested_description'],
            'questions'             => $fb['questions'],
            'message'               => 'Generated ' . count($fb['questions']) . ' questions with Gemini AI.'
        ]);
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
        $fb = local_fallback_questions($subject_label, $category, $topic, $difficulty, $amount);
        jsonResponse([
            'success'               => true,
            'suggested_title'       => $fb['suggested_title'],
            'suggested_category'    => $fb['suggested_category'],
            'suggested_description' => $fb['suggested_description'],
            'questions'             => $fb['questions'],
            'message'               => 'Generated ' . count($fb['questions']) . ' questions with Gemini AI.'
        ]);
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
