<?php

namespace App\Site;

use App\Carousel\Slides;
use App\Models\Page;
use App\Models\PageSection;
use App\Pages\DefaultLayouts;
use App\Pages\SectionTypes;
use App\Support\Site;
use Closure;

/**
 * The sections of a public Page with the data each one prints, in display order. The Blade partials under
 * `components/site/sections` only print what arrives here.
 *
 * Section view: ['key' => string, 'type' => string, 'first' => bool (the first section of its type on the Page:
 * only it carries the type's anchor id, so `#departments` and `#org-chart` stay unique)] plus, by type:
 * - banner: 'eyebrow', 'title', 'lead', 'level' (`h1` for the Page's first Banner, `h2` after)
 * - rich: 'content', 'searchText' (its stored plain text, `''` when it has none: the page SEO's content description)
 * - carousel: 'slides', 'pageTitle' (visually hidden h1, or null), 'brandHero', 'tall', 'label'
 * - posts: 'posts', 'postCount' (null on the Main site), 'heading' (string: the stored heading, else the usual one
 *   of the Main site or of a Department), 'department' (?['id', 'name'])
 * - org-chart: 'members', 'heading' (?string: null prints the usual heading)
 * - departments: 'departments', 'heading' (?string: null prints the usual heading)
 * - downloads: 'files', 'heading' (string: the stored heading, else 'Downloads'), 'href'
 *
 * One h1 per Page: the first Banner prints it. Without a Banner the first Carousel carries it (visually hidden
 * above its Slides, or the brand hero on a Main site Page without Slides). `needsHeading` is true when no section
 * did, and the page view prints a visually hidden h1 itself.
 *
 * One image per Page loads eagerly with high fetch priority (`assignPriority`): every carousel view also carries
 * 'priority' (bool) and every posts view 'priorityIndex' (?int, the index of the card whose image takes the slot).
 *
 * Repeated sections share one read per build: every Carousel prints the same Slides, every Org chart the same
 * Members, and the Posts and Downloads lists are cut from one newest-first list read at the widest limit on the
 * Page (the Department's Post count is read once too). The memo keys carry no scope: one build has one Department.
 */
final class PageSections
{
    /** The Posts heading on the Main site when the section stores none. */
    private const POSTS_HEADING_MAIN = 'Latest from San Isidro';

    /** The Posts heading on a Department page when the section stores none. */
    private const POSTS_HEADING_DEPARTMENT = 'Announcements & events';

    /** The Downloads heading when the section stores none. */
    private const DOWNLOADS_HEADING = 'Downloads';

    /**
     * The enabled sections of a stored Page.
     *
     * @return array{sections: list<array>, needsHeading: bool}
     */
    public static function ofPage(Page $page, ?array $department, array $layout, ?string $headingTitle = null): array
    {
        $specs = $page->sections()->where('is_enabled', true)->get(['id', 'type', 'settings', 'content', 'search_text'])
            ->map(fn (PageSection $section): array => [
                'key' => (string) $section->id,
                'type' => $section->type,
                'settings' => $section->settings,
                'content' => $section->content,
                'searchText' => $section->search_text,
            ])->all();

        return self::build($specs, $headingTitle ?? $page->title, $department, $layout);
    }

    /**
     * The built-in sections of the home page (`$department` null) or of a Department page: no stored rows. The
     * layouts and their settings come from {@see DefaultLayouts}, which also seeds new landing Pages.
     *
     * @return array{sections: list<array>, needsHeading: bool}
     */
    public static function defaults(?array $department, array $layout): array
    {
        $specs = [];
        foreach ($department === null ? DefaultLayouts::HOME : DefaultLayouts::DEPARTMENT as $index => $type) {
            $specs[] = [
                'key' => "default-{$index}",
                'type' => $type,
                'settings' => DefaultLayouts::settings($type),
                'content' => null,
            ];
        }

        return self::build($specs, self::defaultTitle($department), $department, $layout);
    }

    /** The page heading of the home page and of a Department page (the Carousel's visually hidden h1). */
    public static function defaultTitle(?array $department): string
    {
        return $department === null ? Site::SITE['name'].' — '.Site::SITE['motto'] : $department['name'];
    }

    /**
     * Sections that are not stored: the Page editor's live preview (`App\Site\SectionPreview`). `$specs` are the
     * enabled sections only, in display order; the h1, the anchors and the data follow the same rules as a stored Page.
     *
     * @param  list<array{key: string, type: string, settings: mixed, content: ?string}>  $specs
     * @return array{sections: list<array>, needsHeading: bool}
     */
    public static function ofSpecs(array $specs, string $title, ?array $department, array $layout): array
    {
        return self::build($specs, $title, $department, $layout);
    }

