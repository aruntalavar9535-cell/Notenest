<?php
$perf = study_subject_performance($uid);
?>
<div class="panel">
    <h2>📊 Subject Performance Comparison</h2>
    <p class="muted small">Compare your previous vs latest mock test and quiz scores across subjects to spot improvement or decline.</p>

    <?php if (!$perf): ?>
        <p class="muted">Complete quizzes or mock exams to compare subject-wise scores over time.</p>
    <?php else: ?>
        <?php foreach ($perf as $p): ?>
            <?php
            $trend = $p['delta'] > 0 ? '↑ Improving (+' . $p['delta'] . '%)' : ($p['delta'] < 0 ? '↓ Declining (' . $p['delta'] . '%)' : '→ Steady (0%)');
            $trendClass = $p['delta'] > 0 ? 'tag-verified' : ($p['delta'] < 0 ? 'tag-danger' : '');
            ?>
            <div class="comment-item" style="margin-bottom:14px">
                <div class="section-head" style="margin-top:0">
                    <b><?= e($p['subject']) ?> (<?= (int)$p['attempts'] ?> attempts)</b>
                    <span class="tag <?= $trendClass ?>"><?= e($trend) ?></span>
                </div>
                <div class="progress-row" style="margin-top:8px">
                    <div class="progress-label small"><span>Previous Score</span><b><?= $p['prev_pct'] ?>%</b></div>
                    <div class="progress-bar-wrap"><div class="progress-bar-fill alt" style="width:<?= $p['prev_pct'] ?>%"></div></div>
                </div>
                <div class="progress-row">
                    <div class="progress-label small"><span>Latest Score</span><b><?= $p['latest_pct'] ?>%</b></div>
                    <div class="progress-bar-wrap"><div class="progress-bar-fill" style="width:<?= $p['latest_pct'] ?>%"></div></div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
