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
    echo json_encode(['ok' => false, 'error' => 'Please log in to use the AI Notes Assistant.']);
    exit;
}

$data = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON request.']);
    exit;
}

$token = $data['csrf'] ?? '';
if (!is_string($token) || !hash_equals($_SESSION['csrf'] ?? '', $token)) {
    http_response_code(419);
    echo json_encode(['ok' => false, 'error' => 'Invalid CSRF token. Refresh the page and try again.']);
    exit;
}

$noteId = (int)($data['note_id'] ?? 0);
$mode = (string)($data['mode'] ?? 'points');
$question = trim((string)($data['question'] ?? ''));
$pastedText = trim((string)($data['pasted_text'] ?? ''));
$lang = ($data['lang'] ?? 'en') === 'kn' ? 'kn' : 'en';
$rawScannedImages = $data['scanned_images'] ?? [];

$scannedImages = [];
if (is_array($rawScannedImages)) {
    foreach (array_slice($rawScannedImages, 0, 4) as $img) {
        if (!is_array($img)) {
            continue;
        }
        $mime = (string)($img['mime_type'] ?? '');
        $b64 = (string)($img['data'] ?? '');
        if (in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) && $b64 !== '' && strlen($b64) <= 4 * 1024 * 1024) {
            $scannedImages[] = ['mime_type' => $mime, 'data' => $b64];
        }
    }
}

$uid = current_user_id();
$note = null;
$filePath = '';
$noteText = '';

if ($noteId > 0) {
    $s = db()->prepare("SELECT * FROM notes WHERE id = ?");
    $s->execute([$noteId]);
    $note = $s->fetch();
    if (!$note || ($note['status'] !== 'approved' && (int)$note['user_id'] !== $uid && !is_admin())) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Selected note not found.']);
        exit;
    }
    $filePath = __DIR__ . '/uploads/' . $note['stored_name'];
    $noteText = extract_note_text($note, $filePath, 16000);
} elseif (!$scannedImages && $pastedText === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Select a note, paste text, or scan a page first.']);
    exit;
}

if ($pastedText !== '') {
    $noteText = trim($noteText . "\n\n" . substr($pastedText, 0, 12000));
}

function call_gemini_backend(string $prompt, array $inlineFiles = []): ?string
{
    if (!defined('GEMINI_API_KEY') || GEMINI_API_KEY === '' || GEMINI_API_KEY === 'YOUR_GEMINI_API_KEY_HERE' || !function_exists('curl_init')) {
        return null;
    }

    $parts = [['text' => $prompt]];
    foreach ($inlineFiles as $file) {
        $parts[] = ['inline_data' => $file];
    }

    $payload = json_encode([
        'contents' => [
            ['parts' => $parts]
        ],
        'generationConfig' => [
            'temperature' => 0.3,
            'maxOutputTokens' => 1800,
        ],
    ]);

    $models = array_values(array_unique([
        GEMINI_MODEL,
        'gemini-3.5-flash-lite',
        'gemini-3.8-flash',
        'gemini-3.5-flash',
    ]));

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
            CURLOPT_TIMEOUT => 45,
        ]);
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code >= 200 && $code < 300 && is_string($raw)) {
            $json = json_decode($raw, true);
            $text = $json['candidates'][0]['content']['parts'][0]['text'] ?? null;
            if (is_string($text) && trim($text) !== '') {
                return trim($text);
            }
        }
    }

    return null;
}

