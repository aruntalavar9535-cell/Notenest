<?php
require_once 'config.php';

$id = (int)($_GET['id'] ?? 0);
$s = db()->prepare("SELECT * FROM lab_programs WHERE id = ?");
$s->execute([$id]);
$p = $s->fetch();

if (!$p) {
    http_response_code(404);
    exit('Lab program not found.');
}

db()->prepare("UPDATE lab_programs SET download_count = download_count + 1 WHERE id = ?")->execute([$id]);

if (!empty($p['stored_name'])) {
    $path = __DIR__ . '/uploads/' . $p['stored_name'];
    if (is_file($path)) {
        $safeName = str_replace('"', '', basename((string)$p['original_name']));
        header('Content-Type: application/octet-stream');
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: attachment; filename="' . $safeName . '"');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }
}

$slug = trim((string)preg_replace('/[^a-zA-Z0-9_-]+/', '-', strtolower((string)$p['title'])), '-');
if ($slug === '') {
    $slug = 'lab-program-' . $id;
}
$ext = lab_extension_for((string)$p['language']);
$code = (string)$p['code'];

header('Content-Type: text/plain; charset=utf-8');
header('Content-Length: ' . strlen($code));
header('Content-Disposition: attachment; filename="' . $slug . '.' . $ext . '"');
header('X-Content-Type-Options: nosniff');
echo $code;
exit;
