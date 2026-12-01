/**
 * svelte-dnd-action's keyboard drag trigger is one global setting, but several dnd hosts can share a screen (the
 * page editor mounts one Block editor per Rich content section). Each host claims the trigger here instead of
 * setting it: the first claim sets Space, the last release puts the library default back (`null`), so removing one
 * host leaves the others as they were.
 */
import { setKeyboardDragTrigger } from 'svelte-dnd-action';

let claims = 0;

/** Claims the keyboard drag trigger (`'space'`) for one host. Returns its release; a second call does nothing. */
export function claimKeyboardDragTrigger(): () => void {
    if (claims++ === 0) setKeyboardDragTrigger('space');
    let released = false;
    return () => {
        if (released) return;
        released = true;
        if (--claims === 0) setKeyboardDragTrigger(null);
    };
}
