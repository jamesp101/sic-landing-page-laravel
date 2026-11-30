<?php

namespace App\Console\Commands;

use App\Admin\Slug;
use App\Content\Blocks\DocumentContext;
use App\Content\Content;
use App\Models\Department;
use App\Models\Page;
use App\Models\Setting;
use App\Pages\PageRoles;
use App\Pages\ReservedSlugs;
use App\Pages\SectionDocument;
use App\Pages\SectionDocuments;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * One-time move of the old page content into Pages: the Welcome hero, the Hero sections and each Department's hero
 * content become Blocks of the document of a Home Page and of one landing Page per Department, in the order the old
 * pages printed them ({@see SectionDocuments}). The roles are assigned and the copied values are emptied (their tables
 * and columns stay), so the images they referenced are referenced by the Pages only. A value that was not copied (an
 * inactive Hero section, content that does not validate) is left where it was.
 *
 * Runs on every deploy and does its work once: a setting records that it ran. `--force` runs it again for the
 * scopes that hold no role (a Department added by a seeder afterwards). The old tables are read with the query
 * builder, so the command does not depend on the models and modules of the retired screens.
 */
class PagesCutover extends Command
{
    protected $signature = 'sic:pages-cutover {--force : Run again for the home page and the departments that have no page yet}';

    protected $description = 'Copy the Welcome hero, Hero sections and Department hero content into Pages (does its work once)';

    private const DONE_KEY = 'pages_cutover_done';

    private const WELCOME_KEY = 'welcome_hero_content';

    public function handle(): int
    {
        if (! Schema::hasTable('pages') || ! Schema::hasTable('page_sections') || ! Schema::hasColumn('pages', 'content')
            || ! Schema::hasColumn('departments', 'landing_page_id')) {
            $this->error('The Pages tables are missing: run `php artisan migrate` first.');

            return self::FAILURE;
        }
        if (! $this->option('force') && Setting::query()->where('key', self::DONE_KEY)->exists()) {
            $this->info('Pages cutover: already done.');

            return self::SUCCESS;
        }

        [$home, $landings, $copied] = DB::transaction(function (): array {
            $copied = 0;
            $home = PageRoles::homePageId() === null;
            if ($home) {
                $copied += $this->home();
            }
            $departments = Department::query()->whereNull('landing_page_id')->orderBy('id')->get(['id', 'name', 'hero_content']);
            foreach ($departments as $department) {
                $copied += $this->landing($department);
            }
            Setting::query()->updateOrCreate(['key' => self::DONE_KEY], ['value' => now()->toISOString()]);

            return [$home, $departments->count(), $copied];
        });

        $this->info(sprintf(
            'Pages cutover: home page %s, %d department page(s) created, %d content item(s) copied.',
            $home ? 'created' : 'kept', $landings, $copied,
        ));
        $left = $this->oldContentLeft();
        if ($left > 0) {
            $this->warn("{$left} old content item(s) were not copied: switched off, not valid, or their page already exists. They are kept where they were; copy them by hand in the page editor.");
        }

        return self::SUCCESS;
    }

    /** The Home Page: Carousel, Welcome hero, Main site Hero sections, Departments, Posts. Returns the items copied. */
    private function home(): int
    {
        $welcome = DB::table('settings')->where('key', self::WELCOME_KEY)->value('value');
        $sections = [
            $this->plain(SectionDocuments::CAROUSEL),
            ...$this->rich($welcome, true, ['welcome']),
            ...$this->heroSections(null),
            $this->plain(SectionDocuments::DEPARTMENTS),
            $this->plain(SectionDocuments::POSTS),
        ];

        [$page, $document] = $this->page('Home', null, $sections);
        PageRoles::assignHome($page->id);

        $leftOut = $this->leftOut($sections, $document);
        if (! in_array(['welcome'], $leftOut, true)) {
            DB::table('settings')->where('key', self::WELCOME_KEY)->update(['value' => null]);
        }
        $this->emptyHeroSections(null, $leftOut);

        return $this->copied($sections, $document);
    }

    /** A Department's landing Page: Carousel, Banner, hero content, its Hero sections, Org chart, Posts. Returns the items copied. */
    private function landing(Department $department): int
    {
        $sections = [
            $this->plain(SectionDocuments::CAROUSEL),
            $this->plain(SectionDocuments::BANNER, ['departmentIntro' => true]),
            ...$this->rich($department->hero_content, true, ['department']),
            ...$this->heroSections($department->id),
            $this->plain(SectionDocuments::ORG_CHART),
            $this->plain(SectionDocuments::POSTS),
        ];

        [$page, $document] = $this->page($department->name, $department->id, $sections);
        PageRoles::assignLanding($department->id, $page->id);

        $leftOut = $this->leftOut($sections, $document);
        if (! in_array(['department'], $leftOut, true)) {
            DB::table('departments')->where('id', $department->id)->update(['hero_content' => null]);
        }
        $this->emptyHeroSections($department->id, $leftOut);

        return $this->copied($sections, $document);
    }

