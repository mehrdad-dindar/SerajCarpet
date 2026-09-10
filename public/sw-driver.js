const CACHE_NAME = 'seraj-driver-v1';
const STATIC_ASSETS = [
    '/dashboard',
    '/dashboard/orders',
    '/fonts/woff2/IRANSansX-Bold.woff2',
    '/fonts/woff2/IRANSansX-Regular.woff2'
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME).then((cache) => {
            return cache.addAll(STATIC_ASSETS).catch(() => {});
        })
    );
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((keys) => {
            return Promise.all(
                keys.filter((key) => key !== CACHE_NAME).map((key) => caches.delete(key))
            );
        })
    );
    self.clients.claim();
});

self.addEventListener('fetch', (event) => {
    // از درخواست‌های غیر GET و درخواست‌های Livewire یا API صرف‌نظر می‌کنیم
    if (event.request.method !== 'GET' || event.request.url.includes('/livewire/') || event.request.url.includes('/api/')) {
        return;
    }

    event.respondWith(
        fetch(event.request)
            .then((networkResponse) => {
                return networkResponse;
            })
            .catch(() => {
                return caches.match(event.request);
            })
    );
});
