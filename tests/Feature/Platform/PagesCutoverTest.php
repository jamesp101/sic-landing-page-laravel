<?php

namespace Tests\Feature\Platform;

use App\Content\Blocks\Limits;
use App\Models\Department;
use App\Models\HeroSection;
use App\Models\Page;
use App\Models\PageSection;
use App\Models\Setting;
use App\Pages\DefaultLayouts;
use App\Pages\PageRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Site\SeedsSite;
use Tests\TestCase;

/** `sic:pages-cutover`: the old page content becomes Page documents once, in the old order, and the copied values are emptied. */
class PagesCutoverTest extends TestCase
{
    use RefreshDatabase, SeedsSite;

    private Department $cit;

    private Department $cba;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedOwner();
        $this->cit = $this->makeDepartment('College of IT', 'cit', ['description' => 'Computing.', 'hero_content' => 'CIT hero content.']);
        $this->cba = $this->makeDepartment('Business', 'cba');
        Setting::query()->create(['key' => 'welcome_hero_content', 'value' => 'Welcome to the college.']);
        $this->makeHero('Second', ['content' => 'Main second.', 'order' => 2]);
        $this->makeHero('First', ['content' => 'Main first.', 'order' => 1]);
        $this->makeHero('Off', ['content' => 'Main switched off.', 'order' => 3, 'is_active' => false]);
        $this->makeHero('CIT', ['content' => 'CIT hero section.', 'department_id' => $this->cit->id]);
    }

    /**
     * The Page's document: one row per top-level Block, `[type, props]`; a Markdown Block's props are its source.
     *
     * @return list<array{0: string, 1: mixed}>
     */
    private function blocksOf(Page $page): array
    {
        $document = json_decode((string) $page->fresh()->content, true, 512, JSON_THROW_ON_ERROR);

        return array_map(fn (array $block): array => [$block['type'], $block['type'] === 'markdown' ? $block['props']['source'] : $block['props']], $document['blocks']);
    }

    public function test_the_home_page_gets_the_old_parts_in_the_old_order_and_the_home_role(): void
    {
        $this->artisan('sic:pages-cutover')->assertSuccessful();

        $home = Page::query()->findOrFail(PageRoles::homePageId());
        $this->assertSame(['Home', 'home', Page::PUBLISHED, null], [$home->title, $home->slug, $home->status, $home->department_id]);
        // The inactive Hero section is not part of the document.
        $this->assertSame([
            ['carousel', []],
            ['markdown', 'Welcome to the college.'],
            ['markdown', 'Main first.'],
            ['markdown', 'Main second.'],
            ['department-cards', ['heading' => '', 'departmentIds' => null]],
            ['post-list', ['heading' => '', 'limit' => 6]],
        ], $this->blocksOf($home));
        $this->assertStringContainsString('Welcome to the college', $home->search_text);
        $this->assertStringNotContainsString('Main switched off.', $home->search_text);
        $this->assertSame(0, $home->sections()->count());
    }

    public function test_each_department_gets_a_landing_page_with_its_banner_and_content(): void
    {
        $this->artisan('sic:pages-cutover')->assertSuccessful();

        $cit = Page::query()->findOrFail($this->cit->fresh()->landing_page_id);
        $this->assertSame(['College of IT', 'home', Page::PUBLISHED, $this->cit->id], [$cit->title, $cit->slug, $cit->status, $cit->department_id]);
        $this->assertSame([
            ['carousel', []],
            ['banner', ['eyebrow' => '', 'title' => '', 'lead' => '', 'departmentIntro' => true]],
            ['markdown', 'CIT hero content.'],
            ['markdown', 'CIT hero section.'],
            ['org-chart', ['heading' => '', 'source' => 'page', 'departmentId' => null, 'people' => []]],
            ['post-list', ['heading' => '', 'limit' => 6]],
        ], $this->blocksOf($cit));
        $this->assertSame(0, $cit->sections()->count());

        // A Department with nothing to copy still gets its page: the default Department document.
        $cba = Page::query()->findOrFail($this->cba->fresh()->landing_page_id);
        $this->assertSame(['carousel', 'banner', 'org-chart', 'post-list'], array_column($this->blocksOf($cba), 0));
        $this->assertSame(
            array_column(json_decode(DefaultLayouts::department(), true)['blocks'], 'props'),
            array_column($this->blocksOf($cba), 1),
        );
    }

    public function test_the_copied_values_are_emptied_the_inactive_one_is_kept_and_the_tables_stay(): void
    {
        $this->artisan('sic:pages-cutover')
            ->expectsOutputToContain('1 old content item(s) were not copied')
            ->assertSuccessful();

        $this->assertNull(Setting::query()->where('key', 'welcome_hero_content')->value('value'));
        $this->assertNull($this->cit->fresh()->hero_content);
        $this->assertSame(4, HeroSection::query()->count());
        $this->assertSame('Main switched off.', HeroSection::query()->where('is_active', false)->value('content'));
        $this->assertSame(['', 'Main switched off.'], HeroSection::query()->distinct()->orderBy('content')->pluck('content')->all());
    }

    public function test_a_page_whose_document_does_not_validate_stops_the_cutover_and_empties_nothing(): void
    {
        $this->makeHero('Huge', ['content' => str_repeat('a', Limits::MARKDOWN + 1), 'order' => 4]);

        $this->expectExceptionMessage('The content of the page “Home” is not valid');
        try {
            $this->artisan('sic:pages-cutover')->run();
        } finally {
            $this->assertSame(0, Page::query()->count());
            $this->assertSame('Welcome to the college.', Setting::query()->where('key', 'welcome_hero_content')->value('value'));
            $this->assertFalse(Setting::query()->where('key', 'pages_cutover_done')->exists());
        }
    }

    public function test_it_does_its_work_once_even_after_a_role_is_given_up(): void
    {
        $this->artisan('sic:pages-cutover')->assertSuccessful();
        $pages = Page::query()->count();
        $sections = PageSection::query()->count();

        PageRoles::assignHome(null);
        $this->artisan('sic:pages-cutover')->expectsOutputToContain('already done')->assertSuccessful();

        $this->assertSame([$pages, $sections], [Page::query()->count(), PageSection::query()->count()]);
        $this->assertSame(0, $sections);
        $this->assertNull(PageRoles::homePageId());
    }

    public function test_force_runs_it_again_for_the_scopes_without_a_role_only(): void
    {
        $this->artisan('sic:pages-cutover')->assertSuccessful();
        $homeId = PageRoles::homePageId();
        $nursing = $this->makeDepartment('Nursing', 'nursing', ['hero_content' => 'Nursing hero.']);

        $this->artisan('sic:pages-cutover', ['--force' => true])->assertSuccessful();

        $this->assertSame($homeId, PageRoles::homePageId());
        $this->assertSame(1, Page::query()->whereNull('department_id')->count());
        $this->assertSame(1, Page::query()->where('department_id', $this->cit->id)->count());
        $landing = Page::query()->findOrFail($nursing->fresh()->landing_page_id);
        $this->assertContains(['markdown', 'Nursing hero.'], $this->blocksOf($landing));
    }

    public function test_an_existing_home_slug_is_stepped_over(): void
    {
        Page::query()->create(['title' => 'Old home', 'slug' => 'home', 'status' => Page::DRAFT]);

        $this->artisan('sic:pages-cutover')->assertSuccessful();

        $this->assertSame('home-1', Page::query()->findOrFail(PageRoles::homePageId())->slug);
    }

    public function test_the_public_pages_print_the_same_parts_in_the_same_order_after_the_cutover(): void
    {
        $this->makePost('news-one', ['title' => 'News one']);
        $this->makePost('cit-news', ['title' => 'CIT news', 'department_id' => $this->cit->id]);
        $this->artisan('sic:pages-cutover')->assertSuccessful();

        $home = $this->get('/')->assertOk()
            ->assertSeeInOrder(['Welcome to the college.', 'Main first.', 'Main second.', 'Our departments', 'Latest from San Isidro', 'News one'])
            ->assertDontSee('Main switched off.')
            ->assertSee('id="departments"', false);
        $this->assertSame(1, substr_count($home->getContent(), '<h1'));

        $department = $this->get('/departments/cit')->assertOk()
            ->assertSeeInOrder(['College of IT', 'Computing.', 'CIT hero content.', 'CIT hero section.', 'Announcements &amp; events', 'View all 1 from this department'], false)
            ->assertSee('<link rel="canonical"', false);
        $this->assertSame(1, substr_count($department->getContent(), '<h1'));
    }
}
