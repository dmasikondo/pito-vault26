/**
 * PitoVault service worker: an offline page and faster repeat visits.
 *
 * Rule: never cache pages or any response that holds data. Report forms,
 * tracking pages, tokens, staff and case pages, evidence and exports must not
 * be stored on the device, where someone else using it could find them. Only
 * the generic offline page and versioned static files (CSS, JS, icons) are
 * cached. Anything not on the allowlist below goes to the network untouched.
 */

const CACHE_NAME = 'pitovault-v1';
const OFFLINE_URL = '/offline';
const PRECACHE_URLS = [OFFLINE_URL, '/favicon.svg?v=2', '/favicon.ico?v=2'];
const MAX_ENTRIES = 60;

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME)
            .then((cache) => cache.addAll(PRECACHE_URLS))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((names) => Promise.all(
                names.filter((name) => name !== CACHE_NAME).map((name) => caches.delete(name)),
            ))
            .then(() => self.clients.claim()),
    );
});

/**
 * Static files that are safe to keep: their URLs change with each build or
 * version, and they contain no report or user data.
 */
function isCacheableAsset(url) {
    return url.pathname.startsWith('/build/assets/')
        || url.pathname === '/flux/flux.js'
        || /^\/livewire[^/]*\/livewire(\.min)?\.js$/.test(url.pathname)
        || /^\/favicon\.(svg|ico)$/.test(url.pathname)
        || url.pathname === '/apple-touch-icon.png';
}

async function trimCache(cache) {
    const keys = await cache.keys();
    const removable = keys.filter((request) => new URL(request.url).pathname !== OFFLINE_URL);

    for (const request of removable.slice(0, Math.max(0, removable.length - MAX_ENTRIES))) {
        await cache.delete(request);
    }
}

async function cacheFirst(request) {
    const cache = await caches.open(CACHE_NAME);
    const cached = await cache.match(request);

    if (cached) {
        return cached;
    }

    const response = await fetch(request);

    if (response.ok && response.type === 'basic') {
        await cache.put(request, response.clone());
        await trimCache(cache);
    }

    return response;
}

async function networkWithOfflineFallback(request) {
    try {
        return await fetch(request);
    } catch (error) {
        const offline = await caches.match(OFFLINE_URL);

        return offline || Response.error();
    }
}

self.addEventListener('fetch', (event) => {
    const { request } = event;
    const url = new URL(request.url);

    if (request.method !== 'GET' || url.origin !== self.location.origin) {
        return;
    }

    if (request.mode === 'navigate') {
        event.respondWith(networkWithOfflineFallback(request));

        return;
    }

    if (isCacheableAsset(url)) {
        event.respondWith(cacheFirst(request));
    }
});
