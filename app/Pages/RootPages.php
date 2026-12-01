<?php

namespace App\Pages;

use App\Admin\Slug;
use App\Content\Blocks\DocumentContext;
use App\Content\Content;
use App\Models\Department;
use App\Models\Page;
use App\Models\Setting;
use App\Support\RequestError;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Root pages: the Page that holds the Home role (served at `/`) and each Department's landing Page (served at
 * `/departments/{slug}`). A scope always keeps its root page: it cannot be deleted, unpublished, moved to another
 * scope or left without a holder. Another Page of the same scope takes the role over (`pages.assignRole`); the old
 * one is then an ordinary Page. The rules live here; `PagesActions` asks before it writes.
 */
final class RootPages
{
    /** Whether the Page is a root page (holds the Home or a landing role). */
    public static function isRoot(Page $page): bool
    {
        return PageRoles::roleOf($page) !== null;
    }

    /** Refuses deleting a root page. */
    public static function assertDeletable(Page $page): void
    {
        if (self::isRoot($page)) {
            throw RequestError::conflict($page->department_id === null
                ? 'The home page cannot be deleted. To replace it, open another Main site page and choose “Use as the home page”.'
                : 'A department page cannot be deleted. To replace it, open another page of the department and choose “Use as the department page”.');
        }
    }

    /** Refuses taking the role from a root page without another Page taking it over. */
    public static function assertReleasable(Page $page): void
    {
        if (self::isRoot($page)) {
            throw RequestError::conflict($page->department_id === null
                ? 'The site always has a home page. Open another Main site page and choose “Use as the home page” instead.'
                : 'The department always has a department page. Open another page of the department and choose “Use as the department page” instead.');
        }
    }

    /**
     * Refuses saving a root page as a Draft or in another scope (field errors on `status` / `departmentId`).
     * A new Page is never a root page.
     */
    public static function assertSavable(Page $page, string $status, ?int $departmentId): void
    {
        if (! $page->exists || ! self::isRoot($page)) {
            return;
        }
        $home = $page->department_id === null;
        $errors = [];
        if ($status !== Page::PUBLISHED) {
            $errors['status'] = [$home ? 'The home page stays published.' : 'A department page stays published.'];
        }
        if ($departmentId !== $page->department_id) {
            $errors['departmentId'] = [$home ? 'The home page stays on the Main site.' : 'A department page stays in its department.'];
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** Settings key the Pages cutover (`sic:pages-cutover`) records once it ran. */
    private const CUTOVER_KEY = 'pages_cutover_done';

    /**
     * Whether a scope has no root page: no Page holds the Home role, or a Department has no landing Page. Two cheap
     * queries; false while the Pages tables are missing.
     */
    public static function missing(): bool
    {
        if (! Schema::hasTable('pages') || ! Schema::hasColumn('departments', 'landing_page_id')) {
            return false;
        }
        $home = PageRoles::homePageId();

        return $home === null
            || ! Page::query()->whereKey($home)->whereNull('department_id')->exists()
            || Department::query()->whereNull('landing_page_id')->exists();
    }

    /**
     * Gives every scope its root page, wherever one is missing: the Main site a Home Page, every Department its
     * landing Page. Before the first one is made, the Pages cutover runs if it never did, so old hero content is
     * copied into the new Pages instead of being left behind. Called on deploy (`sic:root-pages`), when a
     * Department is created, and when the admin Pages screen opens; it does nothing while every root page exists.
     *
     * @return array{home: bool, landings: int, cutover: bool}
     */
    public static function ensure(): array
    {
        if (! self::missing()) {
            return ['home' => false, 'landings' => 0, 'cutover' => false];
        }
        $cutover = false;
        if (Schema::hasTable('page_sections') && ! Setting::query()->where('key', self::CUTOVER_KEY)->exists()) {
            Artisan::call('sic:pages-cutover');
            $cutover = true;
        }

        return DB::transaction(fn (): array => [
            'home' => self::ensureHome() !== null,
            'landings' => LandingPages::backfill(),
            'cutover' => $cutover,
        ]);
    }

    /**
     * Gives the Main site its root page when no Page holds the Home role: a Published Page titled "Home" at the first
     * free Main site slug `home`, `home-1`, …, holding the default home document. Returns it, or null when one
     * exists. The caller owns the transaction.
     */
    public static function ensureHome(): ?Page
    {
        $id = PageRoles::homePageId();
        if ($id !== null && Page::query()->whereKey($id)->whereNull('department_id')->exists()) {
            return null;
        }
        $slug = Slug::uniqueSlug(
            'home',
            fn (string $slug): bool => Page::query()->whereNull('department_id')->where('slug', $slug)->exists(),
            'home',
        );
        $document = Content::forStorage(DefaultLayouts::home(), DocumentContext::Page);
        $page = Page::query()->create([
            'title' => 'Home',
            'slug' => $slug,
            'status' => Page::PUBLISHED,
            'department_id' => null,
            'content' => $document->value,
            'search_text' => $document->searchText,
        ]);
        PageRoles::assignHome($page->id);

        return $page;
    }

    /**
     * Ids of every root page: the Home Page, then each Department's landing Page.
     *
     * @return list<int>
     */
    public static function ids(): array
    {
        return array_values(array_filter([
            PageRoles::homePageId(),
            ...Department::query()->whereNotNull('landing_page_id')->orderBy('name')->pluck('landing_page_id')->map(fn ($id) => (int) $id)->all(),
        ]));
    }
}
