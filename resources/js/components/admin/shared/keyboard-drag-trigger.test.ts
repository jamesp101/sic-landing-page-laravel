import { setKeyboardDragTrigger } from 'svelte-dnd-action';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { claimKeyboardDragTrigger } from './keyboard-drag-trigger';

vi.mock('svelte-dnd-action', () => ({ setKeyboardDragTrigger: vi.fn() }));

const trigger = vi.mocked(setKeyboardDragTrigger);

// Every test releases all its claims, so the module's count starts each test at zero.
describe('claimKeyboardDragTrigger', () => {
    afterEach(() => trigger.mockClear());

    it('sets Space for the first claim and puts the default back when it is released', () => {
        const release = claimKeyboardDragTrigger();
        expect(trigger.mock.calls).toEqual([['space']]);
        release();
        expect(trigger.mock.calls).toEqual([['space'], [null]]);
    });

    it('keeps Space while another claim is held, whichever is released first', () => {
        const first = claimKeyboardDragTrigger();
        const second = claimKeyboardDragTrigger();
        expect(trigger.mock.calls).toEqual([['space']]);
        first();
        expect(trigger.mock.calls).toEqual([['space']]);
        second();
        expect(trigger.mock.calls).toEqual([['space'], [null]]);
    });

    it('ignores a second release of the same claim', () => {
        const first = claimKeyboardDragTrigger();
        const second = claimKeyboardDragTrigger();
        first();
        first();
        expect(trigger.mock.calls).toEqual([['space']]);
        second();
        second();
        expect(trigger.mock.calls).toEqual([['space'], [null]]);

        // The count is back at zero: the next claim sets Space again.
        const third = claimKeyboardDragTrigger();
        expect(trigger.mock.calls).toEqual([['space'], [null], ['space']]);
        third();
    });
});
