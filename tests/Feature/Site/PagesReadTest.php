<?php

namespace Tests\Feature\Site;

use App\Content\Blocks\DocumentContext;
use App\Content\Content;
use App\Models\Member;
use App\Models\NavigationLink;
use App\Models\Page;
use App\Models\PageSection;
use App\Pages\DefaultLayouts;
use App\Pages\PageRoles;
use App\Site\DepartmentPages;
use App\Site\HomePage;
use App\Site\Pages;
use App\Site\Seo;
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

    /** A Page document holding these paragraphs (stored as `pages.save` stores it). @return array{content: string, search_text: string} */
    private function document(string ...$paragraphs): array
    {
        $blocks = array_map(fn (string $text, int $i): array => ['id' => "p{$i}", 'type' => 'paragraph', 'props' => ['text' => $text]], $paragraphs, array_keys($paragraphs));
        $stored = Content::forStorage(json_encode(['type' => 'sic-blocks', 'version' => 1, 'blocks' => $blocks], JSON_THROW_ON_ERROR), DocumentContext::Page);

        return ['content' => $stored->value, 'search_text' => $stored->searchText];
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

    public function test_a_published_page_prints_its_document_blocks_in_order(): void
    {
        $this->makePost('news-one', ['title' => 'News one']);
        $this->makePage('about', ['content' => self::pageContent(
            ['id' => 'b1', 'type' => 'banner', 'props' => ['eyebrow' => 'About', 'lead' => 'Who we are.']],
            ['id' => 'p1', 'type' => 'paragraph', 'props' => ['text' => 'Founded in 1949.']],
            ['id' => 'd1', 'type' => 'department-cards', 'props' => ['heading' => '']],
            ['id' => 'l1', 'type' => 'post-list', 'props' => ['heading' => 'Campus news', 'limit' => 3]],
        )]);

        $response = $this->get('/about')->assertOk()
            ->assertSeeInOrder(['Who we are.', 'Founded in 1949.', 'Our departments', 'Campus news', 'News one'])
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
        $this->makePage('labs', ['department_id' => $this->citId, 'content' => self::pageContent(
            ['id' => 'b1', 'type' => 'banner', 'props' => ['departmentIntro' => true]],
            ['id' => 'p1', 'type' => 'paragraph', 'props' => ['text' => 'Three laboratories.']],
        )]);

        $this->get('/departments/cit/labs')->assertOk()
            ->assertSee('College of IT')->assertSee('Computing.')->assertSee('Three laboratories.')
            ->assertSee('/departments/cit/labs"', false);
        $this->get('/departments/cba/labs')->assertNotFound();
        $this->get('/departments/nope/labs')->assertNotFound();
        $this->get('/labs')->assertNotFound();
    }

    public function test_the_same_slug_serves_the_main_site_and_a_department_separately(): void
    {
        $this->makePage('admissions', $this->document('College admissions.'));
        $this->makePage('admissions', ['department_id' => $this->citId, ...$this->document('CIT admissions.')]);

        $this->get('/admissions')->assertOk()->assertSee('College admissions.')->assertDontSee('CIT admissions.');
        $this->get('/departments/cit/admissions')->assertOk()->assertSee('CIT admissions.');
    }

    public function test_only_the_first_banner_is_the_h1(): void
    {
        $this->makePage('two', ['content' => self::pageContent(
            ['id' => 'b1', 'type' => 'banner', 'props' => ['title' => 'First banner']],
            ['id' => 'b2', 'type' => 'banner', 'props' => ['title' => 'Second banner']],
        )]);

        $html = $this->get('/two')->assertOk()->getContent();
        $this->assertSame(1, $this->h1Count($html));
        $this->assertMatchesRegularExpression('#<h1[^>]*>First banner</h1>#', $html);
        $this->assertMatchesRegularExpression('#<h2[^>]*>Second banner</h2>#', $html);
    }

    /** A Page document holding these Blocks, as stored in `pages.content`. */
    private static function pageContent(array ...$blocks): string
    {
        return json_encode(['type' => 'sic-blocks', 'version' => 1, 'blocks' => $blocks], JSON_THROW_ON_ERROR);
    }

    public function test_a_document_page_with_a_banner_has_one_h1_from_it_and_no_hidden_h1(): void
    {
        $this->makePage('welcome', ['title' => 'Welcome page', 'content' => self::pageContent(
            ['id' => 'b1', 'type' => 'banner', 'props' => ['title' => 'Hello there']],
            ['id' => 'b2', 'type' => 'paragraph', 'props' => ['text' => 'Body text.']],
        )]);

        $html = $this->get('/welcome')->assertOk()->assertSee('Body text.')->getContent();
        $this->assertSame(1, $this->h1Count($html));
        $this->assertMatchesRegularExpression('#<h1[^>]*>Hello there</h1>#', $html);
        $this->assertStringNotContainsString('<h1 class="sr-only">', $html);
    }

    public function test_a_department_document_page_banner_with_department_intro_prints_the_department(): void
    {
        $this->makePage('labs', ['department_id' => $this->citId, 'content' => self::pageContent(
            ['id' => 'b1', 'type' => 'banner', 'props' => ['title' => 'Ignored title', 'departmentIntro' => true]],
        )]);

        $html = $this->get('/departments/cit/labs')->assertOk()->assertSee('Computing.')->assertDontSee('Ignored title')->getContent();
        $this->assertMatchesRegularExpression('#<h1[^>]*>College of IT</h1>#', $html);
        $this->assertSame(1, $this->h1Count($html));
    }

    /** A Page document holding a Carousel Block, as stored in `pages.content` (props `{}`). */
    private static function carouselPageContent(): string
    {
        return json_encode(['type' => 'sic-blocks', 'version' => 1, 'blocks' => [['id' => 'c1', 'type' => 'carousel', 'props' => (object) []]]], JSON_THROW_ON_ERROR);
    }

    public function test_a_document_page_with_a_carousel_block_prints_its_scopes_slides_on_every_address(): void
    {
        $this->makeSlide('carousels/main.webp', ['order' => 1]);
        $this->makeSlide('carousels/cit.webp', ['order' => 1, 'department_id' => $this->citId, 'show_on_main' => false]);
        $home = $this->makePage('welcome', ['content' => self::carouselPageContent()]);
        PageRoles::assignHome($home->id);
        $landing = $this->makePage('labs', ['department_id' => $this->citId, 'content' => self::carouselPageContent()]);
        PageRoles::assignLanding($this->citId, $landing->id);
        $this->makePage('tour', ['content' => self::carouselPageContent()]);

        foreach (['/' => 'main.webp', '/departments/cit' => 'cit.webp', '/tour' => 'main.webp'] as $address => $image) {
            $html = $this->get($address)->assertOk()->getContent();
            $this->assertStringContainsString('data-island="site/HeroCarousel"', $html, $address);
            $this->assertStringContainsString('/storage/carousels/'.$image, $html, $address);
            // The carousel's fallback holds the page's one h1, and its first photo the one high-priority image.
            $this->assertSame(1, $this->h1Count($html), $address);
            $this->assertMatchesRegularExpression('#<section\s+aria-roledescription="carousel"[^>]*>\s*<h1 class="sr-only">#', $html, $address);
            $this->assertSame(1, substr_count($html, 'fetchpriority="high"'), $address);
        }
        $this->assertStringNotContainsString('/storage/carousels/main.webp', $this->get('/departments/cit')->getContent());
    }

    public function test_a_page_without_banner_or_carousel_gets_a_hidden_h1_with_its_title(): void
    {
        $this->makePage('plain', ['title' => 'Plain page', ...$this->document('Text only.')]);

        $html = $this->get('/plain')->assertOk()->getContent();
        $this->assertSame(1, $this->h1Count($html));
        $this->assertStringContainsString('<h1 class="sr-only">Plain page</h1>', $html);
    }

    public function test_a_download_list_lists_the_newest_files_of_the_page_scope(): void
    {
        $this->makeDownload('Handbook', 'Forms', $this->citId);
        $this->makeDownload('Calendar', 'Forms', null);
        $this->makePage('files', ['department_id' => $this->citId, 'content' => self::pageContent(
            ['id' => 'dl', 'type' => 'download-list', 'props' => ['heading' => 'CIT forms', 'limit' => 6]],
        )]);
        $this->makePage('files', ['content' => self::pageContent(['id' => 'dl', 'type' => 'download-list', 'props' => ['heading' => '', 'limit' => 6]])]);

        $this->get('/departments/cit/files')->assertOk()->assertSee('CIT forms')->assertSee('Handbook')->assertDontSee('Calendar')
            ->assertSee('/downloads?department_id='.$this->citId, false);
        $this->get('/files')->assertOk()->assertSee('Handbook')->assertSee('Calendar');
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

    public function test_a_page_without_an_seo_description_describes_itself_with_its_document_text(): void
    {
        $page = $this->makePage('welcome', $this->document(str_repeat('Our campus in Malaybalay welcomes every learner. ', 6)));

        $expected = Seo::metaDescription($page->search_text);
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
        $this->makePage('tour', ['content' => self::carouselPageContent()]);
        $this->makePage('plain', $this->document('Text only.'));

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
        $this->makePage('gallery', ['content' => self::pageContent(
            ['id' => 'c1', 'type' => 'carousel', 'props' => (object) []],
            ['id' => 'c2', 'type' => 'carousel', 'props' => (object) []],
        )]);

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

    public function test_a_page_without_carousel_or_posts_has_no_high_priority_image(): void
    {
        Member::query()->create(['name' => 'Dean Cruz', 'role' => 'Dean', 'department_id' => $this->citId]);
        $this->makeDownload('Handbook', 'Forms', $this->citId);
        $this->makePage('overview', ['department_id' => $this->citId, 'content' => self::pageContent(
            ['id' => 'p1', 'type' => 'paragraph', 'props' => ['text' => 'Labs and programs.']],
            ['id' => 'b1', 'type' => 'banner', 'props' => ['departmentIntro' => true]],
            ['id' => 'o1', 'type' => 'org-chart', 'props' => ['heading' => '']],
            ['id' => 'd1', 'type' => 'department-cards', 'props' => ['heading' => '']],
            ['id' => 'dl', 'type' => 'download-list', 'props' => ['heading' => '', 'limit' => 6]],
        )]);

        $html = $this->get('/departments/cit/overview')->assertOk()->assertSee('Dean Cruz')->assertSee('Handbook')->getContent();
        $this->assertStringNotContainsString('fetchpriority="high"', $html);
        $this->assertStringNotContainsString('loading="eager"', $html);
    }

    public function test_the_brand_hero_and_posts_compete_for_the_priority_slot_in_display_order(): void
    {
        $this->makePost('pictured', ['highlight_image_path' => 'posts/pictured.webp']);
        $carousel = ['id' => 'c1', 'type' => 'carousel', 'props' => (object) []];
        $posts = ['id' => 'l1', 'type' => 'post-list', 'props' => ['heading' => '', 'limit' => 3]];
        $this->makePage('hero-first', ['content' => self::pageContent($carousel, $posts)]);
        $this->makePage('posts-first', ['content' => self::pageContent($posts, $carousel)]);

        // The brand hero first: its seal takes the slot and the pictured card stays lazy.
        $html = $this->get('/hero-first')->assertOk()->assertSee(Site::SITE['tagline'])->getContent();
        $this->assertSame(1, substr_count($html, 'fetchpriority="high"'));
        $this->assertSame(0, substr_count($html, 'loading="eager"'));

        // The Post list first: its pictured card takes the slot, and the brand hero after it does not.
        $html = $this->get('/posts-first')->assertOk()->assertSee(Site::SITE['tagline'])->getContent();
        $this->assertSame(1, substr_count($html, 'fetchpriority="high"'));
        $this->assertSame(1, substr_count($html, 'loading="eager"'));
    }

    public function test_the_default_layouts_render_todays_parts_as_documents(): void
    {
        $types = fn (string $content): array => array_column(json_decode($content, true, 512, JSON_THROW_ON_ERROR)['blocks'], 'type');
        $html = fn (array $view): string => implode('', array_column($view['document']['parts'], 'html'));
        $this->assertSame(['carousel', 'department-cards', 'post-list'], $types(DefaultLayouts::home()));
        $this->assertSame(['carousel', 'banner', 'org-chart', 'post-list'], $types(DefaultLayouts::department()));

        // The home page without Slides: the brand hero holds the h1, then the Department cards and the Post list.
        $home = HomePage::read();
        $this->assertNull($home['page']);
        $this->assertArrayNotHasKey('sections', $home);
        $this->assertFalse($home['needsHeading']);
        $this->assertSame(Site::SITE['name'].' — '.Site::SITE['motto'], $home['heading']);
        $homeHtml = $html($home);
        $this->assertSame(1, $this->h1Count($homeHtml));
        $this->assertMatchesRegularExpression('#<h1[^>]*>'.preg_quote(Site::SITE['name'], '#').'</h1>#', $homeHtml);
        $this->assertSame(1, substr_count($homeHtml, 'id="departments"'));
        $this->assertGreaterThan(strpos($homeHtml, 'id="departments"'), strpos($homeHtml, 'Latest from San Isidro'));

        // A Department page: the Banner introduces the Department as the h1; the Carousel prints no h1 of its own.
        $department = DepartmentPages::read('cit');
        $this->assertNull($department['page']);
        $this->assertArrayNotHasKey('sections', $department);
        $this->assertFalse($department['needsHeading']);
        $departmentHtml = $html($department);
        $this->assertSame(1, $this->h1Count($departmentHtml));
        $this->assertMatchesRegularExpression('#<h1[^>]*>College of IT</h1>#', $departmentHtml);
        $this->assertStringContainsString('Department', $departmentHtml);
        $this->assertStringContainsString('Computing.', $departmentHtml);
        $this->assertNull($department['image']);

        $this->get('/')->assertOk();
        $this->assertSame(1, $this->h1Count($this->get('/departments/cit')->assertOk()->getContent()));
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

    public function test_the_home_page_prints_the_college_then_a_posts_item_list(): void
    {
        $this->makePost('news-one', ['title' => 'News one']);

        $ld = $this->jsonLd($this->get('/')->assertOk()->getContent());

        $this->assertSame(['CollegeOrUniversity', 'ItemList', 'WebSite'], array_column($ld, '@type'));
        $this->assertSame('Latest from San Isidro', $ld[1]['name']);
        $this->assertSame(['News one'], array_column($ld[1]['itemListElement'], 'name'));
    }

    public function test_a_page_with_a_document_renders_it_and_not_its_sections(): void
    {
        $this->makePage('doc', ['title' => 'Doc page', ...$this->document('Document words.', 'More words.')], [
            ['type' => 'banner', 'settings' => ['title' => 'Section banner']],
            ['type' => 'rich', 'content' => 'Section words.'],
        ]);

        $html = $this->get('/doc')->assertOk()
            ->assertSeeInOrder(['Document words.', 'More words.'])
            ->assertDontSee('Section banner')
            ->assertDontSee('Section words.')
            ->getContent();
        // Both paragraphs share one flow part, framed as a Rich content section.
        $this->assertSame(1, substr_count($html, 'data-content-section'));
        $this->assertSame(1, substr_count($html, 'data-sic-blocks'));
        $this->assertStringContainsString('<div class="page-frame">', $html);
        // No Block claims the h1: the page view prints the hidden one.
        $this->assertSame(1, $this->h1Count($html));
        $this->assertStringContainsString('<h1 class="sr-only">Doc page</h1>', $html);
    }

    public function test_a_page_with_null_content_prints_only_the_hidden_h1_and_keeps_its_rows(): void
    {
        $page = $this->makePage('legacy', ['title' => 'Legacy page'], [
            ['type' => 'banner', 'settings' => ['title' => 'Section banner']],
            ['type' => 'rich', 'content' => 'Section words.'],
        ]);

        $view = Pages::present($page);
        $this->assertArrayNotHasKey('sections', $view);
        $this->assertSame([], $view['document']['parts']);
        $this->assertSame('', $view['page']['searchText']);
        $this->assertTrue($view['needsHeading']);

        $html = $this->get('/legacy')->assertOk()->assertDontSee('Section banner')->assertDontSee('Section words.')->getContent();
        $this->assertStringNotContainsString('data-content-section', $html);
        $this->assertSame(1, $this->h1Count($html));
        $this->assertStringContainsString('<h1 class="sr-only">Legacy page</h1>', $html);
        // The old rows stay in the database (for rollback and `sic:page-documents`).
        $this->assertSame(2, $page->sections()->count());
    }

    public function test_a_document_page_view_has_no_sections_and_carries_its_search_text(): void
    {
        $page = $this->makePage('doc', $this->document('Document words.'), [['type' => 'rich', 'content' => 'Section words.']]);

        $view = Pages::present($page);
        $this->assertArrayNotHasKey('sections', $view);
        $this->assertSame('Document words.', $view['page']['searchText']);
        $this->assertSame(['flow'], array_column($view['document']['parts'], 'frame'));
        $this->assertFalse($view['document']['hasAlbum']);
        $this->assertTrue($view['needsHeading']);
    }

    public function test_an_invalid_document_renders_nothing_but_the_hidden_h1(): void
    {
        $this->makePage('broken', ['title' => 'Broken', 'content' => '{"type":"sic-blocks","version":1,"blocks":[{"id":"x"}]}'], [
            ['type' => 'rich', 'content' => 'Section words.'],
        ]);

        $html = $this->get('/broken')->assertOk()->assertDontSee('Section words.')->assertDontSee('sic-blocks')->getContent();
        $this->assertStringNotContainsString('data-content-section', $html);
        $this->assertStringContainsString('<h1 class="sr-only">Broken</h1>', $html);
    }

    public function test_a_legacy_markdown_document_is_one_framed_part(): void
    {
        $this->makePage('md', ['content' => "## Our story\n\nFounded in 1949."]);

        $html = $this->get('/md')->assertOk()->assertSeeInOrder(['Our story', 'Founded in 1949.'])->getContent();
        $this->assertSame(1, substr_count($html, 'data-content-section'));
        $this->assertStringContainsString('data-sic-markdown', $html);
    }

    public function test_an_album_in_a_document_prints_the_lightbox_once(): void
    {
        $album = ['id' => 'al', 'type' => 'album', 'props' => ['images' => [['src' => '/storage/a.webp', 'alt' => 'A', 'caption' => '']]]];
        $stored = Content::forStorage(json_encode(['type' => 'sic-blocks', 'version' => 1, 'blocks' => [$album, ['id' => 'p', 'type' => 'paragraph', 'props' => ['text' => 'Words']]]], JSON_THROW_ON_ERROR), DocumentContext::Page);
        $this->makePage('gallery', ['content' => $stored->value, 'search_text' => $stored->searchText]);

        $html = $this->get('/gallery')->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'data-album-lightbox'));
    }

    public function test_a_document_page_without_an_seo_description_describes_itself_with_its_search_text(): void
    {
        $this->makePage('doc', $this->document('Our campus welcomes every learner.'), [['type' => 'rich', 'content' => 'Section words.', 'search_text' => 'Section words.']]);

        $this->get('/doc')->assertOk()->assertSee('<meta name="description" content="Our campus welcomes every learner." />', false);
    }

    public function test_the_home_and_landing_role_holders_render_their_document(): void
    {
        $home = $this->makePage('welcome', $this->document('Home document.'), [['type' => 'rich', 'content' => 'Home section.']]);
        PageRoles::assignHome($home->id);
        $landing = $this->makePage('cit-home', ['department_id' => $this->citId, ...$this->document('Landing document.')], [['type' => 'rich', 'content' => 'Landing section.']]);
        PageRoles::assignLanding($this->citId, $landing->id);

        $this->get('/')->assertOk()->assertSee('Home document.')->assertDontSee('Home section.')
            ->assertSee('<h1 class="sr-only">'.e(Pages::defaultTitle(null)).'</h1>', false);
        $this->get('/departments/cit')->assertOk()->assertSee('Landing document.')->assertDontSee('Landing section.')
            ->assertSee('<h1 class="sr-only">College of IT</h1>', false);
    }

    public function test_a_document_page_with_a_post_list_and_a_download_list_prints_them_and_their_item_lists(): void
    {
        $this->makePost('news-one', ['title' => 'News one', 'created_at' => $this->day(2)]);
        $this->makePost('news-two', ['title' => 'News two', 'created_at' => $this->day(1)]);
        $this->makeDownload('Calendar', 'Forms', null);
        $this->makePage('campus', ['content' => self::pageContent(
            ['id' => 'p1', 'type' => 'paragraph', 'props' => ['text' => 'About our campus.']],
            ['id' => 'pl', 'type' => 'post-list', 'props' => ['heading' => 'Campus news', 'limit' => 3]],
            ['id' => 'dl', 'type' => 'download-list', 'props' => ['heading' => 'Forms', 'limit' => 3]],
        )]);

        $html = $this->get('/campus')->assertOk()
            ->assertSeeInOrder(['About our campus.', 'Campus news', 'View all posts', 'News one', 'News two', 'Forms', 'View all files', 'Calendar'])
            ->getContent();
        $lists = $this->itemLists($html);

        $this->assertSame(['Campus news', 'Forms'], array_column($lists, 'name'));
        $this->assertSame([2, 1], array_column($lists, 'numberOfItems'));
        $this->assertSame(['News one', 'News two'], array_column($lists[0]['itemListElement'], 'name'));
        $this->assertSame(['ItemList', 'ItemList', 'BreadcrumbList'], array_column($this->jsonLd($html), '@type'));
        // The lists print their own sections: only the paragraph sits in the framed content flow.
        $this->assertSame(1, substr_count($html, 'data-content-section'));
    }

    public function test_a_department_document_post_list_links_to_all_the_departments_posts(): void
    {
        for ($n = 1; $n <= 4; $n++) {
            $this->makePost("cit-{$n}", ['department_id' => $this->citId, 'created_at' => $this->day($n)]);
        }
        $this->makePage('news', ['department_id' => $this->citId, 'content' => self::pageContent(
            ['id' => 'pl', 'type' => 'post-list', 'props' => ['heading' => '', 'limit' => 3]],
        )]);

        $html = $this->get('/departments/cit/news')->assertOk()
            ->assertSee('Announcements &amp; events', false)
            ->assertSee('View all 4 from this department')
            ->assertDontSee('/posts/cit-1')
            ->getContent();
        $this->assertSame(['Announcements & events'], array_column($this->itemLists($html), 'name'));
    }

    public function test_a_main_site_document_post_list_without_posts_shows_the_empty_state_and_no_item_list(): void
    {
        $this->makePage('quiet', ['content' => self::pageContent(
            ['id' => 'pl', 'type' => 'post-list', 'props' => ['heading' => '', 'limit' => 6]],
            ['id' => 'dl', 'type' => 'download-list', 'props' => ['heading' => '', 'limit' => 6]],
        )]);

        $this->get('/quiet')->assertOk()
            ->assertSee('No posts yet.')
            ->assertDontSee('View all files')
            ->assertDontSee('"@type":"ItemList"', false);
    }

    public function test_a_pictured_card_in_a_document_post_list_holds_the_priority_slot(): void
    {
        $this->makePost('unpictured', ['created_at' => $this->day(2)]);
        $this->makePost('pictured', ['highlight_image_path' => 'posts/pictured.webp', 'created_at' => $this->day(1)]);
        $this->makePage('news', ['content' => self::pageContent(
            ['id' => 'pl', 'type' => 'post-list', 'props' => ['heading' => '', 'limit' => 3]],
        )]);

        $html = $this->get('/news')->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'fetchpriority="high"'));
        $this->assertSame(1, substr_count($html, 'loading="eager"'));
    }

    public function test_the_home_page_document_prints_the_college_then_its_post_list_item_list(): void
    {
        $this->makePost('news-one', ['title' => 'News one']);
        $home = $this->makePage('welcome', ['content' => self::pageContent(
            ['id' => 'pl', 'type' => 'post-list', 'props' => ['heading' => '', 'limit' => 6]],
        )]);
        PageRoles::assignHome($home->id);

        $ld = $this->jsonLd($this->get('/')->assertOk()->getContent());

        $this->assertSame(['CollegeOrUniversity', 'ItemList', 'WebSite'], array_column($ld, '@type'));
        $this->assertSame('Latest from San Isidro', $ld[1]['name']);
        $this->assertSame(['News one'], array_column($ld[1]['itemListElement'], 'name'));
    }

    public function test_a_department_landing_document_keeps_its_department_json_ld_first(): void
    {
        $this->makePost('cit-news', ['title' => 'CIT news item', 'department_id' => $this->citId]);
        $landing = $this->makePage('home', ['department_id' => $this->citId, 'content' => self::pageContent(
            ['id' => 'pl', 'type' => 'post-list', 'props' => ['heading' => 'CIT updates', 'limit' => 3]],
        )]);
        PageRoles::assignLanding($this->citId, $landing->id);

        $ld = $this->jsonLd($this->get('/departments/cit')->assertOk()->getContent());

        $this->assertSame(['CollegeOrUniversity', 'ItemList', 'BreadcrumbList'], array_column($ld, '@type'));
        $this->assertSame('CIT updates', $ld[1]['name']);
    }
}
