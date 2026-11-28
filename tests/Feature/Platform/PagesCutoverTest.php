<?php

namespace Tests\Feature\Platform;

use App\Models\Department;
use App\Models\HeroSection;
use App\Models\Page;
use App\Models\PageSection;
use App\Models\Setting;
use App\Pages\PageRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Site\SeedsSite;
use Tests\TestCase;

/** `sic:pages-cutover`: the old page content becomes Pages once, in the old order, and the old values are emptied. */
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

    /** @return list<array{0: string, 1: bool, 2: ?string}> type, enabled, content of each section in order */
    private function sectionsOf(Page $page): array
    {
        return $page->sections()->get()->map(fn (PageSection $s): array => [$s->type, $s->is_enabled, $s->content])->all();
    }

    public function test_the_home_page_gets_the_old_parts_in_the_old_order_and_the_home_role(): void
    {
        $this->artisan('sic:pages-cutover')->assertSuccessful();

        $home = Page::query()->findOrFail(PageRoles::homePageId());
        $this->assertSame(['Home', 'home', Page::PUBLISHED, null], [$home->title, $home->slug, $home->status, $home->department_id]);
        $this->assertSame([
            ['carousel', true, null],
            ['rich', true, 'Welcome to the college.'],
            ['rich', true, 'Main first.'],
            ['rich', true, 'Main second.'],
            ['rich', false, 'Main switched off.'],
            ['departments', true, null],
            ['posts', true, null],
        ], $this->sectionsOf($home));
        $this->assertStringContainsString('Welcome to the college', $home->sections()->get()[1]->search_text);
        $this->assertSame(['limit' => 6, 'heading' => null], $home->sections()->get()[6]->settings);
    }

    public function test_each_department_gets_a_landing_page_with_its_banner_and_content(): void
    {
        $this->artisan('sic:pages-cutover')->assertSuccessful();

        $cit = Page::query()->findOrFail($this->cit->fresh()->landing_page_id);
        $this->assertSame(['College of IT', 'home', Page::PUBLISHED, $this->cit->id], [$cit->title, $cit->slug, $cit->status, $cit->department_id]);
        $this->assertSame([
            ['carousel', true, null],
            ['banner', true, null],
            ['rich', true, 'CIT hero content.'],
            ['rich', true, 'CIT hero section.'],
            ['org-chart', true, null],
            ['posts', true, null],
        ], $this->sectionsOf($cit));
        $this->assertTrue($cit->sections()->get()[1]->settings['departmentIntro']);

        // A Department with nothing to copy still gets its page: the same parts without Rich content.
        $cba = Page::query()->findOrFail($this->cba->fresh()->landing_page_id);
        $this->assertSame(['carousel', 'banner', 'org-chart', 'posts'], array_column($this->sectionsOf($cba), 0));
    }

    public function test_the_old_values_are_emptied_and_their_tables_stay(): void
    {
        $this->artisan('sic:pages-cutover')->assertSuccessful();

        $this->assertNull(Setting::query()->where('key', 'welcome_hero_content')->value('value'));
        $this->assertNull($this->cit->fresh()->hero_content);
        $this->assertSame(4, HeroSection::query()->count());
        $this->assertSame([''], HeroSection::query()->distinct()->pluck('content')->all());
        $this->assertSame([''], HeroSection::query()->distinct()->pluck('search_text')->all());
    }

    public function test_it_does_its_work_once_even_after_a_role_is_given_up(): void
    {
        $this->artisan('sic:pages-cutover')->assertSuccessful();
        $pages = Page::query()->count();
        $sections = PageSection::query()->count();

        PageRoles::assignHome(null);
        $this->artisan('sic:pages-cutover')->expectsOutputToContain('already done')->assertSuccessful();

        $this->assertSame([$pages, $sections], [Page::query()->count(), PageSection::query()->count()]);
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
        $this->assertContains(['rich', true, 'Nursing hero.'], $this->sectionsOf($landing));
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
