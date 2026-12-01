<?php

declare(strict_types=1);

namespace App\Content\Blocks;

use App\Content\Js;

/**
 * A Block's anchor: the optional `anchor` of the Block itself (beside `id`, `type` and `props`), printed as the `id`
 * of its root element so `#anchor` links scroll to it. Stored trimmed and lower-cased; an empty one is no anchor
 * (the key is left out). Twin: `lib/blocks/anchors.ts`.
 */
final class Anchors
{
    public const FORMAT = 'Use 1 to 64 lowercase letters, digits and dashes, starting with a letter.';

    public const RESERVED_MESSAGE = 'The site already uses this anchor. Choose another.';

    public const DUPLICATE = 'This anchor is already used by another element.';

    /** Ids the site layout and the data Block partials print. */
    public const RESERVED = [
        'main', 'org-chart', 'departments', 'primary-menu', 'footer-links', 'footer-departments', 'related-heading',
        'event-details', 'filter-search', 'filter-department', 'filter-sort', 'not-found-search', 'sic-root',
    ];

    /** Prefixes of ids the site prints (`section-<key>-heading`, `submenu-<label>`). */
    public const RESERVED_PREFIXES = ['section-', 'submenu-'];

    /** The stored form of a typed anchor: trimmed and lower-cased (`''` = none). */
    public static function normalise(string $anchor): string
    {
        return mb_strtolower(Js::trim($anchor));
    }

    /** Why a normalised anchor cannot be stored, or null when it can (`''` can: it is no anchor). */
    public static function issue(string $anchor): ?string
    {
        if ($anchor === '') {
            return null;
        }
        if (preg_match('/^[a-z][a-z0-9-]{0,63}$/D', $anchor) !== 1) {
            return self::FORMAT;
        }
        if (in_array($anchor, self::RESERVED, true)) {
            return self::RESERVED_MESSAGE;
        }
        foreach (self::RESERVED_PREFIXES as $prefix) {
            if (str_starts_with($anchor, $prefix)) {
                return self::RESERVED_MESSAGE;
            }
        }

        return null;
    }
}
