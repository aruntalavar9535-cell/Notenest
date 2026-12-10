<?php
require_once 'config.php';
$pageTitle = 'Shared Lab Programs';

$q = trim((string)($_GET['q'] ?? ''));
$lang = trim((string)($_GET['language'] ?? ''));
$sem = (int)($_GET['semester'] ?? 0);
$sort = (string)($_GET['sort'] ?? 'newest');

$orderMap = [
    'newest' => 'lp.created_at DESC',
    'likes' => 'like_count DESC, lp.created_at DESC',
    'downloads' => 'lp.download_count DESC, lp.created_at DESC',
];
if (!isset($orderMap[$sort])) {
    $sort = 'newest';
}

$sql = "
    SELECT lp.*, COALESCE(NULLIF(lp.uploader_name, ''), u.name) AS uploader,
           (SELECT COUNT(*) FROM lab_program_likes lpl WHERE lpl.program_id = lp.id) AS like_count
    FROM lab_programs lp
    JOIN users u ON u.id = lp.user_id
    WHERE 1=1
";
$args = [];

if ($q !== '') {
    $sql .= " AND (lp.title LIKE ? OR lp.subject LIKE ? OR lp.aim LIKE ? OR lp.code LIKE ?)";
    $args = array_merge($args, ["%$q%", "%$q%", "%$q%", "%$q%"]);
}
if ($lang !== '' && array_key_exists($lang, lab_languages())) {
    $sql .= " AND lp.language = ?";
    $args[] = $lang;
}
if ($sem >= 1 && $sem <= 8) {
    $sql .= " AND lp.semester = ?";
    $args[] = $sem;
}

$sql .= " ORDER BY " . $orderMap[$sort];
$s = db()->prepare($sql);
$s->execute($args);
$programs = $s->fetchAll();

require 'header.php';
?>
<div class="section-head">
    <div>
        <h1>Shared Lab Programs</h1>
        <p class="muted">Browse, copy, and download lab source code shared by students.</p>
    </div>
    <div class="action-bar" style="margin:0">
        <a class="btn btn-lab-share" href="share-lab.php">+ Share Lab Program</a>
        <a class="btn secondary" href="lab.php">10 BCSL504 Demos</a>
    </div>
</div>

<form class="panel filter-grid" method="get">
    <div>
        <label>Search title, subject, or code</label>
        <input name="q" value="<?= e($q) ?>" placeholder="e.g. Selection Sort">
    </div>
    <div>
        <label>Language</label>
        <select name="language">
            <option value="">All languages</option>
            <?php foreach (array_keys(lab_languages()) as $langOption): ?>
                <option value="<?= e($langOption) ?>" <?= $lang === $langOption ? 'selected' : '' ?>><?= e($langOption) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label>Semester</label>
        <select name="semester">
            <option value="0">All semesters</option>
            <?php for ($i = 1; $i <= 8; $i++): ?>
                <option value="<?= $i ?>" <?= $sem === $i ? 'selected' : '' ?>><?= $i ?></option>
            <?php endfor; ?>
        </select>
    </div>
    <div>
        <label>Sort by</label>
        <select name="sort">
            <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest first</option>
            <option value="likes" <?= $sort === 'likes' ? 'selected' : '' ?>>Most liked</option>
            <option value="downloads" <?= $sort === 'downloads' ? 'selected' : '' ?>>Most downloaded</option>
        </select>
    </div>
    <div class="filter-actions">
        <button type="submit">Search</button>
        <a class="btn secondary" href="lab-programs.php">Reset</a>
    </div>
</form>

<p class="muted"><?= count($programs) ?> lab program(s)</p>

<div class="grid">
    <?php foreach ($programs as $p): ?>
        <?php render_lab_card($p); ?>
    <?php endforeach; ?>
</div>

<?php if (!$programs): ?>
    <div class="panel">
        No lab programs matched your filter. <a href="share-lab.php">Share the first lab program!</a>
    </div>
<?php endif; ?>

<?php require 'footer.php'; ?>
