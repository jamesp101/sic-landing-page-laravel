<?php

namespace Tests\Feature\Site;

use App\Content\Content;
use App\Models\Member;
use App\Models\NavigationLink;
use App\Models\Page;
use App\Models\PageSection;
use App\Pages\PageRoles;
use App\Pages\SectionTypes;
use App\Site\Pages;
use App\Site\PageSections;
use App\Site\Posts;
use App\Site\Seo;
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

    /** @return list<array<string, mixed>> The page's JSON-LD objects, in print order. */
    private function jsonLd(string $html): array
    {
        preg_match_all('#<script type="application/ld\+json" nonce="[^"]*">(.*?)</script>#s', $html, $matches);

        return array_map(fn (string $json): array => json_decode($json, true, 512, JSON_THROW_ON_ERROR), $matches[1]);
    }

    /** @return list<array<string, mixed>> */
    private function itemLists(string $html): array
    {
        return array_values(array_filter($this->jsonLd($html), fn (array $item): bool => $item['@type'] === 'ItemList'));
    }

    /** @return list<string> The logged queries that read `$table`. */
    private function queriesOn(string $table): array
    {
        return array_values(array_filter(
            array_column(DB::getQueryLog(), 'query'),
            fn (string $sql): bool => str_contains($sql, 'from "'.$table.'"'),
        ));
    }

    public function test_repeated_carousels_share_one_slides_read(): void
    {
        $this->makeSlide('carousels/a.webp', ['order' => 1]);
        $page = $this->makePage('twice', [], [['type' => SectionTypes::CAROUSEL], ['type' => SectionTypes::CAROUSEL]]);

        DB::enableQueryLog();
        $sections = Pages::present($page)['sections'];
        $slideQueries = $this->queriesOn('carousel_items');
        DB::disableQueryLog();

        $this->assertCount(1, $slideQueries);
        $this->assertSame($sections[0]['slides'], $sections[1]['slides']);
        $this->assertSame(['/storage/carousels/a.webp'], array_column($sections[1]['slides'], 'imageUrl'));
    }

    public function test_posts_sections_share_one_list_read_at_the_widest_limit_and_one_count(): void
    {
        for ($n = 1; $n <= 7; $n++) {
            $this->makePost("cit-{$n}", ['department_id' => $this->citId, 'created_at' => $this->day($n)]);
        }
        $page = $this->makePage('news', ['department_id' => $this->citId], [
            ['type' => SectionTypes::POSTS, 'settings' => ['limit' => 3]],
            ['type' => SectionTypes::POSTS, 'settings' => ['limit' => 6]],
        ]);

        DB::enableQueryLog();
        $sections = Pages::present($page)['sections'];
        $postQueries = $this->queriesOn('posts');
        DB::disableQueryLog();

        $this->assertCount(2, $postQueries);
        $this->assertCount(1, array_filter($postQueries, fn (string $sql): bool => str_contains($sql, 'count(*)')));
        $this->assertSame(array_column(Posts::newest(3, $this->citId), 'id'), array_column($sections[0]['posts'], 'id'));
        $this->assertSame(array_column(Posts::newest(6, $this->citId), 'id'), array_column($sections[1]['posts'], 'id'));
        $this->assertSame([7, 7], array_column($sections, 'postCount'));
    }

    public function test_downloads_sections_share_one_list_read_at_the_widest_limit(): void
    {
        for ($n = 1; $n <= 7; $n++) {
            $this->makeDownload("Form {$n}", 'Forms', $this->citId);
        }
        $page = $this->makePage('files', ['department_id' => $this->citId], [
            ['type' => SectionTypes::DOWNLOADS, 'settings' => ['limit' => 3]],
            ['type' => SectionTypes::DOWNLOADS, 'settings' => ['limit' => 6]],
        ]);

        DB::enableQueryLog();
        $sections = Pages::present($page)['sections'];
        $downloadQueries = $this->queriesOn('downloads');
        DB::disableQueryLog();

        $this->assertCount(1, $downloadQueries);
        $this->assertCount(3, $sections[0]['files']);
        $this->assertCount(6, $sections[1]['files']);
        $this->assertSame(array_slice(array_column($sections[1]['files'], 'id'), 0, 3), array_column($sections[0]['files'], 'id'));
    }

    public function test_repeated_org_charts_share_one_members_read(): void
    {
        Member::query()->create(['name' => 'Dean Cruz', 'role' => 'Dean', 'department_id' => $this->citId]);
        $page = $this->makePage('people', ['department_id' => $this->citId], [['type' => SectionTypes::ORG_CHART], ['type' => SectionTypes::ORG_CHART]]);

        DB::enableQueryLog();
        $sections = Pages::present($page)['sections'];
        $memberQueries = $this->queriesOn('members');
        DB::disableQueryLog();

        $this->assertCount(1, $memberQueries);
        $this->assertSame(['Dean Cruz'], array_column($sections[0]['members'], 'name'));
        $this->assertSame($sections[0]['members'], $sections[1]['members']);
    }

    public function test_org_chart_style_prints_once(): void
    {
        Member::query()->create(['name' => 'Dean Cruz', 'role' => 'Dean', 'department_id' => $this->citId]);
        $this->makePage('people', ['department_id' => $this->citId], [['type' => SectionTypes::ORG_CHART], ['type' => SectionTypes::ORG_CHART]]);

        $html = $this->get('/departments/cit/people')->assertOk()->getContent();
        $this->assertSame(2, substr_count($html, 'Dean Cruz'));
        $this->assertSame(1, preg_match_all('#<style nonce="[^"]*">\s*\.org-list#', $html));
        $this->assertSame(1, substr_count($html, 'id="org-chart"'));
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

    public function test_a_departments_section_prints_its_heading(): void
    {
        $this->makePage('schools', [], [['type' => SectionTypes::DEPARTMENTS, 'settings' => ['heading' => 'Our schools']]]);

        $this->get('/schools')->assertOk()->assertSee('Our schools')->assertDontSee('Our departments');
    }

    public function test_an_org_chart_section_prints_its_heading(): void
    {
        Member::query()->create(['name' => 'Dean Cruz', 'role' => 'Dean', 'department_id' => $this->citId]);
        $this->makePage('people', ['department_id' => $this->citId], [['type' => SectionTypes::ORG_CHART, 'settings' => ['heading' => 'Our people']]]);

        $this->get('/departments/cit/people')->assertOk()
            ->assertSee('Our people')->assertSee('Dean Cruz')->assertDontSee('Leadership &amp; faculty', false);
    }

    public function test_an_empty_or_absent_heading_prints_the_usual_one(): void
    {
        Member::query()->create(['name' => 'Dean Cruz', 'role' => 'Dean', 'department_id' => $this->citId]);
        $this->makePage('people', ['department_id' => $this->citId], [
            ['type' => SectionTypes::ORG_CHART, 'settings' => ['heading' => '  ']],
            ['type' => SectionTypes::DEPARTMENTS],
        ]);
        $this->makePage('schools', [], [['type' => SectionTypes::DEPARTMENTS, 'settings' => ['heading' => '']]]);

        $this->get('/departments/cit/people')->assertOk()
            ->assertSee('Leadership &amp; faculty', false)->assertSee('Our departments');
        $this->get('/schools')->assertOk()->assertSee('Our departments');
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

    public function test_a_page_without_an_seo_description_describes_itself_with_its_first_rich_text(): void
    {
        $stored = Content::forStorage(str_repeat('Our campus in Malaybalay welcomes every learner. ', 6));
        $this->makePage('welcome', [], [
            ['type' => SectionTypes::BANNER, 'settings' => ['title' => 'Welcome']],
            ['type' => SectionTypes::RICH, 'content' => $stored->value, 'search_text' => $stored->searchText],
        ]);

        $expected = Seo::metaDescription($stored->searchText);
        $this->assertLessThanOrEqual(Seo::META_DESCRIPTION_MAX, mb_strlen($expected));
        $this->assertStringEndsWith('…', $expected);
        $this->get('/welcome')->assertOk()
            ->assertSee('<meta name="description" content="'.e($expected).'" />', false)
            ->assertSee('<meta property="og:description" content="'.e($expected).'" />', false)
            ->assertSee('<meta name="twitter:description" content="'.e($expected).'" />', false);
    }

    public function test_a_page_without_an_image_shares_its_first_slide_else_the_site_default(): void
    {
        $this->makeSlide('carousels/hero.webp', ['order' => 1]);
        $this->makePage('tour', [], [['type' => SectionTypes::CAROUSEL]]);
        $this->makePage('plain', [], [['type' => SectionTypes::RICH, 'content' => 'Text only.']]);

        $tour = $this->get('/tour')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<meta property="og:image" content="https?://[^"]+/storage/carousels/hero\.webp" />#', $tour);
        $this->assertMatchesRegularExpression('#<meta name="twitter:image" content="https?://[^"]+/storage/carousels/hero\.webp" />#', $tour);

        $default = preg_quote(Site::SITE['defaultOgImage'], '#');
        $plain = $this->get('/plain')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<meta property="og:image" content="https?://[^"]+'.$default.'" />#', $plain);
        $this->assertMatchesRegularExpression('#<meta name="twitter:image" content="https?://[^"]+'.$default.'" />#', $plain);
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

    public function test_only_the_first_carousel_with_slides_loads_an_image_with_high_priority(): void
    {
        $this->makeSlide('carousels/a.webp', ['order' => 1]);
        $page = $this->makePage('gallery', [], [['type' => SectionTypes::CAROUSEL], ['type' => SectionTypes::CAROUSEL]]);

        $this->assertSame([true, false], array_column(Pages::present($page)['sections'], 'priority'));

        $html = $this->get('/gallery')->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'fetchpriority="high"'));
        $islands = explode('data-island="site/HeroCarousel"', $html);
        $this->assertCount(3, $islands);
        $this->assertStringContainsString('fetchpriority="high"', $islands[1]);
        $this->assertStringContainsString('&quot;priority&quot;:true', $islands[1]);
        // The second Carousel: island props opt out, and its first Slide stays lazy.
        $this->assertStringContainsString('&quot;priority&quot;:false', $islands[2]);
        $this->assertStringContainsString('loading="lazy"', $islands[2]);
        $this->assertStringNotContainsString('loading="eager"', $islands[2]);
        $this->assertStringNotContainsString('fetchpriority="high"', $islands[2]);
    }

    public function test_a_carousel_with_slides_holds_the_priority_slot_even_after_posts(): void
    {
        $this->makeSlide('carousels/a.webp', ['order' => 1]);
        $this->makePost('pictured', ['highlight_image_path' => 'posts/pictured.webp']);
        $page = $this->makePage('news', [], [['type' => SectionTypes::POSTS, 'settings' => ['limit' => 3]], ['type' => SectionTypes::CAROUSEL]]);

        $sections = Pages::present($page)['sections'];
        $this->assertNull($sections[0]['priorityIndex']);
        $this->assertTrue($sections[1]['priority']);

        $html = $this->get('/news')->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'fetchpriority="high"'));
        $this->assertGreaterThan(strpos($html, 'data-island="site/HeroCarousel"'), strpos($html, 'fetchpriority="high"'));
    }

    public function test_without_a_carousel_the_first_pictured_post_holds_the_priority_slot(): void
    {
        $this->makePost('unpictured', ['created_at' => $this->day(2)]);
        $this->makePost('pictured', ['highlight_image_path' => 'posts/pictured.webp', 'created_at' => $this->day(1)]);
        $page = $this->makePage('news', [], [['type' => SectionTypes::POSTS, 'settings' => ['limit' => 3]]]);

        $sections = Pages::present($page)['sections'];
        $this->assertSame(['unpictured', 'pictured'], array_column($sections[0]['posts'], 'slug'));
        $this->assertSame(1, $sections[0]['priorityIndex']);

        $html = $this->get('/news')->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'fetchpriority="high"'));
        $this->assertSame(1, substr_count($html, 'loading="eager"'));
    }

    public function test_a_page_without_carousel_or_posts_has_no_high_priority_image(): void
    {
        Member::query()->create(['name' => 'Dean Cruz', 'role' => 'Dean', 'department_id' => $this->citId]);
        $this->makeDownload('Handbook', 'Forms', $this->citId);
        $this->makePage('overview', ['department_id' => $this->citId], [
            ['type' => SectionTypes::RICH, 'content' => 'Labs and programs.'],
            ['type' => SectionTypes::BANNER, 'settings' => ['departmentIntro' => true]],
            ['type' => SectionTypes::ORG_CHART],
            ['type' => SectionTypes::DEPARTMENTS],
            ['type' => SectionTypes::DOWNLOADS],
        ]);

        $html = $this->get('/departments/cit/overview')->assertOk()->assertSee('Dean Cruz')->assertSee('Handbook')->getContent();
        $this->assertStringNotContainsString('fetchpriority="high"', $html);
        $this->assertStringNotContainsString('loading="eager"', $html);
    }

    public function test_the_brand_hero_and_posts_compete_for_the_priority_slot_in_display_order(): void
    {
        $this->makePost('pictured', ['highlight_image_path' => 'posts/pictured.webp']);
        $heroFirst = $this->makePage('hero-first', [], [['type' => SectionTypes::CAROUSEL], ['type' => SectionTypes::POSTS, 'settings' => ['limit' => 3]]]);
        $postsFirst = $this->makePage('posts-first', [], [['type' => SectionTypes::POSTS, 'settings' => ['limit' => 3]], ['type' => SectionTypes::CAROUSEL]]);

        $sections = Pages::present($heroFirst)['sections'];
        $this->assertTrue($sections[0]['brandHero']);
        $this->assertTrue($sections[0]['priority']);
        $this->assertNull($sections[1]['priorityIndex']);
        $html = $this->get('/hero-first')->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'fetchpriority="high"'));
        $this->assertSame(0, substr_count($html, 'loading="eager"'));

        $sections = Pages::present($postsFirst)['sections'];
        $this->assertSame(0, $sections[0]['priorityIndex']);
        $this->assertTrue($sections[1]['brandHero']);
        $this->assertFalse($sections[1]['priority']);
        $html = $this->get('/posts-first')->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'fetchpriority="high"'));
        $this->assertSame(1, substr_count($html, 'loading="eager"'));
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

    public function test_a_main_site_page_read_looks_up_the_home_page_once(): void
    {
        $home = $this->makePage('welcome');
        $about = $this->makePage('about');
        PageRoles::assignHome($home->id);
        NavigationLink::query()->create(['label' => 'Home', 'url' => '/stored-home', 'order' => 1, 'page_id' => $home->id]);
        NavigationLink::query()->create(['label' => 'About', 'url' => '/stored-about', 'order' => 2, 'page_id' => $about->id]);
        $homeLookups = fn (): int => count(array_filter(
            DB::getQueryLog(),
            fn (array $q): bool => str_contains($q['query'], 'settings') && in_array('home_page_id', $q['bindings'], true),
        ));

        DB::enableQueryLog();
        $view = Pages::read(null, 'about');
        $this->assertSame(1, $homeLookups());
        $this->assertNull($view['page']['role']);
        $this->assertSame('/about', $view['page']['href']);
        $this->assertSame(['/', '/about'], array_column($view['layout']['navLinks'], 'url'));

        DB::flushQueryLog();
        $view = Pages::read(null, 'welcome');
        $this->assertSame(1, $homeLookups());
        $this->assertSame(PageRoles::HOME, $view['page']['role']);
        $this->assertSame('/', $view['page']['href']);
        $this->assertSame(['/', '/about'], array_column($view['layout']['navLinks'], 'url'));
    }

    public function test_posts_and_downloads_sections_print_one_item_list_each_in_section_order(): void
    {
        $this->makePost('news-one', ['title' => 'News one', 'created_at' => $this->day(2)]);
        $this->makePost('news-two', ['title' => 'News two', 'created_at' => $this->day(1)]);
        $this->makeDownload('Calendar', 'Forms', null);
        $this->makePage('campus', [], [
            ['type' => SectionTypes::BANNER, 'settings' => ['title' => 'Campus']],
            ['type' => SectionTypes::POSTS, 'settings' => ['limit' => 3, 'heading' => 'Campus news']],
            ['type' => SectionTypes::DOWNLOADS, 'settings' => ['limit' => 3, 'heading' => 'Forms']],
        ]);

        $html = $this->get('/campus')->assertOk()->assertSee('News one')->assertSee('News two')->assertSee('Calendar')->getContent();
        $lists = $this->itemLists($html);

        $this->assertSame(['Campus news', 'Forms'], array_column($lists, 'name'));
        $this->assertSame([2, 1], array_column($lists, 'numberOfItems'));
        $this->assertSame(['News one', 'News two'], array_column($lists[0]['itemListElement'], 'name'));
        $this->assertSame([1, 2], array_column($lists[0]['itemListElement'], 'position'));
        $this->assertStringEndsWith('/posts/news-one', $lists[0]['itemListElement'][0]['url']);
        $this->assertSame(['Calendar'], array_column($lists[1]['itemListElement'], 'name'));
        foreach ([...$lists[0]['itemListElement'], ...$lists[1]['itemListElement']] as $item) {
            $this->assertMatchesRegularExpression('#^https?://[^/]+/#', $item['url']);
        }
        // The Page's own JSON-LD comes before the layout's BreadcrumbList.
        $this->assertSame(['ItemList', 'ItemList', 'BreadcrumbList'], array_column($this->jsonLd($html), '@type'));
    }

    public function test_a_page_without_listed_posts_or_downloads_prints_no_item_list(): void
    {
        $this->makePage('quiet', [], [
            ['type' => SectionTypes::RICH, 'content' => 'Text only.'],
            ['type' => SectionTypes::POSTS, 'settings' => ['limit' => 3, 'heading' => 'Campus news']],
            ['type' => SectionTypes::DOWNLOADS, 'settings' => ['limit' => 3, 'heading' => 'Forms']],
        ]);

        $this->get('/quiet')->assertOk()->assertDontSee('"@type":"ItemList"', false);
    }

    public function test_the_home_page_prints_the_college_then_a_posts_item_list(): void
    {
        $this->makePost('news-one', ['title' => 'News one']);

        $ld = $this->jsonLd($this->get('/')->assertOk()->getContent());

        $this->assertSame(['CollegeOrUniversity', 'ItemList', 'WebSite'], array_column($ld, '@type'));
        $this->assertSame('Latest from San Isidro', $ld[1]['name']);
        $this->assertSame(['News one'], array_column($ld[1]['itemListElement'], 'name'));
    }

    public function test_a_department_landing_page_keeps_its_department_json_ld_first(): void
    {
        $this->makePost('cit-news', ['title' => 'CIT news item', 'department_id' => $this->citId]);
        $landing = $this->makePage('home', ['department_id' => $this->citId], [
            ['type' => SectionTypes::BANNER, 'settings' => ['departmentIntro' => true]],
            ['type' => SectionTypes::POSTS, 'settings' => ['limit' => 3, 'heading' => 'CIT updates']],
        ]);
        PageRoles::assignLanding($this->citId, $landing->id);

        $ld = $this->jsonLd($this->get('/departments/cit')->assertOk()->getContent());

        $this->assertSame(['CollegeOrUniversity', 'ItemList', 'BreadcrumbList'], array_column($ld, '@type'));
        $this->assertStringEndsWith('#department', $ld[0]['@id']);
        $this->assertSame('CIT updates', $ld[1]['name']);
        $this->assertSame(['CIT news item'], array_column($ld[1]['itemListElement'], 'name'));
    }
}
