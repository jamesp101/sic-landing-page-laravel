<?php

namespace App\Http\Controllers\Admin;

use App\Admin\AdminPage;
use App\Admin\LinkSuggestions;
use App\Admin\NavTree;
use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\Post;
use App\Site\SiteNav;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class NavLinkController extends Controller
{
    public function __invoke(Request $request): View
    {
        AdminPage::resolve($request, ['superAdmin' => true]);

        $links = NavTree::stored();
        $linkedSlugs = NavTree::postSlugsLinked(NavTree::urls($links));
        $departments = LinkSuggestions::departments();
        $linkedPosts = $linkedSlugs === [] ? collect() : Post::query()->whereIn('slug', $linkedSlugs)->get(['slug']);
        $suggestions = LinkSuggestions::build($departments);

        // Paths the editor may treat as existing. Links only change through actions that reload this page, so the Posts
        // to check are exactly those the stored links point at; no other slug is sent to the client. The own address of
        // every Published Page counts too (a typed path to one is not "missing"): read apart from the suggestions,
        // whose list is capped.
        $pagePaths = Page::query()->where('status', Page::PUBLISHED)->with('department:id,slug')->get(['id', 'slug', 'department_id'])
            ->map(fn (Page $p): string => SiteNav::pageHref($p->slug, $p->department?->slug))->all();
        $knownPaths = [
            ...SiteNav::STATIC_PATHS,
            ...array_map(fn (array $d): string => SiteNav::departmentHref($d['slug']), $departments),
            ...$linkedPosts->map(fn (Post $p): string => SiteNav::postHref($p->slug))->all(),
            ...$pagePaths,
        ];

        return view('admin.navlinks.index', [
            'links' => $links,
            'departments' => $departments,
            'suggestions' => $suggestions,
            'knownPaths' => $knownPaths,
        ]);
    }
}
