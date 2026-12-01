<?php

namespace App\Admin;

use App\Models\Page;
use App\Models\Post;
use App\Site\SiteDetails;
use App\Storage\Storage;

/**
 * The saved values an edit form island starts from, in the camelCase names its `post` / `page` / `values` prop
 * declares (`PostValues` in `PostForm.svelte`, `PageFormValues` in `pages/PageEditor.svelte`, `FooterValues` in
 * `footer/FooterForm.svelte`; `FormValuesTest` fails when the keys differ). The server owns the formatting: instants as ISO strings, file keys as public URLs, missing text as ''.
 * The Department is not here: it comes from `DepartmentAccess::departmentField`.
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
     * The Page with its Rich content document (as stored; '' when none). `$role` is the role the Page holds
     * (App\Pages\PageRoles::roleOf).
     *
     * @return array{id: int, title: string, slug: string, status: string, seoTitle: string, seoDescription: string, imageUrl: ?string, role: ?string, content: string}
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
            'content' => $page->content ?? '',
        ];
    }

    /**
     * The site's contact details and footer settings (`SiteDetails::stored`) in the input names of `footer.save`.
     * A Quick link that targets a Page shows the Page's current address and its status (`published`, `draft`,
     * `missing`; null for a link that is its URL).
     *
     * @return array{tagline: string, streetAddress: string, addressLocality: string, addressRegion: string, postalCode: string, email: string, telephone: string, socials: list<array{label: string, url: string}>, quickLinks: list<array{label: string, url: string, pageId: ?int, pageStatus: ?string}>, showDepartments: bool, copyright: string}
     */
    public static function footer(): array
    {
        $stored = SiteDetails::stored();

        return [
            'tagline' => $stored['tagline'],
            ...$stored['address'],
            'email' => $stored['email'],
            'telephone' => $stored['telephone'],
            'socials' => $stored['socials'],
            'quickLinks' => $stored['quickLinks'],
            'showDepartments' => $stored['showDepartments'],
            'copyright' => $stored['copyright'],
        ];
    }
}
