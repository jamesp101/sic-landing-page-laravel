<?php

declare(strict_types=1);

namespace Tests\Unit\Content;

use App\Content\Blocks\DocumentContext;
use App\Content\Blocks\PageData;
use App\Content\Blocks\PageRenderer;
use App\Content\Blocks\Registry;
use App\Content\Blocks\Schema;
use App\Content\Blocks\Types\OrgChartBlock;
use App\Content\Content;
use App\Content\PagePreview;
use App\Models\Member;
use App\Site\DepartmentPages;
use App\Site\PageReads;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Site\SeedsSite;
use Tests\TestCase;
use Tests\Unit\Content\Fakes\BleedProbeBlock;
use Tests\Unit\Content\Fakes\FakePageReader;
use Tests\Unit\Content\Fakes\PageProbeBlock;

/**
 * The editor canvas's server previews (`Content::previewPage`, `PageRenderer::renderEach`): one editor-mode entry per
 * valid top-level `serverPreview` Block, with the same page-wide plan the public render builds. Probe types and a fake
 * reader, except the Org chart case, which prints the real partial.
 */
final class PagePreviewTest extends TestCase
{
    use RefreshDatabase, SeedsSite;

    private FakePageReader $reader;

    protected function setUp(): void
    {
        parent::setUp();
        Registry::fake([PageProbeBlock::TYPE => PageProbeBlock::class, BleedProbeBlock::TYPE => BleedProbeBlock::class]);
        PageProbeBlock::reset();
        $this->reader = new FakePageReader;
    }

    protected function tearDown(): void
    {
        Registry::restore();
        PageProbeBlock::reset();
        parent::tearDown();
    }

    /** @param  array<string, mixed>  $props */
    private static function probe(string $id, array $props = [], string $type = PageProbeBlock::TYPE): array
    {
        return ['id' => $id, 'type' => $type, 'props' => ['text' => $id, ...$props]];
    }

    private static function bleed(string $id, array $props = []): array
    {
        return self::probe($id, $props, BleedProbeBlock::TYPE);
    }

    private static function paragraph(string $id): array
    {
        return ['id' => $id, 'type' => 'paragraph', 'props' => ['text' => 'Words']];
    }

    /** @param  list<array<string, mixed>>  $blocks */
    private static function documentJson(array $blocks): string
    {
        return json_encode(['type' => 'sic-blocks', 'version' => 1, 'blocks' => $blocks], JSON_THROW_ON_ERROR);
    }

    private function data(): PageData
    {
        return new PageData($this->reader, 'Page title', null, []);
    }

    /** @param  list<array<string, mixed>>  $blocks */
    private function preview(array $blocks): PagePreview
    {
        return Content::previewPage(self::documentJson($blocks), $this->data());
    }

    public function test_each_server_preview_block_gets_its_editor_html_and_frame_in_document_order(): void
    {
        $preview = $this->preview([self::probe('a'), self::bleed('b'), self::probe('c')]);

        $this->assertSame(['a', 'b', 'c'], array_column($preview->blocks, 'id'));
        $this->assertSame(['flow', 'bleed', 'flow'], array_column($preview->blocks, 'frame'));
        foreach ($preview->blocks as $entry) {
            // The canvas splices and selects each entry by the hooks it carries.
            $this->assertStringContainsString('data-block-id="'.$entry['id'].'"', $entry['html']);
            $this->assertStringContainsString('data-block-type="', $entry['html']);
        }
        // No flow wrapper: the canvas frames the flow entries itself.
        $this->assertStringNotContainsString('data-sic-blocks', implode('', array_column($preview->blocks, 'html')));
    }

    public function test_an_invalid_block_loses_only_its_own_entry(): void
    {
        $preview = $this->preview([
            self::probe('a'),
            self::probe('bad', ['tier' => 99]),
            ['id' => 'x', 'type' => 'nope', 'props' => []],
            self::probe('a', ['text' => 'repeat']),
            self::probe('c'),
        ]);

        $this->assertSame(['a', 'c'], array_column($preview->blocks, 'id'));
        $this->assertStringNotContainsString('repeat', $preview->blocks[0]['html']);
    }

