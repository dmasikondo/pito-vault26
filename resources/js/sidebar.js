/**
 * Fills the gaps in Flux's collapsible staff sidebar
 * (resources/views/layouts/app/sidebar.blade.php). Flux collapses the sidebar
 * to an icon rail on desktop, remembers that choice and slides it in as a
 * drawer on phones. This file adds what Flux leaves out:
 *
 * - aria-expanded, aria-controls and a matching label on both toggles;
 * - Escape closes the drawer;
 * - the page behind an open drawer does not scroll;
 * - choosing a link closes the drawer, including links that open a new tab;
 * - aria-current="page" on the active link.
 *
 * wire:navigate swaps in a new sidebar on every page, so this runs again after
 * each navigation.
 */
let observer = null;

function sidebar() {
    return document.querySelector('ui-sidebar#app-sidebar');
}

function isOnMobile(element) {
    return element.hasAttribute('data-flux-sidebar-on-mobile');
}

function isDrawerOpen(element) {
    return isOnMobile(element) && !element.hasAttribute('data-flux-sidebar-collapsed-mobile');
}

function closeDrawer() {
    document.dispatchEvent(new CustomEvent('flux-sidebar-toggle'));
}

function unlockScroll() {
    document.documentElement.classList.remove('overflow-hidden');
}

function sync(element, { focusOnOpen = false } = {}) {
    const labels = element.dataset;
    const drawerOpen = isDrawerOpen(element);
    const expanded = isOnMobile(element) ? drawerOpen : !element.hasAttribute('data-flux-sidebar-collapsed-desktop');

    element.querySelectorAll('[data-flux-sidebar-collapse] button').forEach((button) => {
        button.setAttribute('aria-controls', element.id);
        button.setAttribute('aria-expanded', String(expanded));
        button.setAttribute(
            'aria-label',
            isOnMobile(element) ? labels.labelClose : expanded ? labels.labelCollapse : labels.labelExpand,
        );
    });

    document.querySelectorAll('[data-flux-sidebar-toggle]').forEach((button) => {
        button.setAttribute('aria-controls', element.id);
        button.setAttribute('aria-expanded', String(drawerOpen));
        button.setAttribute('aria-label', drawerOpen ? labels.labelClose : labels.labelOpen);
    });

    document.documentElement.classList.toggle('overflow-hidden', drawerOpen);

    if (drawerOpen && focusOnOpen && !element.contains(document.activeElement)) {
        element.querySelector('a[data-flux-sidebar-item], [data-flux-sidebar-collapse] button')?.focus({ preventScroll: true });
    }
}

function start() {
    observer?.disconnect();
    unlockScroll();

    const element = sidebar();

    if (!element) {
        return;
    }

    element.querySelectorAll('[data-flux-sidebar-item][data-current]').forEach((link) => {
        link.setAttribute('aria-current', 'page');
    });

    let wasOpen = isDrawerOpen(element);

    observer = new MutationObserver(() => {
        const open = isDrawerOpen(element);
        sync(element, { focusOnOpen: open && !wasOpen });
        wasOpen = open;
    });
    observer.observe(element, {
        attributes: true,
        attributeFilter: ['data-flux-sidebar-on-mobile', 'data-flux-sidebar-collapsed-mobile', 'data-flux-sidebar-collapsed-desktop'],
    });

    sync(element);
}

document.addEventListener('keydown', (event) => {
    const element = sidebar();

    if (event.key === 'Escape' && element && isDrawerOpen(element)) {
        closeDrawer();
    }
});

document.addEventListener('click', (event) => {
    const element = sidebar();
    const link = event.target instanceof Element ? event.target.closest('a[data-flux-sidebar-item]') : null;

    if (link && element?.contains(link) && isDrawerOpen(element)) {
        closeDrawer();
    }
});

document.addEventListener('livewire:navigate', () => {
    observer?.disconnect();
    unlockScroll();
});

document.addEventListener('livewire:navigated', start);

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
} else {
    start();
}
