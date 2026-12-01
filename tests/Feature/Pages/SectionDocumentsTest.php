<?php

namespace Tests\Feature\Pages;

use App\Content\Blocks\DocumentContext;
use App\Content\Content;
use App\Pages\SectionDocuments;
use Tests\TestCase;

/** `SectionDocuments`: Page sections become the top-level Blocks of a page-context document, with one mapping. */
class SectionDocumentsTest extends TestCase
{
    /** @return array{type: string, enabled: bool, settings: mixed, content: ?string} */
    private static function section(string $type, mixed $settings = null, ?string $content = null, bool $enabled = true): array
    {
        return ['type' => $type, 'enabled' => $enabled, 'settings' => $settings, 'content' => $content];
    }

    /** A Rich section's Block document. */
    private static function blocks(array ...$blocks): string
    {
        return json_encode(['type' => 'sic-blocks', 'version' => 1, 'blocks' => $blocks], JSON_THROW_ON_ERROR);
    }

    private static function paragraph(string $id, string $text): array
    {
        return ['id' => $id, 'type' => 'paragraph', 'props' => ['text' => $text]];
    }

    /** @return list<string> every id in the document, nested ones included, in pre-order */
    private static function ids(array $blocks): array
    {
        $ids = [];
        foreach ($blocks as $block) {
            $ids[] = $block['id'];
            array_push($ids, ...self::ids($block['children'] ?? []));
        }

        return $ids;
    }

    public function test_each_section_type_maps_to_its_block_and_props(): void
    {
        $document = SectionDocuments::convert([
            self::section('carousel'),
            self::section('banner', ['eyebrow' => '  News  ', 'title' => null, 'lead' => 'Lead.', 'departmentIntro' => true]),
            self::section('posts', ['limit' => 9, 'heading' => ' Updates ']),
            self::section('downloads', ['limit' => 3, 'heading' => null]),
            self::section('org-chart', ['heading' => 'People']),
            self::section('departments', null),
        ], true);

        $this->assertSame([
            ['id' => 's1', 'type' => 'carousel', 'props' => []],
            ['id' => 's2', 'type' => 'banner', 'props' => ['eyebrow' => 'News', 'title' => '', 'lead' => 'Lead.', 'departmentIntro' => true]],
            ['id' => 's3', 'type' => 'post-list', 'props' => ['heading' => 'Updates', 'limit' => 9]],
            ['id' => 's4', 'type' => 'download-list', 'props' => ['heading' => '', 'limit' => 3]],
            ['id' => 's5', 'type' => 'org-chart', 'props' => ['heading' => 'People']],
            ['id' => 's6', 'type' => 'department-cards', 'props' => ['heading' => '']],
        ], $document->blocks);
        $this->assertSame([0, 1, 2, 3, 4, 5], $document->kept);
        $this->assertSame([0, []], [$document->switchedOff, $document->unreadable]);
    }

    public function test_limits_are_clamped_and_a_non_integer_takes_the_default(): void
    {
        $limits = fn (array $sections): array => array_map(
            fn (array $block): int => $block['props']['limit'],
            SectionDocuments::convert($sections, true)->blocks,
        );

        $this->assertSame([12, 24, 3], $limits([
            self::section('posts', ['limit' => 99]),
            self::section('downloads', ['limit' => 99]),
            self::section('posts', ['limit' => 1]),
        ]));
        // A whole float (6.0 from JSON) counts as an integer; a string, a fraction or nothing takes the default.
        $this->assertSame([8, 6, 6, 6, 6], $limits([
            self::section('posts', ['limit' => 8.0]),
            self::section('posts', ['limit' => '9']),
            self::section('posts', ['limit' => 7.5]),
            self::section('downloads', null),
            self::section('downloads', ['limit' => null]),
        ]));
    }

    public function test_switched_off_and_unknown_sections_and_a_main_site_org_chart_are_left_out(): void
    {
        $document = SectionDocuments::convert([
            self::section('banner', ['title' => 'Off'], null, false),
            self::section('rich', null, 'Hidden words.', false),
            self::section('org-chart'),
            self::section('gallery'),
            self::section('posts'),
        ], false);

        $this->assertSame(['post-list'], array_column($document->blocks, 'type'));
        $this->assertSame([4], $document->kept);
        $this->assertSame(2, $document->switchedOff);
        $this->assertSame([], $document->unreadable);
    }

