<?php
require_once 'config.php';
require_login();

$pageTitle = 'AI Notes Scanner & Assistant';
$selectedId = (int)($_GET['note_id'] ?? 0);
$defaultMode = (string)($_GET['mode'] ?? 'points');
if (!in_array($defaultMode, ['points', 'qa', 'summary', 'explain', '2mark', '5mark', '10mark'], true)) {
    $defaultMode = 'points';
}

$notes = db()->query("
    SELECT id, title, subject, semester, file_type
    FROM notes
    WHERE status = 'approved'
    ORDER BY created_at DESC
    LIMIT 100
")->fetchAll();

if ($selectedId === 0 && $notes) {
    $selectedId = (int)$notes[0]['id'];
}

require 'header.php';
?>
<h1>🤖 AI Notes Scanner &amp; Point-Wise Assistant</h1>
<p class="muted">Scan uploaded PDFs, handwritten photos, or notes and convert them into simple, easy-to-understand point-wise notes, summaries, or exam answers.</p>

<div class="split">
    <div class="panel">
        <label for="ai-note-id">Select Uploaded Note</label>
        <select id="ai-note-id">
            <option value="0">-- None (use camera / local scan or pasted text) --</option>
            <?php foreach ($notes as $n): ?>
                <option value="<?= (int)$n['id'] ?>"
                        data-type="<?= e($n['file_type']) ?>"
                        <?= $selectedId === (int)$n['id'] ? 'selected' : '' ?>>
                    <?= e($n['title']) ?> (<?= e($n['subject']) ?> · <?= e($n['file_type']) ?>)
                </option>
            <?php endforeach; ?>
        </select>

        <div class="split">
            <div>
                <label for="ai-mode">Output Style</label>
                <select id="ai-mode">
                    <option value="points" <?= $defaultMode === 'points' ? 'selected' : '' ?>>📌 Point-Wise Easy Notes</option>
                    <option value="explain" <?= $defaultMode === 'explain' ? 'selected' : '' ?>>Step-by-Step Easy Explanation</option>
                    <option value="summary" <?= $defaultMode === 'summary' ? 'selected' : '' ?>>Summarize Long Note</option>
                    <option value="qa" <?= $defaultMode === 'qa' ? 'selected' : '' ?>>Ask Question from Note</option>
                    <option value="2mark" <?= $defaultMode === '2mark' ? 'selected' : '' ?>>Generate 2-Mark Exam Answer</option>
                    <option value="5mark" <?= $defaultMode === '5mark' ? 'selected' : '' ?>>Generate 5-Mark Exam Answer</option>
                    <option value="10mark" <?= $defaultMode === '10mark' ? 'selected' : '' ?>>Generate 10-Mark Exam Answer</option>
                </select>
            </div>
            <div>
                <label for="ai-lang">Language</label>
                <select id="ai-lang">
                    <option value="en" <?= current_lang() === 'en' ? 'selected' : '' ?>>English</option>
                    <option value="kn" <?= current_lang() === 'kn' ? 'selected' : '' ?>>ಕನ್ನಡ (Kannada)</option>
                </select>
            </div>
        </div>

        <label for="ai-question">Your Question / Topic Focus (optional for Scan or Point-Wise Notes)</label>
        <textarea id="ai-question" style="min-height:80px" placeholder="e.g. Convert these pages into easy exam points, or ask: explain DFA with one a..."></textarea>

        <div class="scan-box">
            <h3 style="margin:0 0 8px">📷 Scan Note Pages / Handwritten Photo</h3>
            <p class="muted small" style="margin:0 0 10px">For scanned PDFs (even large files) or notebook photos, scan 1–4 pages at a time for instant point-wise notes.</p>

            <div class="split">
                <div>
                    <label for="scan-start">Start Page (for PDF)</label>
                    <input id="scan-start" type="number" min="1" value="1">
                </div>
                <div>
                    <label for="scan-end">End Page (max 4 pages)</label>
                    <input id="scan-end" type="number" min="1" value="2">
                </div>
            </div>

            <div class="action-bar" style="margin:0 0 10px">
                <button type="button" class="btn" id="scan-selected-btn">🔍 Scan Selected Note Pages</button>
            </div>

            <label for="scan-local-file" class="small">Or scan a photo / PDF directly from your camera or device:</label>
            <input id="scan-local-file" type="file" accept="image/*,.pdf" capture="environment">

            <div id="scan-status" class="small muted"></div>
            <div id="scan-thumbs" class="scan-thumbs"></div>
        </div>

        <details style="margin:12px 0">
            <summary class="small muted" style="cursor:pointer">📋 Paste Note Text / Excerpt (optional)</summary>
            <textarea id="ai-pasted-text" style="margin-top:8px;min-height:85px" placeholder="Paste any note text here..."></textarea>
        </details>

        <div class="action-bar" style="margin-top:8px">
            <button type="button" class="btn" id="ai-ask-btn">✨ Generate Answer</button>
            <button type="button" class="btn secondary" data-quick-mode="points">📌 Point-Wise</button>
            <button type="button" class="btn secondary" data-quick-mode="explain">Easy Explain</button>
            <button type="button" class="btn secondary" data-quick-mode="5mark">5-Mark</button>
        </div>
    </div>

    <div class="panel">
        <div class="section-head" style="margin-top:0">
            <h2>Analyzed Easy Points &amp; Answer</h2>
            <div class="admin-actions">
                <span class="tag" id="ai-engine-badge">Ready</span>
                <button type="button" class="mini-btn secondary" id="ai-copy-btn">📋 Copy</button>
                <button type="button" class="mini-btn secondary" id="ai-speak-btn">🔊 Read Aloud</button>
            </div>
        </div>
        <pre id="ai-output" class="tool-result" style="min-height:420px">Select a note or scan a page, then click "🔍 Scan Selected Note Pages" or "✨ Generate Answer".</pre>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
<script>
(() => {
    if (window.pdfjsLib) {
        window.pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
    }

    const noteEl = document.getElementById('ai-note-id');
    const modeEl = document.getElementById('ai-mode');
    const langEl = document.getElementById('ai-lang');
    const qEl = document.getElementById('ai-question');
    const pastedEl = document.getElementById('ai-pasted-text');
    const askBtn = document.getElementById('ai-ask-btn');
    const scanSelectedBtn = document.getElementById('scan-selected-btn');
    const scanLocalFile = document.getElementById('scan-local-file');
    const scanStartEl = document.getElementById('scan-start');
    const scanEndEl = document.getElementById('scan-end');
    const scanStatusEl = document.getElementById('scan-status');
    const scanThumbsEl = document.getElementById('scan-thumbs');
    const outEl = document.getElementById('ai-output');
    const badgeEl = document.getElementById('ai-engine-badge');
    const speakBtn = document.getElementById('ai-speak-btn');
    const copyBtn = document.getElementById('ai-copy-btn');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    let scannedImages = [];

    function renderThumbnails() {
        scanThumbsEl.innerHTML = '';
        scannedImages.forEach((img, idx) => {
            const el = document.createElement('img');
            el.src = `data:${img.mime_type};base64,${img.data}`;
            el.alt = `Scanned Page ${idx + 1}`;
            el.className = 'scan-thumb';
            scanThumbsEl.appendChild(el);
        });
    }

    async function imageToJpegBase64(imgSource) {
        const maxDim = 1500;
        let w = imgSource.width || imgSource.naturalWidth;
        let h = imgSource.height || imgSource.naturalHeight;
        if (w > maxDim || h > maxDim) {
            const ratio = Math.min(maxDim / w, maxDim / h);
            w = Math.round(w * ratio);
            h = Math.round(h * ratio);
        }
        const canvas = document.createElement('canvas');
        canvas.width = w;
        canvas.height = h;
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, w, h);
        ctx.drawImage(imgSource, 0, 0, w, h);
        const dataUrl = canvas.toDataURL('image/jpeg', 0.82);
        return { mime_type: 'image/jpeg', data: dataUrl.split(',')[1] };
    }

    async function renderPdfPages(pdfSource) {
        if (!window.pdfjsLib) {
            throw new Error('PDF scanner library failed to load. Check internet connection.');
        }
        const pdf = await window.pdfjsLib.getDocument(pdfSource).promise;
        const total = pdf.numPages;
        let start = Math.max(1, Math.min(total, parseInt(scanStartEl.value || '1', 10)));
        let end = Math.max(start, Math.min(total, parseInt(scanEndEl.value || String(start), 10)));
        if (end - start >= 4) {
            end = start + 3;
            scanEndEl.value = String(end);
        }

        const out = [];
        for (let p = start; p <= end; p++) {
            scanStatusEl.textContent = `Scanning PDF page ${p} of ${total}...`;
            const page = await pdf.getPage(p);
            const vp = page.getViewport({ scale: 1.5 });
            const canvas = document.createElement('canvas');
            canvas.width = vp.width;
            canvas.height = vp.height;
            await page.render({ canvasContext: canvas.getContext('2d'), viewport: vp }).promise;
            const dataUrl = canvas.toDataURL('image/jpeg', 0.8);
            out.push({ mime_type: 'image/jpeg', data: dataUrl.split(',')[1] });
        }
        scanStatusEl.textContent = `Scanned ${out.length} page(s) (${start}–${end} of ${total}). Analyzing...`;
        return out;
    }

    async function runAI(overrideNoteId = null) {
        const noteId = overrideNoteId !== null ? overrideNoteId : Number(noteEl?.value || 0);
        if (!noteId && !scannedImages.length && !(pastedEl?.value || '').trim()) {
            outEl.textContent = 'Select a note, scan pages/photo, or paste note text first.';
            return;
        }
        askBtn.disabled = true;
        if (scanSelectedBtn) scanSelectedBtn.disabled = true;
        badgeEl.textContent = 'Analyzing...';
        outEl.textContent = scannedImages.length
            ? `Scanning & analyzing ${scannedImages.length} page(s) into easy point-wise notes...`
            : 'Analyzing note content...';

        try {
            const res = await fetch('ai-api.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    csrf,
                    note_id: noteId,
                    mode: modeEl.value,
                    lang: langEl.value,
                    question: qEl.value.trim(),
                    pasted_text: (pastedEl?.value || '').trim(),
                    scanned_images: scannedImages
                })
            });
            const data = await res.json();
            if (!data.ok) {
                outEl.textContent = data.error || 'Could not generate response.';
                badgeEl.textContent = 'Error';
            } else {
                outEl.textContent = data.answer;
                badgeEl.textContent = data.engine === 'gemini' ? 'Gemini Vision AI' : 'Note Analyzer';
            }
        } catch (err) {
            outEl.textContent = 'Network error. Check your XAMPP Apache server connection.';
            badgeEl.textContent = 'Offline';
        } finally {
            askBtn.disabled = false;
            if (scanSelectedBtn) scanSelectedBtn.disabled = false;
        }
    }

    scanSelectedBtn?.addEventListener('click', async () => {
        const noteId = Number(noteEl?.value || 0);
        const opt = noteEl?.options[noteEl.selectedIndex];
        const ftype = String(opt?.dataset?.type || '').toUpperCase();
        if (!noteId) {
            alert('Select an uploaded PDF or image note first, or choose a local file below.');
            return;
        }

        scanSelectedBtn.disabled = true;
        scannedImages = [];
        renderThumbnails();
        try {
            const url = `download.php?id=${noteId}&inline=1`;
            if (ftype === 'PDF') {
                scanStatusEl.textContent = 'Loading PDF pages...';
                scannedImages = await renderPdfPages({ url, withCredentials: true });
            } else if (['JPG', 'JPEG', 'PNG', 'WEBP'].includes(ftype)) {
                scanStatusEl.textContent = 'Loading image note...';
                const img = new Image();
                img.crossOrigin = 'anonymous';
                await new Promise((resolve, reject) => {
                    img.onload = resolve;
                    img.onerror = () => reject(new Error('Could not load note image.'));
                    img.src = url;
                });
                scannedImages = [await imageToJpegBase64(img)];
                scanStatusEl.textContent = 'Image scanned. Analyzing...';
            } else {
                scanStatusEl.textContent = `Note is ${ftype} (text extracted automatically on server).`;
            }
            renderThumbnails();
            await runAI(noteId);
        } catch (err) {
            scanStatusEl.textContent = err.message || 'Scan failed.';
            scanSelectedBtn.disabled = false;
        }
    });

    scanLocalFile?.addEventListener('change', async () => {
        const file = scanLocalFile.files && scanLocalFile.files[0];
        if (!file) return;
        scannedImages = [];
        renderThumbnails();
        try {
            if (file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf')) {
                scanStatusEl.textContent = 'Reading local PDF...';
                const buf = await file.arrayBuffer();
                scannedImages = await renderPdfPages({ data: buf });
            } else {
                scanStatusEl.textContent = 'Scanning photo...';
                const img = new Image();
                const objUrl = URL.createObjectURL(file);
                await new Promise((resolve, reject) => {
                    img.onload = resolve;
                    img.onerror = () => reject(new Error('Invalid image file.'));
                    img.src = objUrl;
                });
                scannedImages = [await imageToJpegBase64(img)];
                URL.revokeObjectURL(objUrl);
                scanStatusEl.textContent = 'Photo ready. Analyzing...';
            }
            renderThumbnails();
            await runAI(0);
        } catch (err) {
            scanStatusEl.textContent = err.message || 'Could not scan file.';
        }
    });

    askBtn?.addEventListener('click', () => runAI());
    document.querySelectorAll('[data-quick-mode]').forEach(btn => {
        btn.addEventListener('click', () => {
            modeEl.value = btn.dataset.quickMode;
            runAI();
        });
    });

    copyBtn?.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(outEl.textContent || '');
            copyBtn.textContent = '✓ Copied';
            setTimeout(() => { copyBtn.textContent = '📋 Copy'; }, 2000);
        } catch (e) {}
    });

    speakBtn?.addEventListener('click', () => {
        if (!('speechSynthesis' in window)) return;
        window.speechSynthesis.cancel();
        const u = new SpeechSynthesisUtterance(outEl.textContent || '');
        u.lang = langEl.value === 'kn' ? 'kn-IN' : 'en-US';
        window.speechSynthesis.speak(u);
    });
})();
</script>

<?php require 'footer.php'; ?>