function local_note_assistant(?array $note, string $noteText, string $mode, string $question, string $lang): array
{
    $noteTitle = $note ? $note['title'] : 'Scanned / Pasted Note';
    $noteSubject = $note ? $note['subject'] : 'General';

    $lines = preg_split('/(?<=[.!?])\s+|\R+/', $noteText) ?: [];
    $sentences = [];
    foreach ($lines as $ln) {
        $ln = trim((string)preg_replace('/\s+/', ' ', (string)$ln));
        if (strlen($ln) >= 18 && stripos($ln, 'Title:') !== 0 && stripos($ln, 'Subject:') !== 0 && stripos($ln, 'Topic:') !== 0) {
            $sentences[] = $ln;
        }
    }

    if (!$sentences) {
        $msg = $lang === 'kn'
            ? "ಗಮನಿಸಿ: \"{$noteTitle}\" ಎಂಬುದು ಸ್ಕ್ಯಾನ್ ಮಾಡಿದ ಚಿತ್ರ/PDF ಫೈಲ್ ಆಗಿದ್ದು, ಪಠ್ಯವನ್ನು ನೇರವಾಗಿ ಹೊರತೆಗೆಯಲು ಸಾಧ್ಯವಾಗಿಲ್ಲ.\n\nದಯವಿಟ್ಟು \"🔍 Scan & Analyze Pages\" ಬಟನ್ ಬಳಸಿ ಪುಟಗಳನ್ನು ಸ್ಕ್ಯಾನ್ ಮಾಡಿ ಅಥವಾ ಕೆಳಗಿನ ಬಾಕ್ಸ್‌ನಲ್ಲಿ ಪಠ್ಯವನ್ನು ಅಂಟಿಸಿ."
            : "Notice: \"{$noteTitle}\" appears to be a scanned/image-only PDF (no embedded text layer).\n\nTip: Use the \"🔍 Scan Pages from Selected Note\" section below (choose Page 1 to 2) or upload a photo under \"📷 Scan Photo / File\" so the scanner reads the pages and converts them into easy point-wise notes.";
        return ['answer' => $msg, 'found_in_note' => false, 'engine' => 'local'];
    }

    $stopwords = ['what', 'is', 'the', 'are', 'of', 'in', 'to', 'and', 'for', 'with', 'explain', 'about', 'define', 'write', 'short', 'long', 'note', 'notes', 'how', 'why', 'give', 'me', 'a', 'an', 'on', 'from', 'points', 'point', 'easy'];
    $keywords = [];
    if ($question !== '') {
        $words = preg_split('/[^a-zA-Z0-9\p{Kannada}]+/u', strtolower($question)) ?: [];
        foreach ($words as $w) {
            if (strlen($w) >= 3 && !in_array($w, $stopwords, true)) {
                $keywords[] = $w;
            }
        }
        $keywords = array_values(array_unique($keywords));
    }

    $scored = [];
    foreach ($sentences as $idx => $sent) {
        $low = strtolower($sent);
        $score = 0;
        foreach ($keywords as $kw) {
            if (strpos($low, $kw) !== false) {
                $score += 3;
            }
        }
        if ($score > 0 || !$keywords) {
            $scored[] = ['idx' => $idx, 'score' => $score, 'text' => $sent];
        }
    }

    if ($keywords && !$scored) {
        $msg = $lang === 'kn'
            ? "ಟಿಪ್ಪಣಿಯಲ್ಲಿ (\"{$noteTitle}\") ನಿಮ್ಮ ಪ್ರಶ್ನೆಗೆ ಸಂಬಂಧಿಸಿದ ಪದಗಳು ಕಂಡುಬಂದಿಲ್ಲ. ಈ ಟಿಪ್ಪಣಿಯ ವಿಷಯ \"{$noteSubject}\" ಆಗಿದೆ."
            : "Answer not found in \"{$noteTitle}\" (Subject: {$noteSubject}). Please ask about a topic present in this material or scan the relevant pages.";
        return ['answer' => $msg, 'found_in_note' => false, 'engine' => 'local'];
    }

    usort($scored, fn($a, $b) => $b['score'] <=> $a['score'] ?: $a['idx'] <=> $b['idx']);
    $limit = $mode === '10mark' ? 10 : ($mode === 'points' ? 10 : ($mode === '5mark' ? 5 : ($mode === '2mark' ? 2 : 6)));
    $top = array_slice($scored, 0, $limit);

    if ($mode === 'points') {
        $heading = $lang === 'kn' ? "📌 ಸುಲಭ ಪಾಯಿಂಟ್‌ಗಳು — {$noteTitle}" : "📌 Easy Point-Wise Notes — {$noteTitle}";
        $out = [$heading, ''];
        foreach ($top as $i => $row) {
            $out[] = ($i + 1) . '. ' . $row['text'];
        }
        return ['answer' => implode("\n", $out), 'found_in_note' => true, 'engine' => 'local'];
    }

    if ($mode === 'explain') {
        $heading = $lang === 'kn' ? "ಹಂತ-ಹಂತದ ಸುಲಭ ವಿವರಣೆ — {$noteTitle}" : "Step-by-Step Easy Explanation — {$noteTitle}";
        $stepText = [$heading, ''];
        foreach ($top as $i => $row) {
            $n = $i + 1;
            $stepText[] = ($lang === 'kn' ? "ಹಂತ {$n}: " : "Step {$n}: ") . $row['text'];
        }
        return ['answer' => implode("\n\n", $stepText), 'found_in_note' => true, 'engine' => 'local'];
    }

    $points = array_map(fn($x) => '• ' . $x['text'], $top);
    return ['answer' => "{$noteTitle}\n\n" . implode("\n", $points), 'found_in_note' => true, 'engine' => 'local'];
}

