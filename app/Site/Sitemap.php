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
     * `departments`: a Department's `updatedAt` is the later of its own row and the landing Page it serves, when
     * that Page is Published and belongs to the Department (one query for all landing Pages, none when there are
     * none).
     *
     * @return array{departments: list<array{slug: string, updatedAt: ?Carbon}>, posts: list<array{slug: string, updatedAt: Carbon, imageUrl: ?string, title: string}>, pages: list<array{slug: string, departmentSlug: ?string, updatedAt: Carbon}>}
     */
    public static function read(): array
    {
        $departmentRows = Department::query()->orderBy('name')->get(['id', 'slug', 'updated_at', 'landing_page_id']);
        $landingIds = $departmentRows->pluck('landing_page_id')->filter()->unique()->values();
        $landings = $landingIds->isEmpty()
            ? collect()
            : Pages::published()->whereIn('id', $landingIds)->get(['id', 'department_id', 'updated_at'])->keyBy('id');
        $departments = $departmentRows->map(function (Department $d) use ($landings): array {
            $landing = $d->landing_page_id !== null ? $landings->get($d->landing_page_id) : null;
            $landingAt = $landing?->department_id === $d->id ? $landing->updated_at : null;

            return ['slug' => $d->slug, 'updatedAt' => self::later($d->updated_at, $landingAt)];
        })->all();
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

    /** The later of two optional times (null only when both are). */
    private static function later(?Carbon $a, ?Carbon $b): ?Carbon
    {
        if ($a === null || $b === null) {
            return $a ?? $b;
        }

        return $b->greaterThan($a) ? $b : $a;
    }
}
