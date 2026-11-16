const storageKey = 'laac.publicBackScroll';
const maximumAge = 30 * 60 * 1000;

// Enhance ordinary server-validated Back links; never replace navigation with history.back().
export function initializeBackScroll(browser, page) {
    const read = () => {
        try {
            const state = JSON.parse(browser.sessionStorage.getItem(storageKey));
            return state && Array.isArray(state.positions) ? state : { positions: [] };
        } catch {
            return { positions: [] };
        }
    };

    const write = (state) => {
        try {
            browser.sessionStorage.setItem(storageKey, JSON.stringify(state));
        } catch {
            // Disabled/full storage must not interfere with links or form submissions.
        }
    };

    const remember = () => {
        const state = read();
        const url = browser.location.href;
        state.positions = state.positions.filter((entry) => entry && entry.url !== url
            && Number.isFinite(entry.time) && Date.now() - entry.time < maximumAge).slice(-29);
        state.positions.push({ url, x: browser.scrollX, y: browser.scrollY, time: Date.now() });
        write(state);
    };

    page.addEventListener('click', (event) => {
        const link = event.target?.closest?.('a[href]');
        if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey
            || event.shiftKey || event.altKey || link.hasAttribute('download')
            || (link.target && link.target !== '_self')) {
            return;
        }

        remember();
        const state = read();
        const target = new URL(link.href, browser.location.href);
        delete state.pending;
        if (link.hasAttribute('data-public-back-link') && target.origin === browser.location.origin && !target.hash) {
            state.pending = { url: target.href, time: Date.now() };
        }
        write(state);
    });

    browser.addEventListener('pagehide', remember);
    browser.addEventListener('pageshow', (event) => {
        const state = read();
        const pending = state.pending;
        delete state.pending;
        write(state);

        if (event.persisted || !pending || pending.url !== browser.location.href
            || !Number.isFinite(pending.time) || Date.now() - pending.time > maximumAge) {
            return;
        }

        const position = state.positions.find((entry) => entry?.url === pending.url
            && Number.isFinite(entry.time) && Date.now() - entry.time < maximumAge
            && Number.isFinite(entry.x) && Number.isFinite(entry.y) && entry.x >= 0 && entry.y >= 0);
        if (!position) {
            return;
        }

        // Wait for layout and the browser's initial scroll restoration before applying the saved position.
        browser.requestAnimationFrame(() => browser.requestAnimationFrame(() => {
            if (browser.location.href === pending.url) {
                browser.scrollTo({ left: position.x, top: position.y, behavior: 'instant' });
            }
        }));
    });
}
