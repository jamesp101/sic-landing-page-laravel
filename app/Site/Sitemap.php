<?php

namespace App\Site;

use App\Models\Department;
use App\Models\Page;
use App\Models\Post;
use App\Pages\PageRoles;
use App\Storage\Storage;
use Carbon\Carbon;

/** What `/sitemap.xml` lists. */
final class Sitemap
{
    /**
     * `pages`: every Published Page at its own address. A Page that holds a role is left out: its address is the
     * home page or its Department's page, which are listed already.
     *
     * @return array{departments: list<array{slug: string, updatedAt: Carbon}>, posts: list<array{slug: string, updatedAt: Carbon, imageUrl: ?string, title: string}>, pages: list<array{slug: string, departmentSlug: ?string, updatedAt: Carbon}>}
     */
    public static function read(): array
    {
        $departments = Department::query()->orderBy('name')->get(['slug', 'updated_at'])
            ->map(fn (Department $d) => ['slug' => $d->slug, 'updatedAt' => $d->updated_at])->all();
        $posts = Posts::listed()->orderByDesc('created_at')->get(['slug', 'updated_at', 'highlight_image_path', 'title'])
            ->map(fn (Post $p) => [
                'slug' => $p->slug,
                'updatedAt' => $p->updated_at,
                'imageUrl' => Storage::publicUrl($p->highlight_image_path),
                'title' => $p->title,
            ])->all();

        $homeId = PageRoles::homePageId();
        $pages = Pages::published()->with('department:id,slug,landing_page_id')->orderBy('id')
            ->get(['id', 'slug', 'department_id', 'updated_at'])
            ->reject(fn (Page $p) => $p->department_id === null ? $p->id === $homeId : $p->department?->landing_page_id === $p->id)
            ->map(fn (Page $p) => ['slug' => $p->slug, 'departmentSlug' => $p->department?->slug, 'updatedAt' => $p->updated_at])
            ->values()->all();

        return ['departments' => $departments, 'posts' => $posts, 'pages' => $pages];
    }
}
