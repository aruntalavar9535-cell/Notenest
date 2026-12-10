<?php
require_once 'config.php';
require_once __DIR__ . '/study/helpers.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

if (!logged_in()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Please log in first.']);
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

$action = (string)($data['action'] ?? '');
$uid = current_user_id();

if ($action === 'generate_mindmap') {
    $noteId = (int)($data['note_id'] ?? 0);
    $subject = trim((string)($_POST['subject'] ?? $data['subject'] ?? 'Study Topic'));
    $title = trim((string)($data['title'] ?? ''));
    $sourceText = trim((string)($data['text'] ?? ''));

    if ($noteId > 0) {
        $ns = db()->prepare("SELECT * FROM notes WHERE id = ?");
        $ns->execute([$noteId]);
        $note = $ns->fetch();
        if ($note) {
            if ($title === '') $title = $note['title'];
            if ($subject === '' || $subject === 'Study Topic') $subject = $note['subject'];
            $extracted = extract_note_text($note, __DIR__ . '/uploads/' . $note['stored_name'], 8000);
            if ($sourceText === '') $sourceText = $extracted;
        }
    }
    if ($title === '') $title = $subject . ' Mind Map';
    if ($sourceText === '') $sourceText = $title . "\nKey Concepts\nDefinitions\nExamples\nApplications";

    $prompt = "Create a clean Mermaid mindmap/flowchart (`flowchart TD`) organizing the following study material into 1 main topic node, 3-5 chapter/subtopic branches, and 2-3 concise leaf points each. "
        . "Use simple alphanumeric labels without HTML tags or parentheses inside unquoted brackets. Return ONLY raw Mermaid code starting with `flowchart TD`.\n\n"
        . "TITLE: {$title}\nCONTENT:\n" . substr($sourceText, 0, 7000);

    $mermaid = study_gemini_call($prompt);
    if ($mermaid) {
        $mermaid = trim((string)preg_replace('/^```(?:mermaid)?\s*|\s*```$/m', '', $mermaid));
        if (stripos($mermaid, 'flowchart') !== 0 && stripos($mermaid, 'graph') !== 0) {
            $mermaid = null;
        }
    }

    $lines = preg_split('/\R+|(?<=[.!?])\s+/', $sourceText) ?: [];
    $cleanLines = [];
    foreach ($lines as $ln) {
        $ln = trim((string)preg_replace('/[^a-zA-Z0-9 ,:-]+/', ' ', (string)$ln));
        if (strlen($ln) >= 10 && stripos($ln, 'Title:') !== 0 && stripos($ln, 'Subject:') !== 0) {
            $cleanLines[] = substr($ln, 0, 52);
        }
        if (count($cleanLines) >= 9) break;
    }
    if (!$cleanLines) {
        $cleanLines = ['Core Definitions', 'Key Principles', 'Worked Examples', 'Exam Revision Points'];
    }

    $branches = array_chunk($cleanLines, max(2, (int)ceil(count($cleanLines) / 3)));
    $tree = ['root' => $title, 'branches' => []];
    $mermaidFallback = "flowchart TD\n    ROOT[\"" . str_replace('"', "'", $title) . "\"]\n";
    foreach ($branches as $bi => $items) {
        $bName = 'Topic ' . ($bi + 1);
        $tree['branches'][] = ['title' => $bName, 'items' => $items];
        $bId = 'B' . $bi;
        $mermaidFallback .= "    ROOT --> {$bId}[\"{$bName}\"]\n";
        foreach ($items as $ii => $item) {
            $iId = $bId . '_' . $ii;
            $safe = str_replace('"', "'", $item);
            $mermaidFallback .= "    {$bId} --> {$iId}[\"{$safe}\"]\n";
        }
    }

    if (!$mermaid) {
        $mermaid = $mermaidFallback;
    }

    db()->prepare("INSERT INTO study_mindmaps (user_id, note_id, title, subject, tree_json, mermaid_code) VALUES (?, ?, ?, ?, ?, ?)")
        ->execute([$uid, $noteId ?: null, $title, $subject, json_encode($tree, JSON_UNESCAPED_UNICODE), $mermaid]);
    record_study_activity($uid, 'mindmap', $subject, 5);

    echo json_encode(['ok' => true, 'title' => $title, 'mermaid' => $mermaid, 'tree' => $tree]);
    exit;
}

if ($action === 'generate_concept') {
    $concept = trim((string)($data['concept'] ?? ''));
    $subject = trim((string)($data['subject'] ?? 'General'));
    if ($concept === '') {
        echo json_encode(['ok' => false, 'error' => 'Enter a concept name.']);
        exit;
    }

    $prompt = "Explain the academic concept \"{$concept}\" (Subject: {$subject}) step by step for a college student.\n"
        . "Format clearly with:\n1) Simple Definition\n2) Step-by-Step Working\n3) Real-World Example\n4) Key Exam Points.\n"
        . "Also include a short Mermaid flowchart block (```mermaid ... ```) illustrating the steps.";

    $ai = study_gemini_call($prompt);
    $diagram = '';
    $explanation = '';
    $example = '';

    if ($ai) {
        if (preg_match('/```mermaid\s*(.*?)```/s', $ai, $m)) {
            $diagram = trim($m[1]);
            $explanation = trim(str_replace($m[0], '', $ai));
        } else {
            $explanation = $ai;
        }
    }

    if ($explanation === '') {
        $explanation = "Step 1: Understand the core purpose of {$concept} in {$subject}.\n"
            . "Step 2: Identify the inputs, rules/components, and state transitions involved.\n"
            . "Step 3: Trace a small example manually from start to finish.\n"
            . "Step 4: Remember edge cases and exam definitions.";
        $example = "Practice applying {$concept} on a 3-step sample input from your {$subject} notes.";
    }
    if ($diagram === '') {
        $safe = str_replace('"', "'", $concept);
        $diagram = "flowchart LR\n    A[\"Input / Problem\"] --> B[\"{$safe}\"]\n    B --> C[\"Core Rules / Process\"]\n    C --> D[\"Verified Output\"]";
    }

    db()->prepare("INSERT INTO study_concepts (user_id, subject, concept_name, explanation, diagram_code, example_text) VALUES (?, ?, ?, ?, ?, ?)")
        ->execute([$uid, $subject, $concept, $explanation, $diagram, $example]);
    record_study_activity($uid, 'concept', $subject, 5);

    echo json_encode(['ok' => true, 'explanation' => $explanation, 'diagram' => $diagram, 'example' => $example]);
    exit;
}

if ($action === 'save_ocr') {
    $title = trim((string)($data['title'] ?? 'Handwritten Note'));
    $subject = trim((string)($data['subject'] ?? 'General'));
    $lang = (string)($data['language'] ?? 'eng');
    $text = trim((string)($data['text'] ?? ''));
    if ($text === '') {
        echo json_encode(['ok' => false, 'error' => 'Extracted text cannot be empty.']);
        exit;
    }
    db()->prepare("INSERT INTO digitized_notes (user_id, title, subject, language, extracted_text) VALUES (?, ?, ?, ?, ?)")
        ->execute([$uid, $title ?: 'Handwritten Note', $subject ?: 'General', $lang, $text]);
    record_study_activity($uid, 'ocr_note', $subject, 5);
    echo json_encode(['ok' => true, 'id' => (int)db()->lastInsertId()]);
    exit;
}

if ($action === 'ocr_gemini') {
    $img = $data['image'] ?? null;
    $lang = ($data['language'] ?? 'eng') === 'kan' ? 'Kannada and English' : 'English';
    if (!is_array($img) || empty($img['data']) || empty($img['mime_type'])) {
        echo json_encode(['ok' => false, 'error' => 'No image provided.']);
        exit;
    }
    if (!defined('GEMINI_API_KEY') || GEMINI_API_KEY === '' || GEMINI_API_KEY === 'YOUR_GEMINI_API_KEY_HERE' || !function_exists('curl_init')) {
        echo json_encode(['ok' => false, 'error' => 'No Gemini API key configured. Use the built-in browser Tesseract OCR button instead.']);
        exit;
    }
    $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . urlencode(GEMINI_MODEL) . ':generateContent?key=' . urlencode(GEMINI_API_KEY);
    $payload = json_encode([
        'contents' => [['parts' => [
            ['text' => "Transcribe all handwritten or printed text cleanly from this note image ({$lang}). Fix obvious line breaks and output only the readable text."],
            ['inline_data' => ['mime_type' => $img['mime_type'], 'data' => $img['data']]]
        ]]],
        'generationConfig' => ['temperature' => 0.2, 'maxOutputTokens' => 1800],
    ]);
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => $payload, CURLOPT_TIMEOUT => 40,
    ]);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code >= 200 && $code < 300 && is_string($raw)) {
        $j = json_decode($raw, true);
        $txt = trim((string)($j['candidates'][0]['content']['parts'][0]['text'] ?? ''));
        if ($txt !== '') {
            echo json_encode(['ok' => true, 'text' => $txt]);
            exit;
        }
    }
    echo json_encode(['ok' => false, 'error' => 'Gemini OCR unavailable right now. Use Browser OCR instead.']);
    exit;
}

