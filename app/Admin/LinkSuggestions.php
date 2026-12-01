<?php

namespace App\Admin;

use App\Models\Department;
use App\Models\Page;
use App\Models\Post;
use App\Pages\PageRoles;
use App\Site\SiteNav;

/**
 * The suggestions of the link picker (`NavLinkPicker.svelte`), shared by the Navigation links and Footer screens:
 * the site's fixed pages, the auto Departments menu, the site's Pages, every Department and the 30 newest Posts.
 * A suggestion is ['group', 'label', 'url'] plus `pageId` for a Page.
 */
final class LinkSuggestions
{
    /** Every Department by name. @return list<array{name: string, slug: string}> */
    public static function departments(): array
    {
        return Department::query()->orderBy('name')->get(['name', 'slug'])
            ->map(fn (Department $row): array => ['name' => $row->name, 'slug' => $row->slug])->all();
    }

    /**
     * @param  list<array{name: string, slug: string}>  $departments  {@see departments()}
     * @return list<array<string, mixed>>
     */
    public static function build(array $departments): array
    {
        $newestPosts = Post::query()->orderByDesc('created_at')->orderByDesc('id')->limit(30)->get(['title', 'slug']);

        // The Pages a link can target. A Page that holds a role is left out, because its
        // address is the home page or its Department's page, which are offered already.
        $homeId = PageRoles::homePageId();
        $pages = Page::query()->with('department:id,slug,landing_page_id')->orderBy('title')->orderBy('id')->limit(200)
            ->get(['id', 'title', 'slug', 'status', 'department_id']);
        $holdsRole = fn (Page $p): bool => $p->department_id === null ? $p->id === $homeId : $p->department?->landing_page_id === $p->id;

        return [
            ...NavTree::PAGE_SUGGESTIONS,
            ['group' => 'Pages', 'label' => 'Departments menu (auto)', 'url' => SiteNav::DEPARTMENTS_MENU_URL],
            ...$pages->reject($holdsRole)->map(fn (Page $p): array => [
                'group' => 'Site pages',
                'label' => $p->title,
                'url' => SiteNav::pageHref($p->slug, $p->department?->slug),
                'pageId' => $p->id,
            ])->values()->all(),
            ...array_map(fn (array $d): array => ['group' => 'Departments', 'label' => $d['name'], 'url' => SiteNav::departmentHref($d['slug'])], $departments),
            ...$newestPosts->map(fn (Post $p): array => ['group' => 'Posts', 'label' => $p->title, 'url' => SiteNav::postHref($p->slug)])->all(),
        ];
    }
}
