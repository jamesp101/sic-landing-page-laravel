<?php

namespace App\Actions;

use App\Admin\ActionField;
use App\Admin\ActionInput;
use App\Admin\DepartmentAccess;
use App\Admin\Slug;
use App\Content\Content;
use App\Models\Page;
use App\Models\PageSection;
use App\Pages\PageRoles;
use App\Pages\ReservedSlugs;
use App\Pages\SectionInput;
use App\Pages\SectionTypes;
use App\Site\SectionPreview;
use App\Storage\ImageFile;
use App\Storage\ImageUpload;
use App\Storage\Storage;
use App\Storage\StoredFiles;
use App\Support\Flash;
use App\Support\RequestError;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** `pages.*` actions (`save` is multipart or JSON; `delete`, `assignRole` and `preview` are JSON). */
class PagesActions
{
    private const SLUG_TAKEN = 'Another page already uses this slug.';

    private const SLUG_RESERVED = 'The site itself uses this address. Choose another slug.';

    private const SLUG_EMPTY = 'Use letters, numbers and dashes.';

    /**
     * Creates (no `id`) or saves a Page with all its sections in one transaction: sections with an `id` are
     * updated, those without are created, stored sections the request leaves out are deleted, and the order of
     * the list becomes the display order.
     */
    #[Action(Access::User)]
    public function save(Request $request): array
    {
        $input = $this->input($request);
        $actor = $request->user();
        /** @var Page $page */
        $page = isset($input['id']) ? DepartmentAccess::loadScoped($actor, Page::class, $input['id']) : new Page;
        $departmentId = DepartmentAccess::resolveWriteDepartment($actor, $input['departmentId'] ?? null);
        $sections = SectionInput::read($input['sections'], $departmentId);
        $creating = ! $page->exists;

        $values = [
            'title' => $input['title'],
            'slug' => $this->resolveSlug($input, $departmentId, $page->id),
            'status' => $input['status'],
            'seo_title' => $input['seoTitle'] ?? null,
            'seo_description' => $input['seoDescription'] ?? null,
            'department_id' => $departmentId,
        ];
        // An uploaded image replaces this null: `StoredFiles::save` writes the new key over it.
        if (($input['removeImage'] ?? false) === true) {
            $values['image_path'] = null;
        }

        $sectionIds = [];
        StoredFiles::save($page, $values, ['image_path' => $this->image($input)], [], function (Page $page, array $values) use ($sections, $departmentId, &$sectionIds): void {
            DB::transaction(function () use ($page, $values, $sections, $departmentId, &$sectionIds): void {
                // The index only holds a Department's slugs unique; the Main site's are held here.
                if ($this->slugTaken($values['slug'], $departmentId, $page->id)) {
                    throw ValidationException::withMessages(['slug' => [self::SLUG_TAKEN]]);
                }
                // A Page moved to another scope cannot keep the role it held in the old one.
                if ($page->exists && $page->department_id !== $departmentId) {
                    PageRoles::release($page);
                }
                $page->fill($values);
                // A save that only changes sections still moves the Page's `updated_at` (sitemap, SEO).
                $page->updated_at = $page->freshTimestamp();
                $page->save();
                $sectionIds = $this->syncSections($page, $sections);
            });
        });
        // The editor leaves for the new Page's edit screen, which shows this; a later save stays on the screen and
        // tells the editor itself (a queued message would surface on some unrelated page).
        if ($creating) {
            Flash::success('Page created successfully.');
        }

        // The editor keeps working after a save: it needs the stored slug, the image and each section's id (in the order sent).
        return ['id' => $page->id, 'slug' => $page->slug, 'imageUrl' => Storage::publicUrl($page->image_path), 'sections' => $sectionIds];
    }

    /**
     * The Page editor's live preview: the unsaved sections as the public page prints them, one HTML fragment per
     * enabled section by the editor's `key` (`App\Site\SectionPreview`). The scope is decided as `save` decides it
     * (an `id` must be the actor's Page; a Department user always previews their own Department). Stores nothing.
     */
    #[Action(Access::User)]
    public function preview(Request $request): array
    {
        $input = ActionInput::validate($request, [
            'id' => ActionField::int(['nullable', 'integer']),
            'title' => ActionField::string(['nullable', 'string', 'max:255']),
            'departmentId' => ActionField::int(DepartmentAccess::departmentIdRules()),
            'sections' => SectionInput::previewField(),
        ]);
        $actor = $request->user();
        /** @var Page|null $page */
        $page = isset($input['id']) ? DepartmentAccess::loadScoped($actor, Page::class, $input['id']) : null;
        $departmentId = DepartmentAccess::resolveWriteDepartment($actor, $input['departmentId'] ?? null);

        return SectionPreview::render($input['sections'], $input['title'] ?? '', $departmentId, $page);
    }

    #[Action(Access::User)]
    public function delete(Request $request): array
    {
        $input = ActionInput::validate($request, ['id' => ActionField::id()]);
        /** @var Page $page */
        $page = DepartmentAccess::loadScoped($request->user(), Page::class, $input['id']);
        StoredFiles::delete($page, fn () => DB::transaction(function () use ($page): void {
            PageRoles::release($page);
            $page->delete();
        }));
        Flash::success('Page deleted successfully.');

        return ['id' => $input['id']];
    }

