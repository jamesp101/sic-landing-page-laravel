<?php

namespace Tests\Feature\Admin\Pages;

use App\Http\RequestPolicyRules;
use App\Models\Member;
use App\Models\Page;
use App\Models\User;
use App\Pages\PageRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Site\SeedsSite;
use Tests\TestCase;

/** `pages.preview`: the editor's unsaved document's data Blocks as the server prints them, by Block id. */
class PagePreviewActionTest extends TestCase
{
    use RefreshDatabase, SeedsSite;

    private User $admin;

    private User $cit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedOwner();
        $this->makeDepartment('CIT', 'cit', ['id' => 10, 'description' => 'Computing.']);
        $this->makeDepartment('CBA', 'cba', ['id' => 11]);
        $this->admin = User::factory()->superadmin()->create();
        $this->cit = User::factory()->forDepartment(10)->create();
    }

    private function preview(?User $user, array $input): TestResponse
    {
        return ($user ? $this->actingAs($user) : $this)->postJson('/_actions/pages.preview', $input);
    }

    /**
     * A `content` request: the editor's document of its top-level data Blocks.
     *
     * @param  list<array<string, mixed>>  $blocks
     */
    private function document(array $blocks, array $over = []): array
    {
        return ['title' => 'About us', 'departmentId' => null, 'content' => json_encode(['type' => 'sic-blocks', 'version' => 1, 'blocks' => $blocks], JSON_THROW_ON_ERROR), ...$over];
    }

    private static function banner(string $id, array $props = []): array
    {
        return ['id' => $id, 'type' => 'banner', 'props' => ['eyebrow' => '', 'title' => '', 'lead' => '', 'departmentIntro' => false, ...$props]];
    }

    /** @return array<string, array{html: string, frame: string}> entries by Block id, in the order returned */
    private function blocks(TestResponse $response): array
    {
        $entries = [];
        foreach ($response->assertOk()->json('data.blocks') as $entry) {
            $entries[$entry['id']] = ['html' => $entry['html'], 'frame' => $entry['frame']];
        }

        return $entries;
    }

    private function page(string $slug, ?int $departmentId): Page
    {
        return Page::query()->create(['title' => ucfirst($slug), 'slug' => $slug, 'status' => Page::PUBLISHED, 'department_id' => $departmentId]);
    }

    public function test_the_result_is_the_heading_the_heading_need_and_the_blocks_only(): void
    {
        $response = $this->preview($this->admin, $this->document([self::banner('b1', ['title' => 'Welcome'])]))->assertOk();

        $this->assertSame(['heading', 'needsHeading', 'blocks'], array_keys($response->json('data')));
    }

    public function test_content_is_required_and_a_sections_list_is_no_longer_read(): void
    {
        $this->preview($this->admin, ['title' => 'About us'])
            ->assertStatus(400)->assertJsonStructure(['error' => ['fields' => ['content']]]);
        $this->preview($this->admin, ['title' => 'About us', 'content' => ''])
            ->assertStatus(400)->assertJsonStructure(['error' => ['fields' => ['content']]]);
        $this->preview($this->admin, ['title' => 'About us', 'sections' => [['key' => 'b', 'type' => 'banner', 'enabled' => true]]])
            ->assertStatus(400)->assertJsonStructure(['error' => ['fields' => ['content']]]);
        $this->preview($this->admin, ['title' => 'About us', 'content' => str_repeat('x', 400_001)])
            ->assertStatus(400)->assertJsonStructure(['error' => ['fields' => ['content']]]);
    }

    public function test_each_data_block_is_printed_by_id(): void
    {
        $response = $this->preview($this->admin, $this->document([
            ['id' => 'p1', 'type' => 'paragraph', 'props' => ['text' => 'Typed words']],
            self::banner('b1', ['title' => 'Welcome']),
            ['id' => 'd1', 'type' => 'department-cards', 'props' => ['heading' => '']],
        ]));

        $response->assertJsonPath('data.needsHeading', false)->assertJsonPath('data.heading', 'About us');
        $blocks = $this->blocks($response);
        // Plain Blocks render on the canvas in TS: only the data Blocks get an entry.
        $this->assertSame(['b1', 'd1'], array_keys($blocks));
        $this->assertSame('bleed', $blocks['b1']['frame']);
        $this->assertStringContainsString('data-block-id="b1"', $blocks['b1']['html']);
        $this->assertStringContainsString('<h1', $blocks['b1']['html']);
        $this->assertStringContainsString('Welcome', $blocks['b1']['html']);
        $this->assertStringContainsString('data-block-id="d1"', $blocks['d1']['html']);
        $this->assertStringContainsString('CIT', $blocks['d1']['html']);
        $this->assertStringNotContainsString('Typed words', $response->getContent());
    }

    public function test_without_a_claimant_the_page_needs_the_heading_and_invalid_blocks_are_skipped(): void
    {
        $response = $this->preview($this->admin, $this->document([
            ['id' => 'l1', 'type' => 'post-list', 'props' => ['heading' => '', 'limit' => 99]],
            ['id' => 'l2', 'type' => 'post-list', 'props' => ['heading' => 'Campus news', 'limit' => 3]],
        ]));

        $response->assertJsonPath('data.needsHeading', true)->assertJsonPath('data.heading', 'About us');
        $this->assertSame(['l2'], array_keys($this->blocks($response)));

        // Bad JSON is no request error: nothing to print.
        $this->preview($this->admin, ['title' => 'About us', 'content' => 'not json'])
            ->assertOk()->assertJsonPath('data.blocks', [])->assertJsonPath('data.needsHeading', true);
    }

    public function test_a_post_list_prints_its_heading_and_one_high_priority_image(): void
    {
        $this->makePost('unpictured', ['title' => 'Unpictured', 'created_at' => $this->day(2)]);
        $this->makePost('pictured', ['title' => 'Pictured', 'highlight_image_path' => 'posts/p.webp', 'created_at' => $this->day(1)]);

        $html = $this->blocks($this->preview($this->admin, $this->document([['id' => 'l1', 'type' => 'post-list', 'props' => ['heading' => '', 'limit' => 6]]])))['l1']['html'];
        $this->assertStringContainsString('Latest from San Isidro', $html);
        $this->assertSame(1, substr_count($html, 'fetchpriority="high"'));
        $this->assertStringContainsString('posts/p.webp', $html);
    }

    public function test_a_page_holding_a_role_is_headed_with_the_role_title(): void
    {
        $landing = $this->page('landing', 10);
        PageRoles::assignLanding(10, $landing->id);

        $response = $this->preview($this->admin, $this->document([self::banner('b1')], ['id' => $landing->id, 'departmentId' => 10]));

        $response->assertJsonPath('data.heading', 'CIT');
        // An empty Banner title prints the page heading.
        $this->assertStringContainsString('CIT', $this->blocks($response)['b1']['html']);
        // Moved to another scope, the Page would give up its role: the typed title heads it.
        $this->preview($this->admin, $this->document([self::banner('b1')], ['id' => $landing->id, 'departmentId' => 11]))
            ->assertOk()->assertJsonPath('data.heading', 'About us');
    }

    public function test_the_data_of_the_scope_is_previewed(): void
    {
        Member::query()->create(['name' => 'Dean Cruz', 'role' => 'Dean', 'department_id' => 10]);
        $chart = ['id' => 'o1', 'type' => 'org-chart', 'props' => ['heading' => '']];

        $this->assertStringContainsString('Dean Cruz', $this->blocks($this->preview($this->admin, $this->document([$chart], ['departmentId' => 10])))['o1']['html']);
        // On the Main site the Org chart has no People: its placeholder, never another Department's chart.
        $this->assertStringNotContainsString('Dean Cruz', $this->blocks($this->preview($this->admin, $this->document([$chart])))['o1']['html']);
    }

    public function test_access_is_decided_as_save_decides_it(): void
    {
        $intro = [self::banner('b1', ['departmentIntro' => true])];
        $this->preview(null, $this->document($intro))->assertStatus(401)->assertJsonPath('error.code', 'UNAUTHORIZED');

        $cba = $this->page('cba-page', 11);
        $this->preview($this->cit, $this->document($intro, ['id' => $cba->id, 'departmentId' => 11]))->assertStatus(403);

        // A Department user always previews their own Department, whatever `departmentId` says.
        $html = $this->blocks($this->preview($this->cit, $this->document($intro, ['departmentId' => 11])))['b1']['html'];
        $this->assertStringContainsString('CIT', $html);
        $this->assertStringContainsString('Computing.', $html);
        $this->assertStringNotContainsString('CBA', $html);

        $this->preview($this->admin, $this->document($intro, ['departmentId' => 999]))
            ->assertStatus(400)->assertJsonPath('error.code', 'BAD_REQUEST');
    }

    public function test_the_preview_is_never_cached_and_stores_nothing(): void
    {
        // A signed-in visitor already holds the staff hint (set by the admin page that opened the editor).
        $response = $this->withCredentials()->withUnencryptedCookie(RequestPolicyRules::STAFF_HINT_COOKIE, '1')
            ->preview($this->admin, $this->document([self::banner('b1')]))->assertOk();

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $cookies = array_map(fn ($cookie) => $cookie->getName(), $response->baseResponse->headers->getCookies());
        // Only the cookies every signed-in request refreshes: no hint, no preview state.
        $this->assertEqualsCanonicalizing(['XSRF-TOKEN', config('session.cookie')], $cookies);
        $this->assertSame(0, Page::query()->count());
    }
}
