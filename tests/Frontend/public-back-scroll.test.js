import assert from 'node:assert/strict';
import test from 'node:test';
import { initializeBackScroll } from '../../resources/js/public-back-scroll.js';

function fixture() {
    const handlers = {};
    const values = new Map();
    const browser = {
        location: new URL('https://laac.test/houses?sort=size_desc&page=2'),
        scrollX: 0,
        scrollY: 850,
        sessionStorage: {
            getItem: (key) => values.get(key) ?? null,
            setItem: (key, value) => values.set(key, value),
        },
        addEventListener: (name, handler) => { handlers[name] = handler; },
        requestAnimationFrame: (callback) => callback(),
        scrollTo: (position) => { browser.restored = position; },
    };
    const page = { addEventListener: (name, handler) => { handlers[name] = handler; } };
    const click = (href, back = false, overrides = {}) => handlers.click({
        button: 0,
        target: { closest: () => ({ href, hasAttribute: (name) => back && name === 'data-public-back-link' }) },
        ...overrides,
    });
    initializeBackScroll(browser, page);
    return { browser, handlers, values, click };
}

test('Back restores the exact filtered/paginated URL position and consumes the request', () => {
    const { browser, handlers, click } = fixture();
    const listing = browser.location.href;
    click('https://laac.test/houses/22');
    handlers.pagehide();
    browser.location = new URL('https://laac.test/houses/22');
    browser.scrollY = 0;
    handlers.pageshow({ persisted: false });
    assert.equal(browser.restored, undefined);
    click(listing, true);
    browser.location = new URL(listing);
    handlers.pageshow({ persisted: false });
    assert.deepEqual(browser.restored, { left: 0, top: 850, behavior: 'instant' });
    delete browser.restored;
    handlers.pageshow({ persisted: false });
    assert.equal(browser.restored, undefined);
});

test('different filters, external targets, modified clicks and native bfcache are not overridden', () => {
    for (const scenario of ['filters', 'external', 'modified', 'bfcache']) {
        const { browser, handlers, click } = fixture();
        const listing = browser.location.href;
        click('https://laac.test/houses/22');
        browser.location = new URL('https://laac.test/houses/22');
        const target = scenario === 'external' ? 'https://evil.test/houses' : listing;
        click(target, true, scenario === 'modified' ? { ctrlKey: true } : {});
        browser.location = new URL(scenario === 'filters' ? 'https://laac.test/houses?sort=name' : target);
        handlers.pageshow({ persisted: scenario === 'bfcache' });
        assert.equal(browser.restored, undefined, scenario);
    }
});

test('missing, malformed or unavailable storage never breaks navigation', () => {
    const { browser, handlers, values, click } = fixture();
    values.set('laac.publicBackScroll', 'broken json');
    assert.doesNotThrow(() => handlers.pageshow({ persisted: false }));
    browser.sessionStorage.getItem = () => { throw new Error('disabled'); };
    browser.sessionStorage.setItem = () => { throw new Error('full'); };
    assert.doesNotThrow(() => click('https://laac.test/houses', true));
    assert.doesNotThrow(() => handlers.pagehide());
});

test('expired positions are ignored and the tab cache is bounded', () => {
    const { browser, handlers, values, click } = fixture();
    for (let index = 0; index < 40; index++) {
        browser.location = new URL(`https://laac.test/houses?page=${index}`);
        handlers.pagehide();
    }
    const state = JSON.parse(values.get('laac.publicBackScroll'));
    assert.equal(state.positions.length, 30);
    const listing = browser.location.href;
    state.positions.at(-1).time = 0;
    values.set('laac.publicBackScroll', JSON.stringify(state));
    browser.location = new URL('https://laac.test/houses/22');
    click(listing, true);
    browser.location = new URL(listing);
    handlers.pageshow({ persisted: false });
    assert.equal(browser.restored, undefined);
});