    /**
     * @param  list<array{key: string, type: string, settings: mixed, content: ?string, searchText?: ?string}>  $specs
     * @return array{sections: list<array>, needsHeading: bool}
     */
    private static function build(array $specs, string $title, ?array $department, array $layout): array
    {
        $specs = array_values(array_filter($specs, fn (array $spec): bool => SectionTypes::isType($spec['type'])
            && ($department !== null || ! SectionTypes::departmentOnly($spec['type']))));
        $specs = array_map(fn (array $spec): array => [...$spec, 'settings' => SectionTypes::normalise($spec['type'], $spec['settings'])], $specs);
        $widest = self::widestLimits($specs);
        $fetched = [];
        $hasBanner = in_array(SectionTypes::BANNER, array_column($specs, 'type'), true);
        $departmentId = $department['id'] ?? null;
        $headed = false;
        $seen = [];
        $sections = [];

        foreach ($specs as $spec) {
            $settings = $spec['settings'];
            $data = [];
            switch ($spec['type']) {
                case SectionTypes::BANNER:
                    $intro = $settings['departmentIntro'] && $department !== null;
                    $data = [
                        'eyebrow' => $intro ? 'Department' : $settings['eyebrow'],
                        'title' => $intro ? $department['name'] : ($settings['title'] ?? $title),
                        'lead' => $intro ? $department['description'] : $settings['lead'],
                        'level' => $headed ? 'h2' : 'h1',
                    ];
                    $headed = true;
                    break;
                case SectionTypes::RICH:
                    $data = ['content' => $spec['content'], 'searchText' => (string) ($spec['searchText'] ?? '')];
                    break;
                case SectionTypes::CAROUSEL:
                    $slides = self::once($fetched, 'slides', fn (): array => Slides::findSlides(Slides::pageScope($departmentId)));
                    $pageTitle = null;
                    $brandHero = false;
                    if (! $hasBanner && ! $headed) {
                        if (count($slides) > 0) {
                            $pageTitle = $title;
                            $headed = true;
                        } elseif ($department === null) {
                            $brandHero = true;
                            $headed = true;
                        }
                    }
                    $data = [
                        'slides' => $slides,
                        'pageTitle' => $pageTitle,
                        'brandHero' => $brandHero,
                        'tall' => $department === null,
                        'label' => $department === null ? 'Featured highlights' : $department['name'].' highlights',
                    ];
                    break;
                case SectionTypes::POSTS:
                    $data = [
                        'posts' => array_slice(self::once($fetched, 'posts', fn (): array => Posts::newest($widest['posts'], $departmentId)), 0, $settings['limit']),
                        'postCount' => $departmentId === null ? null : self::once($fetched, 'postCount', fn (): int => Posts::listed()->where('department_id', $departmentId)->count()),
                        'heading' => $settings['heading'] ?? ($department === null ? self::POSTS_HEADING_MAIN : self::POSTS_HEADING_DEPARTMENT),
                        'department' => $department === null ? null : ['id' => $department['id'], 'name' => $department['name']],
                    ];
                    break;
                case SectionTypes::ORG_CHART:
                    $data = [
                        'members' => self::once($fetched, 'orgChart', fn (): array => DepartmentPages::orgChart($departmentId)),
                        'heading' => $settings['heading'],
                    ];
                    break;
                case SectionTypes::DEPARTMENTS:
                    $data = ['departments' => $layout['departments'], 'heading' => $settings['heading']];
                    break;
                case SectionTypes::DOWNLOADS:
                    $data = [
                        'files' => array_slice(self::once($fetched, 'downloads', fn (): array => Downloads::newest($widest['downloads'], $departmentId)), 0, $settings['limit']),
                        'heading' => $settings['heading'] ?? self::DOWNLOADS_HEADING,
                        'href' => PostFilters::downloadsHref(['departmentId' => $departmentId]),
                    ];
                    break;
            }
            $sections[] = ['key' => $spec['key'], 'type' => $spec['type'], 'first' => ! isset($seen[$spec['type']]), ...$data];
            $seen[$spec['type']] = true;
        }

        return ['sections' => self::assignPriority($sections), 'needsHeading' => ! $headed];
    }

    /**
     * The widest Posts and Downloads limit among the (normalised) specs, 0 when the Page has no such section.
     *
     * @param  list<array{type: string, settings: array}>  $specs
     * @return array{posts: int, downloads: int}
     */
    private static function widestLimits(array $specs): array
    {
        $widest = ['posts' => 0, 'downloads' => 0];
        foreach ($specs as $spec) {
            $list = match ($spec['type']) {
                SectionTypes::POSTS => 'posts',
                SectionTypes::DOWNLOADS => 'downloads',
                default => null,
            };
            if ($list !== null) {
                $widest[$list] = max($widest[$list], $spec['settings']['limit']);
            }
        }

        return $widest;
    }

    /**
     * The result of `$read` for `$key` in this build: read the first time it is asked for, then reused (an empty or
     * null result too).
     *
     * @param  array<string, mixed>  $fetched
     */
    private static function once(array &$fetched, string $key, Closure $read): mixed
    {
        if (! array_key_exists($key, $fetched)) {
            $fetched[$key] = $read();
        }

        return $fetched[$key];
    }

    /**
     * The Page's one high-priority image: the first Carousel with Slides wherever it sits; without one, the first brand
     * hero or pictured Post card in display order. Every other image stays lazy, and Block and Markdown images never
     * take the slot.
     *
     * @param  list<array>  $sections
     * @return list<array>
     */
    private static function assignPriority(array $sections): array
    {
        foreach ($sections as $i => $section) {
            if ($section['type'] === SectionTypes::CAROUSEL) {
                $sections[$i]['priority'] = false;
            } elseif ($section['type'] === SectionTypes::POSTS) {
                $sections[$i]['priorityIndex'] = null;
            }
        }

        foreach ($sections as $i => $section) {
            if ($section['type'] === SectionTypes::CAROUSEL && count($section['slides']) > 0) {
                $sections[$i]['priority'] = true;

                return $sections;
            }
        }

        foreach ($sections as $i => $section) {
            if ($section['type'] === SectionTypes::CAROUSEL && $section['brandHero']) {
                $sections[$i]['priority'] = true;

                return $sections;
            }
            if ($section['type'] === SectionTypes::POSTS) {
                foreach ($section['posts'] as $index => $post) {
                    if ($post['imageUrl']) {
                        $sections[$i]['priorityIndex'] = $index;

                        return $sections;
                    }
                }
            }
        }

        return $sections;
    }
}
