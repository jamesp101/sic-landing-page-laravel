<?php

namespace Tests\Feature\Admin\Pages;

use App\Http\RequestPolicyRules;
use App\Models\Member;
use App\Models\Page;
use App\Models\User;
use App\Pages\PageRoles;
use App\Pages\SectionTypes;
use App\Site\PageSections;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Site\SeedsSite;
use Tests\TestCase;

/** `pages.preview`: the editor's unsaved sections as the public page prints them, by key. */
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

    /** @param  array<int|string, array<string, mixed>>  $sections */
    private function form(array $sections, array $over = []): array
    {
        return ['title' => 'About us', 'departmentId' => null, 'sections' => $sections, ...$over];
    }

    private function section(string $key, string $type, array $settings = [], bool $enabled = true): array
    {
        return ['key' => $key, 'type' => $type, 'enabled' => $enabled, 'settings' => $settings];
    }

    /** @return array<string, string> html by key, in the order returned */
    private function html(TestResponse $response): array
    {
        return array_column($response->assertOk()->json('data.sections'), 'html', 'key');
    }

    private function page(string $slug, ?int $departmentId): Page
    {
        return Page::query()->create(['title' => ucfirst($slug), 'slug' => $slug, 'status' => Page::PUBLISHED, 'department_id' => $departmentId]);
    }

    public function test_the_first_banner_prints_the_h1_and_moving_one_first_moves_it(): void
    {
        $a = $this->section('a', SectionTypes::BANNER, ['title' => 'First']);
        $b = $this->section('b', SectionTypes::BANNER, ['title' => 'Second']);

        $html = $this->html($this->preview($this->admin, $this->form([$a, $b])));
        $this->assertSame(['a', 'b'], array_keys($html));
        $this->assertStringContainsString('<h1', $html['a']);
        $this->assertStringContainsString('<h2', $html['b']);
        $this->assertStringNotContainsString('<h1', $html['b']);

        $swapped = $this->html($this->preview($this->admin, $this->form([$b, $a])));
        $this->assertSame(['b', 'a'], array_keys($swapped));
        $this->assertStringContainsString('<h1', $swapped['b']);
        $this->assertStringNotContainsString('<h1', $swapped['a']);
    }

    public function test_the_display_order_is_the_order_of_the_indexes_whatever_order_the_list_arrives_in(): void
    {
        $keyed = [1 => $this->section('b', SectionTypes::BANNER, ['title' => 'Second']), 0 => $this->section('a', SectionTypes::BANNER, ['title' => 'First'])];

        $html = $this->html($this->preview($this->admin, $this->form($keyed)));
        $this->assertSame(['a', 'b'], array_keys($html));
        $this->assertStringContainsString('<h1', $html['a']);
    }

    public function test_a_carousel_with_slides_prints_the_hidden_h1_unless_a_banner_follows(): void
    {
        $this->makeSlide('carousels/main.webp', ['order' => 1]);

        $response = $this->preview($this->admin, $this->form([$this->section('c', SectionTypes::CAROUSEL)]));
        $this->assertStringContainsString('<h1', $this->html($response)['c']);
        $this->assertStringContainsString('About us', $this->html($response)['c']);
        $response->assertJsonPath('data.needsHeading', false);

        $html = $this->html($this->preview($this->admin, $this->form([
            $this->section('c', SectionTypes::CAROUSEL),
            $this->section('b', SectionTypes::BANNER),
        ])));
        $this->assertStringNotContainsString('<h1', $html['c']);
        $this->assertStringContainsString('<h1', $html['b']);
    }

    public function test_a_disabled_section_gets_no_entry_and_the_next_banner_gets_the_h1(): void
    {
        $html = $this->html($this->preview($this->admin, $this->form([
            $this->section('off', SectionTypes::BANNER, ['title' => 'Hidden'], false),
            $this->section('on', SectionTypes::BANNER, ['title' => 'Shown']),
        ])));

        $this->assertSame(['on'], array_keys($html));
        $this->assertStringContainsString('<h1', $html['on']);
    }

    public function test_rich_sections_get_no_entry_and_a_page_of_only_rich_needs_the_hidden_heading(): void
    {
        $this->preview($this->admin, $this->form([['key' => 'r', 'type' => SectionTypes::RICH, 'enabled' => true]]))
            ->assertOk()
            ->assertJsonPath('data.sections', [])
            ->assertJsonPath('data.needsHeading', true)
            ->assertJsonPath('data.heading', 'About us');
    }

    public function test_a_page_holding_a_role_is_headed_with_the_role_title(): void
    {
        $home = $this->page('home', null);
        PageRoles::assignHome($home->id);
        $landing = $this->page('landing', 10);
        PageRoles::assignLanding(10, $landing->id);
        $plain = $this->page('plain', 10);
        $rich = [['key' => 'r', 'type' => SectionTypes::RICH, 'enabled' => true]];

        $this->preview($this->admin, $this->form($rich, ['id' => $home->id]))
            ->assertOk()->assertJsonPath('data.heading', PageSections::defaultTitle(null));
        $this->preview($this->admin, $this->form($rich, ['id' => $landing->id, 'departmentId' => 10]))
            ->assertOk()->assertJsonPath('data.heading', 'CIT');
        $this->preview($this->admin, $this->form($rich, ['id' => $plain->id, 'departmentId' => 10]))
            ->assertOk()->assertJsonPath('data.heading', 'About us');
        // Moved to another scope, the Page loses its role on save: the preview already shows the typed title.
        $this->preview($this->admin, $this->form($rich, ['id' => $landing->id, 'departmentId' => 11]))
            ->assertOk()->assertJsonPath('data.heading', 'About us');
    }

    public function test_only_the_first_section_of_its_type_carries_the_anchor_and_the_org_chart_its_style(): void
    {
        $html = $this->html($this->preview($this->admin, $this->form([
            $this->section('d1', SectionTypes::DEPARTMENTS),
            $this->section('d2', SectionTypes::DEPARTMENTS),
        ])));
        $this->assertStringContainsString('id="departments"', $html['d1']);
        $this->assertStringNotContainsString('id="departments"', $html['d2']);

        Member::query()->create(['name' => 'Dean Cruz', 'role' => 'Dean', 'department_id' => 10]);
        $html = $this->html($this->preview($this->admin, $this->form([
            $this->section('o1', SectionTypes::ORG_CHART),
            $this->section('o2', SectionTypes::ORG_CHART),
        ], ['departmentId' => 10])));
        $this->assertStringContainsString('id="org-chart"', $html['o1']);
        $this->assertStringNotContainsString('id="org-chart"', $html['o2']);
        $this->assertStringContainsString('Dean Cruz', $html['o2']);
        foreach (['o1', 'o2'] as $key) {
            $this->assertStringContainsString('<style nonce=', $html[$key]);
            $this->assertStringContainsString('.org-list', $html[$key]);
        }
    }

    public function test_a_new_page_previews_the_data_of_its_scope(): void
    {
        $this->makeSlide('carousels/main.webp', ['order' => 1]);
        $this->makeSlide('carousels/cit.webp', ['order' => 1, 'department_id' => 10, 'show_on_main' => false]);

        $html = $this->html($this->preview($this->admin, $this->form([$this->section('c', SectionTypes::CAROUSEL)], ['departmentId' => 10])));
        $this->assertStringContainsString('cit.webp', $html['c']);
        $this->assertStringNotContainsString('main.webp', $html['c']);

        // A Department's section on the Main site prints nothing and gets no entry.
        $this->preview($this->admin, $this->form([$this->section('o', SectionTypes::ORG_CHART)]))
            ->assertOk()->assertJsonPath('data.sections', []);

        // A section whose partial prints nothing gets an empty entry.
        $this->assertSame(['f' => ''], $this->html($this->preview($this->admin, $this->form([$this->section('f', SectionTypes::DOWNLOADS)]))));
    }

    public function test_a_posts_preview_prints_its_heading_and_one_high_priority_image(): void
    {
        $this->makePost('unpictured', ['title' => 'Unpictured', 'created_at' => $this->day(2)]);
        $this->makePost('pictured', ['title' => 'Pictured', 'highlight_image_path' => 'posts/p.webp', 'created_at' => $this->day(1)]);

        $html = $this->html($this->preview($this->admin, $this->form([$this->section('p', SectionTypes::POSTS)])))['p'];
        $this->assertStringContainsString('Latest from San Isidro', $html);
        $this->assertSame(1, substr_count($html, 'fetchpriority="high"'));
        $this->assertStringContainsString('posts/p.webp', $html);
    }

    public function test_access_is_decided_as_save_decides_it(): void
    {
        $carousel = [$this->section('c', SectionTypes::CAROUSEL)];
        $this->preview(null, $this->form($carousel))->assertStatus(401)->assertJsonPath('error.code', 'UNAUTHORIZED');

        $cba = $this->page('cba-page', 11);
        $this->preview($this->cit, $this->form($carousel, ['id' => $cba->id, 'departmentId' => 11]))->assertStatus(403);

        // A Department user always previews their own Department, whatever `departmentId` says.
        $this->makeSlide('carousels/cit.webp', ['order' => 1, 'department_id' => 10, 'show_on_main' => false]);
        $this->makeSlide('carousels/cba.webp', ['order' => 1, 'department_id' => 11, 'show_on_main' => false]);
        $html = $this->html($this->preview($this->cit, $this->form($carousel, ['departmentId' => 11])));
        $this->assertStringContainsString('cit.webp', $html['c']);
        $this->assertStringNotContainsString('cba.webp', $html['c']);

        $this->preview($this->admin, $this->form($carousel, ['departmentId' => 999]))
            ->assertStatus(400)->assertJsonPath('error.code', 'BAD_REQUEST');
    }

    public function test_the_input_follows_the_save_rules_and_keys_are_required_and_distinct(): void
    {
        $this->preview($this->admin, $this->form([$this->section('a', SectionTypes::BANNER, ['title' => str_repeat('x', 161)])]))
            ->assertStatus(400)->assertJsonStructure(['error' => ['fields' => ['sections.0.settings.title']]]);
        $this->preview($this->admin, $this->form([$this->section('a', SectionTypes::POSTS, ['heading' => str_repeat('x', 121)])]))
            ->assertStatus(400)->assertJsonStructure(['error' => ['fields' => ['sections.0.settings.heading']]]);
        $this->preview($this->admin, $this->form([$this->section('a', SectionTypes::BANNER), $this->section('a', SectionTypes::BANNER)]))
            ->assertStatus(400)->assertJsonStructure(['error' => ['fields' => ['sections.1.key']]]);
        $this->preview($this->admin, $this->form([['type' => SectionTypes::BANNER, 'enabled' => true]]))
            ->assertStatus(400)->assertJsonStructure(['error' => ['fields' => ['sections.0.key']]]);
        $this->preview($this->admin, $this->form([$this->section('a', 'video')]))
            ->assertStatus(400)->assertJsonPath('error.fields', ['sections.0.type' => ['Choose a section type.']]);
    }

    public function test_the_preview_is_never_cached_and_stores_nothing(): void
    {
        // A signed-in visitor already holds the staff hint (set by the admin page that opened the editor).
        $response = $this->withCredentials()->withUnencryptedCookie(RequestPolicyRules::STAFF_HINT_COOKIE, '1')
            ->preview($this->admin, $this->form([$this->section('b', SectionTypes::BANNER)]))->assertOk();

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $cookies = array_map(fn ($cookie) => $cookie->getName(), $response->baseResponse->headers->getCookies());
        // Only the cookies every signed-in request refreshes: no hint, no preview state.
        $this->assertEqualsCanonicalizing(['XSRF-TOKEN', config('session.cookie')], $cookies);
        $this->assertSame(0, Page::query()->count());
    }
}
