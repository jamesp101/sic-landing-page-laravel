<?php

declare(strict_types=1);

namespace Tests\Unit\Content;

use App\Content\Blocks\DocumentContext;
use App\Content\Blocks\PageBlock;
use App\Content\Blocks\PlainText;
use App\Content\Blocks\Registry;
use App\Content\Blocks\Renderer;
use App\Content\Blocks\Schema;
use App\Content\Blocks\Z;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Every registered Block type through defaults, example props, hostile-string escaping and plain text. */
final class RegistryTest extends TestCase
{
    private const HOSTILE = '<script>alert(1)</script><img src=x onerror=alert(1)>"\'&';

    /** Per type: a valid example (`null` = the defaults already validate) and the words plain text must contain. */
    private const FIXTURES = [
        'section' => [null, []],
        'row' => [null, []],
        'grid' => [null, []],
        'columns' => [null, []],
        'spacer' => [null, []],
        'divider' => [null, []],
        'heading' => [['text' => 'Welcome heading', 'level' => 2, 'align' => 'inherit', 'color' => ''], ['Welcome heading']],
        'paragraph' => [['text' => 'Some **bold** words', 'size' => 'base', 'tone' => 'default', 'align' => 'inherit', 'color' => '', 'background' => ''], ['Some bold words']],
        'list' => [['ordered' => false, 'items' => ['One', 'Two'], 'gap' => 'md', 'size' => 'lg', 'weight' => 'semibold', 'font' => 'serif', 'align' => 'justify'], ['One Two']],
        'quote' => [['text' => 'Quoted line', 'cite' => 'Someone'], ['Quoted line']],
        'button' => [['label' => 'Apply', 'href' => '/apply', 'variant' => 'primary', 'align' => 'left'], []],
        'link' => [['label' => 'Read the guide', 'href' => '/guide', 'newTab' => true, 'align' => 'center', 'size' => 'lg', 'color' => ''], []],
        'badges' => [['items' => ['Red', 'Blue']], ['Red, Blue']],
        'card' => [['title' => 'Card title', 'body' => 'Card body', 'imageUrl' => '', 'imageAlt' => '', 'linkLabel' => '', 'linkHref' => '', 'color' => '', 'background' => ''], ['Card title Card body']],
        'image' => [['src' => '/storage/a.webp', 'alt' => 'A photo', 'decorative' => false, 'caption' => 'Cap', 'width' => null, 'height' => null, 'link' => '', 'color' => '', 'background' => '', 'displayWidth' => 60, 'aspect' => '16:9', 'fit' => 'cover', 'focusX' => 30, 'focusY' => 70, 'align' => 'right'], []],
        'album' => [['images' => [['src' => '/storage/a.webp', 'alt' => 'Alt one', 'caption' => 'Cap one']], 'columns' => 3], ['Alt one Cap one']],
        'table' => [['header' => true, 'caption' => 'Caption', 'rows' => [['A1', 'B1'], ['A2', 'B2']]], ['A1 B1 A2 B2']],
        'accordion' => [['items' => [['title' => 'Q one', 'body' => 'A one']]], ['Q one A one']],
        'callout' => [['tone' => 'info', 'title' => 'Notice', 'text' => 'Details'], ['Notice Details']],
        'stats' => [['items' => [['value' => '100+', 'label' => 'Students', 'hint' => 'since 1950']]], ['100+ Students']],
        'video' => [['url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'title' => 'A video', 'caption' => ''], []],
        'event' => [['title' => 'Open day', 'start' => '2026-03-05T09:00', 'end' => '', 'location' => 'Main hall', 'note' => 'Bring ID'], ['Open day', 'Main hall', 'Bring ID']],
        'banner' => [['eyebrow' => 'Admissions', 'title' => 'Apply now', 'lead' => 'Open all year.', 'departmentIntro' => true], []],
        'carousel' => [null, []],
        'post-list' => [['heading' => 'Campus news', 'limit' => 3], []],
        'download-list' => [['heading' => 'Forms', 'limit' => 12, 'directoryId' => 4], []],
        'org-chart' => [['heading' => 'Our people', 'source' => 'custom', 'departmentId' => null, 'people' => [['id' => 'a1', 'name' => 'Ana Cruz', 'role' => 'Dean', 'imageUrl' => '', 'parentId' => null]]], []],
        'department-cards' => [['heading' => 'Our schools', 'departmentIds' => [3, 1]], []],
        'markdown' => [['source' => '**Bold** md text'], ['Bold md text']],
        'html' => [['html' => '<p class="note">Custom <b>HTML</b></p>'], []],
    ];

    public static function types(): array
    {
        return array_map(static fn (string $type): array => [$type], Registry::types());
    }

    /** Round trip through JSON, like stored content: lists stay lists, props become objects. */
    private static function decoded(array|object $value): mixed
    {
        return json_decode(json_encode($value), false);
    }

    private static function block(string $type, array $props): array
    {
        $block = ['id' => 'b1', 'type' => $type, 'props' => $props];
        if (Registry::isContainerType($type)) {
            $block['children'] = [];
        }

        return $block;
    }

    private static function sample(string $type): array
    {
        return self::block($type, self::FIXTURES[$type][0] ?? Registry::get($type)->defaults());
    }

    private static function documentOf(array $blocks): array
    {
        return ['type' => 'sic-blocks', 'version' => 1, 'blocks' => $blocks];
    }

    /** A document as stored (`Schema::serialize`, like `JSON.stringify`: empty props are `{}`), decoded as validation reads it. */
    private static function stored(array $blocks): mixed
    {
        return json_decode(Schema::serialize(self::documentOf($blocks)), false);
    }

    private static function isValid(array $blocks): bool
    {
        return Schema::validateDocument(self::stored($blocks), DocumentContext::Page)['ok'];
    }

    public function test_the_registry_lists_the_fixture_types_in_palette_order(): void
    {
        $listed = json_decode((string) file_get_contents(__DIR__.'/fixtures/block-types.json'), true, 512, JSON_THROW_ON_ERROR)['types'];

        $this->assertSame($listed, Registry::types());
        $this->assertSame($listed, array_keys(self::FIXTURES));
    }

    public function test_the_registry_lists_the_fixture_page_only_types_in_palette_order(): void
    {
        $listed = json_decode((string) file_get_contents(__DIR__.'/fixtures/block-types.json'), true, 512, JSON_THROW_ON_ERROR)['pageOnly'];

        $this->assertSame($listed, Registry::pageOnlyTypes());
    }

    public function test_the_registry_lists_the_fixture_department_only_types_in_palette_order(): void
    {
        $listed = json_decode((string) file_get_contents(__DIR__.'/fixtures/block-types.json'), true, 512, JSON_THROW_ON_ERROR)['departmentOnly'];

        $this->assertSame($listed, Registry::departmentOnlyTypes());
    }

    public function test_the_registry_lists_the_fixture_server_preview_types_in_palette_order(): void
    {
        $listed = json_decode((string) file_get_contents(__DIR__.'/fixtures/block-types.json'), true, 512, JSON_THROW_ON_ERROR)['serverPreview'];

        $this->assertSame($listed, array_values(array_filter(Registry::types(), static fn (string $type): bool => Registry::get($type)->serverPreview())));
    }

    /** The canvas sends only `serverPreview` Blocks to `pages.preview`, so every Block the page-wide plan reads must be one. */
    public function test_every_page_block_type_is_server_preview(): void
    {
        $pageBlocks = array_values(array_filter(Registry::types(), static fn (string $type): bool => Registry::get($type) instanceof PageBlock));

        $this->assertNotSame([], $pageBlocks);
        foreach ($pageBlocks as $type) {
            $this->assertTrue(Registry::get($type)->serverPreview(), $type);
        }
    }

    #[DataProvider('types')]
    public function test_defaults_fit_the_schema_unchanged(string $type): void
    {
        $kind = Registry::get($type);
        $issues = [];
        // An object, as stored: a type without props has defaults `[]`, which JSON would otherwise write as a list.
        $parsed = Z::parse($kind->schema(), self::decoded((object) $kind->defaults()), [], $issues);

        $this->assertSame([], $issues);
        $this->assertSame($kind->defaults(), $parsed);
    }

    #[DataProvider('types')]
    public function test_example_props_validate_and_are_kept_as_stored(string $type): void
    {
        // Page context allows every type; post context refuses the Page-only ones.
        $result = Schema::validateDocument(self::stored([self::sample($type)]), DocumentContext::Page);

        $this->assertTrue($result['ok'], json_encode($result));
        $this->assertSame(self::sample($type)['props'], $result['document']['blocks'][0]['props']);
    }

    #[DataProvider('types')]
    public function test_it_is_a_container_exactly_when_a_fresh_block_has_children(string $type): void
    {
        $this->assertSame(Registry::get($type)->container(), array_key_exists('children', self::sample($type)));
    }

    #[DataProvider('types')]
    public function test_renders_in_the_editor_and_publicly_unless_it_is_an_empty_container_or_page_only(string $type): void
    {
        $example = self::sample($type);

        $this->assertStringContainsString('data-block-type="'.$type.'"', Renderer::renderBlocks([$example], ['editor' => true, 'context' => DocumentContext::Page]));
        // Page-only types are data Blocks: without the Page's data they print nothing publicly.
        if (! Registry::get($type)->container() && ! in_array($type, Registry::pageOnlyTypes(), true)) {
            $this->assertNotSame('', Renderer::renderBlocks([$example], ['context' => DocumentContext::Page]));
        }
    }

    #[DataProvider('types')]
    public function test_hostile_strings_are_escaped_in_both_renderings(string $type): void
    {
        if ($type === 'html') {
            // Custom HTML prints as written by design: only a Superadmin may add or change it (`Content::htmlChanges`),
            // and the CSP stops scripts and inline handlers from running.
            $html = Renderer::renderBlocks([self::block('html', ['html' => '<script>x</script>'])], ['context' => DocumentContext::Page]);
            $this->assertStringContainsString('<script>x</script>', $html);

            return;
        }
        [$block, $replaced] = $this->hostile($type);

        foreach ([false, true] as $editor) {
            $html = Renderer::renderBlocks([$block], ['editor' => $editor, 'context' => DocumentContext::Page]);
            $this->assertStringNotContainsString('<script', $html);
            $this->assertStringNotContainsString('<img src=x', $html);
            $this->assertStringNotContainsString('"<', $html);
            if ($replaced > 0 && $html !== '') {
                $this->assertStringContainsString('&lt;script&gt;', $html);
            }
        }
    }

    #[DataProvider('types')]
    public function test_plain_text_comes_from_the_stored_json(string $type): void
    {
        $text = PlainText::blocksToPlainText(Schema::serialize(self::documentOf([self::sample($type)])));
        $expected = self::FIXTURES[$type][1];

        if ($expected === []) {
            $this->assertSame('', $text);
        }
        foreach ($expected as $part) {
            $this->assertStringContainsString($part, $text);
        }
    }

    public function test_a_type_the_registry_does_not_know_contributes_no_text(): void
    {
        $json = json_encode(['type' => 'sic-blocks', 'version' => 1, 'blocks' => [['id' => 'a', 'type' => 'nope', 'props' => (object) []]]]);

        $this->assertSame('', PlainText::blocksToPlainText($json));
    }

    public function test_a_type_without_props_is_stored_with_object_props_and_reads_back(): void
    {
        $json = Schema::serialize(self::documentOf([self::sample('carousel')]));

        $this->assertStringContainsString('"type":"carousel","props":{}', $json);
        $this->assertTrue(Schema::parseBlockDocument($json, DocumentContext::Page)['ok']);
    }

    public function test_plain_text_tolerates_any_stored_shape(): void
    {
        $this->assertSame('', PlainText::blocksToPlainText('not json'));
        $this->assertSame('', PlainText::blocksToPlainText('[1,2]'));
        $this->assertSame('a b', PlainText::blocksToPlainText('{"blocks":[{"type":"heading","props":{"text":"a"},"children":[{"type":"heading","props":{"text":"b"}}]},5,null,{"type":"heading","props":"x"}]}'));
    }

    /** The block's example props with every string replaced by hostile markup wherever that still validates. */
    private function hostile(string $type): array
    {
        $props = self::sample($type)['props'];
        $replaced = 0;
        foreach (self::stringPaths($props) as $path) {
            $candidate = self::withValueAt($props, $path, self::HOSTILE);
            if (self::isValid([self::block($type, $candidate)])) {
                $props = $candidate;
                $replaced++;
            }
        }

        return [self::block($type, $props), $replaced];
    }

    /** @return list<list<string|int>> */
    private static function stringPaths(mixed $value, array $path = []): array
    {
        if (is_string($value)) {
            return [$path];
        }
        if (! is_array($value)) {
            return [];
        }
        $paths = [];
        foreach ($value as $key => $child) {
            array_push($paths, ...self::stringPaths($child, [...$path, $key]));
        }

        return $paths;
    }

    private static function withValueAt(mixed $value, array $path, string $next): mixed
    {
        if ($path === []) {
            return $next;
        }
        $key = $path[0];
        $value[$key] = self::withValueAt($value[$key], array_slice($path, 1), $next);

        return $value;
    }
}
