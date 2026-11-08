import assert from 'node:assert/strict';
import test from 'node:test';
import { characterImageDialog } from '../../resources/js/character-image-dialog.js';

const dialog = () => {
    const state = characterImageDialog();
    state.$wire = { showModal: true, closeCalls: 0, closeModal() { this.closeCalls++; } };

    return state;
};

test('successful save closes only after four seconds', (context) => {
    context.mock.timers.enable({ apis: ['setTimeout'] });
    const state = dialog();
    state.scheduleClose();
    context.mock.timers.tick(3999);
    assert.equal(state.$wire.closeCalls, 0);
    context.mock.timers.tick(1);
    assert.equal(state.$wire.closeCalls, 1);
    assert.equal(state.closeTimer, null);
});

test('new selection, modal reopening or dismissal cancels the pending timer', (context) => {
    context.mock.timers.enable({ apis: ['setTimeout'] });
    const state = dialog();
    state.scheduleClose();
    context.mock.timers.tick(2000);
    state.cancelClose();
    context.mock.timers.tick(5000);
    assert.equal(state.$wire.closeCalls, 0);
    assert.equal(state.closeTimer, null);
});

test('a later successful save restarts rather than duplicates the timer', (context) => {
    context.mock.timers.enable({ apis: ['setTimeout'] });
    const state = dialog();
    state.scheduleClose();
    context.mock.timers.tick(3000);
    state.scheduleClose();
    context.mock.timers.tick(1000);
    assert.equal(state.$wire.closeCalls, 0);
    context.mock.timers.tick(3000);
    assert.equal(state.$wire.closeCalls, 1);
});

test('closed or uploading modals are not interrupted by a stale callback', (context) => {
    context.mock.timers.enable({ apis: ['setTimeout'] });
    const state = dialog();
    state.scheduleClose();
    state.$wire.showModal = false;
    context.mock.timers.tick(4000);
    assert.equal(state.$wire.closeCalls, 0);
    state.$wire.showModal = true;
    state.uploading = true;
    state.scheduleClose();
    context.mock.timers.tick(4000);
    assert.equal(state.$wire.closeCalls, 0);
});

test('destroying the component clears the timer', (context) => {
    context.mock.timers.enable({ apis: ['setTimeout'] });
    const state = dialog();
    state.scheduleClose();
    state.destroy();
    context.mock.timers.tick(4000);
    assert.equal(state.$wire.closeCalls, 0);
});
