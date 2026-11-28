<?php

namespace Tests\Feature\Site;

use App\Models\Member;
use App\Models\Page;
use App\Models\PageSection;
use App\Pages\SectionTypes;
use App\Site\Pages;
use App\Site\PageSections;
use App\Site\SiteLayout;
use App\Support\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PagesReadTest extends TestCase
{
    use RefreshDatabase, SeedsSite;

    private int $citId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedOwner();
        $this->citId = $this->makeDepartment('College of IT', 'cit', ['description' => 'Computing.'])->id;
        $this->makeDepartment('Business', 'cba');
    }

    /** @param  list<array<string, mixed>>  $sections */
    private function makePage(string $slug, array $over = [], array $sections = []): Page
    {
        $page = Page::query()->create(['title' => ucfirst($slug), 'slug' => $slug, 'status' => Page::PUBLISHED, ...$over]);
        foreach ($sections as $position => $section) {
            PageSection::query()->create(['page_id' => $page->id, 'position' => $position, ...$section]);
        }

        return $page;
    }

    private function h1Count(string $html): int
    {
        return substr_count($html, '<h1');
    }

    public function test_a_published_page_prints_its_enabled_sections_in_order(): void
    {
        $this->makePost('news-one', ['title' => 'News one']);
        $this->makePage('about', [], [
            ['type' => SectionTypes::BANNER, 'settings' => ['eyebrow' => 'About', 'lead' => 'Who we are.']],
            ['type' => SectionTypes::RICH, 'content' => 'Founded in 1949.'],
            ['type' => SectionTypes::RICH, 'content' => 'Hidden paragraph.', 'is_enabled' => false],
            ['type' => SectionTypes::DEPARTMENTS],
            ['type' => SectionTypes::POSTS, 'settings' => ['limit' => 3, 'heading' => 'Campus news']],
        ]);

        $response = $this->get('/about')->assertOk()
            ->assertSeeInOrder(['Who we are.', 'Founded in 1949.', 'Our departments', 'Campus news', 'News one'])
            ->assertDontSee('Hidden paragraph.')
            ->assertSee('id="departments"', false)
            ->assertSee('<link rel="canonical"', false);
        $this->assertSame(1, $this->h1Count($response->getContent()));
    }

    public function test_a_draft_and_an_unknown_address_answer_404(): void
    {
        $this->makePage('draft', ['status' => Page::DRAFT]);
        $this->get('/draft')->assertNotFound()->assertSee('Page not found');
        $this->get('/nope')->assertNotFound();
        $this->actingAsSuperadmin();
        $this->get('/draft')->assertNotFound();
    }

    public function test_an_unknown_address_costs_one_query_and_no_layout_query(): void
    {
        DB::enableQueryLog();
        $this->assertNull(Pages::read(null, 'nope'));
        $this->assertNull(Pages::read('cit', 'nope'));
        $queries = implode(' ', array_column(DB::getQueryLog(), 'query'));
        $this->assertStringNotContainsString('navigation_links', $queries);
        $this->assertCount(2, DB::getQueryLog());
    }

    public function test_a_department_page_is_served_under_its_department_only(): void
    {
        $this->makePage('labs', ['department_id' => $this->citId], [
            ['type' => SectionTypes::BANNER, 'settings' => ['departmentIntro' => true]],
            ['type' => SectionTypes::RICH, 'content' => 'Three laboratories.'],
        ]);

        $this->get('/departments/cit/labs')->assertOk()
            ->assertSee('College of IT')->assertSee('Computing.')->assertSee('Three laboratories.')
            ->assertSee('/departments/cit/labs"', false);
        $this->get('/departments/cba/labs')->assertNotFound();
        $this->get('/departments/nope/labs')->assertNotFound();
        $this->get('/labs')->assertNotFound();
    }

    public function test_the_same_slug_serves_the_main_site_and_a_department_separately(): void
    {
        $this->makePage('admissions', [], [['type' => SectionTypes::RICH, 'content' => 'College admissions.']]);
        $this->makePage('admissions', ['department_id' => $this->citId], [['type' => SectionTypes::RICH, 'content' => 'CIT admissions.']]);

        $this->get('/admissions')->assertOk()->assertSee('College admissions.')->assertDontSee('CIT admissions.');
        $this->get('/departments/cit/admissions')->assertOk()->assertSee('CIT admissions.');
    }

    public function test_only_the_first_banner_is_the_h1(): void
    {
        $this->makePage('two', [], [
            ['type' => SectionTypes::BANNER, 'settings' => ['title' => 'First banner']],
            ['type' => SectionTypes::BANNER, 'settings' => ['title' => 'Second banner']],
        ]);

        $html = $this->get('/two')->assertOk()->getContent();
        $this->assertSame(1, $this->h1Count($html));
        $this->assertMatchesRegularExpression('#<h1[^>]*>First banner</h1>#', $html);
        $this->assertMatchesRegularExpression('#<h2[^>]*>Second banner</h2>#', $html);
    }

    public function test_a_page_without_banner_or_carousel_gets_a_hidden_h1_with_its_title(): void
    {
        $this->makePage('plain', ['title' => 'Plain page'], [['type' => SectionTypes::RICH, 'content' => 'Text only.']]);

        $html = $this->get('/plain')->assertOk()->getContent();
        $this->assertSame(1, $this->h1Count($html));
        $this->assertStringContainsString('<h1 class="sr-only">Plain page</h1>', $html);
    }

    public function test_a_carousel_carries_the_h1_only_when_the_page_has_no_banner(): void
    {
        $this->makeSlide('carousels/a.webp', ['order' => 1]);
        $this->makePage('gallery', ['title' => 'Gallery'], [['type' => SectionTypes::CAROUSEL]]);
        $this->makePage('gallery-banner', ['title' => 'With banner'], [['type' => SectionTypes::CAROUSEL], ['type' => SectionTypes::BANNER]]);

        $plain = $this->get('/gallery')->assertOk()->getContent();
        $this->assertSame(1, $this->h1Count($plain));
        $this->assertStringContainsString('<h1 class="sr-only">Gallery</h1>', $plain);

        $withBanner = $this->get('/gallery-banner')->assertOk()->getContent();
        $this->assertSame(1, $this->h1Count($withBanner));
        $this->assertStringNotContainsString('sr-only">With banner', $withBanner);
    }

    public function test_a_main_site_carousel_without_slides_shows_the_brand_hero(): void
    {
        $this->makePage('welcome', [], [['type' => SectionTypes::CAROUSEL]]);

        $html = $this->get('/welcome')->assertOk()->assertSee(Site::SITE['tagline'])->getContent();
        $this->assertSame(1, $this->h1Count($html));
    }

    public function test_a_department_carousel_shows_only_that_departments_slides(): void
    {
        $this->makeSlide('carousels/main.webp', ['order' => 1]);
        $this->makeSlide('carousels/cit.webp', ['order' => 1, 'department_id' => $this->citId, 'show_on_main' => false]);
        $page = $this->makePage('tour', ['department_id' => $this->citId], [['type' => SectionTypes::CAROUSEL]]);

        $sections = Pages::present($page)['sections'];
        $this->assertSame(['/storage/carousels/cit.webp'], array_column($sections[0]['slides'], 'imageUrl'));
        $this->assertFalse($sections[0]['tall']);
        $this->assertSame('College of IT highlights', $sections[0]['label']);
        $this->assertSame('Tour', $sections[0]['pageTitle']);
    }

    public function test_an_org_chart_section_is_printed_for_a_department_and_skipped_on_the_main_site(): void
    {
        Member::query()->create(['name' => 'Dean Cruz', 'role' => 'Dean', 'department_id' => $this->citId]);
        $this->makePage('people', ['department_id' => $this->citId], [['type' => SectionTypes::ORG_CHART]]);
        $main = $this->makePage('people', [], [['type' => SectionTypes::ORG_CHART]]);

        $this->get('/departments/cit/people')->assertOk()->assertSee('Dean Cruz')->assertSee('id="org-chart"', false);
        $this->assertSame([], Pages::present($main)['sections']);
    }

    public function test_a_downloads_section_lists_the_newest_files_of_the_page_scope(): void
    {
        $this->makeDownload('Handbook', 'Forms', $this->citId);
        $this->makeDownload('Calendar', 'Forms', null);
        $this->makePage('files', ['department_id' => $this->citId], [['type' => SectionTypes::DOWNLOADS, 'settings' => ['heading' => 'CIT forms']]]);
        $this->makePage('files', [], [['type' => SectionTypes::DOWNLOADS]]);

        $this->get('/departments/cit/files')->assertOk()->assertSee('CIT forms')->assertSee('Handbook')->assertDontSee('Calendar')
            ->assertSee('/downloads?department_id='.$this->citId, false);
        $this->get('/files')->assertOk()->assertSee('Handbook')->assertSee('Calendar');
    }

    public function test_a_row_with_an_unknown_type_is_ignored(): void
    {
        $page = $this->makePage('odd', [], [['type' => 'hero'], ['type' => SectionTypes::RICH, 'content' => 'Kept.']]);

        $this->assertSame([SectionTypes::RICH], array_column(Pages::present($page)['sections'], 'type'));
    }

    public function test_page_seo_uses_the_seo_fields_and_falls_back_to_the_title(): void
    {
        $this->makePage('fees', ['title' => 'Fees', 'seo_title' => 'Tuition and fees', 'seo_description' => 'What a semester costs at San Isidro College.']);
        $this->makePage('history', ['title' => 'History']);

        $this->get('/fees')->assertOk()
            ->assertSee('<title>Tuition and fees | '.Site::SITE['name'].'</title>', false)
            ->assertSee('What a semester costs at San Isidro College.');
        $this->get('/history')->assertOk()->assertSee('<title>History | '.Site::SITE['name'].'</title>', false);
    }

    public function test_existing_routes_keep_their_addresses(): void
    {
        $this->makePage('posts');
        $this->makePage('login');

        $this->get('/posts')->assertOk()->assertDontSee('<h1 class="sr-only">Posts</h1>', false);
        $this->get('/login')->assertOk()->assertDontSee('<h1 class="sr-only">Login</h1>', false);
        $this->get('/departments/cit')->assertOk();
        $this->get('/sitemap.xml')->assertOk();
        // Any method at an address no route owns stays a 404 (anonymous bodies declare their Content-Length: RequestPolicy).
        $this->call('POST', '/about', [], [], [], ['CONTENT_LENGTH' => '0'])->assertNotFound();
    }

    public function test_a_page_is_cached_for_head_requests_like_get(): void
    {
        $this->makePage('about');

        $get = $this->get('/about')->assertOk();
        $head = $this->call('HEAD', '/about')->assertOk();
        $this->assertNotNull($get->headers->get('Cache-Control'));
        $this->assertSame($get->headers->get('Cache-Control'), $head->headers->get('Cache-Control'));
        $this->assertFalse($get->headers->has('Set-Cookie'));
    }

    public function test_the_default_layouts_list_todays_parts_in_order(): void
    {
        $layout = SiteLayout::read();
        $cit = collect($layout['departments'])->firstWhere('slug', 'cit');

        $home = PageSections::defaults(null, $layout);
        $this->assertSame([SectionTypes::CAROUSEL, SectionTypes::DEPARTMENTS, SectionTypes::POSTS], array_column($home['sections'], 'type'));
        $this->assertTrue($home['sections'][0]['brandHero']);
        $this->assertFalse($home['needsHeading']);

        $department = PageSections::defaults($cit, $layout);
        $this->assertSame([SectionTypes::CAROUSEL, SectionTypes::BANNER, SectionTypes::ORG_CHART, SectionTypes::POSTS], array_column($department['sections'], 'type'));
        $this->assertSame(['Department', 'College of IT', 'Computing.', 'h1'], [
            $department['sections'][1]['eyebrow'], $department['sections'][1]['title'], $department['sections'][1]['lead'], $department['sections'][1]['level'],
        ]);
        $this->assertNull($department['sections'][0]['pageTitle']);
        $this->assertFalse($department['needsHeading']);
    }
}