    /**
     * A Published Page holding the document of `$sections`, at the first free slug `home`, `home-1`, … A document
     * that does not validate stops the cutover: the transaction creates and empties nothing.
     *
     * @param  list<array{type: string, enabled: bool, settings: array, content: ?string, source?: array}>  $sections
     * @return array{0: Page, 1: SectionDocument}
     */
    private function page(string $title, ?int $departmentId, array $sections): array
    {
        $slug = Slug::uniqueSlug('home', function (string $slug) use ($departmentId): bool {
            if ($departmentId === null && ReservedSlugs::isReserved($slug)) {
                return true;
            }
            $query = Page::query()->where('slug', $slug);
            $departmentId === null ? $query->whereNull('department_id') : $query->where('department_id', $departmentId);

            return $query->exists();
        }, 'home');

        $document = SectionDocuments::convert($sections, $departmentId !== null);
        $json = $document->content();
        $stored = null;
        if ($json !== null) {
            $check = Content::checkContent($json, DocumentContext::Page);
            if (! $check['ok']) {
                throw new RuntimeException("The content of the page “{$title}” is not valid: {$check['message']}");
            }
            $stored = Content::forStorage($json, DocumentContext::Page);
        }

        $page = Page::query()->create([
            'title' => $title,
            'slug' => $slug,
            'status' => Page::PUBLISHED,
            'department_id' => $departmentId,
            'content' => $stored?->value,
            'search_text' => $stored?->searchText ?? '',
        ]);

        return [$page, $document];
    }

    /** @return array{type: string, enabled: bool, settings: array, content: null} */
    private function plain(string $type, array $settings = []): array
    {
        return ['type' => $type, 'enabled' => true, 'settings' => $settings, 'content' => null];
    }

    /**
     * A Rich content section for `$content` from `$source` (`['welcome']`, `['department']`, `['hero', id]`); none
     * when there is nothing to copy.
     *
     * @return list<array{type: string, enabled: bool, settings: array, content: string, source: array}>
     */
    private function rich(?string $content, bool $enabled, array $source): array
    {
        if ($content === null || trim($content) === '') {
            return [];
        }

        return [['type' => SectionDocuments::RICH, 'enabled' => $enabled, 'settings' => [], 'content' => $content, 'source' => $source]];
    }

    /**
     * The Hero sections of the Main site (null) or of one Department, in display order. An inactive one is a
     * switched-off section: it is left out of the document and its content stays in `hero_sections`.
     *
     * @return list<array>
     */
    private function heroSections(?int $departmentId): array
    {
        if (! Schema::hasTable('hero_sections')) {
            return [];
        }
        $query = DB::table('hero_sections')->orderBy('order')->orderBy('id');
        $departmentId === null ? $query->whereNull('department_id') : $query->where('department_id', $departmentId);

        return $query->get(['id', 'content', 'is_active'])
            ->flatMap(fn (object $row): array => $this->rich($row->content, (bool) $row->is_active, ['hero', (int) $row->id]))
            ->values()->all();
    }

    /**
     * The sources whose content is not in the document: switched off or not valid. They are not emptied.
     *
     * @return list<array>
     */
    private function leftOut(array $sections, SectionDocument $document): array
    {
        $leftOut = [];
        foreach ($sections as $index => $section) {
            if (isset($section['source']) && (! $section['enabled'] || in_array($index, $document->unreadable, true))) {
                $leftOut[] = $section['source'];
            }
        }

        return $leftOut;
    }

    /** How many sources the document holds. */
    private function copied(array $sections, SectionDocument $document): int
    {
        return count(array_filter($document->kept, fn (int $index): bool => isset($sections[$index]['source'])));
    }

    /** How many old values still hold content: the Welcome hero, Hero sections and Department hero content. */
    private function oldContentLeft(): int
    {
        $filled = fn (string $column) => fn ($query) => $query->whereNotNull($column)->where($column, '!=', '');

        return DB::table('settings')->where('key', self::WELCOME_KEY)->where($filled('value'))->count()
            + DB::table('departments')->where($filled('hero_content'))->count()
            + (Schema::hasTable('hero_sections') ? DB::table('hero_sections')->where($filled('content'))->count() : 0);
    }

    /**
     * Empties the Hero sections of the scope, except those left out of the document.
     *
     * @param  list<array>  $leftOut
     */
    private function emptyHeroSections(?int $departmentId, array $leftOut): void
    {
        if (! Schema::hasTable('hero_sections')) {
            return;
        }
        $kept = array_map(fn (array $source): int => $source[1], array_filter($leftOut, fn (array $source): bool => $source[0] === 'hero'));
        $query = DB::table('hero_sections');
        $departmentId === null ? $query->whereNull('department_id') : $query->where('department_id', $departmentId);
        if ($kept !== []) {
            $query->whereNotIn('id', array_values($kept));
        }
        $query->update(['content' => '', 'search_text' => '']);
    }
}