    public function test_blocks_that_are_not_server_preview_get_no_entry(): void
    {
        $preview = $this->preview([self::paragraph('p'), self::probe('a')]);

        $this->assertSame(['a'], array_column($preview->blocks, 'id'));
        $this->assertSame([], $this->preview([self::paragraph('p')])->blocks);
    }

    public function test_the_plan_answers_as_on_the_public_render_of_the_same_top_level(): void
    {
        $blocks = [
            self::probe('n', ['tier' => 2, 'index' => 1]),
            self::bleed('f', ['claim' => 'fallback']),
            self::probe('p', ['claim' => 'primary', 'tier' => 1, 'index' => 2]),
            self::probe('q'),
        ];
        $normalised = Schema::validateDocument(json_decode(self::documentJson($blocks), false), DocumentContext::Page)['document']['blocks'];
        PageRenderer::render($normalised, $this->data());
        $public = PageProbeBlock::$seen;
        PageProbeBlock::reset();

        $preview = $this->preview($blocks);

        $this->assertSame($public, PageProbeBlock::$seen);
        $this->assertSame(['p'], array_keys(array_filter(array_column(PageProbeBlock::$seen, 'heading', 'id'))));
        $this->assertSame([true, true, false, false], array_column(PageProbeBlock::$seen, 'first'));
        $this->assertSame([null, null, 2, null], array_column(PageProbeBlock::$seen, 'priority'));
        $this->assertTrue($preview->headed);
        $this->assertStringContainsString('<h1 data-probe="p"', $preview->blocks[2]['html']);
    }

    public function test_without_a_claimant_the_preview_is_not_headed(): void
    {
        $this->assertFalse($this->preview([self::probe('a'), self::bleed('b')])->headed);
        $this->assertFalse($this->preview([])->headed);
    }

    public function test_blocks_share_one_memo_across_the_preview(): void
    {
        $this->preview([self::probe('a', ['memo' => 'shared']), self::bleed('b', ['memo' => 'shared']), self::probe('c', ['memo' => 'other'])]);

        $this->assertSame(2, $this->reader->count('partial'));
    }

    public function test_bad_json_or_a_bad_shell_gives_no_entries(): void
    {
        foreach (['', 'not json', '[]', '{"type":"other","blocks":[]}', '{"type":"sic-blocks","version":1,"blocks":"x"}'] as $json) {
            $preview = Content::previewPage($json, $this->data());
            $this->assertSame([], $preview->blocks, $json);
            $this->assertFalse($preview->headed, $json);
        }
    }

    public function test_two_org_charts_print_one_style_in_the_first_entry(): void
    {
        $this->seedOwner();
        $cit = $this->makeDepartment('College of IT', 'cit', ['description' => 'Computing.']);
        Member::query()->create(['name' => 'Dean Cruz', 'role' => 'Dean', 'department_id' => $cit->id]);
        $departments = DepartmentPages::summaries();
        $department = array_values(array_filter($departments, fn (array $d): bool => $d['id'] === $cit->id))[0];
        $chart = fn (string $id): array => ['id' => $id, 'type' => OrgChartBlock::TYPE, 'props' => ['heading' => '']];

        $preview = Content::previewPage(self::documentJson([$chart('o1'), $chart('o2')]), new PageData(new PageReads, 'People', $department, $departments));

        [$first, $second] = array_column($preview->blocks, 'html');
        $this->assertSame(1, preg_match_all('#<style nonce="[^"]*">\s*\.org-list#', $first.$second));
        $this->assertMatchesRegularExpression('#<style nonce="[^"]*">\s*\.org-list#', $first);
        $this->assertStringContainsString('id="org-chart"', $first);
        $this->assertStringNotContainsString('id="org-chart"', $second);
        $this->assertStringContainsString('Dean Cruz', $second);
        $this->assertSame(['bleed', 'bleed'], array_column($preview->blocks, 'frame'));
    }
}
