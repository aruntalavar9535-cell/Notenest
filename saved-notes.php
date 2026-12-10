<?php
require_once 'config.php';
require_login();

$pageTitle = 'Saved Notes';
$uid = current_user_id();
$statsCols = note_stats_columns();

$s = db()->prepare("
    SELECT n.*, COALESCE(NULLIF(n.uploader_name, ''), u.name) AS uploader,
           c.name AS college_name, {$statsCols}
    FROM bookmarks b
    JOIN notes n ON n.id = b.note_id
    JOIN users u ON u.id = n.user_id
    LEFT JOIN colleges c ON c.id = n.college_id
    WHERE b.user_id = ? AND n.status = 'approved'
    ORDER BY b.created_at DESC
");
$s->execute([$uid]);
$notes = $s->fetchAll();
$savedIds = user_bookmark_ids();

require 'header.php';
?>
<h1>Bookmarked Notes</h1>
<p class="muted"><?= count($notes) ?> bookmarked note(s)</p>

<div class="grid">
    <?php foreach ($notes as $n): ?>
        <?php render_note_card($n, $savedIds); ?>
    <?php endforeach; ?>
</div>

<?php if (!$notes): ?>
    <div class="panel">
        You haven't bookmarked any notes yet. <a href="notes.php">Browse notes</a> and click <b>☆ Save</b> on notes you want to keep handy.
    </div>
<?php endif; ?>

<?php require 'footer.php'; ?>
