<?php

namespace App\Actions;

use App\Admin\ActionField;
use App\Admin\ActionInput;
use App\Admin\DepartmentAccess;
use App\Admin\Slug;
use App\Content\Blocks\DocumentContext;
use App\Content\Blocks\Limits;
use App\Content\Content;
use App\Content\ContentField;
use App\Models\Page;
use App\Pages\PageRoles;
use App\Pages\ReservedSlugs;
use App\Pages\RootPages;
use App\Site\PageDocumentPreview;
use App\Storage\ImageFile;
use App\Storage\ImageUpload;
use App\Storage\Storage;
use App\Storage\StoredFiles;
use App\Support\Authz;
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
     * Creates (no `id`) or saves a Page in one transaction: its fields, its image and `content` (the Page's Rich content
     * document, validated in the `page` context; empty is stored as null). `content` is written only when the request
     * sends it: an absent one keeps the stored document, so a save of the fields alone never clears it. Any other key
     * (an old editor's `sections`) is not read.
     *
     * @return array{id: int, slug: string, imageUrl: ?string}
     */
    #[Action(Access::User)]
    public function save(Request $request): array
    {
        $input = $this->input($request);
        $actor = $request->user();
        /** @var Page $page */
        $page = isset($input['id']) ? DepartmentAccess::loadScoped($actor, Page::class, $input['id']) : new Page;
        $departmentId = DepartmentAccess::resolveWriteDepartment($actor, $input['departmentId'] ?? null);
        $creating = ! $page->exists;
        // A root page stays Published and in its scope.
        RootPages::assertSavable($page, $input['status'], $departmentId);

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
        if (array_key_exists('content', $input)) {
            // Department-only Blocks (the Org chart) belong on a Department's Page.
            $misplaced = Content::scopeIssues($input['content'], $departmentId !== null);
            if ($misplaced !== []) {
                throw ValidationException::withMessages(['content' => $misplaced]);
            }
            // Custom HTML: only a Superadmin adds or changes it; an unchanged one saves for anyone.
            Content::assertHtmlAllowed(Authz::isSuperAdmin($actor), $input['content'], $page->content, DocumentContext::Page);
            $stored = Content::forStorage($input['content'], DocumentContext::Page);
            $values['content'] = $stored->value === '' ? null : $stored->value;
            $values['search_text'] = $stored->searchText;
        }

        StoredFiles::save($page, $values, ['image_path' => $this->image($input)], [], function (Page $page, array $values) use ($departmentId): void {
            DB::transaction(function () use ($page, $values, $departmentId): void {
                // The index only holds a Department's slugs unique; the Main site's are held here.
                if ($this->slugTaken($values['slug'], $departmentId, $page->id)) {
                    throw ValidationException::withMessages(['slug' => [self::SLUG_TAKEN]]);
                }
                // A Page moved to another scope cannot keep the role it held in the old one.
                if ($page->exists && $page->department_id !== $departmentId) {
                    PageRoles::release($page);
                }
                $page->fill($values);
                // A save that only changes the content still moves the Page's `updated_at` (sitemap, SEO).
                $page->updated_at = $page->freshTimestamp();
                $page->save();
            });
        });
        // The editor leaves for the new Page's edit screen, which shows this; a later save stays on the screen and
        // tells the editor itself (a queued message would surface on some unrelated page).
        if ($creating) {
            Flash::success('Page created successfully.');
        }

        // The editor keeps working after a save: it needs the stored slug and the image.
        return ['id' => $page->id, 'slug' => $page->slug, 'imageUrl' => Storage::publicUrl($page->image_path)];
    }

    /**
     * The Page editor's server previews: `content` (a block document of the editor's top-level data Blocks), each Block
     * the server prints, in editor mode, by Block id (`App\Site\PageDocumentPreview`). A Block that is not valid loses
     * only its own entry. The scope is decided as `save` decides it (an `id` must be the actor's Page; a Department
     * user always previews their own Department). Stores nothing.
     *
     * @return array{heading: string, needsHeading: bool, blocks: list<array{id: string, html: string, frame: string}>}
     */
    #[Action(Access::User)]
    public function preview(Request $request): array
    {
        $input = ActionInput::validate($request, [
            'id' => ActionField::int(['nullable', 'integer']),
            'title' => ActionField::string(['nullable', 'string', 'max:255']),
            'departmentId' => ActionField::int(DepartmentAccess::departmentIdRules()),
            // Validated Block by Block in the preview: a half-typed Block loses only its own entry.
            'content' => ActionField::text(['required', 'string', 'max:'.Limits::DOCUMENT_CHARS]),
        ]);
        $actor = $request->user();
        /** @var Page|null $page */
        $page = isset($input['id']) ? DepartmentAccess::loadScoped($actor, Page::class, $input['id']) : null;
        $departmentId = DepartmentAccess::resolveWriteDepartment($actor, $input['departmentId'] ?? null);

        return PageDocumentPreview::render($input['content'], $input['title'] ?? '', $departmentId, $page);
    }

    #[Action(Access::User)]
    public function delete(Request $request): array
    {
        $input = ActionInput::validate($request, ['id' => ActionField::id()]);
        /** @var Page $page */
        $page = DepartmentAccess::loadScoped($request->user(), Page::class, $input['id']);
        RootPages::assertDeletable($page);
        StoredFiles::delete($page, fn () => DB::transaction(function () use ($page): void {
            PageRoles::release($page);
            $page->delete();
        }));
        Flash::success('Page deleted successfully.');

        return ['id' => $input['id']];
    }

    /**
     * Gives a Published Page its scope's role (`assigned` true): Home for a Main site Page (only a Superadmin can load
     * one), the Department's landing page for a Department's Page. The Page that held it becomes an ordinary Page. A
     * role is never just taken away: `assigned` false is refused for its holder (a scope keeps its root page,
     * {@see RootPages}) and changes nothing for any other Page.
     */
    #[Action(Access::User)]
    public function assignRole(Request $request): array
    {
        $input = ActionInput::validate($request, ['id' => ActionField::id(), 'assigned' => ActionField::bool(['required', 'boolean'])]);
        /** @var Page $page */
        $page = DepartmentAccess::loadScoped($request->user(), Page::class, $input['id']);
        $home = $page->department_id === null;

        if (! $input['assigned']) {
            RootPages::assertReleasable($page);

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

    /**
     * Validates the form; authorization runs after the shape check. `content` is declared only when the request sends
     * it, so `save` can tell an absent one (keep what is stored) from an empty one.
     */
    private function input(Request $request): array
    {
        $fields = [
            'id' => ActionField::int(['nullable', 'integer']),
            'title' => ActionField::string(['required', 'string', 'max:255'], ['required' => 'The title is required.']),
            'slug' => ActionField::string(['nullable', 'string', 'max:255']),
            'status' => ActionField::string(['required', Rule::in(Page::STATUSES)], ['required' => 'Choose Draft or Published.', 'in' => 'Choose Draft or Published.']),
            'departmentId' => ActionField::int(DepartmentAccess::departmentIdRules()),
            'seoTitle' => ActionField::string(['nullable', 'string', 'max:255']),
            'seoDescription' => ActionField::string(['nullable', 'string', 'max:500']),
            'image' => ActionField::raw(['nullable', ...ImageFile::imageFile(Storage::limit('image'), 'highlight')]),
            'removeImage' => ActionField::bool(['nullable', 'boolean']),
        ];
        if ($request->exists('content')) {
            // Not required: a Page may be empty. A multipart form sends the document as a plain string field.
            $fields['content'] = ActionField::text(ContentField::rules(false, DocumentContext::Page));
        }

        return ActionInput::validate($request, $fields);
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
}
