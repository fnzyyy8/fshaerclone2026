import { router } from '@inertiajs/vue3';

// Most links on the Vue pages are plain <a href> or <v-btn href>, so the browser reloads
// every script and the screen goes white on each click. This turns a plain left-click on
// an internal link into an Inertia visit: only the next page's data is fetched.
//
// A link to a Blade page, a file or a PDF still works: the server answers that visit with
// a location response (HandleInertiaRequests::handle) and the browser loads it normally.
// Add data-native to a link that must always do a full page load.

function internalLink(event: MouseEvent): HTMLAnchorElement | null {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
        return null;
    }

    const link = (event.target as Element | null)?.closest?.('a[href]');
    if (!(link instanceof HTMLAnchorElement)) {
        return null;
    }

    const target = link.getAttribute('target');
    if ((target && target !== '_self') || link.hasAttribute('download') || link.hasAttribute('data-native')) {
        return null;
    }

    const url = new URL(link.href, window.location.href);
    if (url.origin !== window.location.origin || !/^https?:$/.test(url.protocol)) {
        return null;
    }

    // Same page, only the #fragment differs: let the browser scroll.
    if (url.hash && url.pathname === window.location.pathname && url.search === window.location.search) {
        return null;
    }

    return link;
}

export function interceptInternalLinks(): void {
    document.addEventListener('click', (event) => {
        const link = internalLink(event);
        if (!link) {
            return;
        }

        event.preventDefault();
        router.visit(link.href);
    });
}
