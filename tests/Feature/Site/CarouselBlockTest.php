<?php

namespace Tests\Feature\Site;

use App\Content\Blocks\DocumentContext;
use App\Content\Blocks\PageData;
use App\Content\Blocks\PageRenderer;
use App\Content\Blocks\Schema;
use App\Content\Blocks\Types\CarouselBlock;
use App\Content\Content;
use App\Content\RenderedPage;
use App\Models\Page;
use App\Pages\PageRoles;
use App\Site\DepartmentPages;
use App\Site\PageReads;
use App\Site\Pages;
use App\Support\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use stdClass;
use Tests\TestCase;

/** The Carousel Block over a rendered Page document: the scope's Slides, the page-wide h1 and priority rules, one read. */
class CarouselBlockTest extends TestCase
{
    use RefreshDatabase, SeedsSite;

    /** The College of IT's Department summary (what `PageData::$department` carries). */
    private array $cit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedOwner();
        $row = $this->makeDepartment('College of IT', 'cit', ['description' => 'Computing.']);
        $this->cit = ['id' => $row->id, 'name' => 'College of IT', 'slug' => 'cit', 'description' => 'Computing.'];
    }

    private static function carousel(string $id = 'c1'): array
    {
        // `{}` in the stored JSON: an empty PHP array would encode as `[]`, which is not a props record.
        return ['id' => $id, 'type' => 'carousel', 'props' => new stdClass];
    }

    private static function banner(string $id, string $title): array
    {
        return ['id' => $id, 'type' => 'banner', 'props' => ['title' => $title]];
    }

    private static function postList(string $id): array
    {
        return ['id' => $id, 'type' => 'post-list', 'props' => ['heading' => '', 'limit' => 3]];
    }

    private static function documentJson(array ...$blocks): string
    {
        return json_encode(['type' => 'sic-blocks', 'version' => 1, 'blocks' => $blocks], JSON_THROW_ON_ERROR);
    }

    private static function data(?array $department = null): PageData
    {
        return new PageData(reader: new PageReads, title: 'Gallery', department: $department, departments: []);
    }

    private static function render(array $blocks, ?array $department = null): RenderedPage
    {
        return Content::renderPage(self::documentJson(...$blocks), self::data($department));
    }

    private static function html(RenderedPage $page): string
    {
        return implode('', array_column($page->parts, 'html'));
    }

    private function makePage(string $slug, array $blocks, array $over = []): Page
    {
        return Page::query()->create(['title' => ucfirst($slug), 'slug' => $slug, 'status' => Page::PUBLISHED, 'content' => self::documentJson(...$blocks), ...$over]);
    }

    public function test_a_main_site_carousel_with_slides_prints_the_island_with_the_page_title_as_its_h1(): void
    {
        $this->makeSlide('carousels/a.webp', ['order' => 1]);

        $page = self::render([self::carousel()]);

        $this->assertTrue($page->headed);
        $this->assertSame(['bleed'], array_column($page->parts, 'frame'));
        $html = $page->parts[0]['html'];
        $this->assertStringContainsString('data-island="site/HeroCarousel"', $html);
        $this->assertStringContainsString('aria-label="Featured highlights"', $html);
        $this->assertStringContainsString('<h1 class="sr-only">Gallery</h1>', $html);
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertSame(1, substr_count($html, 'fetchpriority="high"'));
        $this->assertStringContainsString('&quot;priority&quot;:true', $html);
    }

    public function test_a_main_site_carousel_without_slides_prints_the_brand_hero(): void
    {
        $page = self::render([self::carousel()]);

        $this->assertTrue($page->headed);
        $html = self::html($page);
        $this->assertStringContainsString(Site::SITE['tagline'], $html);
        $this->assertStringNotContainsString('site/HeroCarousel', $html);
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertSame(1, substr_count($html, 'fetchpriority="high"'));
    }

    public function test_a_department_carousel_without_slides_prints_nothing_and_leaves_the_h1_to_the_page(): void
    {
        // A Main site Slide is not one of the Department's.
        $this->makeSlide('carousels/main.webp', ['order' => 1]);

        $page = self::render([self::carousel()], $this->cit);

        $this->assertFalse($page->headed);
        $this->assertSame([], $page->parts);
    }

    public function test_a_banner_anywhere_on_the_page_holds_the_h1(): void
    {
        $this->makeSlide('carousels/a.webp', ['order' => 1]);

        $page = self::render([self::carousel(), self::banner('b1', 'Welcome')]);

        $this->assertSame(1, substr_count(self::html($page), '<h1'));
        $this->assertStringContainsString('data-island="site/HeroCarousel"', $page->parts[0]['html']);
        $this->assertStringNotContainsString('<h1', $page->parts[0]['html']);
        $this->assertMatchesRegularExpression('#<h1[^>]*>Welcome</h1>#', $page->parts[1]['html']);
    }

    public function test_with_a_banner_a_main_site_carousel_without_slides_prints_no_brand_hero(): void
    {
        $page = self::render([self::carousel(), self::banner('b1', 'Welcome')]);

        $this->assertCount(1, $page->parts);
        $this->assertStringNotContainsString(Site::SITE['tagline'], self::html($page));
        $this->assertMatchesRegularExpression('#<h1[^>]*>Welcome</h1>#', $page->parts[0]['html']);
    }

    public function test_only_the_first_of_two_carousels_takes_the_heading_and_the_priority_image(): void
    {
        $this->makeSlide('carousels/a.webp', ['order' => 1]);

        $page = self::render([self::carousel('c1'), self::carousel('c2')]);

        $this->assertCount(2, $page->parts);
        [$first, $second] = array_column($page->parts, 'html');
        $this->assertStringContainsString('<h1 class="sr-only">Gallery</h1>', $first);
        $this->assertStringContainsString('fetchpriority="high"', $first);
        $this->assertStringContainsString('&quot;priority&quot;:true', $first);
        $this->assertStringContainsString('data-island="site/HeroCarousel"', $second);
        $this->assertStringNotContainsString('<h1', $second);
        $this->assertStringNotContainsString('fetchpriority="high"', $second);
        $this->assertStringContainsString('&quot;priority&quot;:false', $second);
    }

    public function test_only_the_first_of_two_carousels_prints_the_brand_hero(): void
    {
        $page = self::render([self::carousel('c1'), self::carousel('c2')]);

        $this->assertCount(1, $page->parts);
        $this->assertSame(1, substr_count(self::html($page), '<h1'));
    }

    public function test_a_carousel_with_slides_takes_the_priority_image_before_an_earlier_pictured_post(): void
    {
        $this->makeSlide('carousels/a.webp', ['order' => 1]);
        $this->makePost('pictured', ['highlight_image_path' => 'posts/pictured.webp']);

        $page = self::render([self::postList('p1'), self::carousel()]);

        $this->assertSame(1, substr_count(self::html($page), 'fetchpriority="high"'));
        $this->assertStringNotContainsString('fetchpriority="high"', $page->parts[0]['html']);
        $this->assertStringContainsString('fetchpriority="high"', $page->parts[1]['html']);
    }

    public function test_without_slides_the_brand_hero_and_the_first_pictured_card_compete_in_document_order(): void
    {
        $this->makePost('pictured', ['highlight_image_path' => 'posts/pictured.webp']);

        $cardFirst = self::render([self::postList('p1'), self::carousel()]);
        $this->assertSame(1, substr_count(self::html($cardFirst), 'fetchpriority="high"'));
        $this->assertStringContainsString('fetchpriority="high"', $cardFirst->parts[0]['html']);
        $this->assertStringContainsString(Site::SITE['tagline'], $cardFirst->parts[1]['html']);
        $this->assertStringNotContainsString('fetchpriority="high"', $cardFirst->parts[1]['html']);

        $heroFirst = self::render([self::carousel(), self::postList('p1')]);
        $this->assertSame(1, substr_count(self::html($heroFirst), 'fetchpriority="high"'));
        $this->assertStringContainsString('fetchpriority="high"', $heroFirst->parts[0]['html']);
    }

    public function test_two_carousels_and_the_seo_image_read_the_slides_once(): void
    {
        $this->makeSlide('carousels/a.webp', ['order' => 1]);
        $this->makeSlide('carousels/b.webp', ['order' => 2]);
        $this->makePage('gallery', [self::carousel('c1'), self::carousel('c2')]);

        DB::enableQueryLog();
        $html = $this->get('/gallery')->assertOk()->getContent();
        $slideQueries = array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $sql): bool => str_contains($sql, 'from "carousel_items"'));
        DB::disableQueryLog();

        $this->assertCount(1, $slideQueries);
        $this->assertSame(2, substr_count($html, 'data-island="site/HeroCarousel"'));
        $this->assertMatchesRegularExpression('#<meta property="og:image" content="https?://[^"]+/storage/carousels/a\.webp" />#', $html);
    }

    public function test_the_slides_follow_the_page_scope(): void
    {
        $this->makeSlide('carousels/main.webp', ['order' => 1]);
        $this->makeSlide('carousels/cit-main.webp', ['order' => 2, 'department_id' => $this->cit['id']]);
        $this->makeSlide('carousels/cit-only.webp', ['order' => 3, 'department_id' => $this->cit['id'], 'show_on_main' => false]);

        // The Main site shows every Slide marked for the main page; a Department's Page shows that Department's Slides.
        $this->assertSame(['/storage/carousels/main.webp', '/storage/carousels/cit-main.webp'], array_column(CarouselBlock::slides(self::data()), 'imageUrl'));
        $this->assertSame(['/storage/carousels/cit-main.webp', '/storage/carousels/cit-only.webp'], array_column(CarouselBlock::slides(self::data($this->cit)), 'imageUrl'));

        $html = self::html(self::render([self::carousel()], $this->cit));
        $this->assertStringContainsString('aria-label="College of IT highlights"', $html);
        $this->assertStringContainsString('slide-hero-short', $html);
        $this->assertStringContainsString('<h1 class="sr-only">Gallery</h1>', $html);
    }

    public function test_on_the_canvas_the_carousel_is_wrapped_in_its_hooks_or_says_it_has_no_slides(): void
    {
        $this->makeSlide('carousels/a.webp', ['order' => 1]);
        $blocks = Schema::validateDocument(json_decode(self::documentJson(self::carousel()), false), DocumentContext::Page)['document']['blocks'];

        $html = PageRenderer::render($blocks, self::data(), true)->parts[0]['html'];
        $this->assertMatchesRegularExpression('#^<div data-block-id="c1" data-block-type="carousel" data-block-label="Carousel">\s*<#', $html);
        $this->assertStringContainsString('data-island="site/HeroCarousel"', $html);

        $empty = PageRenderer::render($blocks, self::data($this->cit), true)->parts[0]['html'];
        $this->assertStringContainsString('data-block-id="c1"', $empty);
        $this->assertStringContainsString('<p class="mt-1">No slides in College of IT.</p>', $empty);
    }

    public function test_the_first_slide_of_the_documents_carousel_is_the_page_and_department_image(): void
    {
        $this->makeSlide('carousels/cit.webp', ['order' => 1, 'department_id' => $this->cit['id'], 'show_on_main' => false]);
        $landing = $this->makePage('labs', [self::carousel()], ['department_id' => $this->cit['id']]);
        PageRoles::assignLanding($this->cit['id'], $landing->id);
        $plain = $this->makePage('plain', [['id' => 'p1', 'type' => 'paragraph', 'props' => ['text' => 'Text only.']]]);

        $this->assertSame('/storage/carousels/cit.webp', Pages::present($landing)['page']['slideImage']);
        $this->assertSame('/storage/carousels/cit.webp', DepartmentPages::read('cit')['image']);
        $this->assertNull(Pages::present($plain)['page']['slideImage']);
    }
}
