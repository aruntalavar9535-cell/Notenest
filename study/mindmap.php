<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['hub_action'] ?? '') === 'delete_mindmap') {
    verify_csrf();
    db()->prepare("DELETE FROM study_mindmaps WHERE id = ? AND user_id = ?")->execute([(int)($_POST['id'] ?? 0), $uid]);
    flash('Mind map deleted.');
    header('Location: study-hub.php?tab=mindmap');
    exit;
}

$notesList = db()->query("SELECT id, title, subject FROM notes WHERE status = 'approved' ORDER BY created_at DESC LIMIT 50")->fetchAll();
$savedMapsStmt = db()->prepare("SELECT * FROM study_mindmaps WHERE user_id = ? ORDER BY created_at DESC LIMIT 15");
$savedMapsStmt->execute([$uid]);
$savedMaps = $savedMapsStmt->fetchAll();
?>
<div class="split">
    <div class="panel" style="align-self:start">
        <h2>🕸️ Mind Map Generator</h2>
        <p class="muted small">Convert notes or chapters into main topics, subtopics, and visual flowcharts.</p>

        <label>Select Uploaded Note (optional)</label>
        <select id="mm-note-id">
            <option value="0">-- Use custom text below --</option>
            <?php foreach ($notesList as $n): ?>
                <option value="<?= (int)$n['id'] ?>"><?= e($n['title']) ?> (<?= e($n['subject']) ?>)</option>
            <?php endforeach; ?>
        </select>

        <label>Mind Map Title</label>
        <input id="mm-title" placeholder="e.g. Normalization &amp; Keys">

        <label>Subject</label>
        <input id="mm-subject" value="<?= e($ctxSubject ?: 'General') ?>">

        <label>Chapter Notes / Topics (optional if note selected)</label>
        <textarea id="mm-text" placeholder="Paste chapter text or topic outline..."></textarea>

        <button type="button" class="btn" id="mm-gen-btn">🕸️ Generate &amp; Save Mind Map</button>
    </div>

    <div class="panel">
        <h2>Generated Mind Map Diagram</h2>
        <div id="mm-render" class="mermaid-box">
            <p class="muted">Click "Generate &amp; Save Mind Map" to build a flowchart.</p>
        </div>
        <details style="margin-top:10px">
            <summary class="small muted" style="cursor:pointer">View Flowchart Code</summary>
            <pre id="mm-code" class="tool-result"></pre>
        </details>
    </div>
</div>

<div class="panel">
    <h2>Saved Mind Maps (<?= count($savedMaps) ?>)</h2>
    <div class="grid">
        <?php foreach ($savedMaps as $sm): ?>
            <article class="card">
                <span class="tag"><?= e($sm['subject']) ?></span>
                <h3><?= e($sm['title']) ?></h3>
                <div class="mermaid"><?= e($sm['mermaid_code']) ?></div>
                <form method="post" style="margin-top:8px">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="hub_action" value="delete_mindmap">
                    <input type="hidden" name="id" value="<?= (int)$sm['id'] ?>">
                    <button type="submit" class="mini-btn danger">Delete</button>
                </form>
            </article>
        <?php endforeach; ?>
        <?php if (!$savedMaps): ?><p class="muted">No mind maps saved yet.</p><?php endif; ?>
    </div>
</div>

<script type="module">
import mermaid from 'https://cdn.jsdelivr.net/npm/mermaid@10/dist/mermaid.esm.min.mjs';
mermaid.initialize({ startOnLoad: true, theme: document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'default' });
window._mermaid = mermaid;
</script>
<script>
(() => {
    const genBtn = document.getElementById('mm-gen-btn');
    const renderBox = document.getElementById('mm-render');
    const codeBox = document.getElementById('mm-code');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    genBtn?.addEventListener('click', async () => {
        genBtn.disabled = true;
        genBtn.textContent = 'Generating...';
        try {
            const r = await fetch('study-hub-api.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'generate_mindmap',
                    csrf,
                    note_id: Number(document.getElementById('mm-note-id').value || 0),
                    title: document.getElementById('mm-title').value.trim(),
                    subject: document.getElementById('mm-subject').value.trim(),
                    text: document.getElementById('mm-text').value.trim()
                })
            });
            const d = await r.json();
            if (!d.ok) {
                alert(d.error || 'Failed');
                return;
            }
            codeBox.textContent = d.mermaid;
            renderBox.innerHTML = `<div class="mermaid">${d.mermaid.replace(/</g, '&lt;')}</div>`;
            if (window._mermaid) {
                await window._mermaid.run({ nodes: renderBox.querySelectorAll('.mermaid') });
            }
        } finally {
            genBtn.disabled = false;
            genBtn.textContent = '🕸️ Generate & Save Mind Map';
        }
    });
})();
</script>
