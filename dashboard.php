<?php
require_once 'config.php';
require_login();

$pageTitle = 'Student Progress Tracker';
$uid = current_user_id();

$statsStmt = db()->prepare("
    SELECT
        (SELECT COUNT(*) FROM notes WHERE user_id = ?) AS uploaded_notes,
        (SELECT COUNT(*) FROM note_views WHERE user_id = ?) AS notes_read,
        (SELECT COALESCE(SUM(download_count), 0) FROM notes WHERE user_id = ?) AS downloads_received,
        (SELECT COUNT(*) FROM offline_notes WHERE user_id = ?) AS offline_synced,
        (SELECT COUNT(*) FROM bookmarks WHERE user_id = ?) AS bookmarked_notes,
        (SELECT COUNT(*) FROM quiz_attempts WHERE user_id = ?) AS quizzes_completed,
        (SELECT COALESCE(SUM(score), 0) FROM quiz_attempts WHERE user_id = ?) AS quiz_score_sum,
        (SELECT COALESCE(SUM(total_questions), 0) FROM quiz_attempts WHERE user_id = ?) AS quiz_total_sum,
        (SELECT COUNT(*) FROM forum_questions WHERE user_id = ?) AS questions_asked,
        (SELECT COUNT(*) FROM forum_answers WHERE user_id = ?) AS answers_given
");
$statsStmt->execute([$uid, $uid, $uid, $uid, $uid, $uid, $uid, $uid, $uid, $uid]);
$s = $statsStmt->fetch();

$avgQuizPct = (int)$s['quiz_total_sum'] > 0
    ? round(((int)$s['quiz_score_sum'] / (int)$s['quiz_total_sum']) * 100, 1)
    : 0;

$recentViews = db()->prepare("
    SELECT n.id, n.title, n.subject, n.file_type, nv.viewed_at
    FROM note_views nv
    JOIN notes n ON n.id = nv.note_id
    WHERE nv.user_id = ?
    ORDER BY nv.viewed_at DESC
    LIMIT 6
");
$recentViews->execute([$uid]);
$viewedNotes = $recentViews->fetchAll();

$quizPerf = db()->prepare("
    SELECT subject, COUNT(*) AS attempts,
           ROUND(AVG(CASE WHEN total_questions > 0 THEN (score * 100.0 / total_questions) ELSE 0 END), 1) AS avg_pct
    FROM quiz_attempts
    WHERE user_id = ?
    GROUP BY subject
    ORDER BY attempts DESC
    LIMIT 6
");
$quizPerf->execute([$uid]);
$subjectQuizzes = $quizPerf->fetchAll();

require 'header.php';
?>
<div class="section-head">
    <div>
        <h1 style="margin:0">📊 Student Progress Tracker</h1>
        <p class="muted" style="margin:0">Track your notes read, uploads, downloads, offline library, bookmarks, and quiz scores.</p>
    </div>
    <a class="btn secondary" href="profile.php">Edit Profile &amp; Photo</a>
</div>

<div class="grid">
    <div class="card">
        <h3>📤 <?= number_format((int)$s['uploaded_notes']) ?></h3>
        <p class="muted">Notes Uploaded</p>
    </div>
    <div class="card">
        <h3>👁 <?= number_format((int)$s['notes_read']) ?></h3>
        <p class="muted">Notes Read</p>
    </div>
    <div class="card">
        <h3>⬇ <?= number_format((int)$s['downloads_received']) ?></h3>
        <p class="muted">Downloads on Your Notes</p>
    </div>
    <div class="card">
        <h3>📥 <span id="offline-saved-count"><?= number_format((int)$s['offline_synced']) ?></span></h3>
        <p class="muted">Saved Offline Notes</p>
    </div>
    <div class="card">
        <h3>📝 <?= number_format((int)$s['quizzes_completed']) ?></h3>
        <p class="muted">Completed Quizzes</p>
    </div>
    <div class="card">
        <h3>🎯 <?= $avgQuizPct ?>%</h3>
        <p class="muted">Average Quiz Score</p>
    </div>
    <div class="card">
        <h3>★ <?= number_format((int)$s['bookmarked_notes']) ?></h3>
        <p class="muted">Bookmarked Notes</p>
    </div>
    <div class="card">
        <h3>💬 <?= number_format((int)$s['questions_asked'] + (int)$s['answers_given']) ?></h3>
        <p class="muted">Forum Contributions</p>
    </div>
</div>

<div class="split">
    <div class="panel">
        <h2>Quiz Performance by Subject</h2>
        <?php if (!$subjectQuizzes): ?>
            <p class="muted">No quizzes completed yet. <a href="quiz.php">Take a quiz</a> to see your progress chart!</p>
        <?php else: ?>
            <?php foreach ($subjectQuizzes as $sq): ?>
                <div class="progress-row">
                    <div class="progress-label">
                        <b><?= e($sq['subject']) ?></b>
                        <span class="small muted"><?= (int)$sq['attempts'] ?> quiz(zes) · <?= $sq['avg_pct'] ?>%</span>
                    </div>
                    <div class="progress-bar-wrap">
                        <div class="progress-bar-fill" style="width:<?= min(100, (float)$sq['avg_pct']) ?>%"></div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <div class="panel">
        <h2>Learning Activity Summary</h2>
        <?php
        $maxVal = max(1, (int)$s['notes_read'], (int)$s['bookmarked_notes'], (int)$s['quizzes_completed'], (int)$s['uploaded_notes']);
        $bars = [
            ['Notes Read', (int)$s['notes_read']],
            ['Bookmarked', (int)$s['bookmarked_notes']],
            ['Quizzes Completed', (int)$s['quizzes_completed']],
            ['Notes Uploaded', (int)$s['uploaded_notes']],
            ['Offline Synced', (int)$s['offline_synced']],
        ];
        ?>
        <?php foreach ($bars as [$label, $val]): ?>
            <div class="progress-row">
                <div class="progress-label">
                    <span><?= e($label) ?></span>
                    <b><?= $val ?></b>
                </div>
                <div class="progress-bar-wrap">
                    <div class="progress-bar-fill alt" style="width:<?= round(($val / $maxVal) * 100) ?>%"></div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<div class="panel">
    <h2>Recently Read Notes</h2>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Note Title</th><th>Subject</th><th>Format</th><th>Last Viewed</th></tr></thead>
            <tbody>
                <?php foreach ($viewedNotes as $vn): ?>
                    <tr>
                        <td><a href="note.php?id=<?= (int)$vn['id'] ?>"><b><?= e($vn['title']) ?></b></a></td>
                        <td><?= e($vn['subject']) ?></td>
                        <td><span class="tag"><?= e($vn['file_type']) ?></span></td>
                        <td class="muted small"><?= e(date('d M Y, h:i A', strtotime($vn['viewed_at']))) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$viewedNotes): ?>
                    <tr><td colspan="4">You haven't opened any notes yet. <a href="notes.php">Browse notes</a>!</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require 'footer.php'; ?>