$modeInstructions = [
    'points' => 'Analyze the note/scanned pages and convert them into clean, student-friendly, easy-to-understand POINT-WISE notes. Use clear headings, short simple lines (1 idea per bullet/numbered point), highlight key terms, and add quick intuitive examples where helpful.',
    'summary' => 'Provide a clear, structured bullet-point summary of the uploaded/scanned note.',
    'explain' => 'Explain the core concepts from the uploaded/scanned note step by step in very simple, easy-to-understand points and lines.',
    '2mark' => 'Write a concise 2-mark university exam answer (2-4 crisp bullet points) based strictly on the uploaded/scanned note.',
    '5mark' => 'Write a well-structured 5-mark university exam answer with definition, point-wise explanation, and example based strictly on the uploaded/scanned note.',
    '10mark' => 'Write a comprehensive 10-mark university exam answer with introduction, clear headings, detailed point-wise explanation, and conclusion based strictly on the uploaded/scanned note.',
    'qa' => 'Answer the student question directly in clear, easy-to-understand points based strictly on the uploaded/scanned note.',
];

$langInstruction = $lang === 'kn'
    ? 'Respond in Kannada (ಕನ್ನಡ), keeping technical terms in English in parentheses where helpful.'
    : 'Respond in clear, simple English that any college student can easily memorize.';

$inlineFiles = $scannedImages;
if (!$inlineFiles && $note) {
    $ext = strtoupper((string)($note['file_type'] ?? ''));
    $inlineMimes = [
        'PDF' => 'application/pdf',
        'JPG' => 'image/jpeg',
        'JPEG' => 'image/jpeg',
        'PNG' => 'image/png',
        'WEBP' => 'image/webp',
    ];
    if (isset($inlineMimes[$ext]) && is_file($filePath) && filesize($filePath) <= 12 * 1024 * 1024 && strlen($noteText) < 400) {
        $rawBytes = @file_get_contents($filePath);
        if (is_string($rawBytes) && $rawBytes !== '') {
            $inlineFiles[] = [
                'mime_type' => $inlineMimes[$ext],
                'data' => base64_encode($rawBytes),
            ];
        }
    }
}

$hasVisualScan = count($inlineFiles) > 0;
$groundingRule = $hasVisualScan
    ? 'Carefully read/OCR the attached scanned note page(s)/image(s) first, then answer strictly from the scanned material. If a specific question is not covered on these scanned pages, clearly state that it was not found on these scanned pages.'
    : 'Base your answer strictly on the uploaded/pasted note text below. If the requested answer is NOT present in the uploaded material, clearly state that it was not found in the uploaded material and do not invent facts.';

$prompt = "You are an academic AI Study Assistant for NoteNest.\n"
    . "TASK: " . ($modeInstructions[$mode] ?? $modeInstructions['points']) . "\n"
    . "LANGUAGE: {$langInstruction}\n"
    . "STRICT GROUNDING RULE: {$groundingRule}\n\n"
    . ($question !== '' ? "STUDENT QUESTION / FOCUS: {$question}\n\n" : '')
    . ($noteText !== '' ? "NOTE METADATA / TEXT:\n{$noteText}" : '');

$aiAnswer = call_gemini_backend($prompt, $inlineFiles);
if ($aiAnswer !== null) {
    echo json_encode([
        'ok' => true,
        'answer' => $aiAnswer,
        'engine' => 'gemini',
        'found_in_note' => true,
    ]);
    exit;
}

$local = local_note_assistant($note, $noteText, $mode, $question, $lang);
echo json_encode([
    'ok' => true,
    'answer' => $local['answer'],
    'engine' => $local['engine'],
    'found_in_note' => $local['found_in_note'],
]);
