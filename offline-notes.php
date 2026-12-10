<?php
require_once 'config.php';
$pageTitle = 'My Offline Notes';
require 'header.php';
?>
<div class="section-head">
    <div>
        <h1>My Offline Notes</h1>
        <p class="muted">Read notes saved on this device even without an internet connection.</p>
    </div>
    <div class="action-bar" style="margin:0">
        <span class="tag" id="offline-sync-status">Checking sync status...</span>
        <button type="button" class="btn secondary" id="manual-sync-btn">🔄 Sync Changes</button>
    </div>
</div>

<div class="notice" style="margin-bottom:16px">
    <b>Offline Access Policy:</b> Only notes you explicitly saved using <b>Save for Offline</b> are stored in your browser's Cache Storage and IndexedDB. Unsaved online notes require an active internet connection.
</div>

<div id="offline-notes-list" class="grid">
    <div class="panel">Loading offline notes...</div>
</div>

<div id="offline-reader-panel" class="panel viewer-shell hidden" style="margin-top:18px">
    <div class="viewer-toolbar">
        <div class="viewer-title">
            <span class="tag" id="offline-reader-type">FILE</span>
            <b id="offline-reader-title">Offline Reader</b>
        </div>
        <div class="viewer-controls">
            <button type="button" class="mini-btn secondary" id="offline-reader-close">✕ Close Reader</button>
        </div>
    </div>
    <div id="offline-reader-body"></div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const api = window.NoteNestOffline;
    if (!api) return;

    const listEl = document.getElementById('offline-notes-list');
    const syncStatusEl = document.getElementById('offline-sync-status');
    const syncBtn = document.getElementById('manual-sync-btn');
    const readerPanel = document.getElementById('offline-reader-panel');
    const readerTitle = document.getElementById('offline-reader-title');
    const readerType = document.getElementById('offline-reader-type');
    const readerBody = document.getElementById('offline-reader-body');
    const readerClose = document.getElementById('offline-reader-close');
    let activeBlobUrl = null;

    function closeReader() {
        if (activeBlobUrl) {
            URL.revokeObjectURL(activeBlobUrl);
            activeBlobUrl = null;
        }
        readerBody.innerHTML = '';
        readerPanel.classList.add('hidden');
    }
    readerClose?.addEventListener('click', closeReader);

    function esc(str) {
        return String(str || '').replace(/[&<>"']/g, s => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[s]));
    }

    async function refreshSyncBadge() {
        const pending = await api.idbGetAll('pending_sync');
        if (!navigator.onLine) {
            syncStatusEl.textContent = `Offline (${pending.length} pending sync)`;
        } else if (pending.length > 0) {
            syncStatusEl.textContent = `${pending.length} change(s) waiting to sync`;
        } else {
            syncStatusEl.textContent = 'All changes synced';
        }
    }

    async function openOfflineNote(note) {
        closeReader();
        const cache = await caches.open(api.FILES_CACHE);
        const cachedRes = await cache.match(note.file_url);
        if (!cachedRes) {
            alert('Cached file not found on this device. Re-save while online.');
            return;
        }

        readerTitle.textContent = note.title + ' (' + note.original_name + ')';
        readerType.textContent = note.file_type;
        readerPanel.classList.remove('hidden');

        const ext = String(note.file_type || '').toUpperCase();
        if (ext === 'TXT') {
            const text = await cachedRes.text();
            const pre = document.createElement('pre');
            pre.className = 'preview-text';
            pre.style.margin = '16px';
            pre.textContent = text;
            readerBody.appendChild(pre);
        } else {
            const blob = await cachedRes.blob();
            activeBlobUrl = URL.createObjectURL(blob);
            if (ext === 'PDF') {
                const iframe = document.createElement('iframe');
                iframe.className = 'preview-frame';
                iframe.src = activeBlobUrl;
                readerBody.appendChild(iframe);
            } else if (['JPG', 'JPEG', 'PNG', 'WEBP'].includes(ext)) {
                const wrap = document.createElement('div');
                wrap.className = 'gdoc-canvas';
                wrap.style.textAlign = 'center';
                const img = document.createElement('img');
                img.className = 'preview-image';
                img.src = activeBlobUrl;
                wrap.appendChild(img);
                readerBody.appendChild(wrap);
            } else {
                const box = document.createElement('div');
                box.className = 'notice';
                box.style.margin = '16px';
                box.innerHTML = `Saved offline file ready. <a class="btn" href="${activeBlobUrl}" download="${esc(note.original_name)}">Open / Download File</a>`;
                readerBody.appendChild(box);
            }
        }
        readerPanel.scrollIntoView({ behavior: 'smooth' });
    }

    async function renderList() {
        const notes = await api.idbGetAll('saved_notes');
        await refreshSyncBadge();

        if (!notes.length) {
            listEl.innerHTML = `<div class="panel">No notes saved for offline reading yet. Open any note while online and click <b>📥 Save for Offline</b>.</div>`;
            return;
        }

        listEl.innerHTML = notes.map(n => `
            <article class="card note-card" data-note-id="${Number(n.id)}">
                <div class="card-top">
                    <div class="badge-group">
                        <span class="tag">${esc(n.file_type)}</span>
                        <span class="tag tag-offline">Saved for Offline</span>
                    </div>
                    <button type="button" class="icon-btn ${n.offline_bookmarked ? 'active' : ''}" data-action="bookmark">
                        ${n.offline_bookmarked ? '★ Bookmarked' : '☆ Bookmark'}
                    </button>
                </div>
                <h3>${esc(n.title)}</h3>
                <p class="subject-line"><b>${esc(n.subject)}</b></p>
                <p class="muted small">${esc(n.department)} · Semester ${Number(n.semester)} ${n.college ? '· ' + esc(n.college) : ''}</p>
                <div style="margin:8px 0">
                    <label class="small muted">Reading Progress: <b>${Number(n.reading_progress || 0)}%</b></label>
                    <select class="progress-select" data-action="progress" style="margin:4px 0 8px">
                        ${[0, 25, 50, 75, 100].map(pct => `<option value="${pct}" ${Number(n.reading_progress || 0) === pct ? 'selected' : ''}>${pct}%</option>`).join('')}
                    </select>
                </div>
                <div class="card-actions">
                    <button type="button" class="btn" data-action="open">Read Offline</button>
                    <button type="button" class="btn danger" data-action="remove">Remove</button>
                </div>
            </article>
        `).join('');

        listEl.querySelectorAll('article[data-note-id]').forEach(card => {
            const noteId = Number(card.dataset.noteId);
            const note = notes.find(x => Number(x.id) === noteId);

            card.querySelector('[data-action="open"]').addEventListener('click', () => openOfflineNote(note));

            card.querySelector('[data-action="bookmark"]').addEventListener('click', async () => {
                note.offline_bookmarked = !note.offline_bookmarked;
                await api.idbPut('saved_notes', note);
                await api.queueSync('bookmark_' + noteId, {
                    type: 'bookmark',
                    note_id: noteId,
                    bookmarked: note.offline_bookmarked
                });
                await api.syncPending();
                renderList();
            });

            card.querySelector('[data-action="progress"]').addEventListener('change', async e => {
                note.reading_progress = Number(e.target.value);
                await api.idbPut('saved_notes', note);
                await api.queueSync('progress_' + noteId, {
                    type: 'save_offline',
                    note_id: noteId,
                    reading_progress: note.reading_progress
                });
                await api.syncPending();
                renderList();
            });

            card.querySelector('[data-action="remove"]').addEventListener('click', async () => {
                if (!confirm('Remove this note from offline storage?')) return;
                await api.removeNoteOffline(noteId, note.file_url);
                closeReader();
                renderList();
            });
        });
    }

    syncBtn?.addEventListener('click', async () => {
        if (!navigator.onLine) {
            alert('You are currently offline. Changes will sync automatically once internet returns.');
            return;
        }
        const res = await api.syncPending();
        await refreshSyncBadge();
        alert(res.synced > 0 ? `Synced ${res.synced} change(s) to server.` : 'Everything is already up to date.');
    });

    window.addEventListener('online', () => api.syncPending().then(renderList));
    window.addEventListener('offline', refreshSyncBadge);
    renderList();
});
</script>

<?php require 'footer.php'; ?>
