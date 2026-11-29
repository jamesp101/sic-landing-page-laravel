<?php

namespace Tests\Unit\Site;

use App\Pages\SectionTypes;
use App\Site\Seo;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class SeoTest extends TestCase
{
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

    private function rich(string $searchText): array
    {
        return ['key' => 'r', 'type' => SectionTypes::RICH, 'first' => true, 'content' => '', 'searchText' => $searchText];
    }

    /** @param  list<?string>  $images */
    private function carousel(array $images): array
    {
        return ['key' => 'c', 'type' => SectionTypes::CAROUSEL, 'first' => true, 'slides' => array_map(fn (?string $url) => ['imageUrl' => $url], $images)];
    }

    public function test_content_description_is_the_first_non_empty_rich_text(): void
    {
        $banner = ['key' => 'b', 'type' => SectionTypes::BANNER, 'first' => true, 'title' => 'Banner title'];

        $this->assertSame('Second.', Seo::contentDescription([$banner, $this->rich('  '), $this->rich("  Second.\n"), $this->rich('Third.')]));
        // An image-only Rich section has no text and is skipped; a section without searchText counts as empty.
        $this->assertSame('', Seo::contentDescription([$banner, $this->rich(''), ['key' => 'x', 'type' => SectionTypes::RICH, 'content' => null]]));
        $this->assertSame('', Seo::contentDescription([]));
    }

    public function test_section_image_is_the_first_slide_of_the_first_carousel_with_slides(): void
    {
        $this->assertSame('/storage/carousels/b.webp', Seo::sectionImage([$this->rich('x'), $this->carousel([]), $this->carousel(['/storage/carousels/b.webp', '/storage/carousels/c.webp'])]));
        $this->assertNull(Seo::sectionImage([$this->rich('x'), $this->carousel([])]));
        $this->assertNull(Seo::sectionImage([]));
    }

    public function test_site_page_seo_prefers_seo_description_then_content_then_the_title_sentence(): void
    {
        $sections = [$this->rich('From the content.'), $this->carousel(['/storage/carousels/a.webp'])];

        $this->assertSame('Set by hand.', Seo::sitePageSeo($this->pageRow(['seoDescription' => ' Set by hand. ']), null, $sections)['description']);
        $this->assertSame('From the content.', Seo::sitePageSeo($this->pageRow(['seoDescription' => '   ']), null, $sections)['description']);
        $this->assertSame('About at San Isidro College, Malaybalay City, Bukidnon.', Seo::sitePageSeo($this->pageRow(), null, [])['description']);

        $this->assertSame('/storage/pages/own.webp', Seo::sitePageSeo($this->pageRow(['imageUrl' => '/storage/pages/own.webp']), null, $sections)['image']);
        $this->assertSame('/storage/carousels/a.webp', Seo::sitePageSeo($this->pageRow(), null, $sections)['image']);
        $this->assertNull(Seo::sitePageSeo($this->pageRow(), $this->departmentRow(), [$this->rich('x')])['image']);
    }

    public function test_with_page_seo_prefers_the_page_then_content_then_the_role(): void
    {
        $role = ['title' => 'Role', 'description' => 'Role description.', 'canonical' => '/', 'image' => '/storage/departments/logo.webp'];
        $sections = [$this->rich('From the content.'), $this->carousel(['/storage/carousels/a.webp'])];

        $this->assertSame('Set by hand.', Seo::withPageSeo($role, $this->pageRow(['seoDescription' => 'Set by hand.']), $sections)['description']);
        $this->assertSame('From the content.', Seo::withPageSeo($role, $this->pageRow(), $sections)['description']);
        $this->assertSame('Role description.', Seo::withPageSeo($role, $this->pageRow(), [$this->rich('')])['description']);

        // Image: the Page's own, else the role's, else the first Slide.
        $this->assertSame('/storage/pages/own.webp', Seo::withPageSeo($role, $this->pageRow(['imageUrl' => '/storage/pages/own.webp']), $sections)['image']);
        $this->assertSame('/storage/departments/logo.webp', Seo::withPageSeo($role, $this->pageRow(), $sections)['image']);
        $this->assertSame('/storage/carousels/a.webp', Seo::withPageSeo(['canonical' => '/'], $this->pageRow(), $sections)['image']);
        $this->assertArrayNotHasKey('image', Seo::withPageSeo(['canonical' => '/'], $this->pageRow(), [$this->rich('x')]));
        $this->assertSame('/', Seo::withPageSeo($role, $this->pageRow(), $sections)['canonical']);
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

    public function test_sections_item_lists_follow_section_order_and_skip_empty_lists_and_other_types(): void
    {
        $file = ['fileName' => 'Handbook', 'url' => '/storage/downloads/handbook.pdf'];
        $second = $this->postRow(['slug' => 'enrolment', 'title' => 'Enrolment']);
        $lists = Seo::sectionsItemLists([
            ['type' => SectionTypes::BANNER, 'title' => 'About'],
            ['type' => SectionTypes::POSTS, 'posts' => [$this->postRow()], 'heading' => 'Campus news'],
            ['type' => SectionTypes::DOWNLOADS, 'files' => [], 'heading' => 'Downloads'],
            ['type' => SectionTypes::RICH, 'content' => 'Text.'],
            ['type' => SectionTypes::DOWNLOADS, 'files' => [$file], 'heading' => 'Forms'],
            ['type' => SectionTypes::POSTS, 'posts' => [], 'heading' => 'Nothing yet'],
            ['type' => SectionTypes::POSTS, 'posts' => [$second], 'heading' => 'More news'],
        ], self::SITE);

        $this->assertSame(['Campus news', 'Forms', 'More news'], array_column($lists, 'name'));
        $this->assertSame(Seo::postsItemList([$this->postRow()], self::SITE, 'Campus news'), $lists[0]);
        $this->assertSame(Seo::downloadsItemList([$file], self::SITE, 'Forms'), $lists[1]);
        $this->assertSame('https://sic.example/posts/enrolment', $lists[2]['itemListElement'][0]['url']);
        $this->assertSame([], Seo::sectionsItemLists([], self::SITE));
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
