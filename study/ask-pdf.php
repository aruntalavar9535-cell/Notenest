<?php
$notesList = db()->query("SELECT id, title, subject, file_type FROM notes WHERE status = 'approved' ORDER BY created_at DESC LIMIT 100")->fetchAll();
$preNote = (int)($_GET['note_id'] ?? ($notesList[0]['id'] ?? 0));
?>
<div class="split">
    <div class="panel">
        <h2>📄 Ask Your PDF &amp; Notes</h2>
        <p class="muted small">Ask questions grounded in your uploaded PDF/DOCX/PPTX/TXT notes in English or Kannada. For scanned PDFs, scan specific page numbers to cite source pages.</p>

        <label for="pdf-note-id">Select Study Note / PDF</label>
        <select id="pdf-note-id">
            <?php foreach ($notesList as $n): ?>
                <option value="<?= (int)$n['id'] ?>" data-type="<?= e($n['file_type']) ?>" <?= $preNote === (int)$n['id'] ? 'selected' : '' ?>>
                    <?= e($n['title']) ?> (<?= e($n['subject']) ?> · <?= e($n['file_type']) ?>)
                </option>
            <?php endforeach; ?>
        </select>

        <div class="split">
            <div>
                <label for="pdf-lang">Response Language</label>
                <select id="pdf-lang">
                    <option value="en" <?= current_lang() === 'en' ? 'selected' : '' ?>>English</option>
                    <option value="kn" <?= current_lang() === 'kn' ? 'selected' : '' ?>>ಕನ್ನಡ (Kannada)</option>
                </select>
            </div>
            <div>
                <label for="pdf-mode">Answer Type</label>
                <select id="pdf-mode">
                    <option value="qa">Answer Question</option>
                    <option value="points">Point-Wise Easy Notes</option>
                    <option value="explain">Simple Explanation</option>
                    <option value="summary">Summarize</option>
                </select>
            </div>
        </div>

        <label for="pdf-q">Your Question</label>
        <textarea id="pdf-q" style="min-height:80px" placeholder="Ask anything from the selected PDF..."></textarea>

        <div class="scan-box">
            <div class="split">
                <div><label class="small">Source Page From (for PDF)</label><input id="pdf-pstart" type="number" min="1" value="1"></div>
                <div><label class="small">Source Page To (max 3)</label><input id="pdf-pend" type="number" min="1" value="2"></div>
            </div>
            <button type="button" class="mini-btn secondary" id="pdf-scan-ask-btn">🔍 Scan Pages &amp; Ask</button>
            <span id="pdf-scan-status" class="small muted" style="margin-left:8px"></span>
        </div>

        <p style="margin-top:12px">
            <button type="button" class="btn" id="pdf-ask-btn">Ask Selected Note</button>
            <a class="btn secondary" href="ai-assistant.php">Open Full AI Scanner ↗</a>
        </p>
    </div>

    <div class="panel">
        <div class="section-head" style="margin-top:0">
            <h2>Answer &amp; Source Reference</h2>
            <span class="tag" id="pdf-source-tag">Ready</span>
        </div>
        <pre id="pdf-answer" class="tool-result" style="min-height:330px">Select a PDF note and ask a question.</pre>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
<script>
(() => {
    if (window.pdfjsLib) {
        window.pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
    }
    const noteEl = document.getElementById('pdf-note-id');
    const langEl = document.getElementById('pdf-lang');
    const modeEl = document.getElementById('pdf-mode');
    const qEl = document.getElementById('pdf-q');
    const ansEl = document.getElementById('pdf-answer');
    const tagEl = document.getElementById('pdf-source-tag');
    const scanBtn = document.getElementById('pdf-scan-ask-btn');
    const askBtn = document.getElementById('pdf-ask-btn');
    const pStart = document.getElementById('pdf-pstart');
    const pEnd = document.getElementById('pdf-pend');
    const scanStatus = document.getElementById('pdf-scan-status');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    async function ask(scanned = [], pageLabel = '') {
        const noteId = Number(noteEl?.value || 0);
        if (!noteId) return;
        tagEl.textContent = 'Analyzing...';
        ansEl.textContent = 'Reading note and preparing answer...';
        const r = await fetch('ai-api.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                csrf,
                note_id: noteId,
                mode: modeEl.value,
                lang: langEl.value,
                question: qEl.value.trim(),
                scanned_images: scanned
            })
        });
        const d = await r.json();
        if (d.ok) {
            ansEl.textContent = (pageLabel ? `[Source Pages: ${pageLabel}]\n\n` : '') + d.answer;
            tagEl.textContent = d.engine === 'gemini' ? 'Gemini AI' : 'Note Analyzer';
        } else {
            ansEl.textContent = d.error || 'Error';
            tagEl.textContent = 'Error';
        }
    }

    askBtn?.addEventListener('click', () => ask());
    scanBtn?.addEventListener('click', async () => {
        const noteId = Number(noteEl?.value || 0);
        if (!noteId || !window.pdfjsLib) return;
        scanBtn.disabled = true;
        try {
            scanStatus.textContent = 'Loading PDF...';
            const pdf = await window.pdfjsLib.getDocument({ url: `download.php?id=${noteId}&inline=1`, withCredentials: true }).promise;
            const s = Math.max(1, Math.min(pdf.numPages, parseInt(pStart.value || '1', 10)));
            const e = Math.min(s + 2, Math.max(s, Math.min(pdf.numPages, parseInt(pEnd.value || String(s), 10))));
            const imgs = [];
            for (let p = s; p <= e; p++) {
                scanStatus.textContent = `Scanning page ${p}...`;
                const pg = await pdf.getPage(p);
                const vp = pg.getViewport({ scale: 1.4 });
                const cv = document.createElement('canvas');
                cv.width = vp.width; cv.height = vp.height;
                await pg.render({ canvasContext: cv.getContext('2d'), viewport: vp }).promise;
                imgs.push({ mime_type: 'image/jpeg', data: cv.toDataURL('image/jpeg', 0.8).split(',')[1] });
            }
            scanStatus.textContent = `Scanned pages ${s}-${e}`;
            await ask(imgs, `${s}-${e} of ${pdf.numPages}`);
        } catch (err) {
            scanStatus.textContent = err.message || 'Scan failed (ensure note is a PDF).';
        } finally {
            scanBtn.disabled = false;
        }
    });
})();
</script>
