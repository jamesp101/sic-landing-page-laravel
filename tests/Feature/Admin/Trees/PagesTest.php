<?php

namespace Tests\Feature\Admin\Trees;

use App\Models\Department;
use App\Models\Member;
use App\Models\NavigationLink;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use Tests\Unit\Carousel\StoresFiles;

/** The navigation links and org chart pages: access, scope and the island props. */
class PagesTest extends TestCase
{
    use RefreshDatabase;
    use StoresFiles;

    private User $admin;

    private User $cit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useLocalUploads();
        Department::query()->forceCreate(['id' => 10, 'name' => 'College of IT', 'slug' => 'cit']);
        Department::query()->forceCreate(['id' => 11, 'name' => 'College of Business', 'slug' => 'cba']);
        $this->admin = User::factory()->superadmin()->create();
        $this->cit = User::factory()->forDepartment(10)->create();
    }

    /** The props of the island `$name` as the browser receives them. */
    private function props(TestResponse $response, string $name): array
    {
        $this->assertSame(1, preg_match('/data-island="'.preg_quote($name, '/').'"\s+data-props="([^"]*)"/', $response->getContent(), $match), "island {$name} is on the page");

        return json_decode(html_entity_decode($match[1], ENT_QUOTES), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_guests_are_sent_to_login(): void
    {
        foreach (['/admin/navlinks', '/admin/departments/10/members'] as $url) {
            $this->get($url)->assertRedirect();
        }
    }

    public function test_the_standalone_carousel_screen_is_gone(): void
    {
        // Slides are edited in a Page's carousel section (the page editor); the old screen has no route or redirect.
        $this->actingAs($this->admin)->get('/admin/carousels')->assertNotFound();
        $this->actingAs($this->cit)->get('/admin/carousels')->assertNotFound();
    }

    // ---- navigation links --------------------------------------------------------------------------------------

    public function test_the_navigation_editor_is_for_superadmins_only(): void
    {
        $this->actingAs($this->cit)->get('/admin/navlinks')->assertStatus(403);
    }

    public function test_the_navigation_editor_gets_the_tree_suggestions_and_known_paths(): void
    {
        $top = NavigationLink::query()->forceCreate(['label' => 'News', 'url' => '/posts', 'order' => 2, 'is_active' => true]);
        $first = NavigationLink::query()->forceCreate(['label' => 'Home', 'url' => '/', 'order' => 1, 'is_active' => true]);
        NavigationLink::query()->forceCreate(['label' => 'Hello', 'url' => '/posts/hello', 'order' => 1, 'is_active' => false, 'parent_id' => $top->id]);
        foreach (['hello', 'newer'] as $i => $slug) {
            Post::query()->forceCreate(['title' => "Post {$slug}", 'slug' => $slug, 'content' => 'x', 'type' => 'article', 'user_id' => $this->admin->id, 'created_at' => now()->addMinutes($i)]);
        }

        $props = $this->props($this->actingAs($this->admin)->get('/admin/navlinks')->assertOk(), 'admin/navlinks/NavLinksEditor');

        $this->assertSame([$first->id, $top->id], array_column($props['links'], 'id'));
        $this->assertSame(['Hello'], array_column($props['links'][1]['children'], 'label'));
        $this->assertFalse($props['links'][1]['children'][0]['isActive']);
        $this->assertSame([['name' => 'College of Business', 'slug' => 'cba'], ['name' => 'College of IT', 'slug' => 'cit']], $props['departments']);

        $suggestions = array_map(fn (array $s) => "{$s['group']}:{$s['url']}", $props['suggestions']);
        foreach (['Pages:/', 'Pages:/contact', 'Pages:#departments', 'Departments:/departments/cit', 'Posts:/posts/hello', 'Posts:/posts/newer'] as $expected) {
            $this->assertContains($expected, $suggestions);
        }
        foreach (['/posts', '/departments/cit', '/departments/cba', '/posts/hello'] as $path) {
            $this->assertContains($path, $props['knownPaths']);
        }
    }

    // ---- org chart ---------------------------------------------------------------------------------------------

    public function test_the_org_chart_gets_the_departments_members_in_display_order(): void
    {
        $boss = Member::query()->forceCreate(['name' => 'Boss', 'role' => 'Dean', 'department_id' => 10, 'order' => 2, 'image_path' => 'members/b.webp']);
        $report = Member::query()->forceCreate(['name' => 'Report', 'role' => 'Head', 'department_id' => 10, 'parent_id' => $boss->id, 'order' => 1]);
        $first = Member::query()->forceCreate(['name' => 'First', 'role' => 'Registrar', 'department_id' => 10, 'order' => 1]);
        Member::query()->forceCreate(['name' => 'Other', 'role' => 'x', 'department_id' => 11, 'order' => 1]);

        $response = $this->actingAs($this->cit)->get('/admin/departments/10/members')->assertOk()->assertSee('Faculty &amp; org chart', false)->assertSee('Org chart - College of IT', false);
        $props = $this->props($response, 'admin/members/OrgChartEditor');

        $this->assertSame([10, 'College of IT', 'cit'], [$props['departmentId'], $props['departmentName'], $props['departmentSlug']]);
        $this->assertSame([$report->id, $first->id, $boss->id], array_column($props['members'], 'id'));
        $this->assertSame(
            ['id' => $boss->id, 'name' => 'Boss', 'role' => 'Dean', 'parentId' => null, 'order' => 2, 'imageUrl' => '/storage/members/b.webp'],
            $props['members'][2],
        );
        $this->assertSame([$boss->id, null], [$props['members'][0]['parentId'], $props['members'][0]['imageUrl']]);
    }

    public function test_the_org_chart_is_limited_to_the_users_own_department(): void
    {
        $this->actingAs($this->cit)->get('/admin/departments/11/members')->assertStatus(403);
        $this->actingAs($this->admin)->get('/admin/departments/11/members')->assertOk();
        $this->get('/admin/departments/999/members')->assertStatus(404);
        $this->get('/admin/departments/abc/members')->assertStatus(404);
    }
}
