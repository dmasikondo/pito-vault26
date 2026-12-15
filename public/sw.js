/**
 * PitoVault service worker: an offline page and faster repeat visits.
 *
 * Rule: never cache pages or any response that holds data. Report forms,
 * tracking pages, tokens, staff and case pages, evidence and exports must not
 * be stored on the device, where someone else using it could find them. Only
 * the generic offline page, the offline copy of the homepage and versioned
 * static files (CSS, JS, icons) are cached. Anything not on the allowlist
 * below goes to the network untouched.
 *
 * The homepage is never saved from a live visit: it can show a tracking token
 * typed into its form. /offline/home renders it without the form, scripts or
 * session tokens, and that copy is what gets saved.
 */

const CACHE_NAME = 'pitovault-v1';
const OFFLINE_URL = '/offline';
const OFFLINE_HOME_URL = '/offline/home';
const PRECACHE_URLS = [OFFLINE_URL, OFFLINE_HOME_URL, '/favicon.svg?v=2', '/favicon.ico?v=2'];
const PAGE_URLS = [OFFLINE_URL, OFFLINE_HOME_URL];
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
    const removable = keys.filter((request) => !PAGE_URLS.includes(new URL(request.url).pathname));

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

/**
 * Refresh the saved homepage copy so it matches the live site. Failures are
 * ignored: the previous copy stays until the next successful visit.
 */
async function refreshOfflineHome() {
    try {
        const response = await fetch(OFFLINE_HOME_URL, { credentials: 'omit' });

        if (response.ok) {
            const cache = await caches.open(CACHE_NAME);
            await cache.put(OFFLINE_HOME_URL, response);
        }
    } catch (error) {
        // Still offline or the server is unreachable: keep the old copy.
    }
}

async function networkWithOfflineFallback(event) {
    const url = new URL(event.request.url);
    const isHomepage = url.pathname === '/';

    try {
        const response = await fetch(event.request);

        if (isHomepage && response.ok) {
            event.waitUntil(refreshOfflineHome());
        }

        return response;
    } catch (error) {
        const fallback = (isHomepage && await caches.match(OFFLINE_HOME_URL))
            || await caches.match(OFFLINE_URL);

        return fallback || Response.error();
    }
}

self.addEventListener('fetch', (event) => {
    const { request } = event;
    const url = new URL(request.url);

    if (request.method !== 'GET' || url.origin !== self.location.origin) {
        return;
    }

    if (request.mode === 'navigate') {
        event.respondWith(networkWithOfflineFallback(event));

        return;
    }

    if (isCacheableAsset(url)) {
        event.respondWith(cacheFirst(request));
    }
});

/*
 * Staff push notifications. Pushes arrive empty, so nothing about a case
 * passes through the browser maker's push service: the worker asks PitoVault
 * what to show, using the staff member's own signed-in session. If that
 * fails (offline, or signed out), it shows a generic line instead.
 */
const PUSH_LATEST_URL = '/staff/push/latest';
const PUSH_FALLBACK = {
    title: 'PitoVault',
    body: 'You have a new notification.',
    url: '/staff/notifications',
    tag: 'pitovault',
};

async function latestNotification() {
    try {
        const response = await fetch(PUSH_LATEST_URL, {
            credentials: 'same-origin',
            cache: 'no-store',
            headers: { Accept: 'application/json' },
            redirect: 'manual',
        });

        if (!response.ok || !(response.headers.get('Content-Type') || '').includes('application/json')) {
            return PUSH_FALLBACK;
        }

        return { ...PUSH_FALLBACK, ...(await response.json()) };
    } catch (error) {
        return PUSH_FALLBACK;
    }
}

self.addEventListener('push', (event) => {
    event.waitUntil(
        latestNotification().then((notification) => self.registration.showNotification(notification.title, {
            body: notification.body,
            tag: notification.tag,
            icon: '/apple-touch-icon.png',
            data: { url: notification.url },
        })),
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    const target = new URL(event.notification.data?.url || PUSH_FALLBACK.url, self.location.origin);

    if (target.origin !== self.location.origin) {
        return;
    }

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windows) => {
            const open = windows.find((client) => new URL(client.url).origin === self.location.origin);

            if (open) {
                return open.navigate(target.href)
                    .then((client) => (client || open).focus())
                    .catch(() => self.clients.openWindow(target.href));
            }

            return self.clients.openWindow(target.href);
        }),
    );
});
