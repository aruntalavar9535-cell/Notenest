<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['hub_action'] ?? '') === 'planner') {
    verify_csrf();
    $op = (string)($_POST['op'] ?? '');

    if ($op === 'create_plan') {
        $title = trim((string)($_POST['title'] ?? 'Exam Study Plan'));
        $examDate = (string)($_POST['exam_date'] ?? '');
        $subjectsRaw = trim((string)($_POST['subjects'] ?? ''));
        $syllabusText = trim((string)($_POST['syllabus_notes'] ?? ''));

        $examTs = strtotime($examDate);
        $todayTs = strtotime(date('Y-m-d'));
        if ($examTs === false || $examTs <= $todayTs || $subjectsRaw === '') {
            flash('Choose a future exam date and enter at least one subject.', 'error');
        } else {
            $subjects = array_values(array_filter(array_map('trim', explode(',', $subjectsRaw))));
            $daysLeft = max(2, min(45, (int)ceil(($examTs - $todayTs) / 86400)));
            $revDays = max(1, (int)floor($daysLeft * 0.25));
            $studyDays = max(1, $daysLeft - $revDays);

            db()->prepare("INSERT INTO study_plans (user_id, title, exam_date, subjects_text, department, semester) VALUES (?, ?, ?, ?, ?, ?)")
                ->execute([$uid, $title ?: 'Exam Study Plan', $examDate, implode(', ', $subjects), $ctxDept, $ctxSem]);
            $planId = (int)db()->lastInsertId();

            // Pull matching syllabus units if available
            $unitLines = [];
            foreach ($subjects as $sub) {
                $us = db()->prepare("SELECT unit_number, unit_title, topics FROM syllabus_units WHERE subject LIKE ? ORDER BY unit_number ASC");
                $us->execute(["%$sub%"]);
                foreach ($us->fetchAll() as $u) {
                    $unitLines[] = [$sub, "Unit {$u['unit_number']}: {$u['unit_title']} ({$u['topics']})"];
                }
            }
            if ($syllabusText !== '') {
                foreach (preg_split('/\R+/', $syllabusText) ?: [] as $idx => $ln) {
                    $ln = trim((string)$ln);
                    if ($ln !== '') {
                        $unitLines[] = [$subjects[$idx % count($subjects)], $ln];
                    }
                }
            }
            if (!$unitLines) {
                foreach ($subjects as $sub) {
                    for ($u = 1; $u <= 4; $u++) {
                        $unitLines[] = [$sub, "Unit {$u} Core Concepts & Solved Examples"];
                    }
                }
            }

            $insTask = db()->prepare("INSERT INTO study_plan_tasks (plan_id, user_id, study_date, subject, task_title, task_type) VALUES (?, ?, ?, ?, ?, ?)");
            for ($d = 0; $d < $studyDays; $d++) {
                $dateStr = date('Y-m-d', strtotime("+{$d} days"));
                $item = $unitLines[$d % count($unitLines)];
                $insTask->execute([$planId, $uid, $dateStr, $item[0], $item[1], 'study']);
            }
            for ($r = 0; $r < $revDays; $r++) {
                $dateStr = date('Y-m-d', strtotime('+' . ($studyDays + $r) . ' days'));
                $sub = $subjects[$r % count($subjects)];
                $insTask->execute([$planId, $uid, $dateStr, $sub, "Full Revision & PYQ Practice: {$sub}", 'revision']);
            }
            flash('Personal study & revision timetable generated (' . $daysLeft . ' days)! ');
        }
    } elseif ($op === 'toggle_task') {
        $taskId = (int)($_POST['task_id'] ?? 0);
        $ts = db()->prepare("SELECT id, subject, is_completed FROM study_plan_tasks WHERE id = ? AND user_id = ?");
        $ts->execute([$taskId, $uid]);
        $trow = $ts->fetch();
        if ($trow) {
            $next = (int)$trow['is_completed'] === 1 ? 0 : 1;
            db()->prepare("UPDATE study_plan_tasks SET is_completed = ?, completed_at = ? WHERE id = ?")
                ->execute([$next, $next ? date('Y-m-d H:i:s') : null, $taskId]);
            if ($next === 1) {
                record_study_activity($uid, 'planner_task', (string)$trow['subject'], 15);
            }
        }
    } elseif ($op === 'delete_plan') {
        $planId = (int)($_POST['plan_id'] ?? 0);
        db()->prepare("DELETE FROM study_plans WHERE id = ? AND user_id = ?")->execute([$planId, $uid]);
        flash('Study plan deleted.');
    }

    header('Location: study-hub.php?tab=planner');
    exit;
}

