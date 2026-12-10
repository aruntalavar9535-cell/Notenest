<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['hub_action'] ?? '') === 'flashcards') {
    verify_csrf();
    $op = (string)($_POST['op'] ?? '');

    if ($op === 'add_card') {
        $sub = trim((string)($_POST['subject'] ?? $ctxSubject ?: 'General'));
        $front = trim((string)($_POST['front'] ?? ''));
        $back = trim((string)($_POST['back'] ?? ''));
        if ($front !== '' && $back !== '') {
            db()->prepare("INSERT INTO study_flashcards (user_id, subject, front, back) VALUES (?, ?, ?, ?)")
                ->execute([$uid, $sub, $front, $back]);
            flash('Flashcard added.');
        }
    } elseif ($op === 'gen_from_note') {
        $noteId = (int)($_POST['note_id'] ?? 0);
        $ns = db()->prepare("SELECT * FROM notes WHERE id = ?");
        $ns->execute([$noteId]);
        $note = $ns->fetch();
        if ($note) {
            $txt = extract_note_text($note, __DIR__ . '/../uploads/' . $note['stored_name'], 10000);
            $lines = preg_split('/(?<=[.!?])\s+|\R+/', $txt) ?: [];
            $added = 0;
            $ins = db()->prepare("INSERT INTO study_flashcards (user_id, note_id, subject, front, back) VALUES (?, ?, ?, ?, ?)");
            foreach ($lines as $ln) {
                $ln = trim((string)$ln);
                if (strlen($ln) < 35 || strlen($ln) > 220 || stripos($ln, 'Title:') === 0 || stripos($ln, 'Subject:') === 0) {
                    continue;
                }
                if (preg_match('/^([A-Za-z0-9 ()\/-]{3,45})\s+(?:is|are|refers to|means|:)\s+(.+)$/i', $ln, $m)) {
                    $ins->execute([$uid, $noteId, $note['subject'], 'What is ' . trim($m[1]) . '?', trim($m[2])]);
                } else {
                    $ins->execute([$uid, $noteId, $note['subject'], 'Key Concept from "' . $note['title'] . '"', $ln]);
                }
                $added++;
                if ($added >= 6) break;
            }
            if ($added === 0) {
                $ins->execute([$uid, $noteId, $note['subject'], 'Summarize ' . $note['title'], $note['description'] ?: ('Review ' . $note['subject'])]);
                $added = 1;
            }
            flash("Generated {$added} flashcard(s) from \"{$note['title']}\".");
        }
    } elseif ($op === 'delete_card') {
        db()->prepare("DELETE FROM study_flashcards WHERE id = ? AND user_id = ?")->execute([(int)($_POST['card_id'] ?? 0), $uid]);
        flash('Flashcard deleted.');
    }

    header('Location: study-hub.php?tab=flashcards');
    exit;
}

