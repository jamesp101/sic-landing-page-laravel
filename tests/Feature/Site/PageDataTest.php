<?php

namespace Tests\Feature\Site;

use App\Content\Content;
use App\Models\CarouselItem;
use App\Models\Department;
use App\Models\Member;
use App\Models\Page;
use App\Models\PageSection;
use App\Models\Post;
use App\Pages\PageRoles;
use App\Pages\SectionTypes;
use App\Site\DepartmentPages;
use App\Site\HomePage;
use App\Site\Pages;
use App\Site\PageSections;
use App\Site\Seo;
use App\Site\SiteLayout;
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

    /** @param  list<array<string, mixed>>  $sections */
    private function makePage(string $slug, array $over = [], array $sections = []): Page
    {
        $page = Page::query()->create(['title' => ucfirst($slug), 'slug' => $slug, 'status' => Page::PUBLISHED, ...$over]);
        foreach ($sections as $position => $section) {
            PageSection::query()->create(['page_id' => $page->id, 'position' => $position, ...$section]);
        }

        return $page;
    }

    private function section(array $view, string $type): array
    {
        return collect($view['sections'])->firstWhere('type', $type);
    }

    public function test_home_without_a_home_page_reads_the_default_sections(): void
    {
        $home = HomePage::read();

        $this->assertNull($home['page']);
        $this->assertNull($home['department']);
        $this->assertSame([SectionTypes::CAROUSEL, SectionTypes::DEPARTMENTS, SectionTypes::POSTS], array_column($home['sections'], 'type'));
        $this->assertSame(['/storage/carousels/a.webp', '/storage/carousels/b.webp'], array_column($this->section($home, 'carousel')['slides'], 'imageUrl'));
        $this->assertSame('San Isidro College — Ora et Labora', $this->section($home, 'carousel')['pageTitle']);
        $this->assertSame(['cba-1', 'cit-8', 'cit-7', 'cit-6', 'main-1', 'cit-5'], array_column($this->section($home, 'posts')['posts'], 'slug'));
        $this->assertSame(['cba', 'cit'], array_column($this->section($home, 'departments')['departments'], 'slug'));
        $this->assertSame(['cba', 'cit'], array_column($home['layout']['departments'], 'slug'));
        $this->assertFalse($home['needsHeading']);
    }

    public function test_home_reads_the_published_page_that_holds_the_home_role(): void
    {
        $page = $this->makePage('welcome', ['seo_title' => 'Welcome'], [
            ['type' => SectionTypes::CAROUSEL],
            ['type' => SectionTypes::RICH, 'content' => 'Hello'],
        ]);
        PageRoles::assignHome($page->id);

        $home = HomePage::read();
        $this->assertSame([$page->id, 'home', '/'], [$home['page']['id'], $home['page']['role'], $home['page']['href']]);
        $this->assertSame([SectionTypes::CAROUSEL, SectionTypes::RICH], array_column($home['sections'], 'type'));
        $this->assertSame('San Isidro College — Ora et Labora', $home['sections'][0]['pageTitle']);
        $this->assertSame('Hello', $home['sections'][1]['content']);
        $this->assertSame('San Isidro College — Ora et Labora', $home['heading']);

        $seo = Seo::withPageSeo(Seo::homePageSeo(self::SITE), $home['page'], $home['sections']);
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

    public function test_a_department_without_a_landing_page_reads_the_default_sections(): void
    {
        $page = DepartmentPages::read('cit');

        $this->assertNull($page['page']);
        $this->assertSame('CIT', $page['department']['name']);
        $this->assertSame([SectionTypes::CAROUSEL, SectionTypes::BANNER, SectionTypes::ORG_CHART, SectionTypes::POSTS], array_column($page['sections'], 'type'));
        $this->assertSame(['cit-8', 'cit-7', 'cit-6', 'cit-5', 'cit-4', 'cit-3'], array_column($this->section($page, 'posts')['posts'], 'slug'));
        $this->assertSame(8, $this->section($page, 'posts')['postCount']);
        $this->assertSame(['/storage/carousels/cit-1.webp', '/storage/carousels/cit-2.webp'], array_column($this->section($page, 'carousel')['slides'], 'imageUrl'));
        $this->assertSame([['Dean', ['Staff']]], array_map(fn (array $m) => [$m['name'], array_column($m['children'], 'name')], $page['members']));
        $this->assertSame('/storage/carousels/cit-1.webp', $page['image']);
        $this->assertContains('CIT', array_column($page['layout']['departments'], 'name'));
        $this->assertIsArray($page['layout']['navLinks']);
        $this->assertSame('/departments/cit', Seo::departmentPageSeo($page['department'], $page['members'], $page['image'], self::SITE)['canonical']);
    }

    public function test_a_department_reads_its_published_landing_page_and_keeps_its_people_for_seo(): void
    {
        $landing = $this->makePage('overview', ['department_id' => $this->citId, 'seo_description' => 'About CIT.'], [
            ['type' => SectionTypes::BANNER, 'settings' => ['departmentIntro' => true]],
            ['type' => SectionTypes::RICH, 'content' => 'Labs and programs.'],
        ]);
        PageRoles::assignLanding($this->citId, $landing->id);

        $page = DepartmentPages::read('cit');
        $this->assertSame([$landing->id, 'landing', '/departments/cit'], [$page['page']['id'], $page['page']['role'], $page['page']['href']]);
        $this->assertSame([SectionTypes::BANNER, SectionTypes::RICH], array_column($page['sections'], 'type'));
        // No Org chart or Carousel section: the people are still read for the page's structured data, and there is no image.
        $this->assertSame(['Dean'], array_column($page['members'], 'name'));
        $this->assertNull($page['image']);

        $seo = Seo::withPageSeo(Seo::departmentPageSeo($page['department'], $page['members'], $page['image'], self::SITE), $page['page'], $page['sections']);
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
            ['type' => SectionTypes::ORG_CHART],
            ['type' => SectionTypes::ORG_CHART],
        ]);
        PageRoles::assignLanding($this->citId, $landing->id);

        DB::enableQueryLog();
        $page = DepartmentPages::read('cit');
        $seo = Seo::departmentPageSeo($page['department'], $page['members'], $page['image'], self::SITE);
        $memberQueries = $this->memberQueries();
        DB::disableQueryLog();

        $this->assertCount(1, $memberQueries);
        $this->assertSame(['Dean'], array_column($page['members'], 'name'));
        $this->assertSame($page['members'], $page['sections'][0]['members']);
        $this->assertSame($page['members'], $page['sections'][1]['members']);
        $this->assertArrayHasKey('jsonLd', $seo);
    }

    public function test_a_landing_page_without_an_org_chart_reads_its_people_in_one_query(): void
    {
        $landing = $this->makePage('overview', ['department_id' => $this->citId], [
            ['type' => SectionTypes::RICH, 'content' => 'Labs and programs.'],
        ]);
        PageRoles::assignLanding($this->citId, $landing->id);

        DB::enableQueryLog();
        $page = DepartmentPages::read('cit');
        $memberQueries = $this->memberQueries();
        DB::disableQueryLog();

        $this->assertCount(1, $memberQueries);
        $this->assertSame(['Dean'], array_column($page['members'], 'name'));
    }

    public function test_a_draft_landing_page_falls_back_to_the_default_sections(): void
    {
        $landing = $this->makePage('overview', ['department_id' => $this->citId, 'status' => Page::DRAFT]);
        PageRoles::assignLanding($this->citId, $landing->id);

        $page = DepartmentPages::read('cit');
        $this->assertNull($page['page']);
        $this->assertSame(SectionTypes::CAROUSEL, $page['sections'][0]['type']);
    }

    public function test_the_default_home_without_slides_gives_the_brand_hero_the_priority_slot(): void
    {
        CarouselItem::query()->delete();
        Post::query()->where('slug', 'main-1')->update(['highlight_image_path' => 'posts/main-1.webp']);

        $home = PageSections::defaults(null, SiteLayout::read());
        $this->assertTrue($this->section($home, 'carousel')['brandHero']);
        $this->assertTrue($this->section($home, 'carousel')['priority']);
        $this->assertNull($this->section($home, 'posts')['priorityIndex']);
    }

    public function test_a_default_department_page_with_slides_gives_its_carousel_the_priority_slot(): void
    {
        Post::query()->where('slug', 'cit-8')->update(['highlight_image_path' => 'posts/cit-8.webp']);
        $layout = SiteLayout::read();

        $page = PageSections::defaults(collect($layout['departments'])->firstWhere('slug', 'cit'), $layout);
        $this->assertTrue($this->section($page, 'carousel')['priority']);
        $this->assertNull($this->section($page, 'posts')['priorityIndex']);
    }

    public function test_a_department_with_fewer_than_six_posts_counts_only_its_own(): void
    {
        $posts = $this->section(DepartmentPages::read('cba'), 'posts');
        $this->assertSame(['cba-1'], array_column($posts['posts'], 'slug'));
        $this->assertSame(1, $posts['postCount']);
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
        $this->assertSame('/', Seo::sitePageSeo($welcome['page'], null, $welcome['sections'])['canonical']);
    }

    public function test_a_home_page_without_an_seo_description_takes_it_from_its_rich_content(): void
    {
        $stored = Content::forStorage('Our campus in Malaybalay welcomes every learner.');
        $page = $this->makePage('welcome', [], [
            ['type' => SectionTypes::CAROUSEL],
            ['type' => SectionTypes::RICH, 'content' => $stored->value, 'search_text' => $stored->searchText],
        ]);
        PageRoles::assignHome($page->id);

        $home = HomePage::read();
        $seo = Seo::withPageSeo(Seo::homePageSeo(self::SITE), $home['page'], $home['sections']);
        $this->assertSame(trim($stored->searchText), $seo['description']);
        $this->assertNotSame('', $seo['description']);
        // No Page image and no role image: the first Slide of the home Carousel.
        $this->assertSame('/storage/carousels/a.webp', $seo['image']);
    }

    public function test_a_landing_page_without_an_image_keeps_the_department_logo_over_the_first_slide(): void
    {
        Department::query()->whereKey($this->citId)->update(['logo_path' => 'departments/cit.webp']);
        $landing = $this->makePage('overview', ['department_id' => $this->citId], [['type' => SectionTypes::CAROUSEL]]);
        PageRoles::assignLanding($this->citId, $landing->id);

        $page = DepartmentPages::read('cit');
        $this->assertSame('/storage/carousels/cit-1.webp', Seo::sectionImage($page['sections']));
        $seo = Seo::withPageSeo(Seo::departmentPageSeo($page['department'], $page['members'], $page['image'], self::SITE), $page['page'], $page['sections']);
        $this->assertNotNull($page['department']['logoUrl']);
        $this->assertSame($page['department']['logoUrl'], $seo['image']);
    }
}
