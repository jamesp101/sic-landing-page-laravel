<?php

namespace Tests\Feature\Site;

use App\Content\Blocks\DocumentContext;
use App\Content\Content;
use App\Models\CarouselItem;
use App\Models\Department;
use App\Models\Member;
use App\Models\Page;
use App\Models\Post;
use App\Pages\PageRoles;
use App\Site\DepartmentPages;
use App\Site\HomePage;
use App\Site\Pages;
use App\Site\Seo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PageDataTest extends TestCase
{
    use RefreshDatabase, SeedsSite;

    private const SITE = 'http://localhost/';

    private int $citId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedOwner();
        $this->citId = $this->makeDepartment('CIT', 'cit')->id;
        $cbaId = $this->makeDepartment('CBA', 'cba')->id;

        for ($n = 1; $n <= 8; $n++) {
            $this->makePost("cit-{$n}", ['department_id' => $this->citId, 'created_at' => $this->day($n)]);
        }
        $this->makePost('cba-1', ['department_id' => $cbaId, 'created_at' => $this->day(20)]);
        $this->makePost('main-1', ['created_at' => $this->day(5)]);

        $this->makeSlide('carousels/b.webp', ['order' => 2]);
        $this->makeSlide('carousels/a.webp', ['order' => 1]);
        $this->makeSlide('carousels/hidden.webp', ['order' => 0, 'show_on_main' => false]);
        $this->makeSlide('carousels/cit-2.webp', ['order' => 2, 'department_id' => $this->citId, 'show_on_main' => false]);
        $this->makeSlide('carousels/cit-1.webp', ['order' => 1, 'department_id' => $this->citId, 'show_on_main' => false]);

        $dean = Member::query()->create(['name' => 'Dean', 'role' => 'Dean', 'department_id' => $this->citId]);
        Member::query()->create(['name' => 'Staff', 'role' => 'Staff', 'department_id' => $this->citId, 'parent_id' => $dean->id]);
        Member::query()->create(['name' => 'Other', 'role' => 'Dean', 'department_id' => $cbaId]);
    }

    /** @param  list<array<string, mixed>>  $blocks  the Page's document, stored as `pages.save` stores it */
    private function makePage(string $slug, array $over = [], array $blocks = []): Page
    {
        $stored = Content::forStorage(json_encode(['type' => 'sic-blocks', 'version' => 1, 'blocks' => $blocks], JSON_THROW_ON_ERROR), DocumentContext::Page);

        return Page::query()->create([
            'title' => ucfirst($slug), 'slug' => $slug, 'status' => Page::PUBLISHED,
            'content' => $blocks === [] ? null : $stored->value, 'search_text' => $blocks === [] ? '' : $stored->searchText,
            ...$over,
        ]);
    }

    private static function carousel(): array
    {
        return ['id' => 'c1', 'type' => 'carousel', 'props' => (object) []];
    }

    private static function paragraph(string $id, string $text): array
    {
        return ['id' => $id, 'type' => 'paragraph', 'props' => ['text' => $text]];
    }

    /** The printed parts of a view's document (a default layout or a Page's document). */
    private function documentHtml(array $view): string
    {
        return implode('', array_column($view['document']['parts'], 'html'));
    }

    /** Asserts that `$needles` all occur in `$html`, in this order. */
    private function assertInOrder(array $needles, string $html): void
    {
        $at = -1;
        foreach ($needles as $needle) {
            $found = strpos($html, $needle, $at + 1);
            $this->assertNotFalse($found, "{$needle} is printed after the previous one");
            $at = $found;
        }
    }

    public function test_home_without_a_home_page_reads_the_default_document(): void
    {
        $home = HomePage::read();

        $this->assertNull($home['page']);
        $this->assertNull($home['department']);
        $this->assertArrayNotHasKey('sections', $home);
        $html = $this->documentHtml($home);
        // Carousel (the Main site Slides, its hidden h1), Department cards, then the six newest Posts.
        $this->assertInOrder(['a.webp', 'b.webp', '<h1 class="sr-only">San Isidro College — Ora et Labora</h1>', 'id="departments"', 'href="/departments/cba"', 'href="/departments/cit"', 'Latest from San Isidro'], $html);
        $this->assertStringNotContainsString('hidden.webp', $html);
        $this->assertInOrder(array_map(fn (string $slug): string => 'href="/posts/'.$slug.'"', ['cba-1', 'cit-8', 'cit-7', 'cit-6', 'main-1', 'cit-5']), $html);
        $this->assertStringNotContainsString('href="/posts/cit-4"', $html);
        $this->assertSame(['cba', 'cit'], array_column($home['layout']['departments'], 'slug'));
        $this->assertFalse($home['needsHeading']);
    }

    public function test_home_reads_the_published_page_that_holds_the_home_role(): void
    {
        $page = $this->makePage('welcome', ['seo_title' => 'Welcome'], [self::carousel(), self::paragraph('p1', 'Hello')]);
        PageRoles::assignHome($page->id);

        $home = HomePage::read();
        $this->assertSame([$page->id, 'home', '/'], [$home['page']['id'], $home['page']['role'], $home['page']['href']]);
        $this->assertArrayNotHasKey('sections', $home);
        // The Carousel prints the role's title as the hidden h1, then the Page's own text.
        $this->assertInOrder(['a.webp', '<h1 class="sr-only">San Isidro College — Ora et Labora</h1>', 'Hello'], $this->documentHtml($home));
        $this->assertSame('San Isidro College — Ora et Labora', $home['heading']);

        $seo = Seo::withPageSeo(Seo::homePageSeo(self::SITE), $home['page']);
        $this->assertSame(['Welcome', '/'], [$seo['title'], $seo['canonical']]);
        $this->assertArrayHasKey('jsonLd', $seo);
    }

    public function test_a_draft_a_deleted_or_a_department_page_does_not_serve_the_home_role(): void
    {
        $draft = $this->makePage('draft', ['status' => Page::DRAFT]);
        PageRoles::assignHome($draft->id);
        $this->assertNull(HomePage::read()['page']);

        $department = $this->makePage('cit-page', ['department_id' => $this->citId]);
        PageRoles::assignHome($department->id);
        $this->assertNull(HomePage::read()['page']);

        PageRoles::assignHome(9999);
        $this->assertNull(HomePage::read()['page']);
    }

    public function test_an_unknown_department_is_null_and_runs_no_layout_query(): void
    {
        DB::enableQueryLog();
        $this->assertNull(DepartmentPages::read('nope'));
        $tables = implode(' ', array_column(DB::getQueryLog(), 'query'));
        $this->assertStringNotContainsString('navigation_links', $tables);
        $this->assertCount(1, DB::getQueryLog());
    }

    public function test_a_department_without_a_landing_page_reads_the_default_document(): void
    {
        $page = DepartmentPages::read('cit');

        $this->assertNull($page['page']);
        $this->assertSame('CIT', $page['department']['name']);
        $this->assertArrayNotHasKey('sections', $page);
        $html = $this->documentHtml($page);
        // Carousel (the CIT Slides), Banner (the Department as the h1), Org chart, then its six newest Posts.
        $this->assertInOrder(['cit-1.webp', 'cit-2.webp', '<h1', 'CIT', 'id="org-chart"', 'Dean', 'View all 8 from this department'], $html);
        $this->assertInOrder(array_map(fn (string $slug): string => 'href="/posts/'.$slug.'"', ['cit-8', 'cit-7', 'cit-6', 'cit-5', 'cit-4', 'cit-3']), $html);
        $this->assertStringNotContainsString('href="/posts/cit-2"', $html);
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertSame([['Dean', ['Staff']]], array_map(fn (array $m) => [$m['name'], array_column($m['children'], 'name')], $page['members']));
        $this->assertSame('/storage/carousels/cit-1.webp', $page['image']);
        $this->assertContains('CIT', array_column($page['layout']['departments'], 'name'));
        $this->assertIsArray($page['layout']['navLinks']);
        $this->assertSame('/departments/cit', Seo::departmentPageSeo($page['department'], $page['members'], $page['image'], self::SITE)['canonical']);
    }

    public function test_the_default_department_document_reads_its_people_once_seo_included(): void
    {
        DB::enableQueryLog();
        $page = DepartmentPages::read('cit');
        Seo::departmentPageSeo($page['department'], $page['members'], $page['image'], self::SITE);
        $memberQueries = $this->memberQueries();
        DB::disableQueryLog();

        $this->assertCount(1, $memberQueries);
        $this->assertSame(['Dean'], array_column($page['members'], 'name'));
    }

    public function test_a_department_reads_its_published_landing_page_and_keeps_its_people_for_seo(): void
    {
        $landing = $this->makePage('overview', ['department_id' => $this->citId, 'seo_description' => 'About CIT.'], [
            ['id' => 'b1', 'type' => 'banner', 'props' => ['departmentIntro' => true]],
            self::paragraph('p1', 'Labs and programs.'),
        ]);
        PageRoles::assignLanding($this->citId, $landing->id);

        $page = DepartmentPages::read('cit');
        $this->assertSame([$landing->id, 'landing', '/departments/cit'], [$page['page']['id'], $page['page']['role'], $page['page']['href']]);
        $this->assertInOrder(['<h1', 'CIT', 'Labs and programs.'], $this->documentHtml($page));
        // No Org chart or Carousel Block: the people are still read for the page's structured data, and there is no image.
        $this->assertSame(['Dean'], array_column($page['members'], 'name'));
        $this->assertNull($page['image']);

        $seo = Seo::withPageSeo(Seo::departmentPageSeo($page['department'], $page['members'], $page['image'], self::SITE), $page['page']);
        $this->assertSame(['CIT', 'About CIT.', '/departments/cit'], [$seo['title'], $seo['description'], $seo['canonical']]);
    }

    /** @return list<string> The logged queries that read the `members` table. */
    private function memberQueries(): array
    {
        return array_values(array_filter(
            array_column(DB::getQueryLog(), 'query'),
            fn (string $sql): bool => str_contains($sql, 'from "members"'),
        ));
    }

    public function test_a_landing_page_with_org_charts_reads_its_people_once_seo_included(): void
    {
        $landing = $this->makePage('overview', ['department_id' => $this->citId], [
            ['id' => 'o1', 'type' => 'org-chart', 'props' => ['heading' => '']],
            ['id' => 'o2', 'type' => 'org-chart', 'props' => ['heading' => '']],
        ]);
        PageRoles::assignLanding($this->citId, $landing->id);

        DB::enableQueryLog();
        $page = DepartmentPages::read('cit');
        $seo = Seo::departmentPageSeo($page['department'], $page['members'], $page['image'], self::SITE);
        $memberQueries = $this->memberQueries();
        DB::disableQueryLog();

        $this->assertCount(1, $memberQueries);
        $this->assertSame(['Dean'], array_column($page['members'], 'name'));
        // Both Blocks print; only the first carries the anchor.
        $this->assertSame(1, substr_count($this->documentHtml($page), 'id="org-chart"'));
        $this->assertArrayHasKey('jsonLd', $seo);
    }

    public function test_a_landing_page_without_an_org_chart_reads_its_people_in_one_query(): void
    {
        $landing = $this->makePage('overview', ['department_id' => $this->citId], [self::paragraph('p1', 'Labs and programs.')]);
        PageRoles::assignLanding($this->citId, $landing->id);

        DB::enableQueryLog();
        $page = DepartmentPages::read('cit');
        $memberQueries = $this->memberQueries();
        DB::disableQueryLog();

        $this->assertCount(1, $memberQueries);
        $this->assertSame(['Dean'], array_column($page['members'], 'name'));
    }

    public function test_a_draft_landing_page_falls_back_to_the_default_document(): void
    {
        $landing = $this->makePage('overview', ['department_id' => $this->citId, 'status' => Page::DRAFT]);
        PageRoles::assignLanding($this->citId, $landing->id);

        $page = DepartmentPages::read('cit');
        $this->assertNull($page['page']);
        $this->assertStringContainsString('cit-1.webp', $this->documentHtml($page));
    }

    public function test_the_default_home_without_slides_gives_the_brand_hero_the_priority_slot(): void
    {
        CarouselItem::query()->delete();
        Post::query()->where('slug', 'main-1')->update(['highlight_image_path' => 'posts/main-1.webp']);

        $html = $this->documentHtml(HomePage::read());
        // The seal of the brand hero takes the slot; the pictured card stays lazy.
        // The seal is a built asset (`x-site.seal`): found by its alt text, since tests run without built assets.
        $this->assertMatchesRegularExpression('#alt="San Isidro College seal"[^>]*fetchpriority="high"#s', $html);
        $this->assertSame(1, substr_count($html, 'fetchpriority="high"'));
        $this->assertSame(0, substr_count($html, 'loading="eager"'));
    }

    public function test_a_default_department_page_with_slides_gives_its_carousel_the_priority_slot(): void
    {
        Post::query()->where('slug', 'cit-8')->update(['highlight_image_path' => 'posts/cit-8.webp']);

        $html = $this->documentHtml(DepartmentPages::read('cit'));
        // The first Slide takes the slot; the pictured card stays lazy.
        $this->assertSame(1, substr_count($html, 'fetchpriority="high"'));
        $this->assertSame(1, substr_count($html, 'loading="eager"'));
        $this->assertMatchesRegularExpression('#src="/storage/posts/cit-8.webp"[^>]*loading="lazy"#s', $html);
    }

    public function test_a_department_with_fewer_than_six_posts_counts_only_its_own(): void
    {
        $html = $this->documentHtml(DepartmentPages::read('cba'));
        $this->assertStringContainsString('href="/posts/cba-1"', $html);
        $this->assertStringNotContainsString('href="/posts/cit-8"', $html);
        $this->assertStringContainsString('View all 1 from this department', $html);
    }

    public function test_a_role_holding_page_is_known_by_the_address_of_its_role(): void
    {
        $home = $this->makePage('welcome');
        PageRoles::assignHome($home->id);
        $landing = $this->makePage('overview', ['department_id' => $this->citId]);
        PageRoles::assignLanding($this->citId, $landing->id);
        $this->makePage('about');

        // Reached at its own address too, a role holder names the address of its role as the canonical one.
        $this->assertSame(['home', '/'], array_values(array_intersect_key(Pages::read(null, 'welcome')['page'], ['role' => 1, 'href' => 1])));
        $this->assertSame(['landing', '/departments/cit'], array_values(array_intersect_key(Pages::read('cit', 'overview')['page'], ['role' => 1, 'href' => 1])));
        $this->assertSame([null, '/about'], array_values(array_intersect_key(Pages::read(null, 'about')['page'], ['role' => 1, 'href' => 1])));
        $welcome = Pages::read(null, 'welcome');
        $this->assertSame('/', Seo::sitePageSeo($welcome['page'], null)['canonical']);
    }

    public function test_a_home_page_without_an_seo_description_takes_it_from_its_document(): void
    {
        $page = $this->makePage('welcome', [], [self::carousel(), self::paragraph('p1', 'Our campus in Malaybalay welcomes every learner.')]);
        PageRoles::assignHome($page->id);

        $home = HomePage::read();
        $seo = Seo::withPageSeo(Seo::homePageSeo(self::SITE), $home['page']);
        $this->assertSame(trim($page->search_text), $seo['description']);
        $this->assertSame('Our campus in Malaybalay welcomes every learner.', $seo['description']);
        // No Page image and no role image: the first Slide of the home Carousel Block.
        $this->assertSame('/storage/carousels/a.webp', $seo['image']);
    }

    public function test_a_landing_page_without_an_image_keeps_the_department_logo_over_the_first_slide(): void
    {
        Department::query()->whereKey($this->citId)->update(['logo_path' => 'departments/cit.webp']);
        $landing = $this->makePage('overview', ['department_id' => $this->citId], [self::carousel()]);
        PageRoles::assignLanding($this->citId, $landing->id);

        $page = DepartmentPages::read('cit');
        $this->assertSame('/storage/carousels/cit-1.webp', $page['image']);
        $this->assertSame('/storage/carousels/cit-1.webp', $page['page']['slideImage']);
        $seo = Seo::withPageSeo(Seo::departmentPageSeo($page['department'], $page['members'], $page['image'], self::SITE), $page['page']);
        $this->assertNotNull($page['department']['logoUrl']);
        $this->assertSame($page['department']['logoUrl'], $seo['image']);
    }
}
