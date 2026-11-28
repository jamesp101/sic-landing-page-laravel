<?php

namespace App\Site;

use App\Carousel\Slides;
use App\Models\Page;
use App\Models\PageSection;
use App\Pages\SectionTypes;
use App\Support\Site;

/**
 * The sections of a public Page with the data each one prints, in display order. The Blade partials under
 * `components/site/sections` only print what arrives here.
 *
 * Section view: ['key' => string, 'type' => string, 'first' => bool (the first section of its type on the Page:
 * only it carries the type's anchor id, so `#departments` and `#org-chart` stay unique)] plus, by type:
 * - banner: 'eyebrow', 'title', 'lead', 'level' (`h1` for the Page's first Banner, `h2` after)
 * - rich: 'content'
 * - carousel: 'slides', 'pageTitle' (visually hidden h1, or null), 'brandHero', 'tall', 'label'
 * - posts: 'posts', 'postCount' (null on the Main site), 'heading', 'department' (?['id', 'name'])
 * - org-chart: 'members'
 * - departments: 'departments'
 * - downloads: 'files', 'heading', 'href'
 *
 * One h1 per Page: the first Banner prints it. Without a Banner the first Carousel carries it (visually hidden
 * above its Slides, or the brand hero on a Main site Page without Slides). `needsHeading` is true when no section
 * did, and the page view prints a visually hidden h1 itself.
 */
final class PageSections
{
    /** What `/` shows while no Page holds the Home role. */
    public const HOME_DEFAULT = [SectionTypes::CAROUSEL, SectionTypes::DEPARTMENTS, SectionTypes::POSTS];

    /** What `/departments/{slug}` shows while the Department has no landing Page. */
    public const DEPARTMENT_DEFAULT = [SectionTypes::CAROUSEL, SectionTypes::BANNER, SectionTypes::ORG_CHART, SectionTypes::POSTS];

    /**
     * The enabled sections of a stored Page.
     *
     * @return array{sections: list<array>, needsHeading: bool}
     */
    public static function ofPage(Page $page, ?array $department, array $layout, ?string $headingTitle = null): array
    {
        $specs = $page->sections()->where('is_enabled', true)->get(['id', 'type', 'settings', 'content'])
            ->map(fn (PageSection $section): array => [
                'key' => (string) $section->id,
                'type' => $section->type,
                'settings' => $section->settings,
                'content' => $section->content,
            ])->all();

        return self::build($specs, $headingTitle ?? $page->title, $department, $layout);
    }

    /**
     * The built-in sections of the home page (`$department` null) or of a Department page: no stored rows.
     *
     * @return array{sections: list<array>, needsHeading: bool}
     */
    public static function defaults(?array $department, array $layout): array
    {
        $specs = [];
        foreach ($department === null ? self::HOME_DEFAULT : self::DEPARTMENT_DEFAULT as $index => $type) {
            $specs[] = [
                'key' => "default-{$index}",
                'type' => $type,
                'settings' => $type === SectionTypes::BANNER ? ['departmentIntro' => true] : null,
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
     * @param  list<array{key: string, type: string, settings: mixed, content: ?string}>  $specs
     * @return array{sections: list<array>, needsHeading: bool}
     */
    private static function build(array $specs, string $title, ?array $department, array $layout): array
    {
        $specs = array_values(array_filter($specs, fn (array $spec): bool => SectionTypes::isType($spec['type'])
            && ($department !== null || ! SectionTypes::departmentOnly($spec['type']))));
        $hasBanner = in_array(SectionTypes::BANNER, array_column($specs, 'type'), true);
        $departmentId = $department['id'] ?? null;
        $headed = false;
        $seen = [];
        $sections = [];

        foreach ($specs as $spec) {
            $settings = SectionTypes::normalise($spec['type'], $spec['settings']);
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
                    $data = ['content' => $spec['content']];
                    break;
                case SectionTypes::CAROUSEL:
                    $slides = Slides::findSlides(Slides::pageScope($departmentId));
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
                        'posts' => Posts::newest($settings['limit'], $departmentId),
                        'postCount' => $departmentId === null ? null : Posts::listed()->where('department_id', $departmentId)->count(),
                        'heading' => $settings['heading'],
                        'department' => $department === null ? null : ['id' => $department['id'], 'name' => $department['name']],
                    ];
                    break;
                case SectionTypes::ORG_CHART:
                    $data = ['members' => DepartmentPages::orgChart($departmentId)];
                    break;
                case SectionTypes::DEPARTMENTS:
                    $data = ['departments' => $layout['departments']];
                    break;
                case SectionTypes::DOWNLOADS:
                    $data = [
                        'files' => Downloads::newest($settings['limit'], $departmentId),
                        'heading' => $settings['heading'],
                        'href' => PostFilters::downloadsHref(['departmentId' => $departmentId]),
                    ];
                    break;
            }
            $sections[] = ['key' => $spec['key'], 'type' => $spec['type'], 'first' => ! isset($seen[$spec['type']]), ...$data];
            $seen[$spec['type']] = true;
        }

        return ['sections' => $sections, 'needsHeading' => ! $headed];
    }
}
