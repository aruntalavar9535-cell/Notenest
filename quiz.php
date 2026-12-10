<?php
require_once 'config.php';
require_login();

$pageTitle = 'Automatic Quiz Generator';
$uid = current_user_id();
$selectedNoteId = (int)($_GET['note_id'] ?? 0);
$subjectFilter = trim((string)($_GET['subject'] ?? ''));

$notesSql = "SELECT id, title, subject, semester, file_type FROM notes WHERE status = 'approved'";
$args = [];
if ($subjectFilter !== '') {
    $notesSql .= " AND subject LIKE ?";
    $args[] = "%$subjectFilter%";
}
$notesSql .= " ORDER BY created_at DESC LIMIT 100";
$ns = db()->prepare($notesSql);
$ns->execute($args);
$notes = $ns->fetchAll();

if ($selectedNoteId === 0 && $notes) {
    $selectedNoteId = (int)$notes[0]['id'];
}

$historyStmt = db()->prepare("
    SELECT qa.*, n.title AS note_title
    FROM quiz_attempts qa
    LEFT JOIN notes n ON n.id = qa.note_id
    WHERE qa.user_id = ?
    ORDER BY qa.created_at DESC
    LIMIT 20
");
$historyStmt->execute([$uid]);
$history = $historyStmt->fetchAll();

$subjectPerf = db()->prepare("
    SELECT subject, COUNT(*) AS attempts, SUM(score) AS total_score, SUM(total_questions) AS total_q
    FROM quiz_attempts
    WHERE user_id = ?
    GROUP BY subject
    ORDER BY attempts DESC
");
$subjectPerf->execute([$uid]);
$perfRows = $subjectPerf->fetchAll();

require 'header.php';
?>
<h1>📝 Automatic Quiz Generator</h1>
<p class="muted">Generate 4-option MCQ quizzes from uploaded notes, test your knowledge, and track subject-wise performance.</p>

<div class="panel">
    <div class="filter-grid">
        <div>
            <label for="quiz-note-id">Select Note for Quiz</label>
            <select id="quiz-note-id">
                <?php foreach ($notes as $n): ?>
                    <option value="<?= (int)$n['id'] ?>" <?= $selectedNoteId === (int)$n['id'] ? 'selected' : '' ?>>
                        <?= e($n['title']) ?> (<?= e($n['subject']) ?> · Sem <?= (int)$n['semester'] ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="quiz-count">Number of Questions</label>
            <select id="quiz-count">
                <option value="5">5 Questions</option>
                <option value="10">10 Questions</option>
            </select>
        </div>
        <div class="filter-actions">
            <button type="button" class="btn" id="gen-quiz-btn">⚡ Generate Quiz</button>
        </div>
    </div>
</div>

<div id="quiz-container" class="panel hidden">
    <div class="section-head" style="margin-top:0">
        <h2 id="quiz-heading">Quiz</h2>
        <span class="tag" id="quiz-engine-tag">Generated</span>
    </div>
    <form id="quiz-form"></form>
    <p style="margin-top:16px">
        <button type="button" class="btn" id="submit-quiz-btn">Submit Answers</button>
    </p>
</div>

<div id="quiz-results" class="panel hidden"></div>

<?php if ($perfRows): ?>
    <div class="panel">
        <h2>Subject-Wise Performance</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Subject</th><th>Quizzes Taken</th><th>Total Score</th><th>Accuracy</th></tr></thead>
                <tbody>
                    <?php foreach ($perfRows as $pr): ?>
                        <?php $acc = (int)$pr['total_q'] > 0 ? round(((int)$pr['total_score'] / (int)$pr['total_q']) * 100, 1) : 0; ?>
                        <tr>
                            <td><b><?= e($pr['subject']) ?></b></td>
                            <td><?= (int)$pr['attempts'] ?></td>
                            <td><?= (int)$pr['total_score'] ?> / <?= (int)$pr['total_q'] ?></td>
                            <td><span class="tag"><?= $acc ?>%</span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<div class="panel">
    <h2>Recent Quiz History</h2>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Subject</th><th>Note</th><th>Score</th><th>Percentage</th><th>Date</th></tr></thead>
            <tbody>
                <?php foreach ($history as $h): ?>
                    <?php $pct = (int)$h['total_questions'] > 0 ? round(((int)$h['score'] / (int)$h['total_questions']) * 100) : 0; ?>
                    <tr>
                        <td><b><?= e($h['subject']) ?></b></td>
                        <td><?= e($h['note_title'] ?: 'General') ?></td>
                        <td><?= (int)$h['score'] ?> / <?= (int)$h['total_questions'] ?></td>
                        <td><span class="tag"><?= $pct ?>%</span></td>
                        <td class="muted small"><?= e(date('d M Y, h:i A', strtotime($h['created_at']))) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$history): ?>
                    <tr><td colspan="5">No quizzes attempted yet. Generate one above!</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
(() => {
    const noteEl = document.getElementById('quiz-note-id');
    const countEl = document.getElementById('quiz-count');
    const genBtn = document.getElementById('gen-quiz-btn');
    const box = document.getElementById('quiz-container');
    const heading = document.getElementById('quiz-heading');
    const engineTag = document.getElementById('quiz-engine-tag');
    const form = document.getElementById('quiz-form');
    const submitBtn = document.getElementById('submit-quiz-btn');
    const resBox = document.getElementById('quiz-results');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    let currentCount = 0;

    function esc(s) {
        return String(s || '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    }

    genBtn?.addEventListener('click', async () => {
        const noteId = Number(noteEl?.value || 0);
        if (!noteId) {
            alert('Please upload a note first.');
            return;
        }
        genBtn.disabled = true;
        genBtn.textContent = 'Generating...';
        resBox.classList.add('hidden');

        try {
            const r = await fetch('quiz-api.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'generate',
                    csrf,
                    note_id: noteId,
                    count: Number(countEl.value)
                })
            });
            const data = await r.json();
            if (!data.ok) {
                alert(data.error || 'Could not generate quiz.');
                return;
            }
            currentCount = data.questions.length;
            heading.textContent = `Quiz: ${data.title} (${data.subject})`;
            engineTag.textContent = data.engine === 'gemini' ? 'Gemini AI' : 'Smart Note Quiz';
            form.innerHTML = data.questions.map((q, qi) => `
                <div class="quiz-q">
                    <p><b>Q${qi + 1}. ${esc(q.question)}</b></p>
                    ${q.options.map((opt, oi) => `
                        <label class="quiz-opt">
                            <input type="radio" name="q_${qi}" value="${oi}">
                            <span>${esc(opt)}</span>
                        </label>
                    `).join('')}
                </div>
            `).join('');
            box.classList.remove('hidden');
            box.scrollIntoView({ behavior: 'smooth' });
        } catch (err) {
            alert('Failed to contact quiz generator.');
        } finally {
            genBtn.disabled = false;
            genBtn.textContent = '⚡ Generate Quiz';
        }
    });

    submitBtn?.addEventListener('click', async () => {
        const answers = {};
        for (let i = 0; i < currentCount; i++) {
            const sel = form.querySelector(`input[name="q_${i}"]:checked`);
            answers[i] = sel ? Number(sel.value) : -1;
        }
        submitBtn.disabled = true;
        try {
            const r = await fetch('quiz-api.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'submit', csrf, answers })
            });
            const data = await r.json();
            if (!data.ok) {
                alert(data.error || 'Could not grade quiz.');
                return;
            }
            const pct = data.total > 0 ? Math.round((data.score / data.total) * 100) : 0;
            resBox.innerHTML = `
                <h2>Your Score: ${data.score} / ${data.total} (${pct}%)</h2>
                ${data.results.map((item, i) => `
                    <div class="quiz-result-item ${item.is_correct ? 'correct' : 'wrong'}">
                        <p><b>Q${i + 1}. ${esc(item.question)}</b> — ${item.is_correct ? '✅ Correct' : '❌ Incorrect'}</p>
                        <p class="small">
                            Your answer: <b>${item.chosen_index >= 0 ? esc(item.options[item.chosen_index]) : 'Not answered'}</b><br>
                            Correct answer: <b>${esc(item.options[item.correct_index])}</b>
                        </p>
                        ${item.explanation ? `<p class="small muted">${esc(item.explanation)}</p>` : ''}
                    </div>
                `).join('')}
                <p><a class="btn secondary" href="quiz.php">Refresh Quiz History</a></p>
            `;
            resBox.classList.remove('hidden');
            resBox.scrollIntoView({ behavior: 'smooth' });
        } finally {
            submitBtn.disabled = false;
        }
    });
})();
</script>

<?php require 'footer.php'; ?>