$notesList = db()->query("SELECT id, title, subject FROM notes WHERE status = 'approved' ORDER BY created_at DESC LIMIT 50")->fetchAll();
$cardsStmt = db()->prepare("SELECT * FROM study_flashcards WHERE user_id = ? ORDER BY next_review_at ASC, id DESC");
$cardsStmt->execute([$uid]);
$allCards = $cardsStmt->fetchAll();
$dueCards = array_values(array_filter($allCards, fn($c) => strtotime($c['next_review_at']) <= time()));
?>
<div class="split">
    <div class="panel">
        <h2>🃏 Smart Revision Flashcards</h2>
        <p class="muted small">Generate flashcards from uploaded notes and revise with spaced repetition (Known / Good / Difficult).</p>

        <form method="post" style="margin-bottom:14px">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="hub_action" value="flashcards">
            <input type="hidden" name="op" value="gen_from_note">
            <label>Auto-Generate from Uploaded Note</label>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <select name="note_id" style="flex:1;margin:0">
                    <?php foreach ($notesList as $n): ?>
                        <option value="<?= (int)$n['id'] ?>"><?= e($n['title']) ?> (<?= e($n['subject']) ?>)</option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn">Generate Cards</button>
            </div>
        </form>

        <hr>
        <h3>+ Add Custom Flashcard</h3>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="hub_action" value="flashcards">
            <input type="hidden" name="op" value="add_card">
            <label>Subject</label>
            <input name="subject" value="<?= e($ctxSubject ?: 'General') ?>" required>
            <label>Front (Question / Term)</label>
            <input name="front" placeholder="e.g. What is BCNF?" required>
            <label>Back (Answer)</label>
            <textarea name="back" style="min-height:80px" placeholder="Every determinant is a candidate key..." required></textarea>
            <button type="submit">Add Flashcard</button>
        </form>
    </div>

    <div class="panel">
        <div class="section-head" style="margin-top:0">
            <h2>Revision Session</h2>
            <span class="tag"><?= count($dueCards) ?> Due / <?= count($allCards) ?> Total</span>
        </div>

        <?php $sessionCards = $dueCards ?: $allCards; ?>
        <?php if (!$sessionCards): ?>
            <p class="muted">No flashcards yet. Generate from a note or add one on the left!</p>
        <?php else: ?>
            <div id="fc-stage" class="flashcard-stage">
                <div class="small muted" id="fc-counter"></div>
                <div class="flashcard-box" id="fc-box">
                    <div class="tag" id="fc-sub"></div>
                    <h3 id="fc-front" style="margin:12px 0"></h3>
                    <div id="fc-back" class="hidden" style="border-top:1px solid #cbd5e1;padding-top:12px;margin-top:12px"></div>
                </div>
                <div class="action-bar" style="justify-content:center">
                    <button type="button" class="btn secondary" id="fc-flip-btn">🔄 Flip Answer</button>
                    <button type="button" class="btn danger" data-rate="difficult">😓 Difficult (1d)</button>
                    <button type="button" class="btn" data-rate="good">👍 Good</button>
                    <button type="button" class="btn" style="background:#059669" data-rate="known">✓ Known</button>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="panel">
    <h2>All Flashcards (<?= count($allCards) ?>)</h2>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Subject</th><th>Question</th><th>Status</th><th>Next Review</th><th>Action</th></tr></thead>
            <tbody>
                <?php foreach ($allCards as $c): ?>
                    <tr>
                        <td class="small"><b><?= e($c['subject']) ?></b></td>
                        <td class="small"><?= e($c['front']) ?></td>
                        <td><span class="tag <?= $c['status'] === 'known' ? 'tag-verified' : ($c['status'] === 'difficult' ? 'tag-danger' : '') ?>"><?= e(ucfirst($c['status'])) ?></span></td>
                        <td class="small muted"><?= e(date('d M Y', strtotime($c['next_review_at']))) ?></td>
                        <td>
                            <form method="post" class="inline-form">
                                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="hub_action" value="flashcards">
                                <input type="hidden" name="op" value="delete_card">
                                <input type="hidden" name="card_id" value="<?= (int)$c['id'] ?>">
                                <button type="submit" class="mini-btn danger">Delete</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script id="fc-data" type="application/json"><?= json_encode($sessionCards, JSON_UNESCAPED_UNICODE) ?></script>
<script>
(() => {
    const dataEl = document.getElementById('fc-data');
    if (!dataEl) return;
    const cards = JSON.parse(dataEl.textContent || '[]');
    if (!cards.length) return;
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    let idx = 0;
    const counter = document.getElementById('fc-counter');
    const sub = document.getElementById('fc-sub');
    const front = document.getElementById('fc-front');
    const back = document.getElementById('fc-back');
    const flipBtn = document.getElementById('fc-flip-btn');

    function showCard() {
        const c = cards[idx];
        counter.textContent = `Card ${idx + 1} of ${cards.length} · Status: ${c.status}`;
        sub.textContent = c.subject;
        front.textContent = c.front;
        back.textContent = c.back;
        back.classList.add('hidden');
    }

    flipBtn?.addEventListener('click', () => back.classList.toggle('hidden'));

    document.querySelectorAll('[data-rate]').forEach(btn => {
        btn.addEventListener('click', async () => {
            const c = cards[idx];
            await fetch('study-hub-api.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'review_flashcard', csrf, card_id: c.id, quality: btn.dataset.rate })
            });
            idx = (idx + 1) % cards.length;
            showCard();
        });
    });

    showCard();
})();
</script>
