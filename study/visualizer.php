<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['hub_action'] ?? '') === 'delete_concept') {
    verify_csrf();
    db()->prepare("DELETE FROM study_concepts WHERE id = ? AND user_id = ?")->execute([(int)($_POST['id'] ?? 0), $uid]);
    flash('Saved concept deleted.');
    header('Location: study-hub.php?tab=visualizer');
    exit;
}

$conceptsStmt = db()->prepare("SELECT * FROM study_concepts WHERE user_id = ? ORDER BY created_at DESC LIMIT 15");
$conceptsStmt->execute([$uid]);
$savedConcepts = $conceptsStmt->fetchAll();
?>
<div class="split">
    <div class="panel" style="align-self:start">
        <h2>🔬 Concept Visualizer</h2>
        <p class="muted small">Break down difficult concepts step by step with diagrams and examples.</p>
        <label>Concept Name</label>
        <input id="cv-concept" placeholder="e.g. Two-Phase Locking, Deadlock, NFA to DFA">
        <label>Subject</label>
        <input id="cv-subject" value="<?= e($ctxSubject ?: 'Computer Science') ?>">
        <button type="button" class="btn" id="cv-gen-btn">🔬 Visualize &amp; Save Concept</button>
    </div>

    <div class="panel">
        <h2>Step-by-Step Explanation &amp; Diagram</h2>
        <div id="cv-diagram" class="mermaid-box"><p class="muted">Enter a concept on the left to generate a flowchart &amp; explanation.</p></div>
        <pre id="cv-explanation" class="tool-result" style="margin-top:12px"></pre>
    </div>
</div>

<div class="panel">
    <h2>Saved Concept Explanations (<?= count($savedConcepts) ?>)</h2>
    <?php foreach ($savedConcepts as $sc): ?>
        <div class="comment-item" style="margin-bottom:10px">
            <div class="comment-head">
                <div><b><?= e($sc['concept_name']) ?></b> <span class="tag"><?= e($sc['subject']) ?></span></div>
                <form method="post" class="inline-form">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="hub_action" value="delete_concept">
                    <input type="hidden" name="id" value="<?= (int)$sc['id'] ?>">
                    <button type="submit" class="mini-btn danger">Delete</button>
                </form>
            </div>
            <?php if (!empty($sc['diagram_code'])): ?>
                <div class="mermaid"><?= e($sc['diagram_code']) ?></div>
            <?php endif; ?>
            <pre class="tool-result" style="margin:6px 0 0"><?= e($sc['explanation']) ?></pre>
        </div>
    <?php endforeach; ?>
    <?php if (!$savedConcepts): ?><p class="muted">No saved concepts yet.</p><?php endif; ?>
</div>

<script type="module">
import mermaid from 'https://cdn.jsdelivr.net/npm/mermaid@10/dist/mermaid.esm.min.mjs';
mermaid.initialize({ startOnLoad: true, theme: document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'default' });
window._cvMermaid = mermaid;
</script>
<script>
(() => {
    const btn = document.getElementById('cv-gen-btn');
    const diagBox = document.getElementById('cv-diagram');
    const expBox = document.getElementById('cv-explanation');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    btn?.addEventListener('click', async () => {
        const concept = document.getElementById('cv-concept').value.trim();
        const subject = document.getElementById('cv-subject').value.trim();
        if (!concept) { alert('Enter a concept name.'); return; }
        btn.disabled = true;
        btn.textContent = 'Visualizing...';
        try {
            const r = await fetch('study-hub-api.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'generate_concept', csrf, concept, subject })
            });
            const d = await r.json();
            if (!d.ok) { alert(d.error || 'Error'); return; }
            expBox.textContent = d.explanation + (d.example ? `\n\nExample:\n${d.example}` : '');
            diagBox.innerHTML = `<div class="mermaid">${d.diagram.replace(/</g, '&lt;')}</div>`;
            if (window._cvMermaid) {
                await window._cvMermaid.run({ nodes: diagBox.querySelectorAll('.mermaid') });
            }
        } finally {
            btn.disabled = false;
            btn.textContent = '🔬 Visualize & Save Concept';
        }
    });
})();
</script>
