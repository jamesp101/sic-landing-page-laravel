<?php

namespace App\Site;

use App\Models\Department;
use App\Models\Page;
use App\Pages\PageRoles;
use App\Storage\Storage;
use Illuminate\Database\Eloquent\Builder;

/**
 * The public Page reads. Page view: ['id', 'title', 'slug', 'role' (`home`, `landing` or null), 'href', 'seoTitle',
 * 'seoDescription', 'imageUrl', 'isPublished', 'updatedAt']. `href` is the address the Page is known by
 * ({@see address()}). Sections arrive with the data they print ({@see PageSections}).
 */
final class Pages
{
    /** The Pages the public site may show: every Published Page. */
    public static function published(): Builder
    {
        return Page::query()->where('status', Page::PUBLISHED);
    }

    /**
     * The address a Page is known by: `/` for the Home Page, the Department's own address for its landing Page,
     * else the Page's own (`/{slug}`, or `/departments/{department}/{slug}`). The one rule for a Page's address:
     * the page view, its canonical URL and Navigation links that target the Page all use it.
     *
     * `$departmentSlug` and `$landingPageId` are those of the Page's Department (null on the Main site);
     * `$homePageId` is the Home Page's id (only read for a Main site Page).
     */
    public static function address(int $pageId, string $slug, ?string $departmentSlug, ?int $landingPageId, ?int $homePageId): string
    {
        if ($departmentSlug === null) {
            return $pageId === $homePageId ? '/' : SiteNav::pageHref($slug);
        }

        return $pageId === $landingPageId ? SiteNav::departmentHref($departmentSlug) : SiteNav::pageHref($slug, $departmentSlug);
    }

    /**
     * The Published Page at `/{slug}` (`$departmentSlug` null) or `/departments/{departmentSlug}/{slug}`; null for a
     * Draft or an unknown address. The Page is looked up first, so an unknown address costs one query.
     *
     * @return array{page: array, department: ?array, sections: list<array>, needsHeading: bool, heading: string, layout: array}|null
     */
    public static function read(?string $departmentSlug, string $slug): ?array
    {
        $query = self::published()->where('slug', $slug);
        if ($departmentSlug === null) {
            $query->whereNull('department_id');
        } else {
            $query->whereIn('department_id', Department::query()->select('id')->where('slug', $departmentSlug));
        }
        $page = $query->first();

        return $page ? self::present($page) : null;
    }

    /**
     * The view data of a Page whatever its status: the public read, the role reads and the admin preview.
     * `$headingTitle` replaces the Page title as the page heading (`heading`: what a section, or the view's hidden
     * h1, prints as the h1). `$isHome` spares the role lookup when the caller already knows (the home page read).
     * A Main site Page reads the Home Page's id at most once, and the layout's Navigation links reuse it.
     *
     * @return array{page: array, department: ?array, sections: list<array>, needsHeading: bool, heading: string, layout: array}
     */
    public static function present(Page $page, ?string $headingTitle = null, ?bool $isHome = null): array
    {
        $homeId = $page->department_id !== null ? false : match ($isHome) {
            true => $page->id,
            false => false,
            null => PageRoles::homePageId(),
        };
        $layout = SiteLayout::read($homeId);
        $department = null;
        foreach ($layout['departments'] as $summary) {
            if ($summary['id'] === $page->department_id) {
                $department = $summary;
            }
        }
        $role = match (true) {
            $department !== null => $department['landingPageId'] === $page->id ? PageRoles::LANDING : null,
            default => ($isHome ?? ($homeId === $page->id)) ? PageRoles::HOME : null,
        };
        ['sections' => $sections, 'needsHeading' => $needsHeading] = PageSections::ofPage($page, $department, $layout, $headingTitle);

        return [
            'page' => [
                'id' => $page->id,
                'title' => $page->title,
                'slug' => $page->slug,
                'role' => $role,
                'href' => self::address(
                    $page->id,
                    $page->slug,
                    $department['slug'] ?? null,
                    $department['landingPageId'] ?? null,
                    $role === PageRoles::HOME ? $page->id : null,
                ),
                'seoTitle' => $page->seo_title,
                'seoDescription' => $page->seo_description,
                'imageUrl' => Storage::publicUrl($page->image_path),
                'isPublished' => $page->isPublished(),
                'updatedAt' => $page->updated_at,
            ],
            'department' => $department,
            'sections' => $sections,
            'needsHeading' => $needsHeading,
            'heading' => $headingTitle ?? $page->title,
            'layout' => $layout,
        ];
    }
}
