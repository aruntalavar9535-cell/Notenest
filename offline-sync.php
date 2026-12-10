<?php
require_once 'config.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

if (!logged_in()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Login required to sync with server']);
    exit;
}

$raw = (string)file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON']);
    exit;
}

$sessionToken = $_SESSION['csrf'] ?? '';
$token = $data['csrf'] ?? '';
if (!is_string($token) || !hash_equals($sessionToken, $token)) {
    http_response_code(419);
    echo json_encode(['ok' => false, 'error' => 'Invalid CSRF token']);
    exit;
}

$uid = current_user_id();
$actions = $data['actions'] ?? [];
$processed = 0;

if (is_array($actions)) {
    foreach ($actions as $act) {
        if (!is_array($act)) {
            continue;
        }
        $type = (string)($act['type'] ?? '');
        $noteId = (int)($act['note_id'] ?? 0);
        if ($noteId <= 0) {
            continue;
        }

        $chk = db()->prepare("SELECT id FROM notes WHERE id = ? AND status = 'approved'");
        $chk->execute([$noteId]);
        if (!$chk->fetch()) {
            continue;
        }

        if ($type === 'save_offline') {
            $progress = max(0, min(100, (int)($act['reading_progress'] ?? 0)));
            db()->prepare("
                INSERT INTO offline_notes (user_id, note_id, reading_progress)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE reading_progress = VALUES(reading_progress)
            ")->execute([$uid, $noteId, $progress]);
            $processed++;
        } elseif ($type === 'remove_offline') {
            db()->prepare("DELETE FROM offline_notes WHERE user_id = ? AND note_id = ?")
                ->execute([$uid, $noteId]);
            $processed++;
        } elseif ($type === 'bookmark') {
            $bookmarked = !empty($act['bookmarked']);
            if ($bookmarked) {
                db()->prepare("INSERT IGNORE INTO bookmarks (user_id, note_id) VALUES (?, ?)")
                    ->execute([$uid, $noteId]);
            } else {
                db()->prepare("DELETE FROM bookmarks WHERE user_id = ? AND note_id = ?")
                    ->execute([$uid, $noteId]);
            }
            $processed++;
        }
    }
}

echo json_encode(['ok' => true, 'processed' => $processed]);
