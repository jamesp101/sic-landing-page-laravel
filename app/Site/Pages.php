<?php

namespace App\Site;

use App\Models\Department;
use App\Models\Page;
use App\Pages\PageRoles;
use App\Storage\Storage;
use App\Support\Site;
use Illuminate\Database\Eloquent\Builder;

/**
 * The public Page reads. Page view: ['id', 'title', 'slug', 'role' (`home`, `landing` or null), 'href', 'seoTitle',
 * 'seoDescription', 'imageUrl', 'isPublished', 'updatedAt', 'searchText' (the plain text of the Page's document),
 * 'slideImage' (the first Slide of its Carousel Block, null without one)]. `href` is the address the Page is known by
 * ({@see address()}).
 *
 * A Page shows its document ({@see PageDocument}: `document`, `needsHeading`, and `members`, what its first Org chart
 * Block read). A Page whose `content` is null shows an empty document: only the visually hidden h1.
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

    /** The page heading of the home page and of a Department page (what the Block holding the h1 prints). */
    public static function defaultTitle(?array $department): string
    {
        return $department === null ? Site::SITE['name'].' — '.Site::SITE['motto'] : $department['name'];
    }

    /**
     * The Published Page at `/{slug}` (`$departmentSlug` null) or `/departments/{departmentSlug}/{slug}`; null for a
     * Draft or an unknown address. The Page is looked up first, so an unknown address costs one query.
     *
     * @return array{page: array, department: ?array, document: array, needsHeading: bool, heading: string, layout: array, members: ?array}|null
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
     * `$headingTitle` replaces the Page title as the page heading (`heading`: what the Block holding the h1, or the
     * view's hidden h1, prints). `$isHome` spares the role lookup when the caller already knows (the home page read).
     * A Main site Page reads the Home Page's id at most once, and the layout's Navigation links reuse it.
     *
     * @return array{page: array, department: ?array, document: array{parts: list<array{frame: string, html: string}>, hasAlbum: bool, itemLists: list<array>}, needsHeading: bool, heading: string, layout: array, members: ?array}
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
        [
            'document' => $document,
            'needsHeading' => $needsHeading,
            'members' => $members,
            'slideImage' => $slideImage,
        ] = PageDocument::read($page, $headingTitle ?? $page->title, $department, $layout);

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
                'searchText' => (string) $page->search_text,
                'slideImage' => $slideImage,
            ],
            'department' => $department,
            'document' => $document,
            'needsHeading' => $needsHeading,
            'heading' => $headingTitle ?? $page->title,
            'layout' => $layout,
            'members' => $members,
        ];
    }
}
