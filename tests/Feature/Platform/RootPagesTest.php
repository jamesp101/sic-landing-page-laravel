<?php

namespace Tests\Feature\Platform;

use App\Content\Blocks\DocumentContext;
use App\Content\Content;
use App\Models\Department;
use App\Models\Page;
use App\Models\Setting;
use App\Pages\DefaultLayouts;
use App\Pages\PageRoles;
use App\Pages\RootPages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Site\SeedsSite;
use Tests\TestCase;

/** `sic:root-pages` (every deploy): the Main site and every Department keep a root page; the Pages list shows them. */
class RootPagesTest extends TestCase
{
    use RefreshDatabase, SeedsSite;

    private function cutoverDone(): void
    {
        Setting::query()->create(['key' => 'pages_cutover_done', 'value' => now()->toISOString()]);
    }

    public function test_it_runs_the_pages_cutover_first_when_it_never_ran(): void
    {
        $cit = $this->makeDepartment('College of IT', 'cit');

        $this->artisan('sic:root-pages')->expectsOutputToContain('(after the Pages cutover)')->assertSuccessful();

        $this->assertTrue(Setting::query()->where('key', 'pages_cutover_done')->exists());
        $this->assertNotNull(PageRoles::homePageId());
        $this->assertNotNull($cit->fresh()->landing_page_id);
    }

    public function test_opening_the_pages_screen_creates_missing_root_pages(): void
    {
        $cit = $this->makeDepartment('College of IT', 'cit');
        $this->cutoverDone();
        $this->assertTrue(RootPages::missing());

        $this->actingAsSuperadmin();
        $this->get('/admin/pages')->assertOk()->assertSee('data-root-pages', false);

        $this->assertFalse(RootPages::missing());
        $this->assertNotNull(PageRoles::homePageId());
        $this->assertNotNull($cit->fresh()->landing_page_id);
        // Nothing more is made on the next visit.
        $count = Page::query()->count();
        $this->get('/admin/pages')->assertOk();
        $this->assertSame($count, Page::query()->count());
    }

    public function test_it_creates_a_missing_home_page_and_department_pages_once(): void
    {
        $cit = $this->makeDepartment('College of IT', 'cit');
        // A Main site Page already uses `home`: the new Home Page takes the next free slug.
        Page::query()->create(['title' => 'Old', 'slug' => 'home', 'status' => Page::DRAFT]);
        $this->cutoverDone();

        $this->artisan('sic:root-pages')->expectsOutputToContain('home page created, 1 department page(s) created')->assertSuccessful();

        $home = Page::query()->findOrFail(PageRoles::homePageId());
        $this->assertSame(['Home', 'home-1', Page::PUBLISHED, null], [$home->title, $home->slug, $home->status, $home->department_id]);
        $this->assertSame(Content::forStorage(DefaultLayouts::home(), DocumentContext::Page)->value, $home->content);
        $this->assertNotNull($cit->fresh()->landing_page_id);

        // A later deploy changes nothing.
        $this->artisan('sic:root-pages')->expectsOutputToContain('home page kept, 0 department page(s) created')->assertSuccessful();
        $this->assertSame(3, Page::query()->count());
    }

    public function test_a_home_role_that_names_a_missing_page_gets_a_new_home_page(): void
    {
        PageRoles::assignHome(999);
        $this->cutoverDone();

        $this->artisan('sic:root-pages')->assertSuccessful();

        $this->assertNotSame(999, PageRoles::homePageId());
        $this->assertTrue(Page::query()->whereKey(PageRoles::homePageId())->exists());
    }

    public function test_the_pages_list_shows_the_root_pages_without_a_delete_button(): void
    {
        $cit = $this->makeDepartment('College of IT', 'cit');
        $this->cutoverDone();
        $this->artisan('sic:root-pages')->assertSuccessful();
        $about = Page::query()->create(['title' => 'About us', 'slug' => 'about', 'status' => Page::PUBLISHED]);
        $landingId = (int) $cit->fresh()->landing_page_id;

        $this->actingAsSuperadmin();
        $html = $this->get('/admin/pages')->assertOk()
            ->assertSee('data-root-pages', false)->assertSee('Root pages')
            ->getContent();
        $deletable = fn (int $id): bool => preg_match('/data-row-delete="page"\s+data-id="'.$id.'"/', $html) === 1;
        $this->assertFalse($deletable((int) PageRoles::homePageId()));
        $this->assertFalse($deletable($landingId));
        $this->assertTrue($deletable($about->id));
        $this->assertSame(2, substr_count($html, 'data-root-page-lock'));

        // A Department user sees their Department's root page only.
        $this->actingAsDepartmentUser($cit);
        $this->get('/admin/pages')->assertOk()
            ->assertSee('/departments/cit', false)
            ->assertDontSee('Home page ·', false);
    }

    public function test_a_root_pages_editor_locks_its_department(): void
    {
        $cit = $this->makeDepartment('College of IT', 'cit');
        $this->cutoverDone();
        $this->artisan('sic:root-pages')->assertSuccessful();
        $about = Page::query()->create(['title' => 'About us', 'slug' => 'about', 'status' => Page::PUBLISHED]);

        $this->actingAsSuperadmin();
        $this->get('/admin/pages/'.PageRoles::homePageId().'/edit')->assertOk()->assertSee('&quot;locked&quot;:true', false);
        $this->get("/admin/pages/{$about->id}/edit")->assertOk()->assertSee('&quot;locked&quot;:false', false);
        $this->assertNotNull(Department::query()->find($cit->id)?->landing_page_id);
    }
}
