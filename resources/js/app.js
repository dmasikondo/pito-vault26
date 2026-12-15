/**
 * Register the service worker that shows an offline page and caches static
 * files (see public/sw.js). Browsers without support and insecure origins
 * simply skip it.
 */
if ('serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
    });
}
