const TABBABLE =
    'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

interface Panel {
    node: HTMLElement;
    /** Where focus goes back to when the panel closes. */
    previous: HTMLElement | null;
}

/** Open panels, innermost last: only the innermost one keeps focus (a confirm dialog opened from a drawer). */
const open: Panel[] = [];

function tabbables(root: HTMLElement): HTMLElement[] {
    return [...root.querySelectorAll<HTMLElement>(TABBABLE)].filter((el) => el.getClientRects().length > 0);
}

/**
 * Svelte action for a modal panel: moves focus in (unless something inside already has it), keeps Tab and
 * focus inside while it is the innermost open panel, and gives focus back to the element that had it
 * before the panel opened.
 */
export function focusScope(node: HTMLElement) {
    const panel: Panel = {
        node,
        previous: document.activeElement instanceof HTMLElement ? document.activeElement : null,
    };
    open.push(panel);
    if (!node.contains(document.activeElement)) (tabbables(node)[0] ?? node).focus();

    function onKeydown(event: KeyboardEvent) {
        if (event.key !== 'Tab') return;
        const items = tabbables(node);
        if (items.length === 0) {
            event.preventDefault();
            node.focus();
            return;
        }
        const first = items[0];
        const last = items[items.length - 1];
        const active = document.activeElement;
        if (event.shiftKey && (active === first || active === node)) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && active === last) {
            event.preventDefault();
            first.focus();
        }
    }

    function onFocusin(event: FocusEvent) {
        if (open.at(-1)?.node !== node) return;
        if (event.target instanceof Node && !node.contains(event.target)) (tabbables(node)[0] ?? node).focus();
    }

    node.addEventListener('keydown', onKeydown);
    document.addEventListener('focusin', onFocusin);
    return {
        destroy() {
            node.removeEventListener('keydown', onKeydown);
            document.removeEventListener('focusin', onFocusin);
            const index = open.indexOf(panel);
            const wasInnermost = index === open.length - 1;
            open.splice(index, 1);
            if (!wasInnermost) {
                // Closed under a panel opened from inside it (a "Discard changes?" dialog that closes its overlay):
                // that panel gives focus back where this one would have, not to an element that is now gone.
                for (const above of open.slice(index)) {
                    if (above.previous === null || node.contains(above.previous)) above.previous = panel.previous;
                }
                return;
            }
            // Give focus back only when it is still ours or lost; an outer panel or the page may have taken it.
            const active = document.activeElement;
            const focusLost = active === null || active === document.body || node.contains(active);
            if (focusLost && panel.previous?.isConnected) panel.previous.focus();
        },
    };
}
