<?php

namespace App\Pages;

/**
 * The built-in section layouts: what `/` shows while no Page holds the Home role, what `/departments/{slug}` shows
 * while the Department has no landing Page, and what a new landing Page starts with. One list per layout, so the
 * default page and a seeded landing Page print the same parts in the same order.
 */
final class DefaultLayouts
{
    /** The home page layout. */
    public const HOME = [SectionTypes::CAROUSEL, SectionTypes::DEPARTMENTS, SectionTypes::POSTS];

    /** A Department page layout. */
    public const DEPARTMENT = [SectionTypes::CAROUSEL, SectionTypes::BANNER, SectionTypes::ORG_CHART, SectionTypes::POSTS];

    /** The settings a section of `$type` has in a built-in layout: the Banner introduces the Department. */
    public static function settings(string $type): array
    {
        return SectionTypes::normalise($type, $type === SectionTypes::BANNER ? ['departmentIntro' => true] : []);
    }
}
