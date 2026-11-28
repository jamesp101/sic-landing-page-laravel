<?php

namespace App\Admin;

use App\Models\Page;
use App\Models\PageSection;
use App\Models\Post;
use App\Storage\Storage;

/**
 * The saved values an edit form island starts from, in the camelCase names its `post` / `page` prop declares
 * (`PostValues` in `PostForm.svelte`, `PageFormValues` and `SectionFormValues` in `pages/PageEditor.svelte`;
 * `FormValuesTest` fails when the keys differ). The server owns the formatting: instants as ISO strings, file keys
 * as public URLs, missing text as ''. The Department is not here: it comes from `DepartmentAccess::departmentField`.
 */
final class FormValues
{
    /**
     * @return array{id: int, title: string, slug: string, content: string, type: string, startDate: ?string, endDate: ?string, isFeatured: bool, hideAuthor: bool, isHidden: bool, highlightImageUrl: ?string}
     */
    public static function post(Post $post): array
    {
        return [
            'id' => $post->id,
            'title' => $post->title,
            'slug' => $post->slug,
            'content' => $post->content,
            'type' => $post->type,
            'startDate' => $post->start_date?->toISOString(),
            'endDate' => $post->end_date?->toISOString(),
            'isFeatured' => $post->is_featured,
            'hideAuthor' => $post->hide_author,
            'isHidden' => $post->is_hidden,
            'highlightImageUrl' => Storage::publicUrl($post->highlight_image_path),
        ];
    }

    /**
     * The Page with its sections in display order. `$role` is the role the Page holds (App\Pages\PageRoles::roleOf).
     *
     * @return array{id: int, title: string, slug: string, status: string, seoTitle: string, seoDescription: string, imageUrl: ?string, role: ?string, sections: list<array>}
     */
    public static function page(Page $page, ?string $role): array
    {
        return [
            'id' => $page->id,
            'title' => $page->title,
            'slug' => $page->slug,
            'status' => $page->status,
            'seoTitle' => $page->seo_title ?? '',
            'seoDescription' => $page->seo_description ?? '',
            'imageUrl' => Storage::publicUrl($page->image_path),
            'role' => $role,
            'sections' => $page->sections->map(fn (PageSection $section): array => self::pageSection($section))->values()->all(),
        ];
    }

    /**
     * @return array{id: int, type: string, enabled: bool, settings: ?array, content: string}
     */
    public static function pageSection(PageSection $section): array
    {
        return [
            'id' => $section->id,
            'type' => $section->type,
            'enabled' => $section->is_enabled,
            'settings' => $section->settings,
            'content' => $section->content ?? '',
        ];
    }
}
