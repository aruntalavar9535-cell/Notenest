<?php
$streak = study_streak_metrics($uid);
$activeMap = array_flip($streak['dates']);

$logsStmt = db()->prepare("SELECT * FROM study_activity_logs WHERE user_id = ? ORDER BY created_at DESC LIMIT 15");
$logsStmt->execute([$uid]);
$logs = $logsStmt->fetchAll();
?>
<div class="grid">
    <div class="card"><h3>🔥 <?= $streak['current_streak'] ?> Day(s)</h3><p class="muted">Current Study Streak</p></div>
    <div class="card"><h3>🏅 <?= $streak['longest_streak'] ?> Day(s)</h3><p class="muted">Longest Streak</p></div>
    <div class="card"><h3>📆 <?= $streak['active_days'] ?> Day(s)</h3><p class="muted">Active Study Days</p></div>
    <div class="card"><h3>⏱️ <?= $streak['total_focus_minutes'] ?> Min</h3><p class="muted">Verified Focus Minutes</p></div>
</div>

<div class="split">
    <div class="panel">
        <h2>Last 14 Days Study Calendar</h2>
        <p class="muted small">Only completed study actions (focus sessions, quizzes, mock tests, flashcards, syllabus units, planner tasks, OCR/mind maps) count toward your streak.</p>
        <div class="streak-grid">
            <?php for ($i = 13; $i >= 0; $i--): ?>
                <?php
                $d = date('Y-m-d', strtotime("-{$i} days"));
                $done = isset($activeMap[$d]);
                ?>
                <div class="streak-day <?= $done ? 'active' : '' ?>" title="<?= e($d) ?>">
                    <span class="small"><?= date('d', strtotime($d)) ?></span>
                    <span style="font-size:11px"><?= date('M', strtotime($d)) ?></span>
                </div>
            <?php endfor; ?>
        </div>
    </div>

    <div class="panel">
        <h2>Achievement Badges (<?= count($streak['badges']) ?>)</h2>
        <?php if (!$streak['badges']): ?>
            <p class="muted">Complete a focus session, quiz, or syllabus unit to earn your first badge!</p>
        <?php else: ?>
            <?php foreach ($streak['badges'] as $b): ?>
                <div class="comment-item" style="margin-bottom:8px;display:flex;align-items:center;gap:12px">
                    <span style="font-size:26px"><?= $b['icon'] ?></span>
                    <div><b><?= e($b['name']) ?></b><div class="small muted"><?= e($b['desc']) ?></div></div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<div class="panel">
    <h2>Recent Verified Study Activity</h2>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Activity</th><th>Subject</th><th>Minutes</th><th>Date</th></tr></thead>
            <tbody>
                <?php foreach ($logs as $lg): ?>
                    <tr>
                        <td><span class="tag"><?= e($lg['activity_type']) ?></span></td>
                        <td><?= e($lg['subject'] ?: 'General') ?></td>
                        <td><?= (int)$lg['minutes_spent'] ?> min</td>
                        <td class="small muted"><?= e($lg['activity_date']) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$logs): ?><tr><td colspan="4">No study activity logged yet.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
