<?php

namespace Tests\Feature\Site;

use App\Content\Blocks\DocumentContext;
use App\Content\Blocks\PageData;
use App\Content\Blocks\PageRenderer;
use App\Content\Blocks\Schema;
use App\Content\Content;
use App\Content\RenderedPage;
use App\Site\PageReads;
use Tests\TestCase;

/** The Banner Block's data path: the page banner partial resolved against the Page and its Department. */
class BannerBlockTest extends TestCase
{
    private const DEPARTMENT = ['id' => 7, 'name' => 'College of IT', 'slug' => 'cit', 'description' => 'Computing.'];

    /** @param  array<string, mixed>  $props */
    private static function banner(string $id, array $props = []): array
    {
        // An object, so empty props encode as `{}` and not as a JSON list.
        return ['id' => $id, 'type' => 'banner', 'props' => (object) $props];
    }

    private static function paragraph(string $id, string $text): array
    {
        return ['id' => $id, 'type' => 'paragraph', 'props' => ['text' => $text]];
    }

    private static function documentJson(array ...$blocks): string
    {
        return json_encode(['type' => 'sic-blocks', 'version' => 1, 'blocks' => $blocks], JSON_THROW_ON_ERROR);
    }

    private static function data(?array $department = null): PageData
    {
        return new PageData(reader: new PageReads, title: 'About us', department: $department, departments: []);
    }

    private static function page(array $blocks, ?array $department = null): RenderedPage
    {
        return Content::renderPage(self::documentJson(...$blocks), self::data($department));
    }

    public function test_an_empty_title_prints_the_page_title_as_the_h1(): void
    {
        $page = self::page([self::banner('b1')]);

        $this->assertTrue($page->headed);
        $this->assertCount(1, $page->parts);
        $this->assertMatchesRegularExpression('#<h1[^>]*>About us</h1>#', $page->parts[0]['html']);
    }

    public function test_the_banner_prints_its_own_eyebrow_title_and_lead(): void
    {
        $html = self::page([self::banner('b1', ['eyebrow' => 'Admissions', 'title' => 'Apply now', 'lead' => 'Open all year.'])])->parts[0]['html'];

        $this->assertStringContainsString('Admissions', $html);
        $this->assertMatchesRegularExpression('#<h1[^>]*>Apply now</h1>#', $html);
        $this->assertStringContainsString('Open all year.', $html);
    }

    public function test_an_empty_eyebrow_and_lead_are_omitted(): void
    {
        $html = self::page([self::banner('b1', ['title' => 'Apply now'])])->parts[0]['html'];

        $this->assertStringNotContainsString('uppercase tracking-[0.25em]', $html);
        $this->assertStringNotContainsString('md:text-lg', $html);
    }

    public function test_department_intro_prints_the_department_name_and_description(): void
    {
        $html = self::page([self::banner('b1', ['eyebrow' => 'Own', 'title' => 'Own title', 'lead' => 'Own lead.', 'departmentIntro' => true])], self::DEPARTMENT)->parts[0]['html'];

        $this->assertStringContainsString('Department', $html);
        $this->assertMatchesRegularExpression('#<h1[^>]*>College of IT</h1>#', $html);
        $this->assertStringContainsString('Computing.', $html);
        $this->assertStringNotContainsString('Own title', $html);
        $this->assertStringNotContainsString('Own lead.', $html);
    }

    public function test_department_intro_is_ignored_on_the_main_site(): void
    {
        $html = self::page([self::banner('b1', ['eyebrow' => 'Own', 'title' => 'Own title', 'lead' => 'Own lead.', 'departmentIntro' => true])])->parts[0]['html'];

        $this->assertStringContainsString('Own', $html);
        $this->assertMatchesRegularExpression('#<h1[^>]*>Own title</h1>#', $html);
        $this->assertStringContainsString('Own lead.', $html);
    }

    public function test_the_first_banner_is_the_h1_and_a_later_one_an_h2(): void
    {
        $page = self::page([self::banner('b1', ['title' => 'First']), self::banner('b2', ['title' => 'Second'])]);
        $html = implode('', array_column($page->parts, 'html'));

        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertMatchesRegularExpression('#<h1[^>]*>First</h1>#', $page->parts[0]['html']);
        $this->assertMatchesRegularExpression('#<h2[^>]*>Second</h2>#', $page->parts[1]['html']);
    }

    public function test_a_banner_is_its_own_bleed_part_between_flow_parts(): void
    {
        $page = self::page([self::paragraph('p1', 'Before.'), self::banner('b1'), self::paragraph('p2', 'After.')]);

        $this->assertSame(['flow', 'bleed', 'flow'], array_column($page->parts, 'frame'));
        $this->assertMatchesRegularExpression('#^\s*<header\b#', $page->parts[1]['html']);
        $this->assertStringNotContainsString('data-content-section', $page->parts[1]['html']);
        $this->assertStringContainsString('Before.', $page->parts[0]['html']);
        $this->assertStringContainsString('After.', $page->parts[2]['html']);
    }

    public function test_on_the_canvas_the_data_path_is_wrapped_in_the_block_hooks(): void
    {
        $blocks = Schema::validateDocument(json_decode(self::documentJson(self::banner('b1', ['title' => 'Apply now'])), false), DocumentContext::Page)['document']['blocks'];

        $html = PageRenderer::render($blocks, self::data(), true)->parts[0]['html'];

        $this->assertMatchesRegularExpression('#^<div data-block-id="b1" data-block-type="banner" data-block-label="Banner">\s*<header\b#', $html);
        $this->assertMatchesRegularExpression('#<h1[^>]*>Apply now</h1>#', $html);
    }
}
