<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['hub_action'] ?? '') === 'submit_mock') {
    verify_csrf();
    $exam = $_SESSION['active_mock_exam'] ?? null;
    if ($exam && !empty($exam['questions'])) {
        $score = 0.0;
        $maxScore = 0.0;
        $graded = [];
        $elapsed = max(1, time() - (int)($exam['started_at'] ?? time()));

        foreach ($exam['questions'] as $idx => $q) {
            $marks = (float)$q['marks'];
            $maxScore += $marks;

            if ($q['q_type'] === 'mcq') {
                $chosen = isset($_POST['ans_' . $idx]) ? (int)$_POST['ans_' . $idx] : -1;
                $correct = (int)$q['correct_index'];
                $isRight = ($chosen === $correct);
                $earned = $isRight ? $marks : 0.0;
                $score += $earned;
                $graded[] = [
                    'q_type' => 'mcq',
                    'question' => $q['question'],
                    'options' => $q['options'],
                    'chosen' => $chosen,
                    'correct' => $correct,
                    'earned' => $earned,
                    'marks' => $marks,
                    'explanation' => $q['explanation'],
                ];
            } else {
                $txt = trim((string)($_POST['desc_' . $idx] ?? ''));
                $kws = array_values(array_filter(array_map('trim', explode(',', strtolower((string)$q['keywords'])))));
                $low = strtolower($txt);
                $matched = 0;
                foreach ($kws as $kw) {
                    if ($kw !== '' && strpos($low, $kw) !== false) {
                        $matched++;
                    }
                }
                $ratio = count($kws) > 0 ? min(1.0, $matched / max(1, min(4, count($kws)))) : (strlen($txt) >= 30 ? 0.6 : 0.0);
                $earned = round($marks * $ratio, 1);
                $score += $earned;
                $graded[] = [
                    'q_type' => 'descriptive',
                    'question' => $q['question'],
                    'student_text' => $txt,
                    'matched_kw' => $matched,
                    'total_kw' => count($kws),
                    'earned' => $earned,
                    'marks' => $marks,
                    'explanation' => $q['explanation'],
                ];
            }
        }

        db()->prepare("INSERT INTO mock_exam_attempts (user_id, subject, score, max_score, duration_seconds, details_json) VALUES (?, ?, ?, ?, ?, ?)")
            ->execute([$uid, $exam['subject'], $score, $maxScore, $elapsed, json_encode($graded, JSON_UNESCAPED_UNICODE)]);
        record_study_activity($uid, 'mock_exam', (string)$exam['subject'], max(1, (int)round($elapsed / 60)));
        $_SESSION['last_mock_result'] = ['subject' => $exam['subject'], 'score' => $score, 'max_score' => $maxScore, 'graded' => $graded];
        unset($_SESSION['active_mock_exam']);
        flash("Mock exam submitted! Score: {$score} / {$maxScore}");
    }
    header('Location: study-hub.php?tab=mock-exam');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['hub_action'] ?? '') === 'start_mock') {
    verify_csrf();
    $subject = trim((string)($_POST['subject'] ?? ''));
    $mins = max(3, min(60, (int)($_POST['minutes'] ?? 10)));

    $sql = "SELECT * FROM mock_questions WHERE 1=1";
    $args = [];
    if ($subject !== '' && $subject !== 'All Subjects') {
        $sql .= " AND subject LIKE ?";
        $args[] = "%$subject%";
    }
    $sql .= " ORDER BY RAND() LIMIT 8";
    $qs = db()->prepare($sql);
    $qs->execute($args);
    $rows = $qs->fetchAll();

    if (!$rows) {
        $rows = db()->query("SELECT * FROM mock_questions ORDER BY RAND() LIMIT 8")->fetchAll();
    }

    $questions = [];
    foreach ($rows as $r) {
        $questions[] = [
            'q_type' => $r['q_type'],
            'marks' => (int)$r['marks'],
            'question' => $r['question'],
            'options' => $r['options_json'] ? (json_decode($r['options_json'], true) ?: []) : [],
            'correct_index' => (int)$r['correct_index'],
            'keywords' => (string)$r['keywords'],
            'explanation' => (string)$r['explanation'],
        ];
    }

    $_SESSION['active_mock_exam'] = [
        'subject' => $subject !== '' ? $subject : 'Mixed Subjects',
        'minutes' => $mins,
        'started_at' => time(),
        'questions' => $questions,
    ];
    unset($_SESSION['last_mock_result']);
    header('Location: study-hub.php?tab=mock-exam');
    exit;
}

$activeExam = $_SESSION['active_mock_exam'] ?? null;
$lastResult = $_SESSION['last_mock_result'] ?? null;
unset($_SESSION['last_mock_result']);

$historyStmt = db()->prepare("SELECT * FROM mock_exam_attempts WHERE user_id = ? ORDER BY created_at DESC LIMIT 15");
$historyStmt->execute([$uid]);
$history = $historyStmt->fetchAll();

