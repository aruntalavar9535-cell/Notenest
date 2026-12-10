<?php
require_once 'config.php';
$pageTitle = 'Browse Notes';

$q = trim((string)($_GET['q'] ?? ''));
$sem = (int)($_GET['semester'] ?? 0);
$dept = trim((string)($_GET['department'] ?? ''));
$collegeId = (int)($_GET['college_id'] ?? 0);
$type = strtoupper(trim((string)($_GET['type'] ?? '')));
$resourceType = (string)($_GET['resource_type'] ?? '');
$verifiedOnly = isset($_GET['verified']) && $_GET['verified'] === '1';
$sort = (string)($_GET['sort'] ?? 'newest');

$allowedTypes = ['PDF', 'DOC', 'DOCX', 'PPT', 'PPTX', 'TXT', 'JPG', 'JPEG', 'PNG', 'WEBP'];
if (!in_array($type, $allowedTypes, true)) {
    $type = '';
}
$resTypes = resource_types();
if (!array_key_exists($resourceType, $resTypes)) {
    $resourceType = '';
}

$orderMap = [
    'newest' => 'n.created_at DESC',
    'downloads' => 'n.download_count DESC, n.created_at DESC',
    'views' => 'n.view_count DESC, n.created_at DESC',
    'rating' => 'avg_rating DESC, rating_count DESC, n.created_at DESC',
    'likes' => 'like_count DESC, n.created_at DESC',
];
if (!isset($orderMap[$sort])) {
    $sort = 'newest';
}

$colleges = db()->query("SELECT id, name, university FROM colleges ORDER BY name ASC")->fetchAll();
$statsCols = note_stats_columns();

$sql = "SELECT n.*, COALESCE(NULLIF(n.uploader_name, ''), u.name) AS uploader,
               c.name AS college_name, {$statsCols}
        FROM notes n
        JOIN users u ON u.id = n.user_id
        LEFT JOIN colleges c ON c.id = n.college_id
        WHERE n.status = 'approved'";
$args = [];

if ($q !== '') {
    $sql .= " AND (n.title LIKE ? OR n.subject LIKE ? OR n.topic LIKE ? OR n.description LIKE ? OR COALESCE(c.name,'') LIKE ?)";
    $args = array_merge($args, ["%$q%", "%$q%", "%$q%", "%$q%", "%$q%"]);
}
if ($sem >= 1 && $sem <= 8) {
    $sql .= " AND n.semester = ?";
    $args[] = $sem;
}
if ($dept !== '') {
    $sql .= " AND n.department LIKE ?";
    $args[] = "%$dept%";
}
if ($collegeId > 0) {
    $sql .= " AND n.college_id = ?";
    $args[] = $collegeId;
}
if ($type !== '') {
    $sql .= " AND n.file_type = ?";
    $args[] = $type;
}
if ($resourceType !== '') {
    $sql .= " AND n.resource_type = ?";
    $args[] = $resourceType;
}
if ($verifiedOnly) {
    $sql .= " AND n.verification_status = 'verified'";
}

$sql .= " ORDER BY " . $orderMap[$sort];
$s = db()->prepare($sql);
$s->execute($args);
$notes = $s->fetchAll();
$savedIds = user_bookmark_ids();

require 'header.php';
?>
<h1>Browse Study Notes &amp; College Resources</h1>

<form class="panel filter-grid" method="get">
    <div>
        <label>Search keyword / topic</label>
        <div class="input-with-btn">
            <input id="notes-search-input" name="q" value="<?= e($q) ?>" placeholder="Title, subject, topic, college...">
            <button type="button" class="mini-btn secondary voice-search-btn" data-voice-target="notes-search-input" title="Voice search">🎤</button>
        </div>
    </div>
    <div>
        <label>College</label>
        <select name="college_id">
            <option value="0">All colleges</option>
            <?php foreach ($colleges as $c): ?>
                <option value="<?= (int)$c['id'] ?>" <?= $collegeId === (int)$c['id'] ? 'selected' : '' ?>>
                    <?= e($c['name']) ?><?= $c['university'] ? ' (' . e($c['university']) . ')' : '' ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label>Resource Type</label>
        <select name="resource_type">
            <option value="">All resources</option>
            <?php foreach ($resTypes as $rk => $rlabel): ?>
                <option value="<?= e($rk) ?>" <?= $resourceType === $rk ? 'selected' : '' ?>><?= e($rlabel) ?></option>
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
        <label>Department</label>
        <input name="department" value="<?= e($dept) ?>" placeholder="CSE">
    </div>
    <div>
        <label>File format</label>
        <select name="type">
            <option value="">All formats</option>
            <?php foreach ($allowedTypes as $tOpt): ?>
                <option value="<?= e($tOpt) ?>" <?= $type === $tOpt ? 'selected' : '' ?>><?= e($tOpt) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label>Sort by</label>
        <select name="sort">
            <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest first</option>
            <option value="downloads" <?= $sort === 'downloads' ? 'selected' : '' ?>>Most downloaded</option>
            <option value="views" <?= $sort === 'views' ? 'selected' : '' ?>>Most viewed</option>
            <option value="rating" <?= $sort === 'rating' ? 'selected' : '' ?>>Top rated</option>
            <option value="likes" <?= $sort === 'likes' ? 'selected' : '' ?>>Most liked</option>
        </select>
    </div>
    <div style="display:flex;align-items:center;gap:8px;padding-bottom:14px">
        <input type="checkbox" id="verified-only" name="verified" value="1" <?= $verifiedOnly ? 'checked' : '' ?> style="width:auto;margin:0">
        <label for="verified-only" style="margin:0">Verified only</label>
    </div>
    <div class="filter-actions">
        <button type="submit">Search</button>
        <a class="btn secondary" href="notes.php">Reset</a>
    </div>
</form>

<p class="muted"><?= count($notes) ?> result(s)</p>

<div class="grid">
    <?php foreach ($notes as $n): ?>
        <?php render_note_card($n, $savedIds); ?>
    <?php endforeach; ?>
</div>

<?php if (!$notes): ?>
    <div class="panel">No notes matched your search.</div>
<?php endif; ?>

<?php require 'footer.php'; ?>
