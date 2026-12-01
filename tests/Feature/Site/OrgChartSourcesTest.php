<?php

namespace Tests\Feature\Site;

use App\Content\Blocks\PageData;
use App\Content\Blocks\PageRenderer;
use App\Content\Blocks\Types\OrgChartBlock;
use App\Models\Member;
use App\Models\Page;
use App\Models\User;
use App\Site\PageReads;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tests\Unit\Content\Fakes\FakePageReader;

/** The Org chart Block's sources: the Page's own Department, a chosen Department, or a custom chart. */
class OrgChartSourcesTest extends TestCase
{
    use RefreshDatabase, SeedsSite;

    private int $citId;

    private int $cbaId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedOwner();
        $this->citId = $this->makeDepartment('College of IT', 'cit')->id;
        $this->cbaId = $this->makeDepartment('Business', 'cba')->id;
        Member::query()->create(['name' => 'Dean Cruz', 'role' => 'Dean', 'department_id' => $this->citId]);
        Member::query()->create(['name' => 'Dean Reyes', 'role' => 'Dean', 'department_id' => $this->cbaId]);
    }

    /** An `org-chart` Block as `pages.save` receives it. */
    private static function chart(string $id, array $props): array
    {
        return ['id' => $id, 'type' => OrgChartBlock::TYPE, 'props' => (object) $props];
    }

    private static function content(array ...$blocks): string
    {
        return json_encode(['type' => 'sic-blocks', 'version' => 1, 'blocks' => $blocks], JSON_THROW_ON_ERROR);
    }

    private function page(string $slug, string $content, ?int $departmentId = null): Page
    {
        return Page::query()->create(['title' => ucfirst($slug), 'slug' => $slug, 'status' => Page::PUBLISHED, 'department_id' => $departmentId, 'content' => $content]);
    }

    private static function person(string $id, string $name, ?string $parentId = null, string $role = '', string $imageUrl = ''): array
    {
        return ['id' => $id, 'name' => $name, 'role' => $role, 'imageUrl' => $imageUrl, 'parentId' => $parentId];
    }

    public function test_a_main_site_page_shows_another_departments_chart(): void
    {
        $this->page('about', self::content(self::chart('o1', ['source' => 'department', 'departmentId' => $this->cbaId, 'heading' => 'Business leaders'])));

        $this->get('/about')->assertOk()
            ->assertSee('id="org-chart"', false)
            ->assertSee('Business leaders')
            ->assertSee('Dean Reyes')
            ->assertDontSee('Dean Cruz');
    }

    public function test_a_custom_chart_prints_names_roles_and_photos_in_tree_order(): void
    {
        $this->page('board', self::content(self::chart('o1', ['source' => 'custom', 'people' => [
            self::person('a', 'Ana Chair', null, 'Chair', '/storage/members/ana.webp'),
            self::person('c', 'Cy Member', 'b', 'Member'),
            self::person('b', 'Ben Vice', 'a', 'Vice chair'),
            self::person('d', 'Dee Adviser', null, 'Adviser'),
        ]])));

        $html = $this->get('/board')->assertOk()
            ->assertSeeInOrder(['Ana Chair', 'Chair', 'Ben Vice', 'Vice chair', 'Cy Member', 'Member', 'Dee Adviser', 'Adviser'])
            ->assertSee('src="/storage/members/ana.webp"', false)
            ->assertDontSee('Dean Cruz')
            ->getContent();
        // Ben's reports nest inside Ana's list: three levels of `org-list`.
        $this->assertSame(3, substr_count($html, 'class="org-list'));
    }

    public function test_pages_save_refuses_the_pages_own_chart_on_the_main_site_and_accepts_the_others(): void
    {
        $admin = User::factory()->superadmin()->create();
        $save = fn (array $props) => $this->actingAs($admin)->postJson('/_actions/pages.save', [
            'title' => 'People', 'status' => 'published', 'departmentId' => null,
            'content' => self::content(self::chart('o1', $props)),
        ]);

        $save(['source' => 'page'])->assertStatus(400)
            ->assertJsonPath('error.fields.content', ["Org chart 1: This element can only be used on a Department's Page."]);
        $save(['source' => 'department'])->assertStatus(400)
            ->assertJsonPath('error.fields.content.0', 'Org chart 1: Choose a department.');
        $save(['source' => 'custom', 'people' => [self::person('a', ' ')]])->assertStatus(400)
            ->assertJsonPath('error.fields.content.0', 'Org chart 1: Person 1: Enter a name.');
        $this->assertSame(0, Page::query()->count());

        $save(['source' => 'department', 'departmentId' => $this->cbaId])->assertOk();
        $save(['source' => 'custom', 'people' => [self::person('a', 'Ana'), self::person('b', 'Ben', 'zz')]])->assertOk();
        $this->assertSame(2, Page::query()->count());
        $custom = json_decode((string) Page::query()->latest('id')->firstOrFail()->content, true);
        $this->assertNull($custom['blocks'][0]['props']['people'][1]['parentId']);
    }

    public function test_charts_read_each_departments_members_once(): void
    {
        $this->page('people', self::content(
            self::chart('o1', ['source' => 'department', 'departmentId' => $this->cbaId]),
            self::chart('o2', ['source' => 'department', 'departmentId' => $this->citId]),
            self::chart('o3', ['source' => 'department', 'departmentId' => $this->cbaId]),
            self::chart('o4', ['source' => 'department', 'departmentId' => $this->citId]),
        ));

        DB::enableQueryLog();
        $html = $this->get('/people')->assertOk()->getContent();
        $queries = array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $sql): bool => str_contains($sql, 'from "members"'));
        DB::disableQueryLog();

        $this->assertCount(2, $queries);
        $this->assertSame(2, substr_count($html, 'Dean Reyes'));
        $this->assertSame(2, substr_count($html, 'Dean Cruz'));
        $this->assertSame(1, substr_count($html, 'id="org-chart"'));
    }

    public function test_a_chart_of_the_pages_own_department_chosen_by_id_shares_its_read(): void
    {
        $reader = new FakePageReader(['orgChart' => [['id' => 1, 'name' => 'Dean Cruz', 'role' => 'Dean', 'imageUrl' => null, 'children' => []]]]);
        $data = new PageData(reader: $reader, title: 'People', department: ['id' => $this->citId], departments: []);
        $blocks = [
            ['id' => 'o1', 'type' => OrgChartBlock::TYPE, 'props' => ['heading' => '', 'source' => 'page', 'departmentId' => null, 'people' => []]],
            ['id' => 'o2', 'type' => OrgChartBlock::TYPE, 'props' => ['heading' => '', 'source' => 'department', 'departmentId' => $this->citId, 'people' => []]],
        ];

        $this->assertCount(2, PageRenderer::render($blocks, $data)->parts);
        $this->assertSame(1, $reader->count('orgChart'));
        $this->assertSame(0, $reader->count('departmentOrgChart'));
    }

    public function test_a_missing_department_prints_nothing_publicly_and_a_notice_in_the_editor(): void
    {
        $block = ['id' => 'o1', 'type' => OrgChartBlock::TYPE, 'props' => ['heading' => '', 'source' => 'department', 'departmentId' => 999, 'people' => []]];
        $data = fn () => new PageData(reader: new PageReads, title: 'People', department: null, departments: []);

        $this->assertSame([], PageRenderer::render([$block], $data())->parts);
        $editor = PageRenderer::render([$block], $data(), true)->parts[0]['html'];
        $this->assertStringContainsString('data-block-id="o1"', $editor);
        $this->assertStringContainsString('The chosen department no longer exists.', $editor);
    }

    public function test_only_the_pages_own_chart_feeds_the_department_json_ld(): void
    {
        $this->page('people', self::content(self::chart('o1', ['source' => 'department', 'departmentId' => $this->cbaId])), $this->citId);

        DB::enableQueryLog();
        $this->get('/departments/cit/people')->assertOk()->assertSee('Dean Reyes');
        $queries = array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $sql): bool => str_contains($sql, 'from "members"'));
        DB::disableQueryLog();

        $this->assertCount(1, $queries);
    }
}
