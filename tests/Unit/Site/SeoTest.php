<?php

namespace Tests\Unit\Site;

use App\Site\Seo;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeoTest extends TestCase
{
    // The JSON-LD reads the site's contact details (App\Site\SiteDetails), stored in `settings`.
    use RefreshDatabase;

    private const SITE = 'https://sic.example/';

    private function postRow(array $over = []): array
    {
        return [
            'id' => 1, 'title' => 'Foundation Day', 'slug' => 'foundation-day', 'type' => 'article',
            'excerpt' => 'A day to remember.', 'imageUrl' => '/storage/a.webp', 'imageSmallUrl' => null,
            'startDate' => null, 'endDate' => null, 'isFeatured' => false,
            'createdAt' => new CarbonImmutable('2026-01-01T00:00:00Z'),
            'updatedAt' => new CarbonImmutable('2026-01-02T00:00:00Z'),
            'department' => null, 'html' => '<p>x</p>', 'authorName' => 'Admin',
            ...$over,
        ];
    }

    private function departmentRow(array $over = []): array
    {
        return [
            'id' => 2, 'name' => 'Grade School', 'slug' => 'grade-school', 'description' => null, 'logoUrl' => null,
            'updatedAt' => new CarbonImmutable('2026-01-03T00:00:00Z'),
            ...$over,
        ];
    }

    private function pageRow(array $over = []): array
    {
        return [
            'id' => 3, 'title' => 'About', 'slug' => 'about', 'role' => null, 'href' => '/about',
            'seoTitle' => null, 'seoDescription' => null, 'imageUrl' => null, 'isPublished' => true,
            'updatedAt' => new CarbonImmutable('2026-01-04T00:00:00Z'),
            ...$over,
        ];
    }

    public function test_document_title_adds_the_site_name_only_while_the_whole_title_fits_search_results(): void
    {
        $this->assertSame('History | San Isidro College', Seo::documentTitle('History'));
        $fits = str_repeat('a', Seo::TITLE_MAX - mb_strlen(' | San Isidro College'));
        $this->assertSame("{$fits} | San Isidro College", Seo::documentTitle($fits));
        // One character more and the page's own title stands alone.
        $this->assertSame("{$fits}b", Seo::documentTitle("{$fits}b"));
        $this->assertSame('San Isidro College — Malaybalay City, Bukidnon', Seo::documentTitle(null));
        $this->assertSame('San Isidro College — Malaybalay City, Bukidnon', Seo::documentTitle('  '));
    }

    public function test_site_page_seo_prefers_seo_description_then_the_document_text_then_the_title_sentence(): void
    {
        $this->assertSame('Set by hand.', Seo::sitePageSeo($this->pageRow(['seoDescription' => ' Set by hand. ', 'searchText' => 'From the document.']), null)['description']);
        $this->assertSame('From the document.', Seo::sitePageSeo($this->pageRow(['seoDescription' => '   ', 'searchText' => "  From the document.\n"]), null)['description']);
        // A document without text (or a Page without a document) describes itself with its title.
        $this->assertSame('About at San Isidro College, Malaybalay City, Bukidnon.', Seo::sitePageSeo($this->pageRow(['searchText' => '  ']), null)['description']);
        $this->assertSame('About at San Isidro College, Malaybalay City, Bukidnon.', Seo::sitePageSeo($this->pageRow(), null)['description']);
        $this->assertSame('About at Grade School, San Isidro College, Malaybalay City, Bukidnon.', Seo::sitePageSeo($this->pageRow(), $this->departmentRow())['description']);
    }

    public function test_site_page_seo_takes_the_page_image_then_the_first_slide_of_its_carousel_block(): void
    {
        $slide = ['slideImage' => '/storage/carousels/a.webp'];

        $this->assertSame('/storage/pages/own.webp', Seo::sitePageSeo($this->pageRow([...$slide, 'imageUrl' => '/storage/pages/own.webp']), null)['image']);
        $this->assertSame('/storage/carousels/a.webp', Seo::sitePageSeo($this->pageRow($slide), null)['image']);
        $this->assertNull(Seo::sitePageSeo($this->pageRow(['slideImage' => null]), $this->departmentRow())['image']);
        $this->assertNull(Seo::sitePageSeo($this->pageRow(), null)['image']);
    }

    public function test_with_page_seo_prefers_the_page_then_its_document_then_the_role(): void
    {
        $role = ['title' => 'Role', 'description' => 'Role description.', 'canonical' => '/', 'image' => '/storage/departments/logo.webp'];
        $page = fn (array $over = []): array => $this->pageRow(['searchText' => 'From the document.', 'slideImage' => '/storage/carousels/a.webp', ...$over]);

        $this->assertSame('Set by hand.', Seo::withPageSeo($role, $page(['seoDescription' => 'Set by hand.']))['description']);
        $this->assertSame('From the document.', Seo::withPageSeo($role, $page())['description']);
        $this->assertSame('Role description.', Seo::withPageSeo($role, $page(['searchText' => '']))['description']);

        // Image: the Page's own, else the role's, else the first Slide of its Carousel Block.
        $this->assertSame('/storage/pages/own.webp', Seo::withPageSeo($role, $page(['imageUrl' => '/storage/pages/own.webp']))['image']);
        $this->assertSame('/storage/departments/logo.webp', Seo::withPageSeo($role, $page())['image']);
        $this->assertSame('/storage/carousels/a.webp', Seo::withPageSeo(['canonical' => '/'], $page())['image']);
        $this->assertArrayNotHasKey('image', Seo::withPageSeo(['canonical' => '/'], $page(['slideImage' => null])));
        $this->assertSame('/', Seo::withPageSeo($role, $page())['canonical']);
        $this->assertSame('Role', Seo::withPageSeo($role, $page())['title']);
        $this->assertSame('Own title', Seo::withPageSeo($role, $page(['seoTitle' => 'Own title']))['title']);
    }

    public function test_site_url_prefers_the_configured_site_and_falls_back_to_the_request_origin(): void
    {
        $this->assertSame('https://sic.example/', Seo::siteUrl(['site' => 'https://sic.example', 'url' => 'http://localhost:4321/x']));
        $this->assertSame('http://localhost:4321/', Seo::siteUrl(['site' => null, 'url' => 'http://localhost:4321/x']));
    }

    public function test_canonical_is_absolute_and_query_free_by_default_explicit_when_given(): void
    {
        $context = ['site' => 'https://sic.example', 'url' => 'https://sic.example/posts'];
        $this->assertSame('https://sic.example/posts', Seo::canonicalHref(null, $context));
        $this->assertSame('https://sic.example/posts?page=2', Seo::canonicalHref('/posts?page=2', $context));
        $this->assertSame('https://other.example/a', Seo::canonicalHref('https://other.example/a', $context));
    }

    public function test_meta_description_collapses_whitespace_and_clamps_once_at_the_limit(): void
    {
        $this->assertSame('one two', Seo::metaDescription("  one \n\n two  "));
        $this->assertSame('', Seo::metaDescription(null));
        $long = Seo::metaDescription(str_repeat('word ', 100));
        $this->assertLessThanOrEqual(Seo::META_DESCRIPTION_MAX, mb_strlen($long));
        $this->assertTrue(str_ends_with($long, '…'));
        $this->assertSame(Seo::META_DESCRIPTION_MAX, mb_strlen(Seo::metaDescription(str_repeat('x', Seo::META_DESCRIPTION_MAX))));
    }

    public function test_post_seo_has_canonical_path_absolute_json_ld_url_and_title_fallback_description(): void
    {
        $seo = Seo::postPageSeo($this->postRow(), self::SITE);
        $this->assertSame('Foundation Day', $seo['title']);
        $this->assertSame('A day to remember.', $seo['description']);
        $this->assertSame('/posts/foundation-day', $seo['canonical']);
        $this->assertSame('article', $seo['type']);
        $this->assertSame('/storage/a.webp', $seo['image']);
        $this->assertSame(Seo::absoluteUrl('/posts/foundation-day', self::SITE), $seo['jsonLd']['mainEntityOfPage']['@id']);
        $this->assertSame(['label' => 'Foundation Day'], end($seo['breadcrumbs']));
        $this->assertSame('Foundation Day', Seo::postPageSeo($this->postRow(['excerpt' => '']), self::SITE)['description']);
    }

    public function test_post_json_ld_is_an_event_for_dated_events_and_attributes_hidden_authors_to_the_college(): void
    {
        $event = Seo::postJsonLd($this->postRow(['type' => 'event', 'startDate' => new CarbonImmutable('2026-02-01T08:00:00Z')]), self::SITE, 'https://sic.example/posts/x');
        $this->assertSame('Event', $event['@type']);
        $this->assertSame('2026-02-01T08:00:00.000Z', $event['startDate']);
        $this->assertArrayNotHasKey('endDate', $event);

        $article = Seo::postJsonLd($this->postRow(['authorName' => null]), self::SITE, 'https://sic.example/posts/x');
        $this->assertSame('NewsArticle', $article['@type']);
        $this->assertSame(['@id' => 'https://sic.example/#organization'], $article['author']);
        $this->assertSame('2026-01-01T00:00:00.000Z', $article['datePublished']);
    }

    public function test_department_seo_description_fallback_and_image_precedence(): void
    {
        $fallback = 'Grade School at San Isidro College, Malaybalay City, Bukidnon.';
        $this->assertSame($fallback, Seo::departmentPageSeo($this->departmentRow(), [], null, self::SITE)['description']);
        $this->assertSame($fallback, Seo::departmentPageSeo($this->departmentRow(['description' => '   ']), [], null, self::SITE)['description']);
        $this->assertSame('Teaching.', Seo::departmentPageSeo($this->departmentRow(['description' => 'Teaching.']), [], null, self::SITE)['description']);
        $this->assertSame('/logo.webp', Seo::departmentPageSeo($this->departmentRow(['logoUrl' => '/logo.webp']), [], '/slide.webp', self::SITE)['image']);
        $this->assertSame('/slide.webp', Seo::departmentPageSeo($this->departmentRow(), [], '/slide.webp', self::SITE)['image']);
    }

    public function test_posts_list_seo_filtered_views_are_noindex_and_canonical_keeps_only_the_page(): void
    {
        $base = Seo::postsListSeo([], ['sort' => 'newest'], 1, self::SITE);
        $this->assertSame('/posts', $base['canonical']);
        $this->assertFalse($base['noindex']);
        $this->assertSame('News, Events & Announcements', $base['title']);

        $filtered = Seo::postsListSeo([], ['type' => 'event', 'sort' => 'newest'], 3, self::SITE);
        $this->assertSame('/posts?page=3', $filtered['canonical']);
        $this->assertTrue($filtered['noindex']);
        $this->assertTrue($filtered['follow']);
        $this->assertSame('News, Events & Announcements (page 3)', $filtered['title']);
    }

    public function test_downloads_item_list_numbers_the_files_with_absolute_urls(): void
    {
        $list = Seo::downloadsItemList([
            ['fileName' => 'Handbook', 'url' => '/storage/downloads/handbook.pdf'],
            ['fileName' => 'Calendar', 'url' => 'https://cdn.example/calendar.pdf'],
        ], self::SITE, 'Forms');

        $this->assertSame([
            '@context' => 'https://schema.org',
            '@type' => 'ItemList',
            'name' => 'Forms',
            'numberOfItems' => 2,
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'url' => 'https://sic.example/storage/downloads/handbook.pdf', 'name' => 'Handbook'],
                ['@type' => 'ListItem', 'position' => 2, 'url' => 'https://cdn.example/calendar.pdf', 'name' => 'Calendar'],
            ],
        ], $list);
    }

    public function test_page_item_lists_come_from_the_document_list_blocks_in_page_order(): void
    {
        $file = ['fileName' => 'Handbook', 'url' => '/storage/downloads/handbook.pdf'];
        $second = $this->postRow(['slug' => 'enrolment', 'title' => 'Enrolment']);
        $lists = Seo::pageItemLists(['document' => ['parts' => [], 'hasAlbum' => false, 'itemLists' => [
            ['kind' => 'downloads', 'heading' => 'Forms', 'items' => [$file]],
            ['kind' => 'posts', 'heading' => 'Campus news', 'items' => [$this->postRow()]],
            ['kind' => 'posts', 'heading' => 'More news', 'items' => [$second]],
        ]]], self::SITE);

        $this->assertSame(['Forms', 'Campus news', 'More news'], array_column($lists, 'name'));
        $this->assertSame(Seo::downloadsItemList([$file], self::SITE, 'Forms'), $lists[0]);
        $this->assertSame(Seo::postsItemList([$this->postRow()], self::SITE, 'Campus news'), $lists[1]);
        $this->assertSame('https://sic.example/posts/enrolment', $lists[2]['itemListElement'][0]['url']);
        $this->assertSame([], Seo::pageItemLists(['document' => ['parts' => [], 'hasAlbum' => false, 'itemLists' => []]], self::SITE));
    }

    public function test_with_json_ld_appends_after_the_pages_own_json_ld(): void
    {
        $org = ['@type' => 'CollegeOrUniversity'];
        $list = ['@type' => 'ItemList', 'name' => 'A'];

        $this->assertSame(['title' => 'T', 'jsonLd' => [$list]], Seo::withJsonLd(['title' => 'T'], [$list]));
        $this->assertSame([$list], Seo::withJsonLd(['jsonLd' => []], [$list])['jsonLd']);
        $this->assertSame([$org, $list], Seo::withJsonLd(['jsonLd' => $org], [$list])['jsonLd']);
        $this->assertSame([$org, $org, $list], Seo::withJsonLd(['jsonLd' => [$org, $org]], [$list])['jsonLd']);
        $this->assertSame(['title' => 'T', 'jsonLd' => $org], Seo::withJsonLd(['title' => 'T', 'jsonLd' => $org], []));
        $this->assertSame(['title' => 'T'], Seo::withJsonLd(['title' => 'T'], []));
    }

    public function test_json_ld_script_escapes_the_less_than_sign(): void
    {
        $this->assertStringNotContainsString('<', Seo::jsonLdScript(['name' => '</script><b>']));
    }
}
