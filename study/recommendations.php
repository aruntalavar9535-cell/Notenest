<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['hub_action'] ?? '') === 'save_prefs') {
    verify_csrf();
    $pDept = trim((string)($_POST['pref_dept'] ?? ''));
    $pSem = max(0, min(8, (int)($_POST['pref_sem'] ?? 0)));
    $pSubs = trim((string)($_POST['pref_subjects'] ?? ''));
    $pVer = isset($_POST['pref_verified']) ? 1 : 0;

    db()->prepare("
        INSERT INTO study_preferences (user_id, department, semester, preferred_subjects, verified_only)
        VALUES (?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE department = VALUES(department), semester = VALUES(semester),
            preferred_subjects = VALUES(preferred_subjects), verified_only = VALUES(verified_only)
    ")->execute([$uid, $pDept, $pSem, $pSubs, $pVer]);
    flash('Recommendation preferences saved.');
    header('Location: study-hub.php?tab=recommendations');
    exit;
}

$ps = db()->prepare("SELECT * FROM study_preferences WHERE user_id = ?");
$ps->execute([$uid]);
$pref = $ps->fetch() ?: [
    'department' => $ctxDept ?: ($_SESSION['user']['department'] ?? ''),
    'semester' => $ctxSem ?: (int)($_SESSION['user']['semester'] ?? 0),
    'preferred_subjects' => $ctxSubject,
    'verified_only' => 0,
];

$statsCols = note_stats_columns();
$sql = "
    SELECT n.*, COALESCE(NULLIF(n.uploader_name, ''), u.name) AS uploader,
           c.name AS college_name, {$statsCols}
    FROM notes n
    JOIN users u ON u.id = n.user_id
    LEFT JOIN colleges c ON c.id = n.college_id
    WHERE n.status = 'approved'
";
$args = [];
if (!empty($pref['verified_only'])) {
    $sql .= " AND n.verification_status = 'verified'";
}

$subTerms = array_values(array_filter(array_map('trim', explode(',', (string)$pref['preferred_subjects']))));
$conds = [];
if (!empty($pref['department'])) {
    $conds[] = "n.department LIKE ?";
    $args[] = "%{$pref['department']}%";
}
if (!empty($pref['semester'])) {
    $conds[] = "n.semester = ?";
    $args[] = (int)$pref['semester'];
}
foreach ($subTerms as $st) {
    $conds[] = "n.subject LIKE ?";
    $args[] = "%$st%";
}
if ($conds) {
    $sql .= " AND (" . implode(' OR ', $conds) . ")";
}
$sql .= " ORDER BY (n.verification_status = 'verified') DESC, n.download_count DESC, n.created_at DESC LIMIT 9";

$stmt = db()->prepare($sql);
$stmt->execute($args);
$notes = $stmt->fetchAll();
$savedIds = user_bookmark_ids();
?>
<div class="panel">
    <h2>💡 Personalized Notes Recommendation</h2>
    <p class="muted small">Control your department, semester, and favorite subjects to tailor recommended verified study notes.</p>

    <form method="post" class="filter-grid">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="hub_action" value="save_prefs">
        <div>
            <label>Department</label>
            <input name="pref_dept" value="<?= e($pref['department']) ?>" placeholder="CSE">
        </div>
        <div>
            <label>Semester</label>
            <select name="pref_sem">
                <option value="0">Any</option>
                <?php for ($i = 1; $i <= 8; $i++): ?>
                    <option value="<?= $i ?>" <?= (int)$pref['semester'] === $i ? 'selected' : '' ?>>Sem <?= $i ?></option>
                <?php endfor; ?>
            </select>
        </div>
        <div>
            <label>Preferred Subjects (comma-separated)</label>
            <input name="pref_subjects" value="<?= e($pref['preferred_subjects']) ?>" placeholder="DBMS, TOC, CN">
        </div>
        <div style="display:flex;align-items:center;gap:8px;padding-bottom:14px">
            <input type="checkbox" id="pref-ver" name="pref_verified" value="1" <?= !empty($pref['verified_only']) ? 'checked' : '' ?> style="width:auto;margin:0">
            <label for="pref-ver" style="margin:0">Verified only</label>
        </div>
        <div class="filter-actions">
            <button type="submit">Update Preferences</button>
        </div>
    </form>
</div>

<div class="grid">
    <?php foreach ($notes as $n) render_note_card($n, $savedIds); ?>
    <?php if (!$notes): ?>
        <div class="panel">No matching notes found for your current filter. Uncheck "Verified only" or broaden your subjects above.</div>
    <?php endif; ?>
</div>
