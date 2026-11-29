<?php

namespace Tests\Feature\Admin\Pages;

use App\Models\Department;
use App\Models\Page;
use App\Models\PageSection;
use App\Models\User;
use App\Pages\PageRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Authorization, input rules and results of `pages.*`. */
class PagesActionsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $cit;

    protected function setUp(): void
    {
        parent::setUp();
        Department::query()->forceCreate(['id' => 10, 'name' => 'CIT', 'slug' => 'cit']);
        Department::query()->forceCreate(['id' => 11, 'name' => 'CBA', 'slug' => 'cba']);
        $this->admin = User::factory()->superadmin()->create();
        $this->cit = User::factory()->forDepartment(10)->create();
    }

    private function action(?User $user, string $name, array $input = []): TestResponse
    {
        return ($user ? $this->actingAs($user) : $this)->postJson("/_actions/pages.{$name}", $input);
    }

    private function form(array $over = []): array
    {
        return ['title' => 'About us', 'status' => 'published', 'departmentId' => null, 'sections' => [], ...$over];
    }

    private function page(string $slug, ?int $departmentId = null, string $status = Page::PUBLISHED): Page
    {
        return Page::query()->create(['title' => $slug, 'slug' => $slug, 'status' => $status, 'department_id' => $departmentId]);
    }

    private function section(Page $page, string $type, int $position, array $over = []): PageSection
    {
        return PageSection::query()->create(['page_id' => $page->id, 'type' => $type, 'position' => $position, ...$over]);
    }

    public function test_signed_out_calls_are_unauthorized(): void
    {
        foreach (['save', 'delete', 'assignRole'] as $name) {
            $this->action(null, $name)->assertStatus(401)->assertJsonPath('error.code', 'UNAUTHORIZED');
        }
    }

    public function test_a_superadmin_creates_a_main_site_page_with_its_sections_in_order(): void
    {
        $response = $this->action($this->admin, 'save', $this->form([
            'seoTitle' => 'About San Isidro', 'seoDescription' => 'Who we are.',
            'sections' => [
                ['type' => 'banner', 'enabled' => true, 'settings' => ['eyebrow' => ' About ', 'title' => '', 'unknown' => 1]],
                ['type' => 'rich', 'enabled' => false, 'content' => 'Founded in 1949.'],
                ['type' => 'posts', 'enabled' => true, 'settings' => ['limit' => 99]],
                ['type' => 'departments', 'enabled' => true],
            ],
        ]))->assertOk();

        $page = Page::query()->findOrFail($response->json('data.id'));
        $this->assertSame(['About us', 'about-us', 'published', null, 'About San Isidro', 'Who we are.'], [
            $page->title, $page->slug, $page->status, $page->department_id, $page->seo_title, $page->seo_description,
        ]);
        $sections = $page->sections()->get();
        $this->assertSame(['banner', 'rich', 'posts', 'departments'], $sections->pluck('type')->all());
        $this->assertSame([0, 1, 2, 3], $sections->pluck('position')->all());
        $this->assertSame([true, false, true, true], $sections->pluck('is_enabled')->all());
        $this->assertSame(['eyebrow' => 'About', 'title' => null, 'lead' => null, 'departmentIntro' => false], $sections[0]->settings);
        $this->assertSame('Founded in 1949.', $sections[1]->content);
        $this->assertStringContainsString('Founded in 1949', $sections[1]->search_text);
        $this->assertSame(['limit' => 12, 'heading' => null], $sections[2]->settings);
        $this->assertSame(['heading' => null], $sections[3]->settings);
        $this->assertNull($sections[3]->content);
    }

    public function test_a_page_may_have_no_sections_but_the_list_must_be_sent(): void
    {
        $this->action($this->admin, 'save', $this->form())->assertOk();
        $this->assertSame(0, PageSection::query()->count());

        $form = $this->form(['title' => 'Other']);
        unset($form['sections']);
        $this->action($this->admin, 'save', $form)->assertStatus(400)->assertJsonStructure(['error' => ['fields' => ['sections']]]);
        $this->assertSame(1, Page::query()->count());
    }

    public function test_saving_updates_adds_reorders_and_deletes_sections_in_one_go(): void
    {
        $page = $this->page('about');
        $banner = $this->section($page, 'banner', 0);
        $rich = $this->section($page, 'rich', 1, ['content' => 'Old text', 'search_text' => 'Old text']);
        $gone = $this->section($page, 'departments', 2);

        $response = $this->action($this->admin, 'save', $this->form(['id' => $page->id, 'slug' => 'about', 'sections' => [
            ['id' => $rich->id, 'type' => 'rich', 'enabled' => true, 'content' => 'New text'],
            ['type' => 'downloads', 'enabled' => true, 'settings' => ['heading' => 'Forms']],
            ['id' => $banner->id, 'type' => 'banner', 'enabled' => false],
        ]]))->assertOk()->assertJsonPath('data.id', $page->id)->assertJsonPath('data.slug', 'about')->assertJsonPath('data.imageUrl', null);

        $sections = $page->sections()->get();
        $this->assertSame($sections->pluck('id')->all(), $response->json('data.sections'));
        $this->assertSame(['rich', 'downloads', 'banner'], $sections->pluck('type')->all());
        $this->assertSame([$rich->id, $banner->id], [$sections[0]->id, $sections[2]->id]);
        $this->assertSame('New text', $sections[0]->content);
        $this->assertSame(['limit' => 6, 'heading' => 'Forms'], $sections[1]->settings);
        $this->assertFalse($sections[2]->is_enabled);
        $this->assertFalse(PageSection::query()->whereKey($gone->id)->exists());
    }

    public function test_a_section_of_another_page_or_a_repeated_section_rejects_the_whole_save(): void
    {
        $page = $this->page('about');
        $own = $this->section($page, 'banner', 0);
        $foreign = $this->section($this->page('other'), 'banner', 0);

        $this->action($this->admin, 'save', $this->form(['id' => $page->id, 'title' => 'Changed', 'slug' => 'about', 'sections' => [
            ['id' => $foreign->id, 'type' => 'rich', 'enabled' => true],
        ]]))->assertStatus(400)->assertJsonPath('error.code', 'BAD_REQUEST');
        $this->action($this->admin, 'save', $this->form(['id' => $page->id, 'title' => 'Changed', 'slug' => 'about', 'sections' => [
            ['id' => $own->id, 'type' => 'banner', 'enabled' => true],
            ['id' => $own->id, 'type' => 'banner', 'enabled' => true],
        ]]))->assertStatus(400);

        $this->assertSame('about', $page->fresh()->title);
        $this->assertSame('banner', $foreign->fresh()->type);
        $this->assertSame(1, $page->sections()->count());
    }

    public function test_a_department_user_writes_only_their_departments_pages(): void
    {
        $main = $this->page('about');
        $cba = $this->page('labs', 11);

        $response = $this->action($this->cit, 'save', $this->form(['title' => 'Labs', 'departmentId' => 11]))->assertOk();
        $this->assertSame(10, Page::query()->findOrFail($response->json('data.id'))->department_id);

        foreach ([$main, $cba] as $page) {
            $this->action($this->cit, 'save', $this->form(['id' => $page->id]))->assertStatus(403);
            $this->action($this->cit, 'delete', ['id' => $page->id])->assertStatus(403);
            $this->action($this->cit, 'assignRole', ['id' => $page->id, 'assigned' => true])->assertStatus(403);
        }
        $this->assertSame(3, Page::query()->count());
        $this->action($this->cit, 'save', $this->form(['id' => 999]))->assertStatus(404);
    }

    public function test_a_reserved_slug_is_refused_on_the_main_site_and_allowed_for_a_department(): void
    {
        $this->action($this->admin, 'save', $this->form(['slug' => 'downloads']))
            ->assertStatus(400)->assertJsonPath('error.fields.slug.0', 'The site itself uses this address. Choose another slug.');
        $this->action($this->admin, 'save', $this->form(['slug' => 'Downloads', 'departmentId' => 10]))->assertOk();
        $this->assertSame(['downloads'], Page::query()->where('department_id', 10)->pluck('slug')->all());

        // A title that slugifies to a reserved name gets the next free slug instead of an error.
        $response = $this->action($this->admin, 'save', $this->form(['title' => 'Contact']))->assertOk();
        $this->assertSame('contact-1', Page::query()->findOrFail($response->json('data.id'))->slug);
    }

    public function test_a_slug_is_unique_within_its_scope(): void
    {
        $about = $this->page('about');
        $this->page('about', 10);

        $this->action($this->admin, 'save', $this->form(['slug' => 'about']))
            ->assertStatus(400)->assertJsonPath('error.fields.slug.0', 'Another page already uses this slug.');
        $this->action($this->admin, 'save', $this->form(['slug' => 'about', 'departmentId' => 11]))->assertOk();
        $this->action($this->admin, 'save', $this->form(['slug' => '!!!']))->assertStatus(400)->assertJsonStructure(['error' => ['fields' => ['slug']]]);

        // Saving a Page under its own slug is not a clash; a slug derived from the title steps aside.
        $this->action($this->admin, 'save', $this->form(['id' => $about->id, 'slug' => 'about']))->assertOk();
        $response = $this->action($this->admin, 'save', $this->form(['title' => 'About']))->assertOk();
        $this->assertSame('about-1', Page::query()->findOrFail($response->json('data.id'))->slug);
    }

    public function test_an_org_chart_section_is_a_field_error_on_a_main_site_page(): void
    {
        $sections = [['type' => 'banner', 'enabled' => true], ['type' => 'org-chart', 'enabled' => true]];

        $this->action($this->admin, 'save', $this->form(['sections' => $sections]))
            ->assertStatus(400)->assertJsonStructure(['error' => ['fields' => ['sections.1.type']]]);
        $this->action($this->admin, 'save', $this->form(['departmentId' => 10, 'sections' => $sections]))->assertOk();
    }

    public function test_section_input_is_validated_per_field(): void
    {
        $bad = fn (array $section): TestResponse => $this->action($this->admin, 'save', $this->form(['sections' => [$section]]))->assertStatus(400);

        $bad(['type' => 'hero', 'enabled' => true])->assertJsonPath('error.fields', ['sections.0.type' => ['Choose a section type.']]);
        $bad(['type' => 'banner'])->assertJsonStructure(['error' => ['fields' => ['sections.0.enabled']]]);
        $bad(['type' => 'banner', 'enabled' => true, 'settings' => ['title' => str_repeat('x', 161)]])->assertJsonStructure(['error' => ['fields' => ['sections.0.settings.title']]]);
        $bad(['id' => 'one', 'type' => 'banner', 'enabled' => true])->assertJsonStructure(['error' => ['fields' => ['sections.0.id']]]);
        $this->action($this->admin, 'save', $this->form(['sections' => 'nope']))->assertStatus(400)->assertJsonStructure(['error' => ['fields' => ['sections']]]);
        $this->action($this->admin, 'save', $this->form(['status' => 'scheduled']))->assertStatus(400)->assertJsonPath('error.fields.status.0', 'Choose Draft or Published.');
        $this->action($this->admin, 'save', $this->form(['title' => '']))->assertStatus(400)->assertJsonPath('error.fields.title.0', 'The title is required.');
        $this->assertSame(0, Page::query()->count());
    }

    public function test_org_chart_and_departments_headings_are_validated_and_trimmed(): void
    {
        foreach (['org-chart', 'departments'] as $type) {
            $this->action($this->admin, 'save', $this->form([
                'departmentId' => 10,
                'sections' => [['type' => 'banner', 'enabled' => true], ['type' => $type, 'enabled' => true, 'settings' => ['heading' => str_repeat('x', 121)]]],
            ]))->assertStatus(400)->assertJsonStructure(['error' => ['fields' => ['sections.1.settings.heading']]]);
        }
        $this->assertSame(0, Page::query()->count());

        $response = $this->action($this->admin, 'save', $this->form([
            'departmentId' => 10,
            'sections' => [
                ['type' => 'org-chart', 'enabled' => true, 'settings' => ['heading' => '  Our people ', 'limit' => 5]],
                ['type' => 'departments', 'enabled' => true, 'settings' => ['heading' => 'Our schools']],
            ],
        ]))->assertOk();

        $sections = Page::query()->findOrFail($response->json('data.id'))->sections()->get();
        $this->assertSame(['heading' => 'Our people'], $sections[0]->settings);
        $this->assertSame(['heading' => 'Our schools'], $sections[1]->settings);
    }

    public function test_legacy_markdown_in_a_section_keeps_its_indentation_and_trailing_newlines(): void
    {
        $markdown = "    indented code\n\nA paragraph.\n\n";

        $response = $this->action($this->admin, 'save', $this->form(['sections' => [['type' => 'rich', 'enabled' => true, 'content' => $markdown]]]))->assertOk();

        $this->assertSame($markdown, PageSection::query()->where('page_id', $response->json('data.id'))->value('content'));
    }

    public function test_a_multipart_form_sends_the_sections_as_json_and_stores_the_page_image(): void
    {
        $form = ['title' => 'With image', 'status' => 'draft', 'sections' => json_encode([['type' => 'rich', 'enabled' => true, 'content' => '  kept as typed']])];

        $this->actingAs($this->admin)->post('/_actions/pages.save', $form + ['image' => UploadedFile::fake()->image('a.png', 40, 30)], ['Accept' => 'application/json'])->assertOk();
        $page = Page::query()->where('title', 'With image')->firstOrFail();
        $this->assertStringStartsWith('pages/', (string) $page->image_path);
        $this->assertSame('  kept as typed', $page->sections()->firstOrFail()->content);

        $this->actingAs($this->admin)->post('/_actions/pages.save', ['id' => (string) $page->id, 'slug' => $page->slug, 'removeImage' => 'true'] + $form, ['Accept' => 'application/json'])->assertOk();
        $this->assertNull($page->fresh()->image_path);

        $this->actingAs($this->admin)->post('/_actions/pages.save', ['title' => 'Bad file', 'image' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')] + $form, ['Accept' => 'application/json'])
            ->assertStatus(400)->assertJsonStructure(['error' => ['fields' => ['image']]]);
    }

    public function test_deleting_a_page_removes_its_sections_and_gives_up_its_role(): void
    {
        $home = $this->page('home');
        $this->section($home, 'banner', 0);
        PageRoles::assignHome($home->id);
        $landing = $this->page('welcome', 10);
        PageRoles::assignLanding(10, $landing->id);

        $this->action($this->admin, 'delete', ['id' => $home->id])->assertOk()->assertJsonPath('data.id', $home->id);
        $this->action($this->cit, 'delete', ['id' => $landing->id])->assertOk();

        $this->assertSame(0, Page::query()->count());
        $this->assertSame(0, PageSection::query()->count());
        $this->assertNull(PageRoles::homePageId());
        $this->assertNull(Department::query()->findOrFail(10)->landing_page_id);
    }

    public function test_a_published_page_can_be_given_and_lose_its_scopes_role(): void
    {
        $home = $this->page('home');
        $draft = $this->page('draft', null, Page::DRAFT);
        $landing = $this->page('welcome', 10);

        $this->action($this->admin, 'assignRole', ['id' => $home->id, 'assigned' => true])->assertOk()->assertJsonPath('data.role', 'home');
        $this->action($this->cit, 'assignRole', ['id' => $landing->id, 'assigned' => true])->assertOk()->assertJsonPath('data.role', 'landing');
        $this->action($this->admin, 'assignRole', ['id' => $draft->id, 'assigned' => true])->assertStatus(400)->assertJsonPath('error.message', 'Publish the page first.');
        $this->assertSame($home->id, PageRoles::homePageId());
        $this->assertSame($landing->id, Department::query()->findOrFail(10)->landing_page_id);

        // Taking the role from a Page that does not hold it changes nothing.
        $this->action($this->admin, 'assignRole', ['id' => $draft->id, 'assigned' => false])->assertOk()->assertJsonPath('data.role', null);
        $this->assertSame($home->id, PageRoles::homePageId());
        $this->action($this->admin, 'assignRole', ['id' => $home->id, 'assigned' => false])->assertOk();
        $this->assertNull(PageRoles::homePageId());
    }

    public function test_moving_a_page_to_another_scope_gives_up_its_role(): void
    {
        $landing = $this->page('welcome', 10);
        PageRoles::assignLanding(10, $landing->id);

        $this->action($this->admin, 'save', $this->form(['id' => $landing->id, 'slug' => 'welcome', 'departmentId' => 11]))->assertOk();

        $this->assertSame(11, $landing->fresh()->department_id);
        $this->assertNull(Department::query()->findOrFail(10)->landing_page_id);
        $this->assertNull(Department::query()->findOrFail(11)->landing_page_id);
    }

    public function test_a_save_that_only_changes_sections_moves_the_pages_updated_at(): void
    {
        $page = $this->page('about');
        Page::query()->whereKey($page->id)->update(['updated_at' => '2026-01-01 00:00:00']);

        $this->action($this->admin, 'save', $this->form(['id' => $page->id, 'title' => 'about', 'slug' => 'about', 'sections' => [['type' => 'departments', 'enabled' => true]]]))->assertOk();

        $this->assertTrue($page->fresh()->updated_at->isAfter('2026-01-02'));
    }
}
