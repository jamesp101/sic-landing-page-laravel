<?php

namespace Tests\Feature\Admin\Pages;

use App\Admin\AdminNav;
use App\Content\Blocks\DocumentContext;
use App\Content\Content;
use App\Models\CarouselItem;
use App\Models\Department;
use App\Models\DownloadDirectory;
use App\Models\Page;
use App\Models\User;
use App\Pages\PageRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** The Pages admin screens render for the right people, with the scope applied. */
class PagesAdminTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $cit;

    private Page $main;

    private Page $citPage;

    private Page $cbaPage;

    protected function setUp(): void
    {
        parent::setUp();
        Department::query()->forceCreate(['id' => 10, 'name' => 'College of IT', 'slug' => 'cit']);
        Department::query()->forceCreate(['id' => 11, 'name' => 'College of Business', 'slug' => 'cba']);
        $this->admin = User::factory()->superadmin()->create();
        $this->cit = User::factory()->forDepartment(10)->create();
        $this->main = Page::query()->create(['title' => 'About the college', 'slug' => 'about', 'status' => Page::PUBLISHED]);
        $this->citPage = Page::query()->create(['title' => 'CIT laboratories', 'slug' => 'labs', 'status' => Page::DRAFT, 'department_id' => 10]);
        $this->cbaPage = Page::query()->create(['title' => 'CBA internships', 'slug' => 'internships', 'status' => Page::PUBLISHED, 'department_id' => 11]);
    }

    /** The props an island is mounted with. */
    private function props(TestResponse $response, string $name): array
    {
        $this->assertSame(1, preg_match('/data-island="'.preg_quote($name, '/').'"\s+data-props="([^"]*)"/', $response->getContent(), $match), "island {$name} is on the page");

        return json_decode(html_entity_decode($match[1], ENT_QUOTES), true, flags: JSON_THROW_ON_ERROR);
    }

    /** A Slide: `$main` = shown on the main page. Returns its id. */
    /** Stores these Blocks as the Page's document, as `pages.save` stores it. */
    private function storeDocument(Page $page, array ...$blocks): void
    {
        $stored = Content::forStorage(json_encode(['type' => 'sic-blocks', 'version' => 1, 'blocks' => $blocks], JSON_THROW_ON_ERROR), DocumentContext::Page);
        $page->forceFill(['content' => $stored->value, 'search_text' => $stored->searchText])->save();
    }

    private function slide(int $order, ?int $department, bool $main): int
    {
        return CarouselItem::query()->forceCreate([
            'image_path' => "carousels/s{$order}.webp", 'order' => $order, 'department_id' => $department, 'show_on_main' => $main,
        ])->id;
    }

    public function test_guests_are_sent_to_login(): void
    {
        foreach (['/admin/pages', '/admin/pages/create', "/admin/pages/{$this->main->id}/edit", "/admin/pages/{$this->main->id}/preview"] as $url) {
            $this->get($url)->assertRedirect();
        }
    }

    public function test_the_list_shows_addresses_statuses_and_roles_and_follows_the_scope(): void
    {
        PageRoles::assignHome($this->main->id);
        PageRoles::assignLanding(11, $this->cbaPage->id);
        $this->actingAs($this->admin);

        $this->get('/admin/pages')->assertOk()
            ->assertSee('About the college')->assertSee('CIT laboratories')->assertSee('CBA internships')
            ->assertSee('/departments/cit/labs')->assertSee('/departments/cba/internships')
            ->assertSeeText('Home page')->assertSeeText('Department page')
            ->assertSee("/admin/pages/{$this->citPage->id}/preview", false)
            ->assertSee('data-row-delete="page"', false);

        $this->withHeader('Cookie', 'admin_scope=11')->get('/admin/pages')->assertOk()
            ->assertSee('CBA internships')->assertDontSee('CIT laboratories')->assertDontSee('About the college');
        $this->withHeader('Cookie', 'admin_scope=main')->get('/admin/pages')->assertOk()
            ->assertSee('About the college')->assertDontSee('CBA internships');
    }

    public function test_the_list_filters_by_status_and_searches_title_and_slug(): void
    {
        $this->actingAs($this->admin);

        $this->get('/admin/pages?status=draft')->assertOk()->assertSee('CIT laboratories')->assertDontSee('About the college');
        $this->get('/admin/pages?status=published')->assertOk()->assertSee('About the college')->assertDontSee('CIT laboratories');
        $this->get('/admin/pages?q=internships')->assertOk()->assertSee('CBA internships')->assertDontSee('CIT laboratories');
        // Only the slug holds "labs".
        $this->get('/admin/pages?q=labs')->assertOk()->assertSee('CIT laboratories')->assertDontSee('CBA internships');
    }

    public function test_a_department_user_sees_and_opens_only_their_departments_pages(): void
    {
        $this->actingAs($this->cit);

        foreach (['all', 'main', '11'] as $scope) {
            $this->withHeader('Cookie', "admin_scope={$scope}")->get('/admin/pages')->assertOk()
                ->assertSee('CIT laboratories')->assertDontSee('CBA internships')->assertDontSee('About the college');
        }
        $this->get('/admin/pages/create')->assertOk();
        $this->get("/admin/pages/{$this->citPage->id}/edit")->assertOk();
        $this->get("/admin/pages/{$this->citPage->id}/preview")->assertOk();
        foreach ([$this->main, $this->cbaPage] as $page) {
            $this->get("/admin/pages/{$page->id}/edit")->assertForbidden();
            $this->get("/admin/pages/{$page->id}/preview")->assertForbidden();
        }
        $this->get('/admin/pages/9999/edit')->assertNotFound();
        $this->get('/admin/pages/abc/preview')->assertNotFound();
    }

    public function test_the_create_and_edit_screens_mount_the_page_editor_with_its_values(): void
    {
        $this->storeDocument($this->main, ['id' => 'p1', 'type' => 'paragraph', 'props' => ['text' => 'Founded in 1949.']]);
        PageRoles::assignHome($this->main->id);
        $citOnMain = $this->slide(2, 10, true);
        $main = $this->slide(1, null, true);
        $this->slide(0, null, false);
        $this->actingAs($this->admin);

        $create = $this->get('/admin/pages/create')->assertOk()->assertSee('admin/pages/PageEditor')->assertSee('New page');
        // A new Page has no Slides to edit yet: the island gets no `slides`.
        $this->assertArrayNotHasKey('slides', $this->props($create, 'admin/pages/PageEditor'));

        $edit = $this->get("/admin/pages/{$this->main->id}/edit")->assertOk()
            ->assertSee('admin/pages/PageEditor')
            ->assertSee('Founded in 1949.')
            ->assertSee('&quot;role&quot;:&quot;home&quot;', false)
            ->assertSee('&quot;slug&quot;:&quot;about&quot;', false);
        // The Slides the public Main site carousel shows, in its order.
        $this->assertSame([$main, $citOnMain], array_column($this->props($edit, 'admin/pages/PageEditor')['slides'], 'id'));
    }

    public function test_the_page_editor_gets_every_department_and_only_its_own_scopes_directories(): void
    {
        $citForms = DownloadDirectory::query()->create(['name' => 'Forms', 'department_id' => 10])->id;
        DownloadDirectory::query()->create(['name' => 'Forms', 'department_id' => 11]);
        $mainCalendars = DownloadDirectory::query()->create(['name' => 'Calendars', 'department_id' => null])->id;
        $departments = [['id' => 11, 'name' => 'College of Business'], ['id' => 10, 'name' => 'College of IT']];

        // A Main site Page lists the Main site's directories only: another scope's never reach its screen.
        $this->actingAs($this->admin);
        foreach (['/admin/pages/create', "/admin/pages/{$this->main->id}/edit"] as $url) {
            $options = $this->props($this->get($url)->assertOk(), 'admin/pages/PageEditor')['options'];
            $this->assertSame($departments, $options['departments']);
            $this->assertSame([['id' => $mainCalendars, 'name' => 'Calendars', 'departmentId' => null]], $options['directories']);
            $this->assertNull($options['directoriesDepartmentId']);
        }

        // A Department's Page lists its Department's directories; every Department is still offered for the cards.
        $this->actingAs($this->cit);
        foreach (['/admin/pages/create', "/admin/pages/{$this->citPage->id}/edit"] as $url) {
            $options = $this->props($this->get($url)->assertOk(), 'admin/pages/PageEditor')['options'];
            $this->assertSame($departments, $options['departments']);
            $this->assertSame([$citForms], array_column($options['directories'], 'id'));
            $this->assertSame(10, $options['directoriesDepartmentId']);
        }
    }

    public function test_a_department_page_edits_only_its_departments_slides(): void
    {
        $citShown = $this->slide(2, 10, true);
        $citHidden = $this->slide(1, 10, false);
        $this->slide(0, 11, true);
        $this->slide(3, null, true);

        $props = $this->props($this->actingAs($this->cit)->get("/admin/pages/{$this->citPage->id}/edit")->assertOk(), 'admin/pages/PageEditor');
        $this->assertSame([$citHidden, $citShown], array_column($props['slides'], 'id'));
        // A new Slide made there starts in the Department (the designer takes the Page's Department field).
        $this->assertSame([true, 10], [$props['departmentField']['locked'], $props['departmentField']['value']]);
    }

    public function test_the_preview_shows_a_draft_to_its_editors_only_uncached_and_unindexed(): void
    {
        $this->storeDocument($this->citPage, ['id' => 'b1', 'type' => 'banner', 'props' => ['lead' => 'Three laboratories.']]);

        $response = $this->actingAs($this->cit)->get("/admin/pages/{$this->citPage->id}/preview")->assertOk()
            ->assertSee('CIT laboratories')->assertSee('Three laboratories.')
            ->assertSee('noindex', false);
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame(1, substr_count($response->getContent(), '<h1'));

        // The public address stays a 404 while the Page is a draft, for its editors too.
        $this->get('/departments/cit/labs')->assertNotFound();
    }

    /** A posted document of these Blocks, as the page editor's "View page" frame sends it. */
    private function liveDocument(array ...$blocks): string
    {
        return json_encode(['type' => 'sic-blocks', 'version' => 1, 'blocks' => $blocks], JSON_THROW_ON_ERROR);
    }

    public function test_the_live_view_prints_the_unsaved_page_framed_by_this_site_only_and_stores_nothing(): void
    {
        $this->storeDocument($this->citPage, ['id' => 'b1', 'type' => 'banner', 'props' => ['lead' => 'Three laboratories.']]);
        $before = $this->citPage->fresh()->getAttributes();

        $response = $this->actingAs($this->cit)->post('/admin/pages/live-preview', [
            'id' => $this->citPage->id,
            'title' => 'CIT laboratories, renamed',
            'slug' => 'labs',
            'content' => $this->liveDocument(['id' => 'b1', 'type' => 'banner', 'props' => ['lead' => 'Four laboratories now.']]),
        ])->assertOk()
            ->assertSee('CIT laboratories, renamed')->assertSee('Four laboratories now.')->assertDontSee('Three laboratories.')
            ->assertSee('noindex', false);
        $this->assertSame(1, substr_count($response->getContent(), '<h1'));
        $this->assertSame('SAMEORIGIN', $response->headers->get('X-Frame-Options'));
        $this->assertStringContainsString("frame-ancestors 'self'", (string) $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame($before, $this->citPage->fresh()->getAttributes());

        // A new Page (no id) shows in the actor's own Department whatever is asked.
        $this->post('/admin/pages/live-preview', ['title' => 'New labs page', 'departmentId' => 11, 'content' => ''])
            ->assertOk()->assertSee('New labs page');
        $this->assertSame(3, Page::query()->count());
    }

    public function test_the_live_view_refuses_other_scopes_and_prints_a_documents_first_problem(): void
    {
        $this->actingAs($this->cit);
        $this->post('/admin/pages/live-preview', ['id' => $this->cbaPage->id, 'title' => 'x', 'content' => ''])->assertForbidden();

        $this->post('/admin/pages/live-preview', ['id' => $this->citPage->id, 'title' => 'x', 'content' => '{"type":"sic-blocks"'])
            ->assertStatus(422)->assertSee('This page cannot be shown yet.');

        // A signed-out visitor is sent to sign in.
        $this->app['auth']->guard()->logout();
        $this->post('/admin/pages/live-preview', ['title' => 'x'])->assertRedirect();
    }

    public function test_the_sidebar_lists_pages_for_every_admin(): void
    {
        foreach ([$this->admin, $this->cit] as $user) {
            $items = AdminNav::items($user, ['kind' => 'all'], '/admin/pages/3/edit');
            $pages = collect($items)->firstWhere('href', '/admin/pages');
            $this->assertSame(['Pages', 'layers', true], [$pages['title'], $pages['icon'], $pages['active']]);
        }
    }
}
