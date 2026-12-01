/**
 * A Block's anchor: the optional `anchor` of the Block itself (beside `id`, `type` and `props`), printed as the `id`
 * of its root element so `#anchor` links scroll to it. Stored trimmed and lower-cased; an empty one is no anchor
 * (the key is left out). Twin: `App\Content\Blocks\Anchors`.
 */

export const ANCHOR_FORMAT = 'Use 1 to 64 lowercase letters, digits and dashes, starting with a letter.';
export const ANCHOR_RESERVED = 'The site already uses this anchor. Choose another.';
export const ANCHOR_DUPLICATE = 'This anchor is already used by another element.';

/** Ids the site layout and the data Block partials print. */
export const RESERVED_ANCHORS: readonly string[] = [
    'main',
    'org-chart',
    'departments',
    'primary-menu',
    'footer-links',
    'footer-departments',
    'related-heading',
    'event-details',
    'filter-search',
    'filter-department',
    'filter-sort',
    'not-found-search',
    'sic-root',
];

/** Prefixes of ids the site prints (`section-<key>-heading`, `submenu-<label>`). */
export const RESERVED_ANCHOR_PREFIXES: readonly string[] = ['section-', 'submenu-'];

/** The stored form of a typed anchor: trimmed and lower-cased (`''` = none). */
export function normaliseAnchor(anchor: string): string {
    return anchor.trim().toLowerCase();
}

/** Why a normalised anchor cannot be stored, or null when it can (`''` can: it is no anchor). */
export function anchorIssue(anchor: string): string | null {
    if (anchor === '') return null;
    if (!/^[a-z][a-z0-9-]{0,63}$/.test(anchor)) return ANCHOR_FORMAT;
    if (RESERVED_ANCHORS.includes(anchor) || RESERVED_ANCHOR_PREFIXES.some((prefix) => anchor.startsWith(prefix)))
        return ANCHOR_RESERVED;
    return null;
}