$plans = db()->prepare("SELECT * FROM study_plans WHERE user_id = ? ORDER BY created_at DESC");
$plans->execute([$uid]);
$planRows = $plans->fetchAll();

$tasksByPlan = [];
if ($planRows) {
    $ts = db()->prepare("SELECT * FROM study_plan_tasks WHERE user_id = ? ORDER BY study_date ASC, id ASC");
    $ts->execute([$uid]);
    foreach ($ts->fetchAll() as $tk) {
        $tasksByPlan[(int)$tk['plan_id']][] = $tk;
    }
}
?>
<div class="split">
    <div class="panel" style="align-self:start">
        <h2>📅 AI Personal Study Planner</h2>
        <p class="muted small">Enter your exam date and subjects to generate a daily study &amp; revision timetable.</p>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="hub_action" value="planner">
            <input type="hidden" name="op" value="create_plan">

            <label>Plan Title</label>
            <input name="title" placeholder="e.g. Sem 5 Final Exam Plan" value="<?= e($ctxDept ? "{$ctxDept} Sem {$ctxSem} Exam Plan" : 'Exam Prep Plan') ?>" required>

            <label>Examination Date</label>
            <input type="date" name="exam_date" min="<?= date('Y-m-d', strtotime('+2 days')) ?>" value="<?= date('Y-m-d', strtotime('+10 days')) ?>" required>

            <label>Subjects (comma-separated)</label>
            <input name="subjects" value="<?= e($ctxSubject ?: 'Database Management Systems, Theory of Computation, Web Technology Lab (BCSL504)') ?>" required>

            <label>Extra Syllabus Topics (optional, one per line)</label>
            <textarea name="syllabus_notes" style="min-height:80px" placeholder="e.g. Module 1 DFA & NFA&#10;Module 2 Regular Expressions"></textarea>

            <button type="submit">Generate Study Timetable</button>
        </form>
    </div>

    <div>
        <?php if (!$planRows): ?>
            <div class="panel">No study plans yet. Generate your personalized timetable on the left!</div>
        <?php else: ?>
            <?php foreach ($planRows as $pl): ?>
                <?php
                $tList = $tasksByPlan[(int)$pl['id']] ?? [];
                $doneCnt = count(array_filter($tList, fn($x) => (int)$x['is_completed'] === 1));
                $pct = count($tList) > 0 ? round(($doneCnt / count($tList)) * 100) : 0;
                ?>
                <div class="panel">
                    <div class="section-head" style="margin-top:0">
                        <div>
                            <h3 style="margin:0"><?= e($pl['title']) ?></h3>
                            <span class="small muted">Exam: <b><?= e($pl['exam_date']) ?></b> · Progress: <b><?= $doneCnt ?>/<?= count($tList) ?> (<?= $pct ?>%)</b></span>
                        </div>
                        <form method="post" class="inline-form">
                            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="hub_action" value="planner">
                            <input type="hidden" name="op" value="delete_plan">
                            <input type="hidden" name="plan_id" value="<?= (int)$pl['id'] ?>">
                            <button type="submit" class="mini-btn danger" data-confirm="Delete this study plan?">Delete</button>
                        </form>
                    </div>
                    <div class="progress-bar-wrap" style="margin:10px 0 14px">
                        <div class="progress-bar-fill" style="width:<?= $pct ?>%"></div>
                    </div>
                    <div class="table-wrap">
                        <table>
                            <thead><tr><th>Date</th><th>Subject</th><th>Daily Target</th><th>Type</th><th>Done</th></tr></thead>
                            <tbody>
                                <?php foreach ($tList as $tk): ?>
                                    <tr>
                                        <td class="small"><?= e(date('d M', strtotime($tk['study_date']))) ?></td>
                                        <td class="small"><b><?= e($tk['subject']) ?></b></td>
                                        <td class="small"><?= (int)$tk['is_completed'] ? '<s>' . e($tk['task_title']) . '</s>' : e($tk['task_title']) ?></td>
                                        <td><span class="tag <?= $tk['task_type'] === 'revision' ? 'tag-purple' : '' ?>"><?= e(ucfirst($tk['task_type'])) ?></span></td>
                                        <td>
                                            <form method="post" class="inline-form">
                                                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="hub_action" value="planner">
                                                <input type="hidden" name="op" value="toggle_task">
                                                <input type="hidden" name="task_id" value="<?= (int)$tk['id'] ?>">
                                                <button type="submit" class="mini-btn <?= (int)$tk['is_completed'] ? '' : 'secondary' ?>">
                                                    <?= (int)$tk['is_completed'] ? '✓ Done' : 'Mark Done' ?>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>
