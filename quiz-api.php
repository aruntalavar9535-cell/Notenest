<?php
require_once 'config.php';
require_once 'ai-config.php';
require_once 'viewer-helpers.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

if (!logged_in()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Please log in to generate or submit quizzes.']);
    exit;
}

$data = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON']);
    exit;
}

$token = $data['csrf'] ?? '';
if (!is_string($token) || !hash_equals($_SESSION['csrf'] ?? '', $token)) {
    http_response_code(419);
    echo json_encode(['ok' => false, 'error' => 'Invalid CSRF token']);
    exit;
}

$action = (string)($data['action'] ?? 'generate');
$uid = current_user_id();

function generate_local_mcqs(array $note, string $text, int $count): array
{
    $rawSentences = preg_split('/(?<=[.!?])\s+|\R+/', $text) ?: [];
    $candidates = [];
    $wordPool = [];

    $stop = ['about', 'above', 'after', 'again', 'among', 'because', 'before', 'below', 'between', 'could', 'every', 'first', 'found', 'great', 'other', 'shall', 'should', 'since', 'still', 'study', 'their', 'there', 'these', 'thing', 'think', 'those', 'through', 'under', 'using', 'where', 'which', 'while', 'would', 'subject', 'title', 'topic', 'description'];

    foreach ($rawSentences as $s) {
        $s = trim((string)preg_replace('/\s+/', ' ', (string)$s));
        if (strlen($s) < 40 || strlen($s) > 220) {
            continue;
        }
        if (stripos($s, 'Title:') === 0 || stripos($s, 'Subject:') === 0 || stripos($s, 'Topic:') === 0) {
            continue;
        }
        if (preg_match_all('/\b([A-Za-z]{5,18})\b/', $s, $m)) {
            foreach ($m[1] as $w) {
                if (!in_array(strtolower($w), $stop, true)) {
                    $wordPool[strtolower($w)] = $w;
                }
            }
            $candidates[] = $s;
        }
    }

    $poolList = array_values($wordPool);
    $fallbackDistractors = ['Algorithm', 'Protocol', 'Database', 'Interface', 'Architecture', 'Component', 'Framework', 'Parameter', 'Compiler', 'Network'];
    foreach ($fallbackDistractors as $fd) {
        if (!isset($wordPool[strtolower($fd)])) {
            $poolList[] = $fd;
        }
    }

    $questions = [];
    foreach ($candidates as $s) {
        if (count($questions) >= $count) {
            break;
        }
        if (!preg_match_all('/\b([A-Za-z]{5,18})\b/', $s, $m)) {
            continue;
        }
        $target = '';
        foreach ($m[1] as $w) {
            if (!in_array(strtolower($w), $stop, true)) {
                $target = $w;
                break;
            }
        }
        if ($target === '') {
            continue;
        }

        $blanked = preg_replace('/\b' . preg_quote($target, '/') . '\b/', '________', $s, 1);
        $distractors = [];
        shuffle($poolList);
        foreach ($poolList as $cand) {
            if (strcasecmp($cand, $target) !== 0 && !in_array($cand, $distractors, true)) {
                $distractors[] = $cand;
                if (count($distractors) === 3) {
                    break;
                }
            }
        }
        if (count($distractors) < 3) {
            continue;
        }

        $options = array_merge([$target], $distractors);
        shuffle($options);
        $correctIdx = array_search($target, $options, true);

        $questions[] = [
            'question' => 'Fill in the blank based on "' . $note['title'] . '": ' . $blanked,
            'options' => $options,
            'correct_index' => (int)$correctIdx,
            'explanation' => 'From the note: "' . $s . '"',
        ];
    }

    // Ensure at least metadata-grounded questions if the file was non-extractable (e.g., scanned image)
    if (!$questions) {
        $subj = $note['subject'];
        $dept = $note['department'];
        $sem = (int)$note['semester'];
        $questions[] = [
            'question' => "Which subject does the uploaded resource \"{$note['title']}\" belong to?",
            'options' => [$subj, 'Engineering Mathematics', 'Civil Drawing', 'Physics Lab'],
            'correct_index' => 0,
            'explanation' => "This resource is cataloged under {$subj} ({$dept}, Semester {$sem}).",
        ];
    }

    return $questions;
}

