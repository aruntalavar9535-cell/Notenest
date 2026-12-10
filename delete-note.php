<?php
require_once 'config.php';
require_login();

$id = (int)($_GET['id'] ?? 0);
$s = db()->prepare("SELECT * FROM notes WHERE id = ? AND user_id = ?");
$s->execute([$id, current_user_id()]);
$n = $s->fetch();

if ($n) {
    $d = db()->prepare("DELETE FROM notes WHERE id = ?");
    $d->execute([$id]);
    $path = __DIR__ . '/uploads/' . $n['stored_name'];
    if (is_file($path)) {
        @unlink($path);
    }
    flash('Note deleted.');
} else {
    flash('Note not found or not owned by you.', 'error');
}

header('Location: my-notes.php');
exit;
