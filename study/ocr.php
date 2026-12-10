<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['hub_action'] ?? '') === 'delete_ocr') {
    verify_csrf();
    db()->prepare("DELETE FROM digitized_notes WHERE id = ? AND user_id = ?")->execute([(int)($_POST['id'] ?? 0), $uid]);
    flash('Digitized note deleted.');
    header('Location: study-hub.php?tab=ocr');
    exit;
}

$searchOcr = trim((string)($_GET['ocr_q'] ?? ''));
$sql = "SELECT * FROM digitized_notes WHERE user_id = ?";
$args = [$uid];
if ($searchOcr !== '') {
    $sql .= " AND (title LIKE ? OR subject LIKE ? OR extracted_text LIKE ?)";
    $args = array_merge($args, ["%$searchOcr%", "%$searchOcr%", "%$searchOcr%"]);
}
$sql .= " ORDER BY created_at DESC LIMIT 20";
$stmt = db()->prepare($sql);
$stmt->execute($args);
$digitized = $stmt->fetchAll();
?>
<div class="split">
    <div class="panel">
        <h2>✍️ Handwritten Notes to Digital Text (OCR)</h2>
        <p class="muted small">Upload an image of handwritten notes, extract text in English or Kannada, edit cleanly, and save to your searchable digital library.</p>

        <label>Handwritten Note Image (JPG, PNG, WEBP)</label>
        <input type="file" id="ocr-file" accept=".jpg,.jpeg,.png,.webp,image/*">

        <div class="split">
            <div>
                <label>OCR Language</label>
                <select id="ocr-lang">
                    <option value="eng">English</option>
                    <option value="kan">Kannada (ಕನ್ನಡ)</option>
                </select>
            </div>
            <div>
                <label>Subject</label>
                <input id="ocr-subject" value="<?= e($ctxSubject ?: 'General') ?>">
            </div>
        </div>

        <div class="action-bar" style="margin-top:0">
            <button type="button" class="btn" id="ocr-browser-btn">🔍 Extract Text (Browser OCR)</button>
            <button type="button" class="btn secondary" id="ocr-ai-btn">🤖 Smart AI OCR</button>
        </div>
        <p id="ocr-status" class="small muted"></p>
        <img id="ocr-preview" class="preview-image hidden" style="max-height:240px;margin-top:8px" alt="Note preview">
    </div>

    <div class="panel">
        <h2>Edit &amp; Save Extracted Text</h2>
        <label>Note Title</label>
        <input id="ocr-title" placeholder="e.g. TOC Unit 2 Handwritten Notes">
        <label>Editable Digital Text</label>
        <textarea id="ocr-text" style="min-height:220px" placeholder="Extracted text will appear here for editing..."></textarea>
        <div class="action-bar" style="margin-top:0">
            <button type="button" class="btn" id="ocr-save-btn">💾 Save Digitized Note</button>
            <button type="button" class="btn secondary" id="ocr-copy-btn">📋 Copy</button>
        </div>
    </div>
</div>

<div class="panel">
    <div class="section-head" style="margin-top:0">
        <h2>Saved Digitized Notes (<?= count($digitized) ?>)</h2>
        <form method="get" class="inline-form" style="display:flex;gap:6px">
            <input type="hidden" name="tab" value="ocr">
            <input name="ocr_q" value="<?= e($searchOcr) ?>" placeholder="Search saved text..." style="margin:0;padding:6px 10px">
            <button type="submit" class="mini-btn">Search</button>
        </form>
    </div>

    <?php foreach ($digitized as $dn): ?>
        <div class="comment-item" style="margin-bottom:10px">
            <div class="comment-head">
                <div><b><?= e($dn['title']) ?></b> <span class="tag"><?= e($dn['subject']) ?></span> <span class="tag"><?= e(strtoupper($dn['language'])) ?></span></div>
                <form method="post" class="inline-form">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="hub_action" value="delete_ocr">
                    <input type="hidden" name="id" value="<?= (int)$dn['id'] ?>">
                    <button type="submit" class="mini-btn danger">Delete</button>
                </form>
            </div>
            <pre class="tool-result" style="margin:6px 0 0;max-height:180px;overflow:auto"><?= e($dn['extracted_text']) ?></pre>
        </div>
    <?php endforeach; ?>
    <?php if (!$digitized): ?><p class="muted">No digitized handwritten notes saved yet.</p><?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/tesseract.js@5/dist/tesseract.min.js"></script>
<script>
(() => {
    const fileEl = document.getElementById('ocr-file');
    const langEl = document.getElementById('ocr-lang');
    const statusEl = document.getElementById('ocr-status');
    const previewEl = document.getElementById('ocr-preview');
    const textEl = document.getElementById('ocr-text');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    fileEl?.addEventListener('change', () => {
        const f = fileEl.files?.[0];
        if (!f) return;
        previewEl.src = URL.createObjectURL(f);
        previewEl.classList.remove('hidden');
    });

    document.getElementById('ocr-browser-btn')?.addEventListener('click', async () => {
        const f = fileEl.files?.[0];
        if (!f) { alert('Choose an image first.'); return; }
        if (!window.Tesseract) { alert('Tesseract OCR library did not load.'); return; }
        statusEl.textContent = 'Running OCR in browser...';
        try {
            const res = await window.Tesseract.recognize(f, langEl.value, {
                logger: m => {
                    if (m.status) statusEl.textContent = `${m.status} (${Math.round((m.progress || 0) * 100)}%)`;
                }
            });
            textEl.value = (res.data.text || '').trim();
            statusEl.textContent = 'OCR complete! Review/edit the text on the right and click Save.';
        } catch (err) {
            statusEl.textContent = 'OCR error: ' + err.message;
        }
    });

    document.getElementById('ocr-ai-btn')?.addEventListener('click', async () => {
        const f = fileEl.files?.[0];
        if (!f) { alert('Choose an image first.'); return; }
        statusEl.textContent = 'Sending to Gemini AI OCR...';
        const reader = new FileReader();
        reader.onload = async () => {
            const b64 = String(reader.result).split(',')[1];
            const r = await fetch('study-hub-api.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'ocr_gemini',
                    csrf,
                    language: langEl.value,
                    image: { mime_type: f.type || 'image/jpeg', data: b64 }
                })
            });
            const d = await r.json();
            if (d.ok) {
                textEl.value = d.text;
                statusEl.textContent = 'AI OCR complete!';
            } else {
                statusEl.textContent = d.error || 'AI OCR failed.';
            }
        };
        reader.readAsDataURL(f);
    });

    document.getElementById('ocr-save-btn')?.addEventListener('click', async () => {
        const r = await fetch('study-hub-api.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'save_ocr',
                csrf,
                title: document.getElementById('ocr-title').value.trim(),
                subject: document.getElementById('ocr-subject').value.trim(),
                language: langEl.value,
                text: textEl.value.trim()
            })
        });
        const d = await r.json();
        if (d.ok) location.reload();
        else alert(d.error || 'Save failed');
    });

    document.getElementById('ocr-copy-btn')?.addEventListener('click', () => {
        navigator.clipboard.writeText(textEl.value || '');
    });
})();
</script>
