<?php

declare(strict_types=1);

namespace Tests\Unit\Content;

use App\Content\Blocks\DocumentContext;
use App\Content\Blocks\Registry;
use App\Content\Blocks\Renderer;
use App\Content\Blocks\Schema;
use App\Content\Content;
use App\Content\ContentField;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;
use Tests\Unit\Content\Fakes\PageOnlyProbeBlock;

/**
 * The page-only rule with a probe type (`Fakes\PageOnlyProbeBlock`): refused, dropped and flagged in a post
 * document, kept in a Page document. Twin of `resources/js/lib/blocks/page-only.test.ts`.
 */
final class PageOnlyTest extends TestCase
{
    private const REFUSED = 'Probe 1: This element can only be used on Pages.';

    private const NOTICE = '<div class="rounded-lg border border-dashed border-destructive px-3 py-2 text-sm text-destructive" data-block-id="p1" data-block-type="probe" data-block-label="Probe">Probe can only be used on Pages. Remove it.</div>';

    protected function setUp(): void
    {
        parent::setUp();
        Registry::fake([PageOnlyProbeBlock::TYPE => PageOnlyProbeBlock::class]);
    }

    protected function tearDown(): void
    {
        Registry::restore();
        parent::tearDown();
    }

    private static function probe(string $heading = 'Hello', string $id = 'p1'): array
    {
        return ['id' => $id, 'type' => 'probe', 'props' => ['heading' => $heading]];
    }

    private static function paragraph(): array
    {
        return ['id' => 'a1', 'type' => 'paragraph', 'props' => ['text' => 'Plain words']];
    }

    private static function section(array $children): array
    {
        return ['id' => 's1', 'type' => 'section', 'props' => (object) [], 'children' => $children];
    }

    private static function documentJson(array $blocks): string
    {
        return (string) json_encode(['type' => 'sic-blocks', 'version' => 1, 'blocks' => $blocks]);
    }

    private static function validate(array $blocks, ?DocumentContext $context = null): array
    {
        $raw = json_decode(self::documentJson($blocks), false);

        return $context === null ? Schema::validateDocument($raw) : Schema::validateDocument($raw, $context);
    }

    /** Normalised blocks (props as arrays), as the renderer receives them. */
    private static function normalised(array $blocks): array
    {
        $result = self::validate($blocks, DocumentContext::Page);
        self::assertTrue($result['ok'], json_encode($result));

        return $result['document']['blocks'];
    }

    public function test_the_predicate_lets_a_page_hold_anything_and_a_post_only_general_types(): void
    {
        $probe = Registry::get('probe');
        $this->assertFalse(DocumentContext::Post->allows($probe));
        $this->assertTrue(DocumentContext::Page->allows($probe));
        foreach (Registry::types() as $type) {
            $block = Registry::get($type);
            $this->assertSame(! $block->pageOnly(), DocumentContext::Post->allows($block), $type);
            $this->assertTrue(DocumentContext::Page->allows($block), $type);
        }
    }

    public function test_a_post_document_refuses_a_page_only_block_at_the_top_level_by_default(): void
    {
        $this->assertSame(['ok' => false, 'issues' => [['blockId' => 'p1', 'message' => self::REFUSED]]], self::validate([self::probe()]));
        $this->assertSame(self::validate([self::probe()]), self::validate([self::probe()], DocumentContext::Post));
    }

    public function test_a_post_document_refuses_a_page_only_block_nested_in_a_container(): void
    {
        $result = self::validate([self::section([self::probe()])]);

        $this->assertSame(['ok' => false, 'issues' => [['blockId' => 'p1', 'message' => 'Probe 2: This element can only be used on Pages.']]], $result);
    }

    public function test_a_page_document_accepts_it_at_any_depth(): void
    {
        $this->assertTrue(self::validate([self::probe()], DocumentContext::Page)['ok']);
        $nested = self::validate([self::section([self::probe()])], DocumentContext::Page);
        $this->assertTrue($nested['ok'], json_encode($nested));
        $this->assertSame(['heading' => 'Hello'], $nested['document']['blocks'][0]['children'][0]['props']);
    }