$mockSubjects = db()->query("SELECT DISTINCT subject FROM mock_questions ORDER BY subject ASC")->fetchAll(PDO::FETCH_COLUMN);
?>
<div class="panel">
    <h2>📝 Online Mock Examination</h2>
    <p class="muted small">Timed subject-wise mock exams combining MCQs and descriptive questions with automatic scoring.</p>

    <?php if (!$activeExam): ?>
        <form method="post" class="filter-grid">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="hub_action" value="start_mock">
            <div>
                <label>Subject</label>
                <select name="subject">
                    <option value="">All Subjects (Mixed)</option>
                    <?php foreach ($mockSubjects as $ms): ?>
                        <option value="<?= e($ms) ?>" <?= $ctxSubject === $ms ? 'selected' : '' ?>><?= e($ms) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Duration (minutes)</label>
                <select name="minutes">
                    <option value="5">5 Minutes</option>
                    <option value="10" selected>10 Minutes</option>
                    <option value="20">20 Minutes</option>
                    <option value="30">30 Minutes</option>
                </select>
            </div>
            <div class="filter-actions">
                <button type="submit">Start Mock Exam</button>
            </div>
        </form>
    <?php else: ?>
        <div class="section-head" style="background:#eff6ff;padding:12px 16px;border-radius:10px;margin-bottom:14px">
            <b>Exam: <?= e($activeExam['subject']) ?> (<?= count($activeExam['questions']) ?> Questions)</b>
            <span class="tag" id="mock-timer" data-seconds="<?= (int)$activeExam['minutes'] * 60 ?>">--:--</span>
        </div>

        <form method="post" id="mock-exam-form">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="hub_action" value="submit_mock">

            <?php foreach ($activeExam['questions'] as $idx => $q): ?>
                <div class="quiz-q">
                    <p><b>Q<?= $idx + 1 ?>. (<?= (int)$q['marks'] ?> Marks · <?= strtoupper($q['q_type']) ?>)</b> <?= e($q['question']) ?></p>
                    <?php if ($q['q_type'] === 'mcq'): ?>
                        <?php foreach ($q['options'] as $oi => $opt): ?>
                            <label class="quiz-opt">
                                <input type="radio" name="ans_<?= $idx ?>" value="<?= $oi ?>">
                                <span><?= e($opt) ?></span>
                            </label>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <textarea name="desc_<?= $idx ?>" placeholder="Write your descriptive answer covering key concepts..."></textarea>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>

            <button type="submit" class="btn">Submit Mock Exam</button>
        </form>

        <script>
        (() => {
            const timerEl = document.getElementById('mock-timer');
            const form = document.getElementById('mock-exam-form');
            if (!timerEl || !form) return;
            let secs = parseInt(timerEl.dataset.seconds || '600', 10);
            const tick = () => {
                const m = String(Math.floor(secs / 60)).padStart(2, '0');
                const s = String(secs % 60).padStart(2, '0');
                timerEl.textContent = `⏱ ${m}:${s}`;
                if (secs <= 0) {
                    form.submit();
                    return;
                }
                secs--;
                setTimeout(tick, 1000);
            };
            tick();
        })();
        </script>
    <?php endif; ?>
</div>

<?php if ($lastResult): ?>
    <div class="panel">
        <h2>Mock Exam Result: <?= $lastResult['score'] ?> / <?= $lastResult['max_score'] ?></h2>
        <?php foreach ($lastResult['graded'] as $i => $g): ?>
            <div class="quiz-result-item <?= $g['earned'] >= ($g['marks'] * 0.6) ? 'correct' : 'wrong' ?>">
                <p><b>Q<?= $i + 1 ?>. <?= e($g['question']) ?></b> — Earned: <b><?= $g['earned'] ?> / <?= $g['marks'] ?></b></p>
                <?php if ($g['q_type'] === 'mcq'): ?>
                    <p class="small">Correct option: <b><?= e($g['options'][$g['correct']] ?? '') ?></b></p>
                <?php else: ?>
                    <p class="small">Your answer matched <?= (int)$g['matched_kw'] ?>/<?= (int)$g['total_kw'] ?> rubric concepts.</p>
                <?php endif; ?>
                <?php if (!empty($g['explanation'])): ?>
                    <p class="small muted"><?= e($g['explanation']) ?></p>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="panel">
    <h2>Mock Exam History</h2>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Subject</th><th>Score</th><th>Percentage</th><th>Time</th><th>Date</th></tr></thead>
            <tbody>
                <?php foreach ($history as $h): ?>
                    <?php $pct = (float)$h['max_score'] > 0 ? round(((float)$h['score'] / (float)$h['max_score']) * 100, 1) : 0; ?>
                    <tr>
                        <td><b><?= e($h['subject']) ?></b></td>
                        <td><?= e($h['score']) ?> / <?= e($h['max_score']) ?></td>
                        <td><span class="tag"><?= $pct ?>%</span></td>
                        <td class="small"><?= (int)round((int)$h['duration_seconds'] / 60) ?> min</td>
                        <td class="small muted"><?= e(date('d M Y, h:i A', strtotime($h['created_at']))) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$history): ?>
                    <tr><td colspan="5">No mock exams completed yet.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
