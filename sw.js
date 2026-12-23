const CACHE_NAME = 'ridesync-cache-v2';
const OFFLINE_URL = '/ridesync/pages/offline.html';

const STATIC_ASSETS = [
    '/ridesync/css/theme.css',
    '/ridesync/css/style.css',
    '/ridesync/js/script.js',
    '/ridesync/logo-mark.png',
    '/ridesync/logo.png',
    OFFLINE_URL
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME).then((cache) => {
            return cache.addAll(STATIC_ASSETS).catch((err) => console.log('SW Cache Add Error:', err));
        })
    );
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((cacheNames) => {
            return Promise.all(
                cacheNames.map((cache) => {
                    if (cache !== CACHE_NAME) {
                        return caches.delete(cache);
                    }
                })
            );
        })
    );
    self.clients.claim();
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    const url = new URL(request.url);

    if (request.method !== 'GET' || url.origin !== self.location.origin) {
        return;
    }

    const acceptHeader = request.headers.get('accept') || '';
    const isHtmlRequest = request.mode === 'navigate' || acceptHeader.includes('text/html');

    // Network-first for HTML pages, PHP routes, and APIs
    if (isHtmlRequest || url.pathname.startsWith('/ridesync/api/') || url.pathname.endsWith('.php')) {
        event.respondWith(
            fetch(request).catch(() => {
                return caches.match(request).then((response) => {
                    if (response) return response;
                    if (isHtmlRequest) {
                        return caches.match(OFFLINE_URL);
                    }
                    return Response.error();
                });
            })
        );
        return;
    }

    // Cache-first only for static same-origin assets with successful responses
    event.respondWith(
        caches.match(request).then((response) => {
            if (response) return response;
            return fetch(request).then((fetchResponse) => {
                if (fetchResponse && fetchResponse.ok && fetchResponse.type === 'basic') {
                    const cloned = fetchResponse.clone();
                    caches.open(CACHE_NAME).then((cache) => cache.put(request, cloned));
                }
                return fetchResponse;
            });
        })
    );
});
