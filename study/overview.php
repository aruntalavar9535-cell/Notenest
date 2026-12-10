<?php
$streak = study_streak_metrics($uid);
$perf = study_subject_performance($uid);
$weakCount = count(array_filter($perf, fn($p) => $p['is_weak']));

$sylTotal = (int)db()->query("SELECT COUNT(*) FROM syllabus_units")->fetchColumn();
$sylDoneStmt = db()->prepare("SELECT COUNT(*) FROM student_syllabus_progress WHERE user_id = ? AND is_completed = 1");
$sylDoneStmt->execute([$uid]);
$sylDone = (int)$sylDoneStmt->fetchColumn();
$sylPct = $sylTotal > 0 ? round(($sylDone / $sylTotal) * 100) : 0;

$dueCardsStmt = db()->prepare("SELECT COUNT(*) FROM study_flashcards WHERE user_id = ? AND next_review_at <= NOW()");
$dueCardsStmt->execute([$uid]);
$dueCards = (int)$dueCardsStmt->fetchColumn();

$pendingTasksStmt = db()->prepare("SELECT COUNT(*) FROM study_plan_tasks WHERE user_id = ? AND is_completed = 0");
$pendingTasksStmt->execute([$uid]);
$pendingTasks = (int)$pendingTasksStmt->fetchColumn();
?>
<div class="grid">
    <div class="card">
        <h3>🔥 <?= $streak['current_streak'] ?> Day(s)</h3>
        <p class="muted">Active Study Streak · <?= $streak['total_focus_minutes'] ?> Focus Min</p>
    </div>
    <div class="card">
        <h3>✅ <?= $sylPct ?>%</h3>
        <p class="muted">Syllabus Progress (<?= $sylDone ?>/<?= $sylTotal ?> units)</p>
    </div>
    <div class="card">
        <h3>📅 <?= $pendingTasks ?></h3>
        <p class="muted">Pending Planner Tasks · <?= $dueCards ?> Cards Due</p>
    </div>
    <div class="card">
        <h3>🎯 <?= $weakCount ?></h3>
        <p class="muted">Weak Subject(s) Detected</p>
    </div>
</div>

<div class="panel">
    <div class="section-head" style="margin-top:0">
        <h2>Explore All 20 Smart Study Tools</h2>
        <input id="hub-tool-search" type="search" placeholder="Filter tools (e.g. flashcard, ocr, coding, pyq)..." style="max-width:300px;margin:0">
    </div>

    <?php foreach ($grouped as $catName => $items): ?>
        <?php if ($catName === 'Overview') continue; ?>
        <h3 class="hub-section-title"><?= e($catName) ?></h3>
        <div class="grid">
            <?php foreach ($items as $slug => $meta): ?>
                <a class="card hub-tool-card" href="study-hub.php?tab=<?= e($slug) ?>" data-tool-text="<?= e(strtolower($meta['label'] . ' ' . $meta['desc'] . ' ' . $catName)) ?>">
                    <h3 style="margin-bottom:6px"><?= $meta['icon'] ?> <?= e($meta['label']) ?></h3>
                    <p class="muted small" style="margin:0"><?= e($meta['desc']) ?></p>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>
</div>

<script>
document.getElementById('hub-tool-search')?.addEventListener('input', function () {
    const q = this.value.trim().toLowerCase();
    document.querySelectorAll('.hub-tool-card').forEach(card => {
        const hay = card.dataset.toolText || '';
        card.classList.toggle('hidden', q !== '' && !hay.includes(q));
    });
});
</script>
