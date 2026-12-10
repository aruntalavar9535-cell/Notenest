<?php
$univ = trim((string)($_GET['pyq_univ'] ?? ''));
$dept = trim((string)($_GET['pyq_dept'] ?? $ctxDept));
$sem = (int)($_GET['pyq_sem'] ?? $ctxSem);
$sub = trim((string)($_GET['pyq_sub'] ?? $ctxSubject));
$year = (int)($_GET['pyq_year'] ?? 0);

$statsCols = note_stats_columns();
$sql = "
    SELECT n.*, COALESCE(NULLIF(n.uploader_name, ''), u.name) AS uploader,
           c.name AS college_name, c.university AS college_university, {$statsCols}
    FROM notes n
    JOIN users u ON u.id = n.user_id
    LEFT JOIN colleges c ON c.id = n.college_id
    WHERE n.status = 'approved' AND n.resource_type = 'pyq'
";
$args = [];
if ($univ !== '') {
    $sql .= " AND COALESCE(c.university, '') LIKE ?";
    $args[] = "%$univ%";
}
if ($dept !== '') {
    $sql .= " AND n.department LIKE ?";
    $args[] = "%$dept%";
}
if ($sem >= 1 && $sem <= 8) {
    $sql .= " AND n.semester = ?";
    $args[] = $sem;
}
if ($sub !== '') {
    $sql .= " AND (n.subject LIKE ? OR n.title LIKE ?)";
    $args[] = "%$sub%";
    $args[] = "%$sub%";
}
if ($year >= 1990) {
    $sql .= " AND n.exam_year = ?";
    $args[] = $year;
}
$sql .= " ORDER BY (n.verification_status = 'verified') DESC, n.exam_year DESC, n.created_at DESC";
$stmt = db()->prepare($sql);
$stmt->execute($args);
$papers = $stmt->fetchAll();

$universities = db()->query("SELECT DISTINCT university FROM colleges WHERE university != '' ORDER BY university")->fetchAll(PDO::FETCH_COLUMN);
?>
<div class="panel">
    <div class="section-head" style="margin-top:0">
        <div>
            <h2>📚 Previous Year Question Paper Library</h2>
            <p class="muted small">Browse verified university PYQs by university, department, semester, subject, and exam year.</p>
        </div>
        <a class="btn" href="upload.php">+ Upload PYQ Paper</a>
    </div>

    <form method="get" class="filter-grid">
        <input type="hidden" name="tab" value="pyq-library">
        <div>
            <label>University</label>
            <select name="pyq_univ">
                <option value="">All universities</option>
                <?php foreach ($universities as $uv): ?>
                    <option value="<?= e($uv) ?>" <?= $univ === $uv ? 'selected' : '' ?>><?= e($uv) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label>Department</label>
            <input name="pyq_dept" value="<?= e($dept) ?>" placeholder="CSE">
        </div>
        <div>
            <label>Semester</label>
            <select name="pyq_sem">
                <option value="0">All</option>
                <?php for ($i = 1; $i <= 8; $i++): ?>
                    <option value="<?= $i ?>" <?= $sem === $i ? 'selected' : '' ?>>Sem <?= $i ?></option>
                <?php endfor; ?>
            </select>
        </div>
        <div>
            <label>Subject</label>
            <input name="pyq_sub" value="<?= e($sub) ?>" placeholder="Subject name">
        </div>
        <div>
            <label>Exam Year</label>
            <input name="pyq_year" type="number" min="1990" max="2099" value="<?= $year ?: '' ?>" placeholder="e.g. 2024">
        </div>
        <div class="filter-actions">
            <button type="submit">Filter PYQs</button>
            <a class="btn secondary" href="study-hub.php?tab=pyq-library">Reset</a>
        </div>
    </form>
</div>

<div class="grid">
    <?php foreach ($papers as $p): ?>
        <?php render_note_card($p, user_bookmark_ids()); ?>
    <?php endforeach; ?>
    <?php if (!$papers): ?>
        <div class="panel">No PYQ papers matched this filter yet. Click <b>+ Upload PYQ Paper</b> and set Resource Type to <b>Previous Year Paper (PYQ)</b>!</div>
    <?php endif; ?>
</div>
