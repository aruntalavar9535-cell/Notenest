<?php
require_once 'config.php';

$pageTitle = 'Home';

/* ==============================
   WEBSITE VISITOR COUNTER
============================== */

$countFile = __DIR__ . '/visitor_count.txt';
$fp = fopen($countFile, 'c+');

if ($fp) {
    flock($fp, LOCK_EX);
    $count = (int)stream_get_contents($fp);
    $count++;
    rewind($fp);
    ftruncate($fp, 0);
    fwrite($fp, (string)$count);
    flock($fp, LOCK_UN);
    fclose($fp);
} else {
    $count = 0;
}

/* ==============================
   STATISTICS & NOTES QUERIES
============================== */

$summary = db()->query("
    SELECT
        COUNT(*) AS total_notes,
        COALESCE(SUM(download_count), 0) AS total_downloads,
        (SELECT COUNT(*) FROM lab_programs) AS total_labs,
        (SELECT COUNT(*) FROM colleges) AS total_colleges
    FROM notes
    WHERE status = 'approved'
")->fetch();

$total = (int)($summary['total_notes'] ?? 0);
$totalDownloads = (int)($summary['total_downloads'] ?? 0);
$totalLabs = (int)($summary['total_labs'] ?? 0);
$totalColleges = (int)($summary['total_colleges'] ?? 0);
$statsCols = note_stats_columns();

$recent = db()->query("
    SELECT n.*, COALESCE(NULLIF(n.uploader_name, ''), u.name) AS uploader,
           c.name AS college_name, {$statsCols}
    FROM notes n
    JOIN users u ON u.id = n.user_id
    LEFT JOIN colleges c ON c.id = n.college_id
    WHERE n.status = 'approved'
    ORDER BY n.created_at DESC
    LIMIT 6
")->fetchAll();

$popular = db()->query("
    SELECT n.*, COALESCE(NULLIF(n.uploader_name, ''), u.name) AS uploader,
           c.name AS college_name, {$statsCols}
    FROM notes n
    JOIN users u ON u.id = n.user_id
    LEFT JOIN colleges c ON c.id = n.college_id
    WHERE n.status = 'approved'
    ORDER BY n.download_count DESC, like_count DESC, n.created_at DESC
    LIMIT 3
")->fetchAll();

$recentViewed = [];
$recommended = [];
if (logged_in()) {
    $uid = current_user_id();
    $rv = db()->prepare("
        SELECT n.*, COALESCE(NULLIF(n.uploader_name, ''), u.name) AS uploader,
               c.name AS college_name, {$statsCols}
        FROM note_views nv
        JOIN notes n ON n.id = nv.note_id
        JOIN users u ON u.id = n.user_id
        LEFT JOIN colleges c ON c.id = n.college_id
        WHERE nv.user_id = ? AND n.status = 'approved'
        ORDER BY nv.viewed_at DESC
        LIMIT 3
    ");
    $rv->execute([$uid]);
    $recentViewed = $rv->fetchAll();

    $uSem = (int)($_SESSION['user']['semester'] ?? 0);
    $uDept = trim((string)($_SESSION['user']['department'] ?? ''));
    if ($uSem > 0 || $uDept !== '') {
        $rec = db()->prepare("
            SELECT n.*, COALESCE(NULLIF(n.uploader_name, ''), u.name) AS uploader,
                   c.name AS college_name, {$statsCols}
            FROM notes n
            JOIN users u ON u.id = n.user_id
            LEFT JOIN colleges c ON c.id = n.college_id
            WHERE n.status = 'approved' AND (n.semester = ? OR n.department LIKE ?)
            ORDER BY (n.verification_status = 'verified') DESC, n.download_count DESC, n.created_at DESC
            LIMIT 3
        ");
        $rec->execute([$uSem, "%$uDept%"]);
        $recommended = $rec->fetchAll();
    }
}

$notifications = db()->query("
    SELECT title, link, created_at
    FROM notifications
    ORDER BY created_at DESC
    LIMIT 4
")->fetchAll();

$savedIds = user_bookmark_ids();

require 'header.php';
?>

<section class="hero">
    <h1><?= e(t('hero_title')) ?></h1>
    <p>
        Search, read online or offline, ask the AI assistant, and take auto-generated quizzes across college notes, question papers, and lab programs.
    </p>
    <form class="google-search-bar" action="notes.php" method="get">
        <input id="home-search-input" type="search" name="q" placeholder="<?= e(t('search_placeholder')) ?>" aria-label="Search notes">
        <button type="button" class="voice-btn voice-search-btn" data-voice-target="home-search-input" title="Voice search">🎤</button>
        <button type="submit"><?= e(t('search_btn')) ?></button>
    </form>
    <div class="hero-chips">
        <a class="chip chip-notes" href="notes.php?resource_type=notes">📘 Study Notes</a>
        <a class="chip chip-pyq" href="notes.php?resource_type=pyq">📄 Question Papers (PYQ)</a>
        <a class="chip chip-imp" href="notes.php?resource_type=important_questions">⭐ Important Questions</a>
        <a class="chip chip-video" href="notes.php?resource_type=video">🎥 Video Tutorials</a>
        <a class="chip chip-verified" href="notes.php?verified=1">✓ Verified Notes</a>
        <a class="chip chip-cta" href="upload.php">+ Upload Notes</a>
    </div>
</section>

<div class="grid">
    <div class="card">
        <h3>📄 <?= number_format($total) ?></h3>
        <p class="muted">Notes Available</p>
    </div>
    <div class="card">
        <h3>⬇ <?= number_format($totalDownloads) ?></h3>
        <p class="muted">Total Downloads</p>
    </div>
    <div class="card">
        <h3>🏫 <?= number_format($totalColleges) ?></h3>
        <p class="muted">Partner Colleges</p>
    </div>
    <div class="card">
        <h3>💻 <?= number_format($totalLabs) ?></h3>
        <p class="muted"><a href="lab-programs.php">Shared Lab Programs</a> · 👀 <?= number_format($count) ?> visits</p>
    </div>
</div>

<?php if ($notifications): ?>
    <div class="panel notif-bar">
        <b>🔔 Latest Updates:</b>
        <?php foreach ($notifications as $idx => $nf): ?>
            <?= $idx > 0 ? ' · ' : '' ?>
            <?php if (!empty($nf['link'])): ?>
                <a href="<?= e($nf['link']) ?>"><?= e($nf['title']) ?></a>
            <?php else: ?>
                <span><?= e($nf['title']) ?></span>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($recentViewed): ?>
    <div class="section-head">
        <h2>Recently Viewed Notes</h2>
        <a href="dashboard.php">View progress →</a>
    </div>
    <div class="grid">
        <?php foreach ($recentViewed as $n): ?>
            <?php render_note_card($n, $savedIds); ?>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($recommended): ?>
    <div class="section-head">
        <h2>Recommended For Your Semester &amp; Department</h2>
        <a href="notes.php">More notes →</a>
    </div>
    <div class="grid">
        <?php foreach ($recommended as $n): ?>
            <?php render_note_card($n, $savedIds); ?>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($popular): ?>
    <div class="section-head">
        <h2>Popular Notes</h2>
        <a href="notes.php?sort=downloads">View top downloaded →</a>
    </div>
    <div class="grid">
        <?php foreach ($popular as $n): ?>
            <?php render_note_card($n, $savedIds); ?>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="section-head">
    <h2>Recently Shared Notes</h2>
    <a href="notes.php">Browse all →</a>
</div>
<div class="grid">
    <?php foreach ($recent as $n): ?>
        <?php render_note_card($n, $savedIds); ?>
    <?php endforeach; ?>

    <?php if (!$recent): ?>
        <div class="card">
            No notes uploaded yet. Register and upload the first note.
        </div>
    <?php endif; ?>
</div>

<?php require 'footer.php'; ?>
