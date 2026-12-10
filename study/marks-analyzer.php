<?php
$perf = study_subject_performance($uid);
?>
<div class="panel">
    <h2>📈 Expected Marks Analyzer</h2>
    <div class="notice" style="margin-bottom:14px">
        <b>Important Notice:</b> Expected score ranges are calculated solely from your past mock test and quiz practice scores. They are meant to guide revision and <b>do not guarantee actual university examination marks</b>.
    </div>

    <?php if (!$perf): ?>
        <p class="muted">Complete at least one <a href="study-hub.php?tab=mock-exam">Mock Exam</a> or <a href="quiz.php">Quiz</a> to generate an estimated score range.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Subject</th><th>Practice Attempts</th><th>Average</th><th>Estimated Exam Range</th><th>Recommended Action</th></tr></thead>
                <tbody>
                    <?php foreach ($perf as $row): ?>
                        <?php
                        $low = max(0, round($row['avg_pct'] - 7));
                        $high = min(100, round($row['avg_pct'] + 7));
                        $advice = $row['avg_pct'] >= 75
                            ? 'Strong grasp — focus on timed PYQ revision.'
                            : ($row['avg_pct'] >= 55 ? 'Moderate — revise weak units & retry 5-mark answers.' : 'Needs attention — study core notes, flashcards & retake mock test.');
                        ?>
                        <tr>
                            <td><b><?= e($row['subject']) ?></b></td>
                            <td><?= (int)$row['attempts'] ?></td>
                            <td><b><?= $row['avg_pct'] ?>%</b></td>
                            <td><span class="tag <?= $row['is_weak'] ? 'tag-warn' : 'tag-verified' ?>"><?= $low ?>% – <?= $high ?>%</span></td>
                            <td class="small"><?= e($advice) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
