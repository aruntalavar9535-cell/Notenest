<?php
$cardsStmt = db()->prepare("SELECT id, subject, front, back, status FROM study_flashcards WHERE user_id = ? ORDER BY id DESC LIMIT 100");
$cardsStmt->execute([$uid]);
$userCards = $cardsStmt->fetchAll();

$quizRows = db()->query("SELECT id, title, subject, file_type, stored_name, description FROM notes WHERE status = 'approved' ORDER BY created_at DESC LIMIT 20")->fetchAll();
$sampleDeckQuiz = [];
foreach ($quizRows as $qr) {
    $sampleDeckQuiz[] = [
        'question' => "Which subject does \"{$qr['title']}\" cover?",
        'options' => [$qr['subject'], 'Civil Mechanics', 'Thermodynamics', 'Organic Chemistry'],
        'correct' => 0,
    ];
}
?>
<div class="panel">
    <div class="section-head" style="margin-top:0">
        <div>
            <h2>📥 Smart Offline Study Mode</h2>
            <p class="muted small">Save flashcards, practice quizzes, and study notes to IndexedDB &amp; Cache Storage for offline revision. Only explicitly saved materials are available offline.</p>
        </div>
        <a class="btn" href="offline-notes.php">Open My Offline Notes ↗</a>
    </div>

    <div class="action-bar">
        <button type="button" class="btn" id="cache-flashcards-btn">💾 Save My Flashcards Offline (<?= count($userCards) ?>)</button>
        <button type="button" class="btn secondary" id="cache-quiz-btn">💾 Save Practice Quiz Offline (<?= count($sampleDeckQuiz) ?> Qs)</button>
        <button type="button" class="btn secondary" id="offline-practice-quiz-btn">▶ Practice Saved Offline Quiz</button>
    </div>
    <p id="offline-hub-status" class="small muted"></p>
</div>

<div id="offline-quiz-stage" class="panel hidden"></div>
<div id="offline-flashcards-stage" class="panel hidden"></div>

<script id="offline-cards-payload" type="application/json"><?= json_encode($userCards, JSON_UNESCAPED_UNICODE) ?></script>
<script id="offline-quiz-payload" type="application/json"><?= json_encode($sampleDeckQuiz, JSON_UNESCAPED_UNICODE) ?></script>
<script>
(() => {
    const cardsData = JSON.parse(document.getElementById('offline-cards-payload').textContent || '[]');
    const quizData = JSON.parse(document.getElementById('offline-quiz-payload').textContent || '[]');
    const statusEl = document.getElementById('offline-hub-status');
    const quizStage = document.getElementById('offline-quiz-stage');
    const fcStage = document.getElementById('offline-flashcards-stage');

    document.getElementById('cache-flashcards-btn')?.addEventListener('click', () => {
        localStorage.setItem('notenest_offline_flashcards', JSON.stringify(cardsData));
        statusEl.textContent = `Saved ${cardsData.length} flashcard(s) to offline storage.`;
        renderOfflineCards();
    });

    document.getElementById('cache-quiz-btn')?.addEventListener('click', () => {
        localStorage.setItem('notenest_offline_quiz', JSON.stringify(quizData));
        statusEl.textContent = `Saved ${quizData.length} offline practice quiz question(s).`;
    });

    function renderOfflineCards() {
        const stored = JSON.parse(localStorage.getItem('notenest_offline_flashcards') || '[]');
        if (!stored.length) return;
        fcStage.classList.remove('hidden');
        fcStage.innerHTML = `<h3>Offline Flashcards (${stored.length})</h3>` + stored.slice(0, 8).map(c =>
            `<div class="comment-item" style="margin-bottom:8px"><b>${c.front}</b><div class="small muted">${c.back}</div></div>`
        ).join('');
    }

    document.getElementById('offline-practice-quiz-btn')?.addEventListener('click', () => {
        const stored = JSON.parse(localStorage.getItem('notenest_offline_quiz') || '[]');
        if (!stored.length) {
            alert('No offline quiz saved yet. Click "Save Practice Quiz Offline" while online.');
            return;
        }
        quizStage.classList.remove('hidden');
        quizStage.innerHTML = `<h3>Offline Practice Quiz (${stored.length} Qs)</h3>` + stored.map((q, i) => `
            <div class="quiz-q">
                <p><b>Q${i + 1}. ${q.question}</b></p>
                ${q.options.map((opt, oi) => `<label class="quiz-opt"><input type="radio" name="oq_${i}" value="${oi}"> <span>${opt}</span></label>`).join('')}
            </div>
        `).join('') + `<button type="button" class="btn" id="grade-oq-btn">Check Offline Score</button><p id="oq-score" class="small"></p>`;

        document.getElementById('grade-oq-btn')?.addEventListener('click', () => {
            let s = 0;
            stored.forEach((q, i) => {
                const c = quizStage.querySelector(`input[name="oq_${i}"]:checked`);
                if (c && Number(c.value) === Number(q.correct)) s++;
            });
            document.getElementById('oq-score').innerHTML = `<b>Score: ${s} / ${stored.length}</b>`;
        });
    });

    renderOfflineCards();
})();
</script>
