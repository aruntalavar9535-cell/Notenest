<?php
require_once 'config.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: notes.php');
    exit;
}

verify_csrf();

$action = (string)($_POST['action'] ?? '');
$noteId = (int)($_POST['note_id'] ?? 0);
$userId = current_user_id();

$s = db()->prepare("SELECT id, user_id, status, title FROM notes WHERE id = ?");
$s->execute([$noteId]);
$note = $s->fetch();

if (!$note || ($note['status'] !== 'approved' && (int)$note['user_id'] !== $userId && !is_admin())) {
    flash('Note not found.', 'error');
    header('Location: notes.php');
    exit;
}

$redirect = trim((string)($_POST['redirect'] ?? ''));
if ($redirect === '' || strpos($redirect, '://') !== false || strpos($redirect, '//') === 0 || preg_match('/[\r\n]/', $redirect)) {
    $redirect = 'note.php?id=' . $noteId;
}

if ($action === 'bookmark') {
    $exists = db()->prepare("SELECT id FROM bookmarks WHERE user_id = ? AND note_id = ?");
    $exists->execute([$userId, $noteId]);
    if ($exists->fetch()) {
        db()->prepare("DELETE FROM bookmarks WHERE user_id = ? AND note_id = ?")->execute([$userId, $noteId]);
        flash('Removed from saved notes.');
    } else {
        db()->prepare("INSERT INTO bookmarks (user_id, note_id) VALUES (?, ?)")->execute([$userId, $noteId]);
        flash('Note saved to your bookmarks.');
    }
} elseif ($action === 'like') {
    $exists = db()->prepare("SELECT id FROM note_likes WHERE user_id = ? AND note_id = ?");
    $exists->execute([$userId, $noteId]);
    if ($exists->fetch()) {
        db()->prepare("DELETE FROM note_likes WHERE user_id = ? AND note_id = ?")->execute([$userId, $noteId]);
    } else {
        db()->prepare("INSERT INTO note_likes (user_id, note_id) VALUES (?, ?)")->execute([$userId, $noteId]);
    }
} elseif ($action === 'rate') {
    $rating = (int)($_POST['rating'] ?? 0);
    if ($rating >= 1 && $rating <= 5) {
        db()->prepare("
            INSERT INTO note_ratings (user_id, note_id, rating)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE rating = VALUES(rating)
        ")->execute([$userId, $noteId, $rating]);
        flash('Rating saved (' . $rating . '/5).');
    } else {
        flash('Please select a rating between 1 and 5.', 'error');
    }
} elseif ($action === 'comment') {
    $comment = trim((string)($_POST['comment'] ?? ''));
    if ($comment === '') {
        flash('Comment cannot be empty.', 'error');
    } elseif (strlen($comment) > 1000) {
        flash('Comment must be 1000 characters or fewer.', 'error');
    } else {
        db()->prepare("INSERT INTO note_comments (note_id, user_id, author_name, comment) VALUES (?, ?, ?, ?)")
            ->execute([$noteId, $userId, $_SESSION['user']['name'] ?? 'Student', $comment]);
        flash('Comment posted.');
    }
} elseif ($action === 'delete_comment') {
    $commentId = (int)($_POST['comment_id'] ?? 0);
    $cs = db()->prepare("SELECT id, user_id FROM note_comments WHERE id = ? AND note_id = ?");
    $cs->execute([$commentId, $noteId]);
    $c = $cs->fetch();
    if ($c && ((int)$c['user_id'] === $userId || is_admin())) {
        db()->prepare("DELETE FROM note_comments WHERE id = ?")->execute([$commentId]);
        flash('Comment deleted.');
    } else {
        flash('Unable to delete comment.', 'error');
    }
} elseif ($action === 'report') {
    $reason = trim((string)($_POST['reason'] ?? ''));
    $details = trim((string)($_POST['details'] ?? ''));
    if ($reason === '') {
        flash('Please select a report reason.', 'error');
    } else {
        db()->prepare("INSERT INTO note_reports (note_id, user_id, reason, details) VALUES (?, ?, ?, ?)")
            ->execute([$noteId, $userId, $reason, $details]);
        log_note_audit($noteId, $userId, 'reported', $reason);
        flash('Report submitted for admin review.');
    }
}

header('Location: ' . $redirect);
exit;
