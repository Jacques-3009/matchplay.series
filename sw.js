// Service Worker: lädt die App einmal vollständig und hält sie danach auch ohne Netz verfügbar.
// Die Daten selbst liegen im Browser (localStorage), der Service Worker speichert nur die Dateien der App.
const CACHE = 'matchplay2027-v2';
const SHELL = ['./', './index.html', './manifest.webmanifest', './matchplay-icon-192.png', './matchplay-icon-512.png', './matchplay-apple-touch-icon.png'];

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(CACHE).then((c) => c.addAll(SHELL)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (e) => {
  e.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (e) => {
  if (e.request.method !== 'GET') return;
  // Erst Netz (aktuelle Version), bei Ausfall die gespeicherte Kopie
  e.respondWith(
    fetch(e.request)
      .then((res) => {
        const copy = res.clone();
        caches.open(CACHE).then((c) => c.put(e.request, copy));
        return res;
      })
      .catch(() => caches.match(e.request).then((r) => r || caches.match('./index.html')))
  );
});
