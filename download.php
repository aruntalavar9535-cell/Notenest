<?php
require_once 'config.php';

$id = (int)($_GET['id'] ?? 0);
$s = db()->prepare("SELECT * FROM notes WHERE id = ?");
$s->execute([$id]);
$n = $s->fetch();

if (!$n) {
    http_response_code(404);
    exit('Note not found.');
}

$canAccess = ($n['status'] === 'approved')
    || (logged_in() && ((int)$n['user_id'] === current_user_id() || is_admin()));

if (!$canAccess) {
    http_response_code(403);
    exit('This note is not available.');
}

$path = __DIR__ . '/uploads/' . $n['stored_name'];
if (!is_file($path)) {
    http_response_code(404);
    exit('File is missing from storage.');
}

$inline = isset($_GET['inline']) && $_GET['inline'] === '1';
$ext = strtoupper((string)$n['file_type']);
$safeFilename = str_replace('"', '', basename((string)$n['original_name']));

if (!$inline) {
    db()->prepare("UPDATE notes SET download_count = download_count + 1 WHERE id = ?")->execute([$id]);
}

$inlineTypes = [
    'PDF' => 'application/pdf',
    'TXT' => 'text/plain; charset=utf-8',
    'JPG' => 'image/jpeg',
    'JPEG' => 'image/jpeg',
    'PNG' => 'image/png',
    'WEBP' => 'image/webp',
];

if ($inline && isset($inlineTypes[$ext])) {
    header('Content-Type: ' . $inlineTypes[$ext]);
    header('Content-Disposition: inline; filename="' . $safeFilename . '"');
} else {
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $safeFilename . '"');
}

header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
readfile($path);
exit;