if ($action === 'review_flashcard') {
    $cardId = (int)($data['card_id'] ?? 0);
    $quality = (string)($data['quality'] ?? 'good'); // difficult | good | known
    $cs = db()->prepare("SELECT * FROM study_flashcards WHERE id = ? AND user_id = ?");
    $cs->execute([$cardId, $uid]);
    $card = $cs->fetch();
    if (!$card) {
        echo json_encode(['ok' => false, 'error' => 'Flashcard not found.']);
        exit;
    }

    $ease = (float)$card['ease_factor'];
    $interval = (int)$card['interval_days'];
    $reps = (int)$card['repetitions'];

    if ($quality === 'difficult') {
        $reps = 0;
        $interval = 1;
        $ease = max(1.3, $ease - 0.2);
        $status = 'difficult';
    } elseif ($quality === 'known') {
        $reps++;
        $interval = $reps === 1 ? 3 : ($reps === 2 ? 7 : (int)round($interval * $ease));
        $ease = min(3.0, $ease + 0.15);
        $status = 'known';
    } else {
        $reps++;
        $interval = $reps === 1 ? 1 : ($reps === 2 ? 3 : (int)round($interval * $ease));
        $status = 'learning';
    }

    $nextReview = date('Y-m-d H:i:s', strtotime("+{$interval} days"));
    db()->prepare("UPDATE study_flashcards SET ease_factor = ?, interval_days = ?, repetitions = ?, status = ?, next_review_at = ? WHERE id = ?")
        ->execute([$ease, $interval, $reps, $status, $nextReview, $cardId]);
    record_study_activity($uid, 'flashcard_review', (string)$card['subject'], 2);

    echo json_encode(['ok' => true, 'status' => $status, 'interval_days' => $interval, 'next_review_at' => $nextReview]);
    exit;
}