    public function test_legacy_markdown_becomes_one_markdown_block_and_blank_content_gives_nothing(): void
    {
        $document = SectionDocuments::convert([
            self::section('rich', null, "## Welcome\n\nTo the college."),
            self::section('rich', null, '   '),
            self::section('rich', null, null),
            self::section('rich', null, self::blocks()),
        ], false);

        $this->assertSame([['id' => 's1', 'type' => 'markdown', 'props' => ['source' => "## Welcome\n\nTo the college."]]], $document->blocks);
        $this->assertSame([0], $document->kept);
        $this->assertSame([], $document->unreadable);
    }

    public function test_a_rich_block_document_is_spliced_in_place_with_its_children(): void
    {
        $rich = self::blocks(
            self::paragraph('intro', 'Intro.'),
            ['id' => 'box', 'type' => 'section', 'props' => (object) [], 'children' => [self::paragraph('inner', 'Inner.')]],
        );

        $document = SectionDocuments::convert([self::section('carousel'), self::section('rich', null, $rich), self::section('posts')], false);

        $this->assertSame(['carousel', 'paragraph', 'section', 'post-list'], array_column($document->blocks, 'type'));
        $this->assertSame(['s1', 'intro', 'box', 'inner', 's2'], self::ids($document->blocks));
        $this->assertSame('Inner.', $document->blocks[2]['children'][0]['props']['text']);
        $this->assertSame([0, 1, 2], $document->kept);
    }

    public function test_an_invalid_rich_block_document_is_reported_unreadable(): void
    {
        $document = SectionDocuments::convert([
            self::section('rich', null, '{"type":"sic-blocks","version":1,"blocks":[{"id":"x","type":"nope"}]}'),
            self::section('posts'),
        ], false);

        $this->assertSame(['post-list'], array_column($document->blocks, 'type'));
        $this->assertSame([0], $document->unreadable);
        $this->assertSame([1], $document->kept);
    }

    public function test_colliding_ids_are_renamed_so_every_id_in_the_document_is_unique(): void
    {
        $first = self::blocks(self::paragraph('s2', 'Takes s2.'), self::paragraph('a', 'First a.'));
        $second = self::blocks(
            self::paragraph('a', 'Second a.'),
            ['id' => 'box', 'type' => 'section', 'props' => (object) [], 'children' => [self::paragraph('s2', 'Nested s2.')]],
        );

        $document = SectionDocuments::convert([
            self::section('carousel'),
            self::section('rich', null, $first),
            self::section('rich', null, $second),
            self::section('posts'),
        ], false);

        $ids = self::ids($document->blocks);
        $this->assertSame(array_values(array_unique($ids)), $ids);
        // Kept where free; the later duplicates get fresh ids, and the data Block skips the taken ones.
        $this->assertSame(['s1', 's2', 'a'], array_slice($ids, 0, 3));
        $this->assertSame('Second a.', $document->blocks[3]['props']['text']);
        $this->assertNotSame('a', $document->blocks[3]['id']);
        $this->assertSame('box', $document->blocks[4]['id']);
        $this->assertNotSame('s2', $document->blocks[4]['children'][0]['id']);
        $this->assertTrue(Content::checkContent((string) $document->content(), DocumentContext::Page)['ok']);
    }

    public function test_a_lone_carousel_serialises_with_object_props_and_validates_on_a_page(): void
    {
        $content = SectionDocuments::convert([self::section('carousel')], false)->content();

        $this->assertSame('{"type":"sic-blocks","version":1,"blocks":[{"id":"s1","type":"carousel","props":{}}]}', $content);
        $this->assertTrue(Content::checkContent($content, DocumentContext::Page)['ok']);
    }

    public function test_no_blocks_gives_no_content(): void
    {
        $document = SectionDocuments::convert([self::section('posts', null, null, false), self::section('rich', null, '')], false);

        $this->assertSame([], $document->blocks);
        $this->assertNull($document->content());
    }
}
