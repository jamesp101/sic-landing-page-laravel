<?php

namespace App\Console\Commands;

use App\Admin\Slug;
use App\Content\Content;
use App\Models\Department;
use App\Models\Page;
use App\Models\PageSection;
use App\Models\Setting;
use App\Pages\PageRoles;
use App\Pages\ReservedSlugs;
use App\Pages\SectionTypes;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One-time move of the old page content into Pages: the Welcome hero, the Hero sections and each Department's hero
 * content become Rich content sections of a Home Page and of one landing Page per Department, in the order the
 * old pages printed them. The roles are assigned and the old values are emptied (their tables and columns stay),
 * so the images they referenced are referenced by the Pages only.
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
        if (! Schema::hasTable('pages') || ! Schema::hasTable('page_sections') || ! Schema::hasColumn('departments', 'landing_page_id')) {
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
            'Pages cutover: home page %s, %d department page(s) created, %d content section(s) copied.',
            $home ? 'created' : 'kept', $landings, $copied,
        ));
        $left = $this->oldContentLeft();
        if ($left > 0) {
            // A scope that already had its Page (made by hand before the cutover) is not touched: say so.
            $this->warn("{$left} old content item(s) were not copied because their page already exists. Copy them by hand in the page editor.");
        }

        return self::SUCCESS;
    }

    /** The Home Page: Carousel, Welcome hero, Main site Hero sections, Departments, Posts. Returns the sections copied. */
    private function home(): int
    {
        $welcome = DB::table('settings')->where('key', self::WELCOME_KEY)->value('value');
        $rich = array_values(array_filter([$this->rich($welcome, true), ...$this->heroSections(null)]));

        $page = $this->page('Home', null, [
            $this->plain(SectionTypes::CAROUSEL),
            ...$rich,
            $this->plain(SectionTypes::DEPARTMENTS),
            $this->plain(SectionTypes::POSTS),
        ]);
        PageRoles::assignHome($page->id);

        DB::table('settings')->where('key', self::WELCOME_KEY)->update(['value' => null]);
        $this->emptyHeroSections(null);

        return count($rich);
    }

    /** A Department's landing Page: Carousel, Banner, hero content, its Hero sections, Org chart, Posts. Returns the sections copied. */
    private function landing(Department $department): int
    {
        $rich = array_values(array_filter([$this->rich($department->hero_content, true), ...$this->heroSections($department->id)]));

        $page = $this->page($department->name, $department->id, [
            $this->plain(SectionTypes::CAROUSEL),
            $this->plain(SectionTypes::BANNER, ['departmentIntro' => true]),
            ...$rich,
            $this->plain(SectionTypes::ORG_CHART),
            $this->plain(SectionTypes::POSTS),
        ]);
        PageRoles::assignLanding($department->id, $page->id);

        DB::table('departments')->where('id', $department->id)->update(['hero_content' => null]);
        $this->emptyHeroSections($department->id);

        return count($rich);
    }

    /**
     * A Published Page with its sections in the order given, at the first free slug `home`, `home-1`, …
     *
     * @param  list<array{type: string, enabled: bool, settings: array, content: ?string}>  $sections
     */
    private function page(string $title, ?int $departmentId, array $sections): Page
    {
        $slug = Slug::uniqueSlug('home', function (string $slug) use ($departmentId): bool {
            if ($departmentId === null && ReservedSlugs::isReserved($slug)) {
                return true;
            }
            $query = Page::query()->where('slug', $slug);
            $departmentId === null ? $query->whereNull('department_id') : $query->where('department_id', $departmentId);

            return $query->exists();
        }, 'home');

        $page = Page::query()->create(['title' => $title, 'slug' => $slug, 'status' => Page::PUBLISHED, 'department_id' => $departmentId]);
        foreach ($sections as $position => $section) {
            // Rich content is written the one way every writer does: normalised value plus its search text. Content
            // that does not parse (an invalid block document) would come back empty: it is kept as it was instead
            // of being lost, since the source is emptied afterwards.
            $content = $section['content'] === null ? null : Content::forStorage($section['content']);
            $value = $content === null ? null : ($content->value !== '' ? $content->value : $section['content']);
            PageSection::query()->create([
                'page_id' => $page->id,
                'type' => $section['type'],
                'position' => $position,
                'is_enabled' => $section['enabled'],
                'settings' => $section['settings'] === [] ? null : $section['settings'],
                'content' => $value,
                'search_text' => $content?->searchText ?? '',
            ]);
        }

        return $page;
    }

    /** @return array{type: string, enabled: bool, settings: array, content: null} */
    private function plain(string $type, array $settings = []): array
    {
        return ['type' => $type, 'enabled' => true, 'settings' => SectionTypes::normalise($type, $settings), 'content' => null];
    }

    /** A Rich content section for `$content`, or null when there is nothing to copy. */
    private function rich(?string $content, bool $enabled): ?array
    {
        if ($content === null || trim($content) === '') {
            return null;
        }

        return ['type' => SectionTypes::RICH, 'enabled' => $enabled, 'settings' => [], 'content' => $content];
    }

    /**
     * The Hero sections of the Main site (null) or of one Department, in display order. An inactive one becomes a
     * section that is switched off, so its content is kept.
     *
     * @return list<?array>
     */
    private function heroSections(?int $departmentId): array
    {
        if (! Schema::hasTable('hero_sections')) {
            return [];
        }
        $query = DB::table('hero_sections')->orderBy('order')->orderBy('id');
        $departmentId === null ? $query->whereNull('department_id') : $query->where('department_id', $departmentId);

        return $query->get(['content', 'is_active'])
            ->map(fn (object $row): ?array => $this->rich($row->content, (bool) $row->is_active))->all();
    }

    /** How many old values still hold content: the Welcome hero, Hero sections and Department hero content. */
    private function oldContentLeft(): int
    {
        $filled = fn (string $column) => fn ($query) => $query->whereNotNull($column)->where($column, '!=', '');

        return DB::table('settings')->where('key', self::WELCOME_KEY)->where($filled('value'))->count()
            + DB::table('departments')->where($filled('hero_content'))->count()
            + (Schema::hasTable('hero_sections') ? DB::table('hero_sections')->where($filled('content'))->count() : 0);
    }

    private function emptyHeroSections(?int $departmentId): void
    {
        if (! Schema::hasTable('hero_sections')) {
            return;
        }
        $query = DB::table('hero_sections');
        $departmentId === null ? $query->whereNull('department_id') : $query->where('department_id', $departmentId);
        $query->update(['content' => '', 'search_text' => '']);
    }
}
