<?php

namespace App\Pages;

use App\Admin\Slug;
use App\Models\Department;
use App\Models\Page;
use App\Models\PageSection;

/**
 * Seeds a Department's landing Page: a Published Page titled with the Department's name, at the first free slug
 * `home`, `home-1`, … of that Department, holding the sections of {@see DefaultLayouts::DEPARTMENT}, and assigned
 * as the landing Page. It prints what the Department page printed without one. The caller owns the transaction.
 */
final class LandingPages
{
    /** Creates the Department's landing Page and assigns the role. */
    public static function create(Department $department): Page
    {
        $slug = Slug::uniqueSlug(
            'home',
            fn (string $slug): bool => Page::query()->where('department_id', $department->id)->where('slug', $slug)->exists(),
            'home',
        );
        $page = Page::query()->create([
            'title' => $department->name,
            'slug' => $slug,
            'status' => Page::PUBLISHED,
            'department_id' => $department->id,
        ]);
        foreach (DefaultLayouts::DEPARTMENT as $position => $type) {
            $settings = DefaultLayouts::settings($type);
            PageSection::query()->create([
                'page_id' => $page->id,
                'type' => $type,
                'position' => $position,
                'is_enabled' => true,
                // Stored the way the page editor stores it: a type without settings keeps NULL.
                'settings' => $settings === [] ? null : $settings,
                'content' => null,
                'search_text' => '',
            ]);
        }
        PageRoles::assignLanding($department->id, $page->id);

        return $page;
    }

    /** Gives a landing Page to every Department that has none, in id order. Returns how many were created. */
    public static function backfill(): int
    {
        $departments = Department::query()->whereNull('landing_page_id')->orderBy('id')->get(['id', 'name']);
        foreach ($departments as $department) {
            self::create($department);
        }

        return $departments->count();
    }
}
