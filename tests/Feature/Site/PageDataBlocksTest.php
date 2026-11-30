<?php

namespace Tests\Feature\Site;

use App\Content\Blocks\PageData;
use App\Content\Blocks\PageRenderer;
use App\Content\Blocks\Types\DepartmentCardsBlock;
use App\Content\Blocks\Types\OrgChartBlock;
use App\Content\RenderedPage;
use App\Models\Member;
use App\Models\Page;
use App\Pages\PageRoles;
use App\Site\DepartmentPages;
use App\Site\PageReads;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tests\Unit\Content\Fakes\FakePageReader;

/** The Org chart and Department cards Blocks' data path: the section partials fed through `PageData` and `PageReads`. */
class PageDataBlocksTest extends TestCase
{
    use RefreshDatabase, SeedsSite;

    private const STYLE = '#<style nonce="[^"]*">\s*\.org-list#';

    private int $citId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedOwner();
        $this->citId = $this->makeDepartment('College of IT', 'cit', ['description' => 'Computing.'])->id;
        $this->makeDepartment('Business', 'cba');
    }

    /** A validated `org-chart` Block. */
    private static function orgChart(string $id, string $heading = ''): array
    {
        return ['id' => $id, 'type' => OrgChartBlock::TYPE, 'props' => ['heading' => $heading]];
    }

    /**
     * A validated `department-cards` Block.
     *
     * @param  ?list<int>  $departmentIds
     */
    private static function departmentCards(string $id, string $heading = '', ?array $departmentIds = null): array
    {
        return ['id' => $id, 'type' => DepartmentCardsBlock::TYPE, 'props' => ['heading' => $heading, 'departmentIds' => $departmentIds]];
    }

    /** A Page document holding these Blocks, as stored in `pages.content`. */
    private static function content(array ...$blocks): string
    {
        return json_encode(['type' => 'sic-blocks', 'version' => 1, 'blocks' => $blocks], JSON_THROW_ON_ERROR);
    }

    private function cit(): array
    {
        return ['id' => $this->citId, 'name' => 'College of IT', 'slug' => 'cit', 'description' => 'Computing.'];
    }

    /** @param  list<array<string, mixed>>  $blocks */
    private static function render(array $blocks, ?array $department, array $departments = [], bool $editor = false, ?FakePageReader $reader = null): RenderedPage
    {
        $data = new PageData(reader: $reader ?? new PageReads, title: 'People', department: $department, departments: $departments);

        return PageRenderer::render($blocks, $data, $editor);
    }

    private function dean(): void
    {
        Member::query()->create(['name' => 'Dean Cruz', 'role' => 'Dean', 'department_id' => $this->citId]);
    }

    private function page(string $slug, string $content, ?int $departmentId = null): Page
    {
        return Page::query()->create(['title' => ucfirst($slug), 'slug' => $slug, 'status' => Page::PUBLISHED, 'department_id' => $departmentId, 'content' => $content]);
    }

    /** @return list<string> The logged queries that read `$table`. */
    private function queriesOn(string $table): array
    {
        return array_values(array_filter(
            array_column(DB::getQueryLog(), 'query'),
            fn (string $sql): bool => str_contains($sql, 'from "'.$table.'"'),
        ));
    }

    public function test_two_org_charts_print_one_anchor_and_one_style_from_one_members_read(): void
    {
        $this->dean();
        $this->page('people', self::content(self::orgChart('o1'), self::orgChart('o2')), $this->citId);

        DB::enableQueryLog();
        $html = $this->get('/departments/cit/people')->assertOk()->getContent();
        $memberQueries = $this->queriesOn('members');
        DB::disableQueryLog();

        $this->assertCount(1, $memberQueries);
        $this->assertSame(2, substr_count($html, 'Dean Cruz'));
        $this->assertSame(1, preg_match_all(self::STYLE, $html));
        $this->assertSame(1, substr_count($html, 'id="org-chart"'));
    }

    public function test_only_the_first_org_chart_carries_the_anchor_and_the_style(): void
    {
        $this->dean();

        $page = self::render([self::orgChart('o1', '  '), self::orgChart('o2', 'Our people')], $this->cit());

        $this->assertSame(['bleed', 'bleed'], array_column($page->parts, 'frame'));
        [$first, $second] = array_column($page->parts, 'html');
        $this->assertStringStartsWith('<section', $first);
        $this->assertStringContainsString('id="org-chart"', $first);
        $this->assertSame(1, preg_match_all(self::STYLE, $first));
        $this->assertStringContainsString('id="section-o1-heading"', $first);
        $this->assertStringContainsString(e(OrgChartBlock::HEADING), $first);
        $this->assertStringNotContainsString('id="org-chart"', $second);
        $this->assertSame(0, preg_match_all(self::STYLE, $second));
        $this->assertStringContainsString('id="section-o2-heading"', $second);
        $this->assertStringContainsString('Our people', $second);
        $this->assertStringNotContainsString(e(OrgChartBlock::HEADING), $second);
    }

    public function test_an_org_chart_without_people_prints_nothing(): void
    {
        $page = self::render([self::orgChart('o1')], $this->cit());

        $this->assertSame([], $page->parts);

        // The canvas still gets something to select.
        $editor = self::render([self::orgChart('o1')], $this->cit(), editor: true);
        $this->assertStringContainsString('data-block-id="o1"', $editor->parts[0]['html']);
        $this->assertStringContainsString(e(OrgChartBlock::HEADING), $editor->parts[0]['html']);
    }

    public function test_an_org_chart_on_a_main_site_page_prints_nothing_and_reads_nothing(): void
    {
        $this->dean();
        $reader = new FakePageReader(['orgChart' => [['id' => 1, 'name' => 'Dean Cruz', 'role' => 'Dean', 'imageUrl' => null, 'children' => []]]]);

        $this->assertSame([], self::render([self::orgChart('o1')], null, reader: $reader)->parts);
        $this->assertSame(0, $reader->count('orgChart'));

        $this->page('about', self::content(
            ['id' => 'p1', 'type' => 'paragraph', 'props' => ['text' => 'About us.']],
            self::orgChart('o1'),
        ));
        $this->get('/about')->assertOk()->assertSee('About us.')->assertDontSee('Dean Cruz')->assertDontSee('org-list');
    }

    public function test_the_editor_wraps_an_org_chart_in_the_block_hooks(): void
    {
        $this->dean();

        $html = self::render([self::orgChart('o1')], $this->cit(), editor: true)->parts[0]['html'];

        $this->assertMatchesRegularExpression('#^<div data-block-id="o1" data-block-type="org-chart" data-block-label="Org chart"><section\b#', $html);
        $this->assertStringContainsString('Dean Cruz', $html);
    }

    public function test_department_cards_print_every_department_and_only_the_first_anchor(): void
    {
        $page = self::render([self::departmentCards('d1'), self::departmentCards('d2', 'Our schools')], null, DepartmentPages::summaries());

        [$first, $second] = array_column($page->parts, 'html');
        foreach ([$first, $second] as $html) {
            $this->assertStringContainsString('College of IT', $html);
            $this->assertStringContainsString('Business', $html);
        }
        $this->assertStringContainsString('id="departments"', $first);
        $this->assertStringContainsString(DepartmentCardsBlock::HEADING, $first);
        $this->assertStringContainsString('id="section-d1-heading"', $first);
        $this->assertStringNotContainsString('id="departments"', $second);
        $this->assertStringContainsString('Our schools', $second);
    }

    public function test_department_cards_print_only_the_heading_and_the_cards(): void
    {
        $html = self::render([self::departmentCards('d1')], null, DepartmentPages::summaries())->parts[0]['html'];

        $this->assertStringNotContainsString('Academic programs', $html);
        $this->assertStringNotContainsString('Explore the academic departments', $html);
        $this->assertSame(1, substr_count($html, '<h2'));
        $this->assertStringContainsString('College of IT', $html);
    }

    public function test_chosen_department_cards_follow_the_site_order_and_ignore_unknown_ids(): void
    {
        $artsId = $this->makeDepartment('Arts', 'arts')->id;

        $html = self::render([self::departmentCards('d1', '', [$this->citId, 9999, $artsId])], null, DepartmentPages::summaries())->parts[0]['html'];

        $this->assertStringNotContainsString('Business', $html);
        $this->assertNotFalse(strpos($html, 'College of IT'));
        $this->assertLessThan(strpos($html, 'College of IT'), strpos($html, 'Arts'));
        $this->assertStringNotContainsString('Departments will appear here soon.', $html);
    }

    public function test_department_cards_with_no_chosen_department_show_the_empty_state(): void
    {
        foreach ([[], [9999]] as $ids) {
            $html = self::render([self::departmentCards('d1', '', $ids)], null, DepartmentPages::summaries())->parts[0]['html'];

            $this->assertStringContainsString('Departments will appear here soon.', $html);
            $this->assertStringNotContainsString('College of IT', $html);
            $this->assertStringContainsString('id="departments"', $html);
        }
    }

    public function test_stored_department_ids_are_normalised_and_the_public_page_shows_only_them(): void
    {
        $content = self::content(['id' => 'd1', 'type' => DepartmentCardsBlock::TYPE, 'props' => ['departmentIds' => [$this->citId, $this->citId, 0, -4, 9999]]]);
        $this->page('schools', $content);

        $html = $this->get('/schools')->assertOk()->getContent();

        $this->assertSame(1, preg_match('#<section\s+id="departments".*?</section>#s', $html, $match));
        $this->assertStringContainsString('College of IT', $match[0]);
        $this->assertStringNotContainsString('Business', $match[0]);
    }

    public function test_department_cards_without_departments_show_the_empty_state(): void
    {
        $html = self::render([self::departmentCards('d1')], null)->parts[0]['html'];

        $this->assertStringContainsString('Departments will appear here soon.', $html);
    }

    public function test_a_landing_document_gives_its_org_chart_members_to_the_json_ld_without_a_second_read(): void
    {
        $this->dean();
        $landing = $this->page('home', self::content(self::orgChart('o1')), $this->citId);
        PageRoles::assignLanding($this->citId, $landing->id);

        DB::enableQueryLog();
        $html = $this->get('/departments/cit')->assertOk()->assertSee('id="org-chart"', false)->getContent();
        $memberQueries = $this->queriesOn('members');
        DB::disableQueryLog();

        $this->assertCount(1, $memberQueries);
        $this->assertSame(['Dean Cruz'], array_column(self::departmentLd($html)['employee'], 'name'));
    }

    public function test_a_landing_document_without_an_org_chart_still_gets_its_members(): void
    {
        $this->dean();
        $landing = $this->page('home', self::content(['id' => 'p1', 'type' => 'paragraph', 'props' => ['text' => 'Welcome.']]), $this->citId);
        PageRoles::assignLanding($this->citId, $landing->id);

        $html = $this->get('/departments/cit')->assertOk()->assertSee('Welcome.')->assertDontSee('id="org-chart"', false)->getContent();

        $this->assertSame(['Dean Cruz'], array_column(self::departmentLd($html)['employee'], 'name'));
    }

    /** The Department's JSON-LD object of a Department page. */
    private static function departmentLd(string $html): array
    {
        preg_match_all('#<script type="application/ld\+json" nonce="[^"]*">(.*?)</script>#s', $html, $matches);
        foreach ($matches[1] as $json) {
            $item = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            if (str_ends_with($item['@id'] ?? '', '#department')) {
                return $item;
            }
        }
        self::fail('No Department JSON-LD.');
    }
}
