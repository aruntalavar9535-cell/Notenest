<?php
$models = db()->query("SELECT * FROM model_answers ORDER BY subject ASC, marks ASC")->fetchAll();
$evalResult = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['hub_action'] ?? '') === 'evaluate_answer') {
    verify_csrf();
    $modelId = (int)($_POST['model_id'] ?? 0);
    $marks = in_array((int)($_POST['marks'] ?? 5), [2, 5, 10], true) ? (int)$_POST['marks'] : 5;
    $subject = trim((string)($_POST['subject'] ?? 'General'));
    $question = trim((string)($_POST['question'] ?? ''));
    $studentAns = trim((string)($_POST['student_answer'] ?? ''));

    if (!empty($_FILES['answer_file']['tmp_name']) && ($_FILES['answer_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
        $fext = strtolower(pathinfo((string)$_FILES['answer_file']['name'], PATHINFO_EXTENSION));
        if ($fext === 'txt' && $_FILES['answer_file']['size'] <= 512000) {
            $studentAns = trim((string)file_get_contents($_FILES['answer_file']['tmp_name']));
        }
    }

    $refAnswer = '';
    $concepts = [];
    if ($modelId > 0) {
        $ms = db()->prepare("SELECT * FROM model_answers WHERE id = ?");
        $ms->execute([$modelId]);
        $ma = $ms->fetch();
        if ($ma) {
            $subject = $ma['subject'];
            $marks = (int)$ma['marks'];
            $question = $ma['question'];
            $refAnswer = $ma['model_answer'];
            $concepts = array_values(array_filter(array_map('trim', explode(',', strtolower((string)$ma['key_concepts'])))));
        }
    }

    if ($question === '' || $studentAns === '') {
        flash('Enter both the question and your answer (or upload a .txt answer).', 'error');
    } else {
        if (!$concepts) {
            $words = preg_split('/[^a-zA-Z0-9]+/', strtolower($question)) ?: [];
            foreach ($words as $w) {
                if (strlen($w) >= 4) $concepts[] = $w;
            }
            $concepts = array_values(array_unique(array_slice($concepts, 0, 8)));
        }

        $lowAns = strtolower($studentAns);
        $matched = [];
        $missing = [];
        foreach ($concepts as $c) {
            if ($c !== '' && strpos($lowAns, $c) !== false) {
                $matched[] = $c;
            } else {
                $missing[] = $c;
            }
        }

        $coverage = count($concepts) > 0 ? (count($matched) / count($concepts)) : 0.6;
        $minWords = $marks === 2 ? 15 : ($marks === 5 ? 45 : 90);
        $wordCount = str_word_count($studentAns);
        $lengthFactor = min(1.0, $wordCount / $minWords);
        $estScore = round($marks * (0.7 * $coverage + 0.3 * $lengthFactor), 1);

        $feedback = "Word count: {$wordCount} (recommended ~{$minWords}+ words for {$marks} marks). ";
        $feedback .= count($missing) > 0
            ? 'Include missing key concepts: ' . implode(', ', $missing) . '.'
            : 'All core rubric concepts were covered clearly.';

        // Enhance feedback with Gemini if configured
        $aiNote = study_gemini_call(
            "Evaluate this {$marks}-mark university student answer strictly as a practice estimate.\n"
            . "Question: {$question}\n"
            . ($refAnswer !== '' ? "Model Answer: {$refAnswer}\n" : '')
            . "Student Answer: {$studentAns}\n"
            . "Provide 3 crisp bullet points: (1) Strengths (2) Missing Points (3) How to score full {$marks}/{$marks}."
        );
        if ($aiNote) {
            $feedback .= "\n\nAI Suggestions:\n" . $aiNote;
        }

        db()->prepare("
            INSERT INTO answer_evaluations (user_id, model_answer_id, subject, marks, question, student_answer, estimated_score, matched_concepts, missing_concepts, feedback)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ")->execute([
            $uid,
            $modelId ?: null,
            $subject,
            $marks,
            $question,
            $studentAns,
            $estScore,
            implode(', ', $matched),
            implode(', ', $missing),
            $feedback,
        ]);
        record_study_activity($uid, 'answer_eval', $subject, 5);
        $evalResult = [
            'marks' => $marks,
            'score' => $estScore,
            'matched' => $matched,
            'missing' => $missing,
            'feedback' => $feedback,
            'ref' => $refAnswer,
        ];
    }
}

$pastEvalsStmt = db()->prepare("SELECT * FROM answer_evaluations WHERE user_id = ? ORDER BY created_at DESC LIMIT 10");
$pastEvalsStmt->execute([$uid]);
$pastEvals = $pastEvalsStmt->fetchAll();
?>
<div class="panel">
    <h2>⚖️ Answer Evaluation System</h2>
    <div class="notice" style="margin-bottom:14px">
        <b>Practice Estimate Only:</b> Evaluation compares your answer against verified model answers/rubrics and AI guidance. It is an <b>estimated practice check, not official examination marks</b>.
    </div>

    <div class="split">
        <form method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="hub_action" value="evaluate_answer">

            <label>Select Verified Model Question (or enter custom below)</label>
            <select name="model_id" id="ae-model-id">
                <option value="0">-- Custom Question --</option>
                <?php foreach ($models as $m): ?>
                    <option value="<?= (int)$m['id'] ?>"
                            data-sub="<?= e($m['subject']) ?>"
                            data-marks="<?= (int)$m['marks'] ?>"
                            data-q="<?= e($m['question']) ?>">
                        [<?= (int)$m['marks'] ?>M] <?= e($m['subject']) ?> — <?= e(substr($m['question'], 0, 70)) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <div class="split">
                <div>
                    <label>Subject</label>
                    <input id="ae-subject" name="subject" value="<?= e($ctxSubject ?: 'Database Management Systems') ?>" required>
                </div>
                <div>
                    <label>Answer Format</label>
                    <select id="ae-marks" name="marks">
                        <option value="2">2-Mark Answer</option>
                        <option value="5" selected>5-Mark Answer</option>
                        <option value="10">10-Mark Answer</option>
                    </select>
                </div>
            </div>

            <label>Question</label>
            <input id="ae-question" name="question" placeholder="Enter exam question..." required>

            <label>Your Answer</label>
            <textarea name="student_answer" style="min-height:150px" placeholder="Write your 2-mark, 5-mark, or 10-mark answer here..."></textarea>

            <label>Or Upload Answer Text File (.txt, optional)</label>
            <input type="file" name="answer_file" accept=".txt">

            <button type="submit">Evaluate Answer</button>
        </form>

        <div>
            <?php if ($evalResult): ?>
                <div class="comment-item answer-helpful">
                    <h3 style="margin-top:0">Estimated Practice Score: <?= $evalResult['score'] ?> / <?= (int)$evalResult['marks'] ?></h3>
                    <p class="small"><b>Matched Concepts:</b> <?= e(implode(', ', $evalResult['matched']) ?: 'None matched') ?></p>
                    <p class="small"><b>Missing Concepts:</b> <?= e(implode(', ', $evalResult['missing']) ?: 'None') ?></p>
                    <pre class="tool-result"><?= e($evalResult['feedback']) ?></pre>
                    <?php if ($evalResult['ref'] !== ''): ?>
                        <details style="margin-top:8px">
                            <summary class="small" style="cursor:pointer"><b>View Verified Model Answer</b></summary>
                            <p class="small" style="margin-top:6px"><?= e($evalResult['ref']) ?></p>
                        </details>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="panel" style="background:#f8fafc">
                    <p class="muted">Select a teacher-verified question (or type your own), write your answer, and click <b>Evaluate Answer</b> to see missing key concepts and improvement tips.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($pastEvals): ?>
    <div class="panel">
        <h3>Recent Answer Evaluations</h3>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Subject</th><th>Question</th><th>Estimated</th><th>Date</th></tr></thead>
                <tbody>
                    <?php foreach ($pastEvals as $pe): ?>
                        <tr>
                            <td class="small"><b><?= e($pe['subject']) ?></b></td>
                            <td class="small"><?= e($pe['question']) ?></td>
                            <td><span class="tag"><?= e($pe['estimated_score']) ?> / <?= (int)$pe['marks'] ?></span></td>
                            <td class="small muted"><?= e(date('d M Y', strtotime($pe['created_at']))) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<script>
document.getElementById('ae-model-id')?.addEventListener('change', function () {
    const opt = this.options[this.selectedIndex];
    if (this.value === '0') return;
    document.getElementById('ae-subject').value = opt.dataset.sub || '';
    document.getElementById('ae-marks').value = opt.dataset.marks || '5';
    document.getElementById('ae-question').value = opt.dataset.q || '';
});
</script>
