import { describe, expect, it } from 'vitest';
import { focusFromPointer, nudgeFocus, panFocus, widthFromPointer } from './image-layout';

describe('widthFromPointer', () => {
    it('is the dragged edge as a rounded percentage of the column, clamped to 10–100', () => {
        expect(widthFromPointer(350, 100, 500)).toBe(50);
        expect(widthFromPointer(333, 100, 500)).toBe(47);
        expect(widthFromPointer(110, 100, 500)).toBe(10);
        expect(widthFromPointer(2000, 100, 500)).toBe(100);
        expect(widthFromPointer(50, 100, 500)).toBe(10);
    });

    it('has nothing to measure against in a column of no width', () => {
        expect(widthFromPointer(10, 0, 0)).toBeNull();
    });
});

describe('focusFromPointer', () => {
    const rect = { left: 10, top: 20, width: 200, height: 100 };

    it('is the pointer position inside the box, in percent', () => {
        expect(focusFromPointer(110, 70, rect)).toEqual({ focusX: 50, focusY: 50 });
        expect(focusFromPointer(10, 20, rect)).toEqual({ focusX: 0, focusY: 0 });
        expect(focusFromPointer(60, 95, rect)).toEqual({ focusX: 25, focusY: 75 });
    });

    it('clamps outside the box and refuses an empty box', () => {
        expect(focusFromPointer(-50, 500, rect)).toEqual({ focusX: 0, focusY: 100 });
        expect(focusFromPointer(5, 5, { left: 0, top: 0, width: 0, height: 10 })).toBeNull();
    });
});

describe('panFocus', () => {
    it('moves the focus against the drag, in percent of the box', () => {
        expect(panFocus({ focusX: 50, focusY: 50 }, 40, -20, 200, 100)).toEqual({ focusX: 30, focusY: 70 });
    });

    it('clamps to 0–100 and ignores an axis of no size', () => {
        expect(panFocus({ focusX: 10, focusY: 90 }, 400, -400, 200, 0)).toEqual({ focusX: 0, focusY: 90 });
    });
});

describe('nudgeFocus', () => {
    it('moves the focus by one step per arrow key, clamped', () => {
        expect(nudgeFocus({ focusX: 50, focusY: 50 }, 'ArrowRight')).toEqual({ focusX: 55, focusY: 50 });
        expect(nudgeFocus({ focusX: 50, focusY: 2 }, 'ArrowUp')).toEqual({ focusX: 50, focusY: 0 });
        expect(nudgeFocus({ focusX: 50, focusY: 50 }, 'Enter')).toBeNull();
    });
});
