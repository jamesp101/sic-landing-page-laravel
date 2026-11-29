<?php

namespace App\Pages;

use App\Carousel\JsText;

/**
 * Page section types: their names (palette order), labels and the settings each type keeps. Twin of
 * `resources/js/lib/page-sections.ts`; `tests/Unit/Pages/fixtures/section-types.json` holds both to the same rules.
 *
 * Settings per type: `banner` ['eyebrow' => ?string, 'title' => ?string, 'lead' => ?string, 'departmentIntro' => bool];
 * `posts` and `downloads` ['limit' => int, 'heading' => ?string]; `org-chart` and `departments` ['heading' => ?string]
 * (null prints the usual heading); `rich` and `carousel` keep none.
 */
final class SectionTypes
{
    public const BANNER = 'banner';

    public const RICH = 'rich';

    public const CAROUSEL = 'carousel';

    public const POSTS = 'posts';

    public const ORG_CHART = 'org-chart';

    public const DEPARTMENTS = 'departments';

    public const DOWNLOADS = 'downloads';

    public const TYPES = [self::BANNER, self::RICH, self::CAROUSEL, self::POSTS, self::ORG_CHART, self::DEPARTMENTS, self::DOWNLOADS];

    public const LABELS = [
        self::BANNER => 'Banner',
        self::RICH => 'Rich content',
        self::CAROUSEL => 'Carousel',
        self::POSTS => 'Posts list',
        self::ORG_CHART => 'Org chart',
        self::DEPARTMENTS => 'Departments cards',
        self::DOWNLOADS => 'Downloads list',
    ];

    /** How many Posts a `posts` section lists. */
    public const POSTS_LIMIT = ['min' => 3, 'max' => 12, 'default' => 6];

    /** How many Downloads a `downloads` section lists. */
    public const DOWNLOADS_LIMIT = ['min' => 3, 'max' => 24, 'default' => 6];

    public static function isType(mixed $value): bool
    {
        return is_string($value) && in_array($value, self::TYPES, true);
    }

    /** True for the type that carries Rich content. */
    public static function hasContent(string $type): bool
    {
        return $type === self::RICH;
    }

    /** True for a type only a Department's Page may hold. */
    public static function departmentOnly(string $type): bool
    {
        return $type === self::ORG_CHART;
    }

    /** The settings of a new section of `$type`. */
    public static function defaults(string $type): array
    {
        return self::normalise($type, null);
    }

    /**
     * The settings of `$type` read from `$raw`: only the type's own keys, each coerced (text trimmed, empty text
     * null, limits clamped, anything else the default). Lengths are not cut here: they are validation rules.
     */
    public static function normalise(string $type, mixed $raw): array
    {
        $input = is_array($raw) ? $raw : [];

        return match ($type) {
            self::BANNER => [
                'eyebrow' => self::text($input['eyebrow'] ?? null),
                'title' => self::text($input['title'] ?? null),
                'lead' => self::text($input['lead'] ?? null),
                'departmentIntro' => ($input['departmentIntro'] ?? null) === true,
            ],
            self::POSTS => [
                'limit' => self::limit($input['limit'] ?? null, self::POSTS_LIMIT),
                'heading' => self::text($input['heading'] ?? null),
            ],
            self::DOWNLOADS => [
                'limit' => self::limit($input['limit'] ?? null, self::DOWNLOADS_LIMIT),
                'heading' => self::text($input['heading'] ?? null),
            ],
            self::ORG_CHART, self::DEPARTMENTS => ['heading' => self::text($input['heading'] ?? null)],
            default => [],
        };
    }

    private static function text(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $trimmed = JsText::trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    /** @param  array{min: int, max: int, default: int}  $range */
    private static function limit(mixed $value, array $range): int
    {
        // JavaScript `Number.isInteger`: a whole float (6.0 from JSON) counts.
        // Clamped before the cast: a float beyond the integer range would not convert to a defined integer.
        if (is_float($value) && is_finite($value) && floor($value) === $value) {
            $value = (int) max($range['min'], min($range['max'], $value));
        }
        if (! is_int($value)) {
            return $range['default'];
        }

        return max($range['min'], min($range['max'], $value));
    }
}
