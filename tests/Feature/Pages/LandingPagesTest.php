<?php

namespace Tests\Feature\Pages;

use App\Content\Blocks\DocumentContext;
use App\Content\Content;
use App\Models\Department;
use App\Models\Page;
use App\Pages\DefaultLayouts;
use App\Pages\LandingPages;
use App\Pages\PageRoles;
use App\Site\DepartmentPages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Site\SeedsSite;
use Tests\TestCase;

/** `LandingPages`: a Department's seeded landing Page holds the default Department document and prints what the default printed. */
class LandingPagesTest extends TestCase
{
    use RefreshDatabase, SeedsSite;

    private Department $cit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedOwner();
        $this->cit = $this->makeDepartment('College of IT', 'cit', ['description' => 'Computing.']);
    }

    public function test_the_seeded_page_is_published_with_the_default_document_and_the_landing_role(): void
    {
        $page = LandingPages::create($this->cit);

        $this->assertSame(['College of IT', 'home', Page::PUBLISHED, $this->cit->id], [$page->title, $page->slug, $page->status, $page->department_id]);
        $stored = Content::forStorage(DefaultLayouts::department(), DocumentContext::Page);
        $this->assertSame($stored->value, $page->fresh()->content);
        $this->assertSame($stored->searchText, $page->fresh()->search_text);
        $blocks = json_decode($page->fresh()->content, true, 512, JSON_THROW_ON_ERROR)['blocks'];
        $this->assertSame(['carousel', 'banner', 'org-chart', 'post-list'], array_column($blocks, 'type'));
        $this->assertTrue($blocks[1]['props']['departmentIntro']);
        $this->assertSame(['heading' => '', 'limit' => 6], $blocks[3]['props']);
        $this->assertSame(0, $page->sections()->count());
        $this->assertSame(PageRoles::LANDING, PageRoles::roleOf($page));
        $this->assertSame($page->id, $this->cit->fresh()->landing_page_id);
    }

    public function test_an_existing_home_slug_of_the_department_is_stepped_over(): void
    {
        Page::query()->create(['title' => 'Old', 'slug' => 'home', 'status' => Page::DRAFT, 'department_id' => $this->cit->id]);
        // The same slug on the Main site or in another Department does not count.
        Page::query()->create(['title' => 'Main', 'slug' => 'home-1', 'status' => Page::DRAFT]);

        $this->assertSame('home-1', LandingPages::create($this->cit)->slug);
    }

    public function test_backfill_skips_departments_that_already_have_a_landing_page(): void
    {
        $existing = LandingPages::create($this->cit);
        $cba = $this->makeDepartment('Business', 'cba');
        $nursing = $this->makeDepartment('Nursing', 'nursing');

        $this->assertSame(2, LandingPages::backfill());

        $this->assertSame($existing->id, $this->cit->fresh()->landing_page_id);
        $this->assertSame(1, Page::query()->where('department_id', $this->cit->id)->count());
        $this->assertNotNull($cba->fresh()->landing_page_id);
        $this->assertNotNull($nursing->fresh()->landing_page_id);
        $this->assertSame(0, LandingPages::backfill());
    }

    public function test_the_seeded_page_prints_what_the_default_layout_printed(): void
    {
        $this->makePost('cit-news', ['title' => 'CIT news', 'department_id' => $this->cit->id]);
        $before = DepartmentPages::read('cit');
        $this->assertNull($before['page']);
        $html = $this->get('/departments/cit')->assertOk()->getContent();

        LandingPages::create($this->cit);

        $after = DepartmentPages::read('cit');
        $this->assertNotNull($after['page']);
        // The same document with the same ids, read for the same Department: the same parts, byte for byte.
        $this->assertSame($before['document']['parts'], $after['document']['parts']);
        $this->assertSame([$before['needsHeading'], $before['heading']], [$after['needsHeading'], $after['heading']]);
        $seeded = $this->get('/departments/cit')->assertOk()
            ->assertSeeInOrder(['College of IT', 'Computing.', 'Announcements &amp; events', 'CIT news'], false)
            ->getContent();
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertSame(1, substr_count($seeded, '<h1'));
    }
}
