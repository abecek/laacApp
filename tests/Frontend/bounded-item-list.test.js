import test from 'node:test';
import assert from 'node:assert/strict';
import { visibleItemsHeight, boundedItemList } from '../../resources/js/bounded-item-list.js';

const cards = (...bottoms) => bottoms.map((bottom) => ({ getBoundingClientRect: () => ({ bottom }) }));

test('limits visible complete cards using actual variable heights and gaps', () => {
    assert.equal(visibleItemsHeight(cards(180, 320, 410), 2, 100), 220);
    assert.equal(visibleItemsHeight(cards(180, 320, 410), 5, 100), 310);
    assert.equal(visibleItemsHeight([], 5, 0), null);
});

test('scrolling the list does not change the calculated content height', () => {
    assert.equal(visibleItemsHeight(cards(130, 270, 360), 2, 50), 220);
});

test('bounds item counts and rounds fractional pixel heights', () => {
    assert.equal(visibleItemsHeight(cards(100.3, 160.5), 1, 0), 101);
    assert.equal(visibleItemsHeight(cards(100, 160), -1, 0), 100);
    assert.equal(visibleItemsHeight(cards(100, 160), 1.7, 0), 100);
    assert.equal(visibleItemsHeight(cards(...Array.from({ length: 30 }, (_, index) => (index + 1) * 10)), 50, 0), 200);
});

test('observer cleanup is safe when a component is removed before initialization', () => {
    const component = boundedItemList(5);
    let initialize;
    component.$nextTick = (callback) => { initialize = callback; };
    component.init();
    component.destroy();
    assert.doesNotThrow(() => initialize());
});
