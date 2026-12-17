const CACHE = 'arvella-shell-v5';
const ASSETS = ['/', '/start', '/booth', '/manifest.webmanifest', '/icons/arvella.svg'];
const offlineResponse = () => new Response('Offline dan halaman belum tersimpan di cache.', { status: 503, statusText: 'Service Unavailable' });

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((cache) => cache.addAll(ASSETS)));
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((key) => key !== CACHE).map((key) => caches.delete(key)))).then(() => self.clients.claim()));
});

self.addEventListener('fetch', (event) => {
    if (event.request.url.includes('/api/')) return;
    if (event.request.method !== 'GET') return;
    if (event.request.mode === 'navigate') {
        event.respondWith(fetch(event.request).then((response) => {
            const copy = response.clone();
            caches.open(CACHE).then((cache) => cache.put(event.request, copy)).catch(() => {});
            return response;
        }).catch(async () => (await caches.match(event.request)) || offlineResponse()));
        return;
    }
    event.respondWith(caches.match(event.request).then((cached) => cached || fetch(event.request)).catch(() => offlineResponse()));
});
