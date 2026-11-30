<?php

namespace Tests\Feature\Site;

use App\Content\Blocks\PageData;
use App\Content\Blocks\PageRenderer;
use App\Content\Blocks\PriorityOffer;
use App\Content\Blocks\Types\PostListBlock;
use App\Content\RenderedPage;
use App\Models\DownloadDirectory;
use App\Site\PageReads;
use App\Site\Posts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tests\Unit\Content\Fakes\FakePageReader;

/** The Post list and Download list Blocks' data path: the section partials fed through `PageData` and `PageReads`. */
class ListBlocksTest extends TestCase
{
    use RefreshDatabase, SeedsSite;

    private int $citId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedOwner();
        $this->citId = $this->makeDepartment('College of IT', 'cit', ['description' => 'Computing.'])->id;
    }

    /** A validated `post-list` Block (`limit` 3–12). */
    private static function postList(string $id, int $limit = 6, string $heading = ''): array
    {
        return ['id' => $id, 'type' => 'post-list', 'props' => ['heading' => $heading, 'limit' => $limit]];
    }

    /** A validated `download-list` Block (`limit` 3–24). */
    private static function downloadList(string $id, int $limit = 6, string $heading = '', ?int $directoryId = null): array
    {
        return ['id' => $id, 'type' => 'download-list', 'props' => ['heading' => $heading, 'limit' => $limit, 'directoryId' => $directoryId]];
    }

    private static function directory(string $name, ?int $departmentId): int
    {
        return DownloadDirectory::query()->create(['name' => $name, 'department_id' => $departmentId])->id;
    }

    private function cit(): array
    {
        return ['id' => $this->citId, 'name' => 'College of IT', 'slug' => 'cit', 'description' => 'Computing.'];
    }

    private static function data(?array $department = null, ?FakePageReader $reader = null): PageData
    {
        return new PageData(reader: $reader ?? new PageReads, title: 'News', department: $department, departments: []);
    }

    /** @param  list<array<string, mixed>>  $blocks */
    private static function render(array $blocks, ?array $department = null, bool $editor = false): RenderedPage
    {
        return PageRenderer::render($blocks, self::data($department), $editor);
    }

    private static function html(RenderedPage $page): string
    {
        return implode('', array_column($page->parts, 'html'));
    }

    /** @return list<string> The logged queries that read `$table`. */
    private function queriesOn(string $table): array
    {
        return array_values(array_filter(
            array_column(DB::getQueryLog(), 'query'),
            fn (string $sql): bool => str_contains($sql, 'from "'.$table.'"'),
        ));
    }

    public function test_a_main_site_post_list_shows_the_newest_posts_cut_to_its_limit(): void
    {
        for ($n = 1; $n <= 4; $n++) {
            $this->makePost("news-{$n}", ['created_at' => $this->day($n)]);
        }

        $page = self::render([self::postList('pl', 3)]);

        $this->assertSame(['bleed'], array_column($page->parts, 'frame'));
        $html = $page->parts[0]['html'];
        $this->assertStringStartsWith('<section', $html);
        $this->assertStringContainsString('id="section-pl-heading"', $html);
        $this->assertStringContainsString(PostListBlock::HEADING_MAIN, $html);
        $this->assertStringContainsString('View all posts', $html);
        foreach (['news-4', 'news-3', 'news-2'] as $slug) {
            $this->assertStringContainsString('/posts/'.$slug, $html);
        }
        $this->assertStringNotContainsString('/posts/news-1', $html);
    }

    public function test_post_lists_share_one_read_at_the_widest_limit_and_one_count(): void
    {
        for ($n = 1; $n <= 7; $n++) {
            $this->makePost("cit-{$n}", ['department_id' => $this->citId, 'created_at' => $this->day($n)]);
        }

        DB::enableQueryLog();
        $page = self::render([self::postList('a', 3), self::postList('b', 9)], $this->cit());
        $postQueries = $this->queriesOn('posts');
        DB::disableQueryLog();

        $this->assertCount(2, $postQueries);
        $this->assertCount(1, array_filter($postQueries, fn (string $sql): bool => str_contains($sql, 'count(*)')));
        $this->assertCount(2, $page->parts);
        $this->assertStringNotContainsString('/posts/cit-4', $page->parts[0]['html']);
        $this->assertStringContainsString('/posts/cit-5', $page->parts[0]['html']);
        $this->assertStringContainsString('/posts/cit-1', $page->parts[1]['html']);
        foreach ($page->parts as $part) {
            $this->assertStringContainsString('View all 7 from this department', $part['html']);
            $this->assertStringContainsString('Announcements &amp; events', $part['html']);
        }
        $this->assertSame(
            array_column(Posts::newest(3, $this->citId), 'slug'),
            array_slice(array_column(Posts::newest(9, $this->citId), 'slug'), 0, 3),
        );
    }

    public function test_a_main_site_list_without_posts_shows_the_empty_state(): void
    {
        $page = self::render([self::postList('pl')]);

        $this->assertCount(1, $page->parts);
        $this->assertStringContainsString('No posts yet.', $page->parts[0]['html']);
    }

    public function test_an_empty_department_list_renders_nothing_and_reads_no_count(): void
    {
        $this->makePost('main-news');

        DB::enableQueryLog();
        $page = self::render([self::postList('pl'), self::downloadList('dl')], $this->cit());
        $postQueries = $this->queriesOn('posts');
        DB::disableQueryLog();

        $this->assertSame([], $page->parts);
        $this->assertCount(0, array_filter($postQueries, fn (string $sql): bool => str_contains($sql, 'count(*)')));
    }

    public function test_a_stored_heading_is_trimmed_and_replaces_the_usual_one(): void
    {
        $this->makePost('news-one');
        $this->makeDownload('Handbook', 'Forms', null);

        $html = self::html(self::render([self::postList('pl', 3, '  Campus news '), self::downloadList('dl', 3, 'Forms & files')]));

        $this->assertStringContainsString('Campus news', $html);
        $this->assertStringNotContainsString(PostListBlock::HEADING_MAIN, $html);
        $this->assertStringContainsString('Forms &amp; files', $html);
        $this->assertStringNotContainsString('>Downloads<', preg_replace('/\s+/', '', $html));
    }

    public function test_download_lists_share_one_read_and_link_to_the_scope(): void
    {
        for ($n = 1; $n <= 7; $n++) {
            $this->makeDownload("Form {$n}", 'Forms', $this->citId);
        }

        DB::enableQueryLog();
        $page = self::render([self::downloadList('a', 3), self::downloadList('b', 6)], $this->cit());
        $downloadQueries = $this->queriesOn('downloads');
        DB::disableQueryLog();

        $this->assertCount(1, $downloadQueries);
        $this->assertSame(['bleed', 'bleed'], array_column($page->parts, 'frame'));
        $this->assertSame(3, substr_count($page->parts[0]['html'], '<li class="flex flex-col'));
        $this->assertSame(6, substr_count($page->parts[1]['html'], '<li class="flex flex-col'));
        $this->assertStringContainsString('>Downloads<', preg_replace('/\s+/', '', $page->parts[0]['html']));
        $this->assertStringContainsString('href="/downloads?department_id='.$this->citId.'"', $page->parts[0]['html']);

        $this->makeDownload('Calendar', 'Forms', null);
        $this->assertStringContainsString('href="/downloads"', self::html(self::render([self::downloadList('c')])));
    }

    public function test_a_download_list_shows_only_its_directory_and_links_to_it(): void
    {
        $forms = self::directory('Forms', $this->citId);
        self::directory('Syllabi', $this->citId);
        for ($n = 1; $n <= 4; $n++) {
            $this->makeDownload("Form {$n}", 'Forms', $this->citId);
        }
        $this->makeDownload('Syllabus', 'Syllabi', $this->citId);
        $this->makeDownload('Main form', 'Forms', null);

        $html = self::render([self::downloadList('dl', 3, '', $forms)], $this->cit())->parts[0]['html'];

        $this->assertSame(3, substr_count($html, '<li class="flex flex-col'));
        $this->assertStringNotContainsString('Syllabus', $html);
        $this->assertStringNotContainsString('Main form', $html);
        $this->assertStringContainsString('href="/downloads?department_id='.$this->citId.'&amp;directory=Forms"', $html);
    }

    public function test_a_directory_of_another_scope_shows_every_directory_of_the_page_scope(): void
    {
        $mainForms = self::directory('Forms', null);
        $otherForms = self::directory('Forms', $this->makeDepartment('Business', 'cba')->id);
        $citForms = self::directory('Forms', $this->citId);
        $this->makeDownload('CIT form', 'Forms', $this->citId);
        $this->makeDownload('CIT syllabus', 'Syllabi', $this->citId);

        foreach ([$mainForms, $otherForms, 999999] as $directoryId) {
            $html = self::render([self::downloadList('dl', 6, '', $directoryId)], $this->cit())->parts[0]['html'];

            $this->assertStringContainsString('CIT form', $html);
            $this->assertStringContainsString('CIT syllabus', $html);
            $this->assertStringContainsString('href="/downloads?department_id='.$this->citId.'"', $html);
        }

        // On the Main site a Department's directory is foreign too; its own (department_id null) narrows the list.
        $this->makeDownload('Main calendar', 'Calendars', null);
        $this->assertStringContainsString('Main calendar', self::html(self::render([self::downloadList('dl', 6, '', $citForms)])));
        $main = self::html(self::render([self::downloadList('dl', 6, '', $mainForms)]));
        $this->assertStringNotContainsString('Main calendar', $main);
        $this->assertStringContainsString('href="/downloads?directory=Forms"', $main);
    }

    public function test_download_lists_share_one_read_per_directory_and_one_directories_read(): void
    {
        $forms = self::directory('Forms', $this->citId);
        for ($n = 1; $n <= 7; $n++) {
            $this->makeDownload("Form {$n}", 'Forms', $this->citId);
            $this->makeDownload("Guide {$n}", 'Guides', $this->citId);
        }

        DB::enableQueryLog();
        $page = self::render([self::downloadList('a', 3, '', $forms), self::downloadList('b', 3), self::downloadList('c', 5, '', $forms)], $this->cit());
        $downloadQueries = $this->queriesOn('downloads');
        $directoryQueries = $this->queriesOn('download_directories');
        DB::disableQueryLog();

        $this->assertCount(2, $downloadQueries);
        $this->assertCount(1, $directoryQueries);
        $this->assertSame([3, 3, 5], array_map(fn (array $part): int => substr_count($part['html'], '<li class="flex flex-col'), $page->parts));
        $this->assertStringNotContainsString('Guide', $page->parts[0]['html'].$page->parts[2]['html']);

        $reader = new FakePageReader(['downloadDirectories' => [$forms => 'Forms']]);
        PageRenderer::render([self::downloadList('a', 3, '', $forms), self::downloadList('b', 4), self::downloadList('c', 9, '', $forms), self::downloadList('d', 3, '', 999)], self::data($this->cit(), $reader));
        $downloads = array_column(array_values(array_filter($reader->calls, fn (array $call): bool => $call['method'] === 'downloads')), 'args');
        $this->assertSame([[9, $this->citId, 'Forms'], [4, $this->citId, null]], $downloads);
        $this->assertSame(1, $reader->count('downloadDirectories'));
    }

    public function test_a_download_list_without_files_renders_nothing(): void
    {
        $this->assertSame([], self::render([self::downloadList('dl')])->parts);
    }

    public function test_the_first_pictured_card_takes_the_priority_slot(): void
    {
        $this->makePost('unpictured', ['created_at' => $this->day(2)]);
        $this->makePost('pictured', ['highlight_image_path' => 'posts/pictured.webp', 'created_at' => $this->day(1)]);

        $html = self::html(self::render([self::postList('a', 3), self::postList('b', 3)]));

        // Only the first list's pictured card (index 1) loads eagerly.
        $this->assertSame(1, substr_count($html, 'fetchpriority="high"'));
        $this->assertSame(1, substr_count($html, 'loading="eager"'));

        $block = self::postList('a', 3);
        $data = self::data()->withTopLevel([$block]);
        $offer = (new PostListBlock)->priorityOffer($block, $data, false);
        $this->assertInstanceOf(PriorityOffer::class, $offer);
        $this->assertSame([2, 1], [$offer->tier, $offer->index]);
    }

    public function test_a_list_without_pictured_posts_makes_no_offer(): void
    {
        $this->makePost('unpictured');
        $block = self::postList('a', 3);

        $this->assertNull((new PostListBlock)->priorityOffer($block, self::data()->withTopLevel([$block]), false));
        $this->assertStringNotContainsString('fetchpriority="high"', self::html(self::render([$block])));
    }

    public function test_public_lists_note_their_item_lists_in_document_order(): void
    {
        $this->makePost('news-one', ['title' => 'News one']);
        $this->makeDownload('Calendar', 'Forms', null);

        $page = self::render([self::downloadList('dl', 3, 'Forms'), self::postList('pl', 3)]);

        $lists = $page->notes['itemLists'];
        $this->assertSame(['downloads', 'posts'], array_column($lists, 'kind'));
        $this->assertSame(['Forms', PostListBlock::HEADING_MAIN], array_column($lists, 'heading'));
        $this->assertSame(['Calendar'], array_column($lists[0]['items'], 'fileName'));
        $this->assertSame(['News one'], array_column($lists[1]['items'], 'title'));
    }

    public function test_empty_lists_and_editor_renders_note_nothing(): void
    {
        // The Main site Post list prints its empty state, but lists nothing.
        $this->assertSame([], self::render([self::postList('pl'), self::downloadList('dl')])->notes);

        $this->makePost('news-one');
        $this->assertSame([], self::render([self::postList('pl')], null, true)->notes);
    }

    public function test_the_editor_wraps_the_list_in_the_block_hooks(): void
    {
        $this->makePost('news-one');

        $html = self::render([self::postList('pl', 3)], null, true)->parts[0]['html'];

        $this->assertMatchesRegularExpression('#^<div data-block-id="pl" data-block-type="post-list" data-block-label="Post list"><section\b#', $html);
    }

    public function test_an_empty_list_on_the_canvas_shows_the_placeholder(): void
    {
        $page = self::render([self::postList('pl', 3, 'CIT news'), self::downloadList('dl')], $this->cit(), true);

        $this->assertSame(['bleed', 'bleed'], array_column($page->parts, 'frame'));
        $this->assertStringContainsString('data-block-id="pl"', $page->parts[0]['html']);
        $this->assertStringContainsString('Post list · 3 newest', $page->parts[0]['html']);
        $this->assertStringContainsString('CIT news', $page->parts[0]['html']);
        $this->assertStringContainsString('Download list · 6 newest', $page->parts[1]['html']);
    }

    public function test_the_blocks_read_only_through_the_page_reader(): void
    {
        $posts = array_map(fn (int $n): array => ['slug' => "p{$n}", 'title' => "P{$n}", 'imageUrl' => null], range(1, 9));
        $reader = new FakePageReader(['posts' => $posts, 'postCount' => 12]);
        $blocks = [self::postList('a', 3), self::postList('b', 9), self::downloadList('c')];

        PageRenderer::render($blocks, self::data($this->cit(), $reader));

        $this->assertSame(1, $reader->count('posts'));
        $this->assertSame(1, $reader->count('postCount'));
        $this->assertSame(1, $reader->count('downloads'));
        $calls = array_values(array_filter($reader->calls, fn (array $call): bool => $call['method'] !== 'partial'));
        $this->assertSame(['method' => 'posts', 'args' => [9, $this->citId]], $calls[0]);
        $this->assertContains(['method' => 'downloadsHref', 'args' => [$this->citId, null]], $calls);
        $this->assertSame(0, $reader->count('downloadDirectories'));
        $sections = array_column(array_filter($reader->calls, fn (array $call): bool => $call['method'] === 'partial'), 'args');
        $this->assertSame(['posts', 'posts', 'downloads'], array_column($sections, 0));
        $this->assertSame([3, 9], [count($sections[0][1]['posts']), count($sections[1][1]['posts'])]);
        $this->assertSame([12, 12], [$sections[0][1]['postCount'], $sections[1][1]['postCount']]);
        $this->assertSame(['id' => $this->citId, 'name' => 'College of IT'], $sections[0][1]['department']);
    }
}
