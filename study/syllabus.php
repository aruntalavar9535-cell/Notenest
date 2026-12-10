<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['hub_action'] ?? '') === 'syllabus') {
    verify_csrf();
    $op = (string)($_POST['op'] ?? '');
    if ($op === 'toggle_unit') {
        $unitId = (int)($_POST['unit_id'] ?? 0);
        $cur = db()->prepare("SELECT is_completed FROM student_syllabus_progress WHERE user_id = ? AND unit_id = ?");
        $cur->execute([$uid, $unitId]);
        $val = $cur->fetchColumn();
        $next = ($val !== false && (int)$val === 1) ? 0 : 1;
        db()->prepare("
            INSERT INTO student_syllabus_progress (user_id, unit_id, is_completed)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE is_completed = VALUES(is_completed)
        ")->execute([$uid, $unitId, $next]);
        if ($next === 1) {
            record_study_activity($uid, 'syllabus_unit', $ctxSubject ?: 'Syllabus', 10);
        }
    } elseif ($op === 'add_unit') {
        $sub = trim((string)($_POST['subject'] ?? ''));
        $dept = trim((string)($_POST['department'] ?? $ctxDept ?: 'CSE'));
        $sem = max(1, min(8, (int)($_POST['semester'] ?? ($ctxSem ?: 5))));
        $unum = max(1, min(12, (int)($_POST['unit_number'] ?? 1)));
        $utitle = trim((string)($_POST['unit_title'] ?? ''));
        $topics = trim((string)($_POST['topics'] ?? ''));
        if ($sub !== '' && $utitle !== '') {
            try {
                db()->prepare("INSERT INTO syllabus_units (subject, department, semester, unit_number, unit_title, topics) VALUES (?, ?, ?, ?, ?, ?)")
                    ->execute([$sub, $dept, $sem, $unum, $utitle, $topics]);
                flash('Syllabus unit added.');
            } catch (PDOException $e) {
                flash('That unit number already exists for this subject.', 'error');
            }
        }
    }
    header('Location: study-hub.php?tab=syllabus');
    exit;
}

$sql = "
    SELECT su.*, COALESCE(ssp.is_completed, 0) AS is_completed
    FROM syllabus_units su
    LEFT JOIN student_syllabus_progress ssp ON ssp.unit_id = su.id AND ssp.user_id = ?
    WHERE 1=1
";
$args = [$uid];
if ($ctxDept !== '') {
    $sql .= " AND su.department LIKE ?";
    $args[] = "%$ctxDept%";
}
if ($ctxSem > 0) {
    $sql .= " AND su.semester = ?";
    $args[] = $ctxSem;
}
if ($ctxSubject !== '') {
    $sql .= " AND su.subject LIKE ?";
    $args[] = "%$ctxSubject%";
}
$sql .= " ORDER BY su.subject ASC, su.unit_number ASC";

$st = db()->prepare($sql);
$st->execute($args);
$units = $st->fetchAll();

// Fallback to all units if filter had 0 matches
if (!$units) {
    $stAll = db()->prepare("
        SELECT su.*, COALESCE(ssp.is_completed, 0) AS is_completed
        FROM syllabus_units su
        LEFT JOIN student_syllabus_progress ssp ON ssp.unit_id = su.id AND ssp.user_id = ?
        ORDER BY su.semester ASC, su.subject ASC, su.unit_number ASC
    ");
    $stAll->execute([$uid]);
    $units = $stAll->fetchAll();
}

$bySubject = [];
$doneTotal = 0;
$uncovered = [];
foreach ($units as $u) {
    $bySubject[$u['subject']][] = $u;
    if ((int)$u['is_completed'] === 1) {
        $doneTotal++;
    } else {
        $uncovered[] = $u['subject'] . ' · Unit ' . $u['unit_number'] . ': ' . $u['topics'];
    }
}
$overallPct = count($units) > 0 ? round(($doneTotal / count($units)) * 100) : 0;
?>
<div class="panel">
    <div class="section-head" style="margin-top:0">
        <div>
            <h2>✅ Syllabus Completion Tracker</h2>
            <p class="muted small">Track completed vs pending units across your semester subjects.</p>
        </div>
        <span class="tag tag-verified" style="font-size:15px"><?= $overallPct ?>% Complete (<?= $doneTotal ?>/<?= count($units) ?> units)</span>
    </div>
    <div class="progress-bar-wrap">
        <div class="progress-bar-fill" style="width:<?= $overallPct ?>%"></div>
    </div>
</div>

<div class="split">
    <div>
        <?php foreach ($bySubject as $sub => $uList): ?>
            <?php
            $sDone = count(array_filter($uList, fn($x) => (int)$x['is_completed'] === 1));
            $sPct = round(($sDone / count($uList)) * 100);
            ?>
            <div class="panel">
                <div class="section-head" style="margin-top:0">
                    <h3 style="margin:0"><?= e($sub) ?></h3>
                    <span class="tag"><?= $sPct ?>% (<?= $sDone ?>/<?= count($uList) ?>)</span>
                </div>
                <div class="progress-bar-wrap" style="margin:8px 0 12px">
                    <div class="progress-bar-fill alt" style="width:<?= $sPct ?>%"></div>
                </div>
                <?php foreach ($uList as $u): ?>
                    <div class="comment-item" style="margin-bottom:8px;display:flex;justify-content:space-between;align-items:center;gap:10px">
                        <div>
                            <b>Unit <?= (int)$u['unit_number'] ?>: <?= e($u['unit_title']) ?></b>
                            <div class="small muted"><?= e($u['topics']) ?></div>
                        </div>
                        <form method="post" class="inline-form">
                            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="hub_action" value="syllabus">
                            <input type="hidden" name="op" value="toggle_unit">
                            <input type="hidden" name="unit_id" value="<?= (int)$u['id'] ?>">
                            <button type="submit" class="mini-btn <?= (int)$u['is_completed'] ? '' : 'secondary' ?>">
                                <?= (int)$u['is_completed'] ? '✓ Completed' : 'Pending' ?>
                            </button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    </div>

    <div style="align-self:start">
        <div class="panel">
            <h3>Uncovered Topics (<?= count($uncovered) ?>)</h3>
            <?php if (!$uncovered): ?>
                <p class="muted">All listed syllabus units are completed!</p>
            <?php else: ?>
                <ul style="padding-left:18px;margin:0">
                    <?php foreach (array_slice($uncovered, 0, 12) as $uc): ?>
                        <li class="small" style="margin-bottom:6px"><?= e($uc) ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>

        <div class="panel">
            <h3>+ Add Custom Syllabus Unit</h3>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="hub_action" value="syllabus">
                <input type="hidden" name="op" value="add_unit">
                <label>Subject</label>
                <input name="subject" value="<?= e($ctxSubject) ?>" placeholder="e.g. Operating Systems" required>
                <div class="split">
                    <input name="department" value="<?= e($ctxDept ?: 'CSE') ?>" placeholder="Dept" required>
                    <input name="unit_number" type="number" min="1" max="12" value="1" placeholder="Unit #">
                </div>
                <label>Unit Title</label>
                <input name="unit_title" placeholder="e.g. Process Synchronization" required>
                <label>Key Topics</label>
                <input name="topics" placeholder="Semaphores, Mutex, Deadlocks" required>
                <button type="submit">Add Unit</button>
            </form>
        </div>
    </div>
</div>
