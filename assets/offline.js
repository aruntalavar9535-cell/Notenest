(() => {
  const DB_NAME = 'notenest_offline_db';
  const DB_VER = 1;
  const FILES_CACHE = 'notenest-offline-files-v1';

  function openDB() {
    return new Promise((resolve, reject) => {
      if (!('indexedDB' in window)) {
        return reject(new Error('IndexedDB is not supported in this browser.'));
      }
      const req = indexedDB.open(DB_NAME, DB_VER);
      req.onupgradeneeded = e => {
        const db = e.target.result;
        if (!db.objectStoreNames.contains('saved_notes')) {
          db.createObjectStore('saved_notes', { keyPath: 'id' });
        }
        if (!db.objectStoreNames.contains('pending_sync')) {
          db.createObjectStore('pending_sync', { keyPath: 'key' });
        }
      };
      req.onsuccess = () => resolve(req.result);
      req.onerror = () => reject(req.error);
    });
  }

  async function idbGetAll(storeName) {
    const db = await openDB();
    return new Promise((resolve, reject) => {
      const tx = db.transaction(storeName, 'readonly');
      const req = tx.objectStore(storeName).getAll();
      req.onsuccess = () => resolve(req.result || []);
      req.onerror = () => reject(req.error);
    });
  }

  async function idbGet(storeName, key) {
    const db = await openDB();
    return new Promise((resolve, reject) => {
      const tx = db.transaction(storeName, 'readonly');
      const req = tx.objectStore(storeName).get(key);
      req.onsuccess = () => resolve(req.result || null);
      req.onerror = () => reject(req.error);
    });
  }

  async function idbPut(storeName, value) {
    const db = await openDB();
    return new Promise((resolve, reject) => {
      const tx = db.transaction(storeName, 'readwrite');
      tx.objectStore(storeName).put(value);
      tx.oncomplete = () => resolve();
      tx.onerror = () => reject(tx.error);
    });
  }

  async function idbDelete(storeName, key) {
    const db = await openDB();
    return new Promise((resolve, reject) => {
      const tx = db.transaction(storeName, 'readwrite');
      tx.objectStore(storeName).delete(key);
      tx.oncomplete = () => resolve();
      tx.onerror = () => reject(tx.error);
    });
  }

  function getCsrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') || '' : '';
  }

  async function saveNoteOffline(meta) {
    if (!('caches' in window)) {
      throw new Error('Cache Storage is unavailable (use localhost or HTTPS).');
    }
    const res = await fetch(meta.file_url, { credentials: 'same-origin' });
    if (!res.ok) {
      throw new Error('Failed to download note file for offline storage.');
    }
    const cache = await caches.open(FILES_CACHE);
    await cache.put(meta.file_url, res.clone());

    const existing = await idbGet('saved_notes', meta.id);
    const record = Object.assign({}, meta, {
      saved_at: new Date().toISOString(),
      reading_progress: existing ? (existing.reading_progress || 0) : 0,
      offline_bookmarked: existing ? !!existing.offline_bookmarked : false
    });
    await idbPut('saved_notes', record);

    // Sync save state to server if online
    await queueSync('offline_save_' + meta.id, {
      type: 'save_offline',
      note_id: meta.id,
      reading_progress: record.reading_progress
    });
    await syncPending();
    await hydrateOfflineBadges();
    return record;
  }

  async function removeNoteOffline(noteId, fileUrl) {
    if ('caches' in window && fileUrl) {
      const cache = await caches.open(FILES_CACHE);
      await cache.delete(fileUrl);
    }
    await idbDelete('saved_notes', noteId);
    await queueSync('offline_remove_' + noteId, {
      type: 'remove_offline',
      note_id: noteId
    });
    await syncPending();
    await hydrateOfflineBadges();
  }

  async function queueSync(key, payload) {
    await idbPut('pending_sync', {
      key,
      payload,
      updated_at: new Date().toISOString()
    });
  }

  async function syncPending() {
    if (!navigator.onLine) return { synced: 0 };
    const csrf = getCsrfToken();
    if (!csrf) return { synced: 0 };

    const items = await idbGetAll('pending_sync');
    if (!items.length) return { synced: 0 };

    try {
      const res = await fetch('offline-sync.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          csrf,
          actions: items.map(i => i.payload)
        })
      });
      if (!res.ok) return { synced: 0 };
      const data = await res.json();
      if (data && data.ok) {
        for (const item of items) {
          await idbDelete('pending_sync', item.key);
        }
        return { synced: items.length };
      }
    } catch (err) {
      // Remain queued until network returns
    }
    return { synced: 0 };
  }

  async function hydrateOfflineBadges() {
    try {
      const saved = await idbGetAll('saved_notes');
      const savedMap = new Set(saved.map(n => Number(n.id)));

      document.querySelectorAll('[data-offline-badge]').forEach(el => {
        const id = Number(el.getAttribute('data-offline-badge'));
        el.classList.toggle('hidden', !savedMap.has(id));
      });

      const saveBtn = document.getElementById('save-offline-btn');
      if (saveBtn) {
        const meta = JSON.parse(saveBtn.getAttribute('data-offline-meta') || '{}');
        const isSaved = savedMap.has(Number(meta.id));
        saveBtn.textContent = isSaved ? '✓ Saved for Offline' : '📥 Save for Offline';
        saveBtn.classList.toggle('is-saved', isSaved);
        saveBtn.dataset.isSaved = isSaved ? '1' : '0';
      }

      const countEl = document.getElementById('offline-saved-count');
      if (countEl) {
        countEl.textContent = String(saved.length);
      }
    } catch (err) {
      // Ignore if IndexedDB blocked
    }
  }

  function updateOnlineUI() {
    const pill = document.getElementById('net-status');
    if (!pill) return;
    const online = navigator.onLine;
    pill.textContent = online ? '🟢 Online' : '🔴 Offline';
    pill.classList.toggle('is-offline', !online);
  }

  // Register Service Worker
  if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
      navigator.serviceWorker.register('./sw.js').catch(() => {});
    });
  }

  // PWA Install Prompt
  let deferredPrompt = null;
  window.addEventListener('beforeinstallprompt', e => {
    e.preventDefault();
    deferredPrompt = e;
    const btn = document.getElementById('install-pwa-btn');
    if (btn) btn.classList.remove('hidden');
  });

  document.addEventListener('DOMContentLoaded', () => {
    updateOnlineUI();
    hydrateOfflineBadges();
    syncPending();

    const installBtn = document.getElementById('install-pwa-btn');
    if (installBtn) {
      installBtn.addEventListener('click', async () => {
        if (!deferredPrompt) return;
        deferredPrompt.prompt();
        await deferredPrompt.userChoice;
        deferredPrompt = null;
        installBtn.classList.add('hidden');
      });
    }

    const saveBtn = document.getElementById('save-offline-btn');
    if (saveBtn) {
      saveBtn.addEventListener('click', async () => {
        const meta = JSON.parse(saveBtn.getAttribute('data-offline-meta') || '{}');
        if (!meta.id) return;
        saveBtn.disabled = true;
        try {
          if (saveBtn.dataset.isSaved === '1') {
            await removeNoteOffline(Number(meta.id), meta.file_url);
          } else {
            saveBtn.textContent = '⏳ Saving...';
            await saveNoteOffline(meta);
          }
        } catch (err) {
          alert(err.message || 'Could not update offline storage.');
          await hydrateOfflineBadges();
        } finally {
          saveBtn.disabled = false;
        }
      });
    }
  });

  window.addEventListener('online', () => {
    updateOnlineUI();
    syncPending();
  });
  window.addEventListener('offline', updateOnlineUI);

  window.NoteNestOffline = {
    openDB,
    idbGetAll,
    idbGet,
    idbPut,
    idbDelete,
    saveNoteOffline,
    removeNoteOffline,
    queueSync,
    syncPending,
    hydrateOfflineBadges,
    FILES_CACHE
  };
})();
