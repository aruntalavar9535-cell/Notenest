<?php
require_once 'config.php';

header('Content-Type: application/json; charset=utf-8');

$rooms = chat_rooms();
$uid = current_user_id();
$isAdmin = is_admin();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $room = (string)($_GET['room'] ?? 'general');
    if (!array_key_exists($room, $rooms)) {
        $room = 'general';
    }
    $afterId = max(0, (int)($_GET['after_id'] ?? 0));

    if ($afterId > 0) {
        $s = db()->prepare("
            SELECT cm.id, cm.user_id, cm.room, cm.message, cm.created_at,
                   u.name AS sender_name, u.department, u.semester, u.role,
                   c.name AS college_name
            FROM chat_messages cm
            JOIN users u ON u.id = cm.user_id
            LEFT JOIN colleges c ON c.id = u.college_id
            WHERE cm.room = ? AND cm.id > ?
            ORDER BY cm.id ASC
            LIMIT 60
        ");
        $s->execute([$room, $afterId]);
        $rows = $s->fetchAll();
    } else {
        $s = db()->prepare("
            SELECT cm.id, cm.user_id, cm.room, cm.message, cm.created_at,
                   u.name AS sender_name, u.department, u.semester, u.role,
                   c.name AS college_name
            FROM chat_messages cm
            JOIN users u ON u.id = cm.user_id
            LEFT JOIN colleges c ON c.id = u.college_id
            WHERE cm.room = ?
            ORDER BY cm.id DESC
            LIMIT 60
        ");
        $s->execute([$room]);
        $rows = array_reverse($s->fetchAll());
    }

    $messages = [];
    foreach ($rows as $r) {
        $msgUid = (int)$r['user_id'];
        $messages[] = [
            'id' => (int)$r['id'],
            'user_id' => $msgUid,
            'sender_name' => $r['sender_name'],
            'department' => $r['department'],
            'semester' => (int)$r['semester'],
            'college_name' => $r['college_name'] ?? '',
            'role' => $r['role'],
            'message' => $r['message'],
            'time_label' => date('d M, h:i A', strtotime($r['created_at'])),
            'is_self' => logged_in() && $msgUid === $uid,
            'can_delete' => logged_in() && ($msgUid === $uid || $isAdmin),
        ];
    }

    echo json_encode([
        'ok' => true,
        'room' => $room,
        'logged_in' => logged_in(),
        'messages' => $messages,
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!logged_in()) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'Please log in to send messages.']);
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
        echo json_encode(['ok' => false, 'error' => 'Invalid CSRF token. Refresh and try again.']);
        exit;
    }

    $action = (string)($data['action'] ?? 'send');

    if ($action === 'send') {
        $room = (string)($data['room'] ?? 'general');
        if (!array_key_exists($room, $rooms)) {
            $room = 'general';
        }
        $msg = trim((string)($data['message'] ?? ''));
        if ($msg === '') {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Message cannot be empty.']);
            exit;
        }
        if (strlen($msg) > 1000) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Message must be 1000 characters or fewer.']);
            exit;
        }

        db()->prepare("INSERT INTO chat_messages (user_id, room, message) VALUES (?, ?, ?)")
            ->execute([$uid, $room, $msg]);
        $newId = (int)db()->lastInsertId();

        echo json_encode([
            'ok' => true,
            'id' => $newId,
        ]);
        exit;
    }

    if ($action === 'delete') {
        $msgId = (int)($data['id'] ?? 0);
        $chk = db()->prepare("SELECT user_id FROM chat_messages WHERE id = ?");
        $chk->execute([$msgId]);
        $owner = $chk->fetchColumn();
        if ($owner !== false && ((int)$owner === $uid || $isAdmin)) {
            db()->prepare("DELETE FROM chat_messages WHERE id = ?")->execute([$msgId]);
            echo json_encode(['ok' => true]);
            exit;
        }
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Permission denied.']);
        exit;
    }
}

http_response_code(405);
echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
