<?php

namespace App\Site;

use App\Models\NavigationLink;
use App\Models\Page;
use App\Pages\PageRoles;

/**
 * The layout's one input (`<x-layouts.public :layout>`): ['navLinks' => list<nav link view>, 'departments' => list<department summary>].
 * Every page read computes it after its own row lookup, so an unknown slug costs one query.
 */
final class SiteLayout
{
    /**
     * `$homePageId` is the Home Page's id when the caller already knows it (null: no Home Page); `false` leaves
     * {@see navLinks()} to read it, and only when a link targets a Main site Page.
     *
     * @return array{navLinks: list<array>, departments: list<array>}
     */
    public static function read(int|null|false $homePageId = false): array
    {
        return ['navLinks' => self::navLinks($homePageId), 'departments' => DepartmentPages::summaries()];
    }

    /**
     * Active Navigation links with their active children: one flat query, nested in memory.
     *
     * A link that targets a Page (`page_id`) gets the Page's current address as its `url`, so it follows a slug
     * change, and is left out while the Page is a Draft or no longer exists. A top-level link that still has
     * visible sub-links stays (it opens a dropdown; its own address is not used). The Home Page's id is read only
     * when a link targets a Main site Page and the caller did not pass it (`$homePageId` false; null: no Home Page).
     *
     * @return list<array{id: int, label: string, url: string, children: list<array>}>
     */
    public static function navLinks(int|null|false $homePageId = false): array
    {
        $rows = NavigationLink::query()
            ->leftJoin('pages', 'pages.id', '=', 'navigation_links.page_id')
            ->leftJoin('departments', 'departments.id', '=', 'pages.department_id')
            ->where('navigation_links.is_active', true)
            ->orderBy('navigation_links.order')->orderBy('navigation_links.id')
            ->get([
                'navigation_links.id', 'navigation_links.label', 'navigation_links.url', 'navigation_links.parent_id', 'navigation_links.page_id',
                'pages.slug as page_slug', 'pages.status as page_status',
                'departments.slug as page_department_slug', 'departments.landing_page_id as page_landing_id',
            ]);

        $homeId = $homePageId;
        /** The link's address, or null when its Page cannot be shown. */
        $url = function (NavigationLink $row) use (&$homeId): ?string {
            if ($row->page_id === null) {
                return $row->url;
            }
            if ($row->page_status !== Page::PUBLISHED) {
                return null;
            }
            if ($row->page_department_slug === null && $homeId === false) {
                $homeId = PageRoles::homePageId();
            }

            return Pages::address(
                $row->page_id,
                $row->page_slug,
                $row->page_department_slug,
                $row->page_landing_id === null ? null : (int) $row->page_landing_id,
                $homeId === false ? null : $homeId,
            );
        };

        $roots = [];
        $hidden = [];
        foreach ($rows as $row) {
            if ($row->parent_id === null) {
                $address = $url($row);
                $roots[$row->id] = ['id' => $row->id, 'label' => $row->label, 'url' => $address ?? $row->url, 'children' => []];
                if ($address === null) {
                    $hidden[$row->id] = true;
                }
            }
        }
        foreach ($rows as $row) {
            if ($row->parent_id !== null && isset($roots[$row->parent_id])) {
                $address = $url($row);
                if ($address !== null) {
                    $roots[$row->parent_id]['children'][] = ['id' => $row->id, 'label' => $row->label, 'url' => $address, 'children' => []];
                }
            }
        }

        return array_values(array_filter($roots, fn (array $root): bool => ! isset($hidden[$root['id']]) || $root['children'] !== []));
    }
}
