<?php

namespace Tests\Feature\Platform;

use App\Content\Blocks\DocumentContext;
use App\Content\Blocks\Limits;
use App\Content\Content;
use App\Models\Department;
use App\Models\Member;
use App\Models\Page;
use App\Models\PageSection;
use App\Models\Setting;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Site\SeedsSite;
use Tests\TestCase;

/** `sic:page-documents`: every Page without a document gets one made from its sections, once; others are never touched. */
class PageDocumentsCutoverTest extends TestCase
{
    use RefreshDatabase, SeedsSite;

    private const OLD = '2020-01-02 03:04:05';

    private Department $cit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedOwner();
        $this->cit = $this->makeDepartment('College of IT', 'cit', ['description' => 'Computing.']);
        $this->makeDepartment('Business', 'cba');
    }

    /** A Published Page with these section rows (in order), last changed at {@see OLD}. */
    private function makePage(string $slug, array $sections, array $over = []): Page
    {
        $page = Page::query()->create(['title' => ucfirst($slug), 'slug' => $slug, 'status' => Page::PUBLISHED, ...$over]);
        foreach ($sections as $position => $section) {
            PageSection::query()->create(['page_id' => $page->id, 'position' => $position, 'is_enabled' => true, ...$section]);
        }
        DB::table('pages')->where('id', $page->id)->update(['updated_at' => self::OLD]);

        return $page;
    }

    private static function blocks(array ...$blocks): string
    {
        return json_encode(['type' => 'sic-blocks', 'version' => 1, 'blocks' => $blocks], JSON_THROW_ON_ERROR);
    }

    /** @return list<string> the stored document's top-level Block types */
    private function types(Page $page): array
    {
        return array_column(json_decode((string) $page->fresh()->content, true, 512, JSON_THROW_ON_ERROR)['blocks'], 'type');
    }

    public function test_it_converts_the_sections_in_order_and_keeps_the_rows_and_updated_at(): void
    {
        $page = $this->makePage('about', [
            ['type' => 'banner', 'settings' => ['title' => 'Banner words']],
            ['type' => 'rich', 'content' => self::blocks(['id' => 'p', 'type' => 'paragraph', 'props' => ['text' => 'Rich words.']])],
            ['type' => 'rich', 'content' => 'Switched off words.', 'is_enabled' => false],
            ['type' => 'departments'],
            ['type' => 'posts', 'settings' => ['limit' => 3]],
        ]);

        $this->artisan('sic:page-documents')
            ->expectsOutputToContain('Page documents: 1 page(s) converted, 1 switched-off section(s) left out, 0 unreadable section(s) left out, 0 page(s) skipped.')
            ->assertSuccessful();

        $fresh = $page->fresh();
        $this->assertSame(['banner', 'paragraph', 'department-cards', 'post-list'], $this->types($page));
        $this->assertSame(Content::forStorage($fresh->content, DocumentContext::Page)->searchText, $fresh->search_text);
        $this->assertStringContainsString('Rich words.', $fresh->search_text);
        $this->assertStringNotContainsString('Banner words', $fresh->search_text);
        $this->assertStringNotContainsString('Switched off words.', (string) $fresh->content);
        $this->assertSame(self::OLD, DB::table('pages')->where('id', $page->id)->value('updated_at'));
        $this->assertSame(5, $page->sections()->count());
        $this->assertTrue(Setting::query()->where('key', 'page_documents_done')->exists());
    }

    public function test_the_converted_page_prints_the_parts_its_sections_printed(): void
    {
        $dean = Member::query()->create(['name' => 'Dean', 'role' => 'Dean', 'department_id' => $this->cit->id]);
        Member::query()->create(['name' => 'Staff', 'role' => 'Staff', 'department_id' => $this->cit->id, 'parent_id' => $dean->id]);
        $this->makePost('pictured', ['title' => 'CIT pictured', 'department_id' => $this->cit->id, 'highlight_image_path' => 'posts/pictured.webp']);
        // No two Rich sections in a row: the document path frames a run of flow Blocks once.
        $this->makePage('labs', [
            ['type' => 'banner', 'settings' => ['departmentIntro' => true]],
            ['type' => 'rich', 'content' => "## Laboratories\n\nThree labs."],
            ['type' => 'org-chart'],
            ['type' => 'rich', 'content' => 'Switched off words.', 'is_enabled' => false],
            ['type' => 'departments', 'settings' => ['heading' => 'Our schools']],
            ['type' => 'posts'],
        ], ['department_id' => $this->cit->id]);
        // Compared inside <main>: the head's JSON-LD repeats the Department description and its People.
        $parts = function (string $html): array {
            $start = (int) strpos($html, '<main id="main"');
            $body = substr($html, $start, (int) strpos($html, '</main>', $start) - $start);
            preg_match('#<h1[^>]*>\s*(.*?)\s*</h1>#s', $body, $h1);

            return [
                'h1' => $h1[1] ?? null,
                'h1s' => substr_count($body, '<h1'),
                'anchors' => [substr_count($body, 'id="departments"'), substr_count($body, 'id="org-chart"')],
                'priority' => substr_count($body, 'fetchpriority="high"'),
                'order' => array_map(fn (string $text): int|false => strpos($body, $text), ['Computing.', 'Three labs.', 'Dean', 'Our schools', 'CIT pictured']),
            ];
        };

        $before = $this->get('/departments/cit/labs')->assertOk()->assertDontSee('Switched off words.')->getContent();
        $this->artisan('sic:page-documents')->assertSuccessful();
        $after = $this->get('/departments/cit/labs')->assertOk()->assertDontSee('Switched off words.')->getContent();

        $this->assertSame(['banner', 'markdown', 'org-chart', 'department-cards', 'post-list'], $this->types(Page::query()->where('slug', 'labs')->firstOrFail()));
        // The parts the sections printed before Pages held one document: the Banner's h1, both anchors, one priority image.
        $this->assertSame(['College of IT', 1, [1, 1], 1], array_slice(array_values($parts($after)), 0, 4));
        // Before the conversion the sections are no longer printed: only the hidden h1 with the Page's title.
        $this->assertSame(['Labs', 1, [0, 0], 0], array_slice(array_values($parts($before)), 0, 4));
        // The parts keep their order: Banner, Rich content, Org chart, Department cards, Posts.
        $order = $parts($after)['order'];
        $this->assertNotContains(false, $order);
        $sorted = $order;
        sort($sorted);
        $this->assertSame($sorted, $order);
    }

    public function test_a_page_that_holds_a_document_is_never_touched_even_with_force(): void
    {
        $stored = Content::forStorage(self::blocks(['id' => 'p', 'type' => 'paragraph', 'props' => ['text' => 'Saved in the editor.']]), DocumentContext::Page);
        $page = $this->makePage('saved', [['type' => 'rich', 'content' => 'Old section words.']], ['content' => $stored->value, 'search_text' => $stored->searchText]);

        $this->artisan('sic:page-documents')
            ->expectsOutputToContain('0 page(s) converted')
            ->expectsOutputToContain("Page #{$page->id} “Saved” already holds a document; its enabled sections were not converted.")
            ->assertSuccessful();
        $this->artisan('sic:page-documents', ['--force' => true])->assertSuccessful();

        $this->assertSame($stored->value, $page->fresh()->content);
        $this->assertSame(self::OLD, DB::table('pages')->where('id', $page->id)->value('updated_at'));
    }

    public function test_it_does_its_work_once_and_force_converts_a_page_added_afterwards(): void
    {
        $this->artisan('sic:page-documents')->assertSuccessful();
        $later = $this->makePage('later', [['type' => 'rich', 'content' => 'Later words.']]);

        $this->artisan('sic:page-documents')->expectsOutputToContain('Page documents: already done.')->assertSuccessful();
        $this->assertNull($later->fresh()->content);

        $this->artisan('sic:page-documents', ['--force' => true])->expectsOutputToContain('1 page(s) converted')->assertSuccessful();
        $this->assertSame(['markdown'], $this->types($later));
    }

    public function test_a_page_with_no_blocks_keeps_no_document(): void
    {
        $page = $this->makePage('empty', [['type' => 'posts', 'is_enabled' => false], ['type' => 'org-chart']]);

        $this->artisan('sic:page-documents')->expectsOutputToContain('0 page(s) converted, 1 switched-off section(s) left out')->assertSuccessful();

        $this->assertNull($page->fresh()->content);
        $this->assertSame('', $page->fresh()->search_text);
    }

    public function test_a_page_whose_document_does_not_validate_is_skipped_with_a_warning(): void
    {
        $broken = $this->makePage('broken', [['type' => 'rich', 'content' => str_repeat('a', Limits::MARKDOWN + 1)]]);
        $fine = $this->makePage('fine', [['type' => 'rich', 'content' => 'Fine words.']]);

        $this->artisan('sic:page-documents')
            ->expectsOutputToContain('1 page(s) converted, 0 switched-off section(s) left out, 0 unreadable section(s) left out, 1 page(s) skipped.')
            ->expectsOutputToContain("Page #{$broken->id} “Broken” was skipped:")
            ->assertSuccessful();

        $this->assertNull($broken->fresh()->content);
        $this->assertSame(['markdown'], $this->types($fine));
    }

    public function test_an_unreadable_rich_section_is_left_out_and_counted(): void
    {
        $page = $this->makePage('unreadable', [
            ['type' => 'rich', 'content' => '{"type":"sic-blocks","version":1,"blocks":[{"id":"x","type":"nope"}]}'],
            ['type' => 'posts'],
        ]);

        $this->artisan('sic:page-documents')->expectsOutputToContain('1 unreadable section(s) left out')->assertSuccessful();

        $this->assertSame(['post-list'], $this->types($page));
    }

    public function test_it_fails_without_the_page_document_column(): void
    {
        Schema::table('pages', fn (Blueprint $table) => $table->dropColumn('content'));

        $this->artisan('sic:page-documents')->expectsOutputToContain('run `php artisan migrate` first')->assertFailed();
    }
}