    /**
     * Gives a Published Page its scope's role (`assigned` true) or takes it away: Home for a Main site Page (only a
     * Superadmin can load one), the Department's landing page for a Department's Page.
     */
    #[Action(Access::User)]
    public function assignRole(Request $request): array
    {
        $input = ActionInput::validate($request, ['id' => ActionField::id(), 'assigned' => ActionField::bool(['required', 'boolean'])]);
        /** @var Page $page */
        $page = DepartmentAccess::loadScoped($request->user(), Page::class, $input['id']);
        $home = $page->department_id === null;

        if (! $input['assigned']) {
            PageRoles::release($page);
            Flash::success($home ? 'The home page shows the default layout again.' : 'The department page shows the default layout again.');

            return ['id' => $page->id, 'role' => null];
        }
        if (! $page->isPublished()) {
            throw RequestError::badRequest('Publish the page first.');
        }
        if ($home) {
            PageRoles::assignHome($page->id);
        } else {
            PageRoles::assignLanding($page->department_id, $page->id);
        }
        Flash::success($home ? 'This page is now the home page.' : 'This page is now the department page.');

        return ['id' => $page->id, 'role' => PageRoles::roleOf($page)];
    }

    /** Validates the form; authorization runs after the shape check. */
    private function input(Request $request): array
    {
        SectionInput::decode($request);

        return ActionInput::validate($request, [
            'id' => ActionField::int(['nullable', 'integer']),
            'title' => ActionField::string(['required', 'string', 'max:255'], ['required' => 'The title is required.']),
            'slug' => ActionField::string(['nullable', 'string', 'max:255']),
            'status' => ActionField::string(['required', Rule::in(Page::STATUSES)], ['required' => 'Choose Draft or Published.', 'in' => 'Choose Draft or Published.']),
            'departmentId' => ActionField::int(DepartmentAccess::departmentIdRules()),
            'seoTitle' => ActionField::string(['nullable', 'string', 'max:255']),
            'seoDescription' => ActionField::string(['nullable', 'string', 'max:500']),
            'image' => ActionField::raw(['nullable', ...ImageFile::imageFile(Storage::limit('image'), 'highlight')]),
            'removeImage' => ActionField::bool(['nullable', 'boolean']),
            'sections' => SectionInput::field(),
        ]);
    }

    /** The replacement Page image, or null to keep the current one. */
    private function image(array $input): ?ImageUpload
    {
        $file = $input['image'] ?? null;

        return $file instanceof UploadedFile ? ImageFile::upload($file, 'highlight') : null;
    }

    /**
     * A typed slug is kept as typed (slugified): reserved or taken is a field error. Without one the slug comes
     * from the title, with `-1`, `-2`, … until it is free in the Page's scope (fallback `page`).
     */
    private function resolveSlug(array $input, ?int $departmentId, ?int $excludeId): string
    {
        $reserved = fn (string $slug): bool => $departmentId === null && ReservedSlugs::isReserved($slug);
        $typed = $input['slug'] ?? null;
        if ($typed === null) {
            return Slug::uniqueSlug($input['title'], fn (string $slug): bool => $reserved($slug) || $this->slugTaken($slug, $departmentId, $excludeId), 'page');
        }

        $slug = Slug::slugify($typed);
        $problem = match (true) {
            $slug === '' => self::SLUG_EMPTY,
            $reserved($slug) => self::SLUG_RESERVED,
            $this->slugTaken($slug, $departmentId, $excludeId) => self::SLUG_TAKEN,
            default => null,
        };
        if ($problem !== null) {
            throw ValidationException::withMessages(['slug' => [$problem]]);
        }

        return $slug;
    }

    /** True when another Page of the same scope (Main site, or one Department) has the slug. */
    private function slugTaken(string $slug, ?int $departmentId, ?int $excludeId): bool
    {
        $query = Page::query()->where('slug', $slug);
        $departmentId === null ? $query->whereNull('department_id') : $query->where('department_id', $departmentId);

        return $query->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))->exists();
    }

    /**
     * Makes the stored sections equal the request's list. An `id` that is not one of this Page's sections, or that
     * appears twice, rejects the whole save (the transaction rolls back). Returns the section ids in the order given.
     *
     * @param  list<array{id: ?int, type: string, enabled: bool, settings: array, content: ?string}>  $sections
     * @return list<int>
     */
    private function syncSections(Page $page, array $sections): array
    {
        $stored = $page->sections()->get()->keyBy('id');
        $kept = [];
        foreach ($sections as $position => $section) {
            $content = SectionTypes::hasContent($section['type']) ? Content::forStorage($section['content']) : null;
            $row = [
                'type' => $section['type'],
                'position' => $position,
                'is_enabled' => $section['enabled'],
                'settings' => $section['settings'] === [] ? null : $section['settings'],
                'content' => $content === null || $content->value === '' ? null : $content->value,
                'search_text' => $content?->searchText ?? '',
            ];
            if ($section['id'] === null) {
                $kept[] = $page->sections()->create($row)->id;

                continue;
            }
            /** @var PageSection|null $current */
            $current = $stored->get($section['id']);
            if ($current === null || in_array($current->id, $kept, true)) {
                throw RequestError::badRequest('A section in this request does not belong to the page.');
            }
            $current->update($row);
            $kept[] = $current->id;
        }
        PageSection::query()->where('page_id', $page->id)->whereNotIn('id', $kept)->delete();

        return $kept;
    }
}