function generate_gemini_mcqs(array $note, string $text, int $count): ?array
{
    if (!defined('GEMINI_API_KEY') || GEMINI_API_KEY === '' || GEMINI_API_KEY === 'YOUR_GEMINI_API_KEY_HERE' || !function_exists('curl_init')) {
        return null;
    }

    $prompt = "Generate {$count} multiple-choice questions strictly based on the following academic note.\n"
        . "Return ONLY valid JSON array of objects with exact keys: question (string), options (array of 4 strings), correct_index (integer 0-3), explanation (string).\n\n"
        . "NOTE CONTENT:\n" . substr($text, 0, 12000);

    $payload = json_encode([
        'contents' => [['parts' => [['text' => $prompt]]]],
        'generationConfig' => ['temperature' => 0.3],
    ]);

    $models = array_values(array_unique([GEMINI_MODEL, 'gemini-3.5-flash-lite', 'gemini-3.8-flash', 'gemini-3.5-flash']));
    foreach ($models as $model) {
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/'
            . urlencode($model)
            . ':generateContent?key=' . urlencode(GEMINI_API_KEY);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_TIMEOUT => 40,
        ]);
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code >= 200 && $code < 300 && is_string($raw)) {
            $json = json_decode($raw, true);
            $txt = (string)($json['candidates'][0]['content']['parts'][0]['text'] ?? '');
            $txt = trim((string)preg_replace('/^```json\s*|\s*```$/m', '', $txt));
            $parsed = json_decode($txt, true);
            if (is_array($parsed) && count($parsed) > 0) {
                $valid = [];
                foreach ($parsed as $q) {
                    if (!empty($q['question']) && is_array($q['options'] ?? null) && count($q['options']) === 4 && isset($q['correct_index'])) {
                        $valid[] = [
                            'question' => (string)$q['question'],
                            'options' => array_map('strval', array_values($q['options'])),
                            'correct_index' => max(0, min(3, (int)$q['correct_index'])),
                            'explanation' => (string)($q['explanation'] ?? ''),
                        ];
                    }
                }
                if ($valid) {
                    return $valid;
                }
            }
        }
    }
    return null;
}

if ($action === 'generate') {
    $noteId = (int)($data['note_id'] ?? 0);
    $count = max(3, min(10, (int)($data['count'] ?? 5)));

    $s = db()->prepare("SELECT * FROM notes WHERE id = ?");
    $s->execute([$noteId]);
    $note = $s->fetch();

    if (!$note || ($note['status'] !== 'approved' && (int)$note['user_id'] !== $uid && !is_admin())) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Note not found.']);
        exit;
    }

    $text = extract_note_text($note, __DIR__ . '/uploads/' . $note['stored_name'], 14000);
    $questions = generate_gemini_mcqs($note, $text, $count);
    $engine = 'gemini';
    if ($questions === null) {
        $questions = generate_local_mcqs($note, $text, $count);
        $engine = 'local';
    }

    $_SESSION['active_quiz'] = [
        'note_id' => $noteId,
        'subject' => $note['subject'],
        'title' => $note['title'],
        'questions' => $questions,
    ];

    $publicQuestions = [];
    foreach ($questions as $idx => $q) {
        $publicQuestions[] = [
            'index' => $idx,
            'question' => $q['question'],
            'options' => $q['options'],
        ];
    }

    echo json_encode([
        'ok' => true,
        'engine' => $engine,
        'title' => $note['title'],
        'subject' => $note['subject'],
        'questions' => $publicQuestions,
    ]);
    exit;
}

if ($action === 'submit') {
    $quiz = $_SESSION['active_quiz'] ?? null;
    $answers = $data['answers'] ?? [];
    if (!$quiz || empty($quiz['questions'])) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'No active quiz found. Generate a quiz first.']);
        exit;
    }

    $score = 0;
    $results = [];
    $questions = $quiz['questions'];
    foreach ($questions as $idx => $q) {
        $chosen = isset($answers[$idx]) ? (int)$answers[$idx] : -1;
        $correct = (int)$q['correct_index'];
        $isCorrect = ($chosen === $correct);
        if ($isCorrect) {
            $score++;
        }
        $results[] = [
            'index' => $idx,
            'question' => $q['question'],
            'options' => $q['options'],
            'chosen_index' => $chosen,
            'correct_index' => $correct,
            'is_correct' => $isCorrect,
            'explanation' => $q['explanation'],
        ];
    }

    $total = count($questions);
    db()->prepare("
        INSERT INTO quiz_attempts (user_id, note_id, subject, score, total_questions, details_json)
        VALUES (?, ?, ?, ?, ?, ?)
    ")->execute([
        $uid,
        (int)$quiz['note_id'] ?: null,
        (string)$quiz['subject'],
        $score,
        $total,
        json_encode($results, JSON_UNESCAPED_UNICODE),
    ]);

    unset($_SESSION['active_quiz']);

    echo json_encode([
        'ok' => true,
        'score' => $score,
        'total' => $total,
        'results' => $results,
    ]);
    exit;
}

http_response_code(400);
echo json_encode(['ok' => false, 'error' => 'Unknown action.']);
