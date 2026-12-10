<?php
$perf = study_subject_performance($uid);
$weak = array_values(array_filter($perf, fn($p) => $p['is_weak']));
$statsCols = note_stats_columns();
?>
<div class="panel">
    <h2>🎯 Weak Subject Detection</h2>
    <p class="muted small">Analyzes your quiz and mock test performance to flag subjects below 60% and recommend targeted notes and practice.</p>

    <?php if (!$perf): ?>
        <p class="muted">No quiz or mock test data yet. Complete a <a href="quiz.php">Quiz</a> or <a href="study-hub.php?tab=mock-exam">Mock Exam</a> to detect weak topics.</p>
    <?php elseif (!$weak): ?>
        <div class="alert">Great job! None of your tested subjects are currently below 60%. Keep revising with mock exams!</div>
    <?php else: ?>
        <?php foreach ($weak as $w): ?>
            <?php
            $ns = db()->prepare("
                SELECT n.*, COALESCE(NULLIF(n.uploader_name, ''), u.name) AS uploader, c.name AS college_name, {$statsCols}
                FROM notes n
                JOIN users u ON u.id = n.user_id
                LEFT JOIN colleges c ON c.id = n.college_id
                WHERE n.status = 'approved' AND (n.subject LIKE ? OR n.title LIKE ?)
                ORDER BY (n.verification_status = 'verified') DESC, n.download_count DESC
                LIMIT 3
            ");
            $ns->execute(["%{$w['subject']}%", "%{$w['subject']}%"]);
            $recNotes = $ns->fetchAll();
            ?>
            <div class="comment-item" style="margin-bottom:16px">
                <div class="section-head" style="margin-top:0">
                    <div>
                        <h3 style="margin:0"><?= e($w['subject']) ?> <span class="tag tag-danger">Avg <?= $w['avg_pct'] ?>%</span></h3>
                        <span class="small muted">Latest: <?= $w['latest_pct'] ?>% · Previous: <?= $w['prev_pct'] ?>% (<?= $w['delta'] >= 0 ? '+' : '' ?><?= $w['delta'] ?>%)</span>
                    </div>
                    <div class="admin-actions">
                        <a class="mini-btn" href="study-hub.php?tab=mock-exam&amp;ctx_subject=<?= e(urlencode($w['subject'])) ?>">Practice Mock Exam</a>
                        <a class="mini-btn secondary" href="quiz.php?subject=<?= e(urlencode($w['subject'])) ?>">Take Quiz</a>
                    </div>
                </div>
                <?php if ($recNotes): ?>
                    <div class="grid" style="margin-top:10px">
                        <?php foreach ($recNotes as $rn) render_note_card($rn, user_bookmark_ids()); ?>
                    </div>
                <?php else: ?>
                    <p class="small muted" style="margin:6px 0 0">No uploaded notes found for this subject yet. <a href="study-hub.php?tab=visualizer&amp;ctx_subject=<?= e(urlencode($w['subject'])) ?>">Use Concept Visualizer</a>.</p>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
