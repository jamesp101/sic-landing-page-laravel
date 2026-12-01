/**
 * Pointer maths of the Image Block's size and crop controls, shared by the Inspector (Width, Focus point) and the
 * canvas (the resize handle, panning): pure, so it is tested without a DOM.
 */

/** Narrowest and widest `displayWidth` (percent of the column). */
export const IMAGE_WIDTH = { min: 10, max: 100 } as const;

/** Arrow-key step of the focus point, in percent. */
export const FOCUS_STEP = 5;

const clamp = (value: number, min: number, max: number) => Math.min(max, Math.max(min, value));

/**
 * The `displayWidth` for a figure whose right edge is dragged to `pointerX`: the distance from the figure's left edge
 * `left` as a percentage of the column width `columnWidth`, rounded and clamped to 10–100. `null` for a column of no
 * width (nothing to measure against).
 */
export function widthFromPointer(pointerX: number, left: number, columnWidth: number): number | null {
    if (!(columnWidth > 0)) return null;
    return clamp(Math.round(((pointerX - left) / columnWidth) * 100), IMAGE_WIDTH.min, IMAGE_WIDTH.max);
}

/** The focus point (percent of the image, 0–100 each) under a pointer at `x, y` over a box at `rect`. */
export function focusFromPointer(
    x: number,
    y: number,
    rect: { left: number; top: number; width: number; height: number },
): { focusX: number; focusY: number } | null {
    if (!(rect.width > 0) || !(rect.height > 0)) return null;
    return {
        focusX: clamp(Math.round(((x - rect.left) / rect.width) * 100), 0, 100),
        focusY: clamp(Math.round(((y - rect.top) / rect.height) * 100), 0, 100),
    };
}

/**
 * Panning a cropped image: dragging the picture by `dx, dy` pixels over a box `width × height` moves what shows the
 * other way, so the focus point moves against the drag (in percent of the box). Clamped to 0–100.
 */
export function panFocus(
    start: { focusX: number; focusY: number },
    dx: number,
    dy: number,
    width: number,
    height: number,
): { focusX: number; focusY: number } {
    const moveX = width > 0 ? (dx / width) * 100 : 0;
    const moveY = height > 0 ? (dy / height) * 100 : 0;
    return {
        focusX: clamp(Math.round(start.focusX - moveX), 0, 100),
        focusY: clamp(Math.round(start.focusY - moveY), 0, 100),
    };
}

/** The focus point after an arrow key (`null` for any other key). */
export function nudgeFocus(
    focus: { focusX: number; focusY: number },
    key: string,
): { focusX: number; focusY: number } | null {
    const step = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }[key];
    if (!step) return null;
    return {
        focusX: clamp(focus.focusX + step[0] * FOCUS_STEP, 0, 100),
        focusY: clamp(focus.focusY + step[1] * FOCUS_STEP, 0, 100),
    };
}
