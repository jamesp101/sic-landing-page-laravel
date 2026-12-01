<?php

namespace Tests\Feature\Site;

use App\Models\NavigationLink;
use App\Models\Page;
use App\Pages\PageRoles;
use App\Site\SiteLayout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Navigation links that target a Page: the public menu follows the Page's address and hides what cannot be shown. */
class NavPageLinksTest extends TestCase
{
    use RefreshDatabase, SeedsSite;

    private int $citId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedOwner();
        $this->citId = $this->makeDepartment('College of IT', 'cit')->id;
    }

    private function page(string $slug, ?int $departmentId = null, string $status = Page::PUBLISHED): Page
    {
        return Page::query()->create(['title' => ucfirst($slug), 'slug' => $slug, 'status' => $status, 'department_id' => $departmentId]);
    }

    private function link(string $label, array $over = []): NavigationLink
    {
        return NavigationLink::query()->create(['label' => $label, 'url' => "/stored-{$label}", 'order' => NavigationLink::query()->count() + 1, ...$over]);
    }

    /** @return list<array{0: string, 1: string, 2: list<string>}> label, url and the children's urls */
    private function menu(): array
    {
        return array_map(fn (array $l): array => [$l['label'], $l['url'], array_column($l['children'], 'url')], SiteLayout::navLinks());
    }

    public function test_a_link_follows_its_pages_address_whatever_url_is_stored(): void
    {
        $about = $this->page('about');
        $labs = $this->page('labs', $this->citId);
        $this->link('About', ['page_id' => $about->id]);
        $this->link('Labs', ['page_id' => $labs->id]);
        $this->link('News', ['url' => '/posts']);

        $this->assertSame([['About', '/about', []], ['Labs', '/departments/cit/labs', []], ['News', '/posts', []]], $this->menu());

        $about->update(['slug' => 'about-us']);
        $this->assertSame('/about-us', $this->menu()[0][1]);
        $this->get('/')->assertOk()->assertSee('href="/about-us"', false)->assertDontSee('/stored-About');
    }

    public function test_a_link_to_a_draft_or_deleted_page_is_left_out(): void
    {
        $draft = $this->page('draft', null, Page::DRAFT);
        $gone = $this->page('gone');
        $this->link('Draft', ['page_id' => $draft->id]);
        $this->link('Gone', ['page_id' => $gone->id]);
        $this->link('News', ['url' => '/posts']);
        $gone->delete();

        $this->assertSame([['News', '/posts', []]], $this->menu());

        $draft->update(['status' => Page::PUBLISHED]);
        $this->assertSame(['Draft', 'News'], array_column($this->menu(), 0));
    }

    public function test_a_role_holding_page_is_linked_at_the_address_of_its_role(): void
    {
        $home = $this->page('welcome');
        $landing = $this->page('overview', $this->citId);
        PageRoles::assignHome($home->id);
        PageRoles::assignLanding($this->citId, $landing->id);
        $this->link('Home', ['page_id' => $home->id]);
        $this->link('CIT', ['page_id' => $landing->id]);

        $this->assertSame([['Home', '/', []], ['CIT', '/departments/cit', []]], $this->menu());
    }

    public function test_sub_links_are_hidden_one_by_one_and_a_parent_stays_while_it_has_any(): void
    {
        $draft = $this->page('draft', null, Page::DRAFT);
        $about = $this->page('about');
        $parent = $this->link('More', ['page_id' => $draft->id]);
        $this->link('About', ['page_id' => $about->id, 'parent_id' => $parent->id]);
        $this->link('Hidden child', ['page_id' => $draft->id, 'parent_id' => $parent->id]);
        $lonely = $this->link('Lonely', ['page_id' => $draft->id]);
        $this->link('Under lonely', ['page_id' => $draft->id, 'parent_id' => $lonely->id]);

        // "More" opens a dropdown of its visible sub-links (its own target is not used); "Lonely" has none left.
        $this->assertSame([['More', '/stored-More', ['/about']]], $this->menu());
    }

    public function test_the_menu_stays_one_query_and_reads_the_home_page_only_for_a_main_site_page_link(): void
    {
        $this->link('Labs', ['page_id' => $this->page('labs', $this->citId)->id]);
        $this->link('News', ['url' => '/posts']);
        DB::enableQueryLog();
        SiteLayout::navLinks();
        $this->assertCount(1, DB::getQueryLog());

        $this->link('About', ['page_id' => $this->page('about')->id]);
        DB::flushQueryLog();
        SiteLayout::navLinks();
        $queries = array_column(DB::getQueryLog(), 'query');
        $this->assertCount(2, $queries);
        $this->assertStringContainsString('settings', $queries[1]);
    }
}
