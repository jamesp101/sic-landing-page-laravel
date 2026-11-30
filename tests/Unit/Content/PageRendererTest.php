<?php

declare(strict_types=1);

namespace Tests\Unit\Content;

use App\Content\Blocks\PageData;
use App\Content\Blocks\PageRenderer;
use App\Content\Blocks\Registry;
use App\Content\Blocks\Renderer;
use App\Content\Content;
use App\Content\RenderedPage;
use Tests\TestCase;
use Tests\Unit\Content\Fakes\BleedProbeBlock;
use Tests\Unit\Content\Fakes\FakePageReader;
use Tests\Unit\Content\Fakes\PageProbeBlock;

/** A Page document → its parts (`Content::renderPage`, `PageRenderer`), with probe types and a fake reader. */
final class PageRendererTest extends TestCase
{
    private const FLOW_OPEN = '<div class="flex flex-col gap-5" data-sic-blocks>';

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

    private static function paragraph(string $id, string $text = 'Words'): array
    {
        return ['id' => $id, 'type' => 'paragraph', 'props' => ['text' => $text]];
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
    private function render(array $blocks): RenderedPage
    {
        return Content::renderPage(self::documentJson($blocks), $this->data());
    }

    public function test_consecutive_flow_blocks_share_one_part(): void
    {
        $page = $this->render([self::paragraph('a'), self::probe('p')]);

        $this->assertCount(1, $page->parts);
        $this->assertSame('flow', $page->parts[0]['frame']);
        $this->assertStringStartsWith(self::FLOW_OPEN, $page->parts[0]['html']);
        $this->assertStringContainsString('Words', $page->parts[0]['html']);
        $this->assertStringEndsWith('<p data-probe="p">p</p></div>', $page->parts[0]['html']);
    }

    public function test_a_bleed_block_splits_the_flow_and_prints_unwrapped(): void
    {
        $page = $this->render([self::paragraph('a'), self::bleed('b'), self::probe('c')]);

        $this->assertSame(['flow', 'bleed', 'flow'], array_column($page->parts, 'frame'));
        $this->assertSame('<p data-probe="b">b</p>', $page->parts[1]['html']);
        $this->assertSame(self::FLOW_OPEN.'<p data-probe="c">c</p></div>', $page->parts[2]['html']);
    }

    public function test_empty_blocks_and_empty_runs_are_dropped(): void
    {
        $page = $this->render([self::paragraph('a', ''), self::bleed('b'), self::probe('c', ['text' => '']), self::bleed('d', ['text' => ''])]);

        $this->assertSame([['frame' => 'bleed', 'html' => '<p data-probe="b">b</p>']], $page->parts);
        $this->assertSame([], $this->render([self::paragraph('a', '')])->parts);
    }

    public function test_legacy_markdown_is_one_flow_part(): void
    {
        $page = Content::renderPage("## Hello\n\nSome words.", $this->data());

        $this->assertCount(1, $page->parts);
        $this->assertSame('flow', $page->parts[0]['frame']);
        $this->assertStringContainsString('data-sic-markdown', $page->parts[0]['html']);
        $this->assertFalse($page->headed);
    }

    public function test_empty_or_invalid_content_has_no_parts(): void
    {
        foreach ([null, '', '   ', '{"type":"sic-blocks","version":1,"blocks":[{"id":"x"}]}', '{"type":"sic-blocks"'] as $content) {
            $page = Content::renderPage($content, $this->data());
            $this->assertSame([], $page->parts);
            $this->assertFalse($page->headed);
            $this->assertFalse($page->hasAlbum);
        }
    }

    public function test_the_block_holding_the_h1_prints_it(): void
    {
        $page = $this->render([self::probe('n'), self::bleed('p', ['claim' => 'primary'])]);

        $this->assertTrue($page->headed);
        $this->assertSame('<h1 data-probe="p">p</h1>', $page->parts[1]['html']);
        $this->assertSame(['heading' => null, 'first' => true, 'priority' => null], array_intersect_key(PageProbeBlock::$seen[0], ['heading' => 1, 'first' => 1, 'priority' => 1]));
    }

    public function test_the_memo_reads_once_across_blocks_and_top_level_copies(): void
    {
        $this->render([self::probe('a', ['memo' => 'shared']), self::bleed('b', ['memo' => 'shared']), self::probe('c', ['memo' => 'other'])]);

        $this->assertSame(2, $this->reader->count('partial'));

        $data = $this->data();
        $copy = $data->withTopLevel([self::probe('x')]);
        $reads = 0;
        $read = function () use (&$reads): mixed {
            $reads++;

            return null;
        };
        $this->assertNull($copy->once('k', $read));
        $this->assertNull($data->once('k', $read));
        $this->assertNull($copy->withTopLevel([])->once('k', $read));
        $this->assertSame(1, $reads, 'a null result is cached and shared by every copy');
        $this->assertSame([], $data->topLevel());
        $this->assertSame('x', $copy->topLevel()[0]['id']);
    }

    public function test_notes_arrive_in_document_order_and_are_shared_by_copies(): void
    {
        $page = $this->render([self::probe('a', ['note' => 'lists']), self::bleed('b', ['note' => 'lists']), self::probe('c', ['note' => 'other'])]);

        $this->assertSame(['lists' => ['a', 'b'], 'other' => ['c']], $page->notes);

        $data = $this->data();
        $data->withTopLevel([])->note('ch', 1);
        $data->note('ch', 2);
        $this->assertSame(['ch' => [1, 2]], $data->notes());
    }

    public function test_the_editor_render_adds_hooks_and_notes_nothing(): void
    {
        $block = ['id' => 'a', 'type' => PageProbeBlock::TYPE, 'props' => [...(new PageProbeBlock)->defaults(), 'text' => 'a', 'note' => 'lists']];
        $page = PageRenderer::render([$block], $this->data(), true);

        $this->assertStringContainsString('data-block-id="a"', $page->parts[0]['html']);
        $this->assertSame([], $page->notes);
    }

    public function test_data_and_plan_reach_blocks_only_in_a_page_render(): void
    {
        $this->render([self::probe('a')]);
        Renderer::renderBlocks([['id' => 'b', 'type' => PageProbeBlock::TYPE, 'props' => [...(new PageProbeBlock)->defaults(), 'text' => 'b']]]);

        $this->assertSame([['a', true, true], ['b', false, false]], array_map(fn (array $s): array => [$s['id'], $s['data'], $s['plan']], PageProbeBlock::$seen));
    }

    public function test_an_album_anywhere_sets_has_album(): void
    {
        $album = ['id' => 'al', 'type' => 'album', 'props' => ['images' => [['src' => '/storage/a.webp', 'alt' => 'A', 'caption' => '']], 'columns' => 3]];

        $this->assertTrue($this->render([self::bleed('b'), $album])->hasAlbum);
        $this->assertFalse($this->render([self::paragraph('a')])->hasAlbum);
    }
}
