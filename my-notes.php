<?php
require_once 'config.php';
require_login();

$pageTitle = 'My Notes';
$statsCols = note_stats_columns();
$s = db()->prepare("
    SELECT n.*, {$statsCols}
    FROM notes n
    WHERE n.user_id = ?
    ORDER BY n.created_at DESC
");
$s->execute([current_user_id()]);
$notes = $s->fetchAll();

require 'header.php';
?>
<h1>My Uploaded Notes</h1>
<p><a class="btn" href="upload.php">+ Upload Another Note</a></p>

<div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>Title</th>
                <th>Subject</th>
                <th>Sem</th>
                <th>Type</th>
                <th>Verification</th>
                <th>Stats</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($notes as $n): ?>
                <?php $ver = (string)($n['verification_status'] ?? 'verified'); ?>
                <tr>
                    <td><a href="note.php?id=<?= (int)$n['id'] ?>"><b><?= e($n['title']) ?></b></a></td>
                    <td><?= e($n['subject']) ?></td>
                    <td><?= (int)$n['semester'] ?></td>
                    <td><?= e(resource_type_label((string)($n['resource_type'] ?? 'notes'))) ?></td>
                    <td>
                        <?php if ($ver === 'verified'): ?>
                            <span class="tag tag-verified">✓ Verified</span>
                        <?php elseif ($ver === 'pending'): ?>
                            <span class="tag tag-warn">Pending</span>
                        <?php else: ?>
                            <span class="tag tag-danger">Rejected</span>
                            <?php if (!empty($n['rejection_reason'])): ?>
                                <div class="small muted"><?= e($n['rejection_reason']) ?></div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </td>
                    <td class="small muted">
                        👁 <?= (int)$n['view_count'] ?> · ⬇ <?= (int)$n['download_count'] ?> · 👍 <?= (int)$n['like_count'] ?> · ⭐ <?= (int)$n['rating_count'] > 0 ? number_format((float)$n['avg_rating'], 1) : '–' ?>
                    </td>
                    <td>
                        <a href="note.php?id=<?= (int)$n['id'] ?>">View</a> ·
                        <a href="edit-note.php?id=<?= (int)$n['id'] ?>">Edit</a> ·
                        <a href="download.php?id=<?= (int)$n['id'] ?>">Download</a> ·
                        <a data-confirm="Delete this note permanently?" href="delete-note.php?id=<?= (int)$n['id'] ?>">Delete</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$notes): ?>
                <tr>
                    <td colspan="7">You have not uploaded any notes yet.</td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<?php require 'footer.php'; ?>
