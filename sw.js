const SHELL_CACHE = 'notenest-shell-v2';
const FILES_CACHE = 'notenest-offline-files-v1';

const SHELL_ASSETS = [
  './assets/style.css',
  './assets/app.js',
  './assets/offline.js',
  './offline-notes.php',
  './manifest.webmanifest',
  './assets/icon-192.png',
  './assets/icon-512.png'
];

self.addEventListener('install', event => {
  event.waitUntil(
    caches.open(SHELL_CACHE)
      .then(cache => cache.addAll(SHELL_ASSETS))
      .then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', event => {
  event.waitUntil(
    caches.keys().then(keys =>
      Promise.all(
        keys
          .filter(k => k !== SHELL_CACHE && k !== FILES_CACHE)
          .map(k => caches.delete(k))
      )
    ).then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', event => {
  const req = event.request;
  if (req.method !== 'GET') return;

  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;

  // Serve cached offline note files when requested
  if (url.pathname.endsWith('/download.php')) {
    event.respondWith(
      fetch(req).catch(() => caches.open(FILES_CACHE).then(c => c.match(req)))
    );
    return;
  }

  // Static assets: network-first when online so UI updates appear immediately, cache fallback when offline
  if (
    url.pathname.includes('/assets/') ||
    url.pathname.endsWith('/manifest.webmanifest')
  ) {
    event.respondWith(
      fetch(req).then(res => {
        if (res.ok) {
          const copy = res.clone();
          caches.open(SHELL_CACHE).then(c => c.put(req, copy));
        }
        return res;
      }).catch(() => caches.match(req, { ignoreSearch: true }))
    );
    return;
  }

  // Page navigations: network-first, fallback to My Offline Notes when offline
  if (req.mode === 'navigate') {
    event.respondWith(
      fetch(req).catch(() =>
        caches.match(req).then(cached => cached || caches.match('./offline-notes.php'))
      )
    );
  }
});
