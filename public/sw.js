/*
 * CareQ Patient PWA Service Worker
 *
 * - Precaches the PWA shell (offline fallback page, icon, manifest)
 * - Cache-first for hashed Vite build assets (immutable)
 * - Network-first for page navigations with an offline fallback when
 *   mobile signal drops while traveling to the clinic
 * - Never caches /api/* responses (queue data must always be fresh)
 */

const CACHE_NAME = 'careq-pwa-v1';

const PRECACHE_URLS = [
    '/pwa-offline',
    '/icons/careq-icon.svg',
    '/icons/careq-icon-maskable.svg',
    '/icons/careq-icon-192.png',
    '/icons/careq-icon-512.png',
    '/icons/careq-icon-maskable-192.png',
    '/icons/careq-icon-maskable-512.png',
    '/icons/apple-touch-icon.png',
    '/manifest.json',
    // Self-hosted font (DESIGN.md §4): renders offline.
    '/fonts/plus-jakarta-sans-latin-400-normal.woff2',
    '/fonts/plus-jakarta-sans-latin-500-normal.woff2',
    '/fonts/plus-jakarta-sans-latin-600-normal.woff2',
    '/fonts/plus-jakarta-sans-latin-700-normal.woff2',
    '/fonts/plus-jakarta-sans-latin-800-normal.woff2',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME).then((cache) => cache.addAll(PRECACHE_URLS)).then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((keys) => Promise.all(keys.filter((key) => key !== CACHE_NAME).map((key) => caches.delete(key))))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const url = new URL(event.request.url);

    // Only handle same-origin GET requests.
    if (event.request.method !== 'GET' || url.origin !== self.location.origin) {
        return;
    }

    // Never cache API or live queue responses.
    if (url.pathname.startsWith('/api/') || url.pathname.startsWith('/queue')) {
        return;
    }

    // Hashed Vite build assets: cache-first (filenames are immutable).
    if (url.pathname.startsWith('/build/assets/')) {
        event.respondWith(
            caches.open(CACHE_NAME).then(async (cache) => {
                const cached = await cache.match(event.request);
                if (cached) {
                    return cached;
                }

                const response = await fetch(event.request);
                if (response.ok) {
                    cache.put(event.request, response.clone());
                }

                return response;
            }),
        );

        return;
    }

    // Page navigations: network-first, offline fallback page.
    if (event.request.mode === 'navigate') {
        event.respondWith(
            fetch(event.request)
                .then((response) => response)
                .catch(async () => {
                    const cache = await caches.open(CACHE_NAME);
                    return (await cache.match('/pwa-offline')) ?? new Response('You are offline.', {
                        status: 503,
                        headers: { 'Content-Type': 'text/html' },
                    });
                }),
        );

        return;
    }

    // Everything else (icons, etc.): stale-while-revalidate.
    event.respondWith(
        caches.open(CACHE_NAME).then(async (cache) => {
            const cached = await cache.match(event.request);

            const network = fetch(event.request)
                .then((response) => {
                    if (response.ok) {
                        cache.put(event.request, response.clone());
                    }

                    return response;
                })
                .catch(() => cached);

            return cached ?? network;
        }),
    );
});
