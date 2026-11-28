<?php

namespace Tests\Feature\Pages;

use App\Models\Department;
use App\Models\NavigationLink;
use App\Models\Page;
use App\Models\PageSection;
use App\Pages\PageRoles;
use App\Pages\SectionTypes;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PageModelTest extends TestCase
{
    use RefreshDatabase;

    private function department(string $slug): Department
    {
        return Department::query()->create(['name' => strtoupper($slug), 'slug' => $slug]);
    }

    private function page(string $slug, ?int $departmentId = null, array $over = []): Page
    {
        return Page::query()->create(['title' => $slug, 'slug' => $slug, 'department_id' => $departmentId, ...$over]);
    }

    public function test_a_new_page_is_a_draft_and_its_sections_come_back_in_position_order(): void
    {
        $page = $this->page('about');
        PageSection::query()->create(['page_id' => $page->id, 'type' => SectionTypes::POSTS, 'position' => 1, 'settings' => ['limit' => 3, 'heading' => null]]);
        PageSection::query()->create(['page_id' => $page->id, 'type' => SectionTypes::BANNER, 'position' => 0, 'is_enabled' => false]);

        $page = Page::query()->findOrFail($page->id);
        $this->assertSame(Page::DRAFT, $page->status);
        $this->assertFalse($page->isPublished());
        $this->assertNull($page->department_id);

        $sections = $page->sections()->get();
        $this->assertSame([SectionTypes::BANNER, SectionTypes::POSTS], $sections->pluck('type')->all());
        $this->assertFalse($sections[0]->is_enabled);
        $this->assertNull($sections[0]->settings);
        $this->assertSame(['limit' => 3, 'heading' => null], $sections[1]->settings);
        $this->assertSame('', $sections[1]->search_text);
    }

    public function test_two_departments_may_use_the_same_slug_but_one_department_may_not_use_it_twice(): void
    {
        $cit = $this->department('cit');
        $cba = $this->department('cba');
        $this->page('admissions', $cit->id);
        $this->page('admissions', $cba->id);
        $this->assertSame(2, Page::query()->where('slug', 'admissions')->count());

        $this->expectException(QueryException::class);
        $this->page('admissions', $cit->id);
    }

    public function test_deleting_a_department_deletes_its_pages_and_their_sections(): void
    {
        $cit = $this->department('cit');
        $page = $this->page('labs', $cit->id);
        PageSection::query()->create(['page_id' => $page->id, 'type' => SectionTypes::RICH, 'content' => 'Hello', 'search_text' => 'Hello']);
        $main = $this->page('about');

        $cit->delete();

        $this->assertSame([$main->id], Page::query()->pluck('id')->all());
        $this->assertSame(0, PageSection::query()->count());
    }

    public function test_the_landing_role_follows_the_department_pointer_and_clears_when_the_page_is_deleted(): void
    {
        $cit = $this->department('cit');
        $landing = $this->page('welcome', $cit->id);
        $other = $this->page('labs', $cit->id);
        $this->assertNull(PageRoles::roleOf($landing));

        PageRoles::assignLanding($cit->id, $landing->id);
        $this->assertSame(PageRoles::LANDING, PageRoles::roleOf($landing));
        $this->assertNull(PageRoles::roleOf($other));

        $landing->delete();
        $this->assertNull(Department::query()->findOrFail($cit->id)->landing_page_id);
    }

    public function test_the_home_role_is_one_main_site_page_and_can_be_released(): void
    {
        $home = $this->page('home');
        $about = $this->page('about');
        $this->assertNull(PageRoles::homePageId());

        PageRoles::assignHome($home->id);
        $this->assertSame($home->id, PageRoles::homePageId());
        $this->assertSame(PageRoles::HOME, PageRoles::roleOf($home));
        $this->assertNull(PageRoles::roleOf($about));

        PageRoles::release($about);
        $this->assertSame($home->id, PageRoles::homePageId());
        PageRoles::release($home);
        $this->assertNull(PageRoles::homePageId());
        $this->assertNull(PageRoles::roleOf($home));
    }

    public function test_releasing_a_landing_page_clears_only_its_own_department(): void
    {
        $cit = $this->department('cit');
        $cba = $this->department('cba');
        $citPage = $this->page('welcome', $cit->id);
        $cbaPage = $this->page('welcome', $cba->id);
        PageRoles::assignLanding($cit->id, $citPage->id);
        PageRoles::assignLanding($cba->id, $cbaPage->id);

        PageRoles::release($citPage);

        $this->assertNull(Department::query()->findOrFail($cit->id)->landing_page_id);
        $this->assertSame($cbaPage->id, Department::query()->findOrFail($cba->id)->landing_page_id);
    }

    public function test_a_navigation_link_keeps_its_page_target_after_the_page_is_deleted(): void
    {
        $page = $this->page('about');
        $link = NavigationLink::query()->create(['label' => 'About', 'url' => '/about', 'page_id' => $page->id]);

        $page->delete();

        $this->assertSame($page->id, NavigationLink::query()->findOrFail($link->id)->page_id);
    }
}