if ($action === 'log_focus') {
    $subject = trim((string)($data['subject'] ?? 'General Study'));
    $studyMins = max(1, min(180, (int)($data['study_minutes'] ?? 25)));
    $breakMins = max(0, min(60, (int)($data['break_minutes'] ?? 5)));
    db()->prepare("INSERT INTO focus_sessions (user_id, subject, study_minutes, break_minutes) VALUES (?, ?, ?, ?)")
        ->execute([$uid, $subject ?: 'General Study', $studyMins, $breakMins]);
    record_study_activity($uid, 'focus_timer', $subject ?: 'General Study', $studyMins);
    echo json_encode(['ok' => true]);
    exit;
}

if ($action === 'record_coding') {
    $probId = (int)($data['problem_id'] ?? 0);
    $language = (string)($data['language'] ?? 'Python');
    $code = (string)($data['code'] ?? '');
    $passed = (int)($data['passed_count'] ?? 0);
    $total = (int)($data['total_count'] ?? 0);
    $status = (string)($data['status'] ?? 'Recorded');
    $output = (string)($data['output_text'] ?? '');

    db()->prepare("
        INSERT INTO coding_submissions (user_id, problem_id, language, code, passed_count, total_count, status, output_text)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ")->execute([$uid, $probId, $language, $code, $passed, $total, $status, substr($output, 0, 2000)]);
    record_study_activity($uid, 'coding_practice', $language, 5);
    echo json_encode(['ok' => true]);
    exit;
}

if ($action === 'run_sandbox_code') {
    $probId = (int)($data['problem_id'] ?? 0);
    $language = (string)($data['language'] ?? 'C');
    $code = (string)($data['code'] ?? '');

    $ps = db()->prepare("SELECT * FROM coding_problems WHERE id = ?");
    $ps->execute([$probId]);
    $prob = $ps->fetch();
    if (!$prob) {
        echo json_encode(['ok' => false, 'error' => 'Problem not found.']);
        exit;
    }

    if (!defined('CODE_SANDBOX_URL') || CODE_SANDBOX_URL === '') {
        echo json_encode([
            'ok' => false,
            'sandbox_unconfigured' => true,
            'error' => 'External isolated sandbox (CODE_SANDBOX_URL in ai-config.php) is not configured for C/C++/Java. Untrusted code is never executed on the main web server. Python runs directly inside your browser WebAssembly sandbox!'
        ]);
        exit;
    }

    $cases = json_decode((string)$prob['test_cases_json'], true) ?: [];
    $langMap = ['C' => 'c', 'C++' => 'cpp', 'Java' => 'java', 'Python' => 'python'];
    $pistonLang = $langMap[$language] ?? 'python';
    $results = [];
    $passed = 0;

    foreach ($cases as $idx => $tc) {
        $ch = curl_init(CODE_SANDBOX_URL);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode([
                'language' => $pistonLang,
                'version' => '*',
                'files' => [['content' => $code]],
                'stdin' => (string)($tc['input'] ?? ''),
            ]),
            CURLOPT_TIMEOUT => 15,
        ]);
        $raw = curl_exec($ch);
        $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $json = is_string($raw) ? json_decode($raw, true) : null;
        $actual = trim((string)($json['run']['stdout'] ?? ''));
        $stderr = trim((string)($json['run']['stderr'] ?? $json['compile']['stderr'] ?? ''));
        $expected = trim((string)($tc['expected'] ?? ''));
        $ok = ($http >= 200 && $http < 300 && $stderr === '' && $actual === $expected);
        if ($ok) $passed++;

        $results[] = [
            'case' => $idx + 1,
            'input' => $tc['input'] ?? '',
            'expected' => $expected,
            'actual' => $actual !== '' ? $actual : $stderr,
            'passed' => $ok,
        ];
    }

    $status = $passed === count($cases) ? 'Passed All' : 'Partial / Failed';
    db()->prepare("INSERT INTO coding_submissions (user_id, problem_id, language, code, passed_count, total_count, status, output_text) VALUES (?, ?, ?, ?, ?, ?, ?, ?)")
        ->execute([$uid, $probId, $language, $code, $passed, count($cases), $status, json_encode($results)]);
    record_study_activity($uid, 'coding_practice', $language, 5);

    echo json_encode(['ok' => true, 'passed' => $passed, 'total' => count($cases), 'results' => $results]);
    exit;
}

echo json_encode(['ok' => false, 'error' => 'Unknown action']);
