import './evidence-files';
import './rich-text';
import './sidebar';
import './text-translator';

/**
 * Register the service worker that shows an offline page, caches static
 * files and shows staff push notifications (see public/sw.js). Browsers
 * without support and insecure origins simply skip it.
 */
if ('serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
    });
}

/**
 * Signing out also turns push notifications off for this browser, so a shared
 * computer stops showing PitoVault notifications. Gives up after a moment so
 * signing out is never held up.
 */
async function forgetPushSubscription(csrfToken) {
    const registration = await navigator.serviceWorker.getRegistration();
    const subscription = await registration?.pushManager?.getSubscription();

    if (!subscription) {
        return;
    }

    await Promise.allSettled([
        fetch('/staff/push-subscriptions', {
            method: 'DELETE',
            keepalive: true,
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
            body: JSON.stringify({ endpoint: subscription.endpoint }),
        }),
        subscription.unsubscribe(),
    ]);
}

document.addEventListener('submit', (event) => {
    const form = event.target;

    if (!(form instanceof HTMLFormElement) || !('serviceWorker' in navigator) || form.dataset.pushForgotten) {
        return;
    }

    if (new URL(form.action, window.location.href).pathname !== '/logout') {
        return;
    }

    event.preventDefault();
    form.dataset.pushForgotten = 'true';

    const csrfToken = form.querySelector('input[name="_token"]')?.value ?? '';
    const timeout = new Promise((resolve) => setTimeout(resolve, 1500));

    Promise.race([forgetPushSubscription(csrfToken).catch(() => {}), timeout]).finally(() => form.submit());
});