    public function test_parse_block_json_and_document_take_the_context(): void
    {
        $json = self::documentJson([self::probe()]);

        $this->assertFalse(Schema::parseBlockDocument($json)['ok']);
        $this->assertTrue(Schema::parseBlockDocument($json, DocumentContext::Page)['ok']);
        $this->assertTrue(Schema::parseBlockJson($json, DocumentContext::Page)['result']['ok']);
    }

    public function test_the_post_renderer_drops_it_publicly_and_flags_it_on_the_canvas(): void
    {
        $blocks = self::normalised([self::paragraph(), self::probe()]);

        $public = Renderer::renderBlocks($blocks);
        $this->assertStringContainsString('Plain words', $public);
        $this->assertStringNotContainsString('data-probe', $public);
        $this->assertSame('', Renderer::renderBlocks(self::normalised([self::probe()])));

        $editor = Renderer::renderBlocks(self::normalised([self::probe()]), ['editor' => true]);
        $this->assertSame('<div class="flex flex-col gap-5" data-sic-blocks>'.self::NOTICE.'</div>', $editor);
    }

    public function test_the_post_renderer_drops_it_inside_a_container_too(): void
    {
        $html = Renderer::renderBlocks(self::normalised([self::section([self::probe()])]));

        $this->assertStringNotContainsString('data-probe', $html);
    }

    public function test_the_page_renderer_prints_it(): void
    {
        $blocks = self::normalised([self::probe('Tom & Jerry')]);

        $this->assertSame('<div class="flex flex-col gap-5" data-sic-blocks><p data-probe>Tom &amp; Jerry</p></div>', Renderer::renderBlocks($blocks, ['context' => DocumentContext::Page]));
        $this->assertStringContainsString('<p data-probe data-block-id="p1"', Renderer::renderBlocks($blocks, ['editor' => true, 'context' => DocumentContext::Page]));
    }

    public function test_content_keys_its_memo_by_context_post_first(): void
    {
        $json = self::documentJson([self::probe()]);

        $this->assertSame(['ok' => false, 'message' => self::REFUSED], Content::checkContent($json));
        $this->assertTrue(Content::checkContent($json, DocumentContext::Page)['ok']);
        $this->assertSame('', Content::renderContent($json));
        $this->assertStringContainsString('<p data-probe>Hello</p>', Content::renderContent($json, DocumentContext::Page));
    }

    public function test_content_keys_its_memo_by_context_page_first(): void
    {
        $json = self::documentJson([self::probe()]);

        $this->assertTrue(Content::checkContent($json, DocumentContext::Page)['ok']);
        $this->assertSame(['ok' => false, 'message' => self::REFUSED], Content::checkContent($json));
        $this->assertStringContainsString('<p data-probe>Hello</p>', Content::renderContent($json, DocumentContext::Page));
    }

    public function test_for_storage_in_page_context_keeps_the_normalised_value_and_its_text(): void
    {
        $json = '{"type":"sic-blocks","version":1,"blocks":[{"id":"p1","type":"probe","props":{"heading":"Hello","junk":1}}]}';

        $stored = Content::forStorage($json, DocumentContext::Page);
        $this->assertSame('{"type":"sic-blocks","version":1,"blocks":[{"id":"p1","type":"probe","props":{"heading":"Hello"}}]}', $stored->value);
        $this->assertSame('Hello', $stored->searchText);

        $refused = Content::forStorage($json);
        $this->assertSame('', $refused->value);
        $this->assertSame('', $refused->searchText);
    }

    public function test_the_content_rule_validates_in_its_context(): void
    {
        $data = ['content' => self::documentJson([self::probe()])];

        $this->assertSame([], Validator::make($data, ['content' => ContentField::rules(false, DocumentContext::Page)])->errors()->get('content'));
        $this->assertSame([self::REFUSED], Validator::make($data, ['content' => ContentField::rules()])->errors()->get('content'));
    }

    public function test_the_registry_lists_the_probe_as_page_only_until_restored(): void
    {
        $fixture = json_decode((string) file_get_contents(__DIR__.'/fixtures/block-types.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame([...$fixture['pageOnly'], 'probe'], Registry::pageOnlyTypes());
        $this->assertTrue(Registry::isBlockType('probe'));

        Registry::restore();
        $this->assertSame($fixture['types'], Registry::types());
        $this->assertSame($fixture['pageOnly'], Registry::pageOnlyTypes());
        $this->assertFalse(Registry::isBlockType('probe'));
    }
}
