<?php

namespace Tests\Feature\Admin\Pages;

use App\Content\Blocks\DocumentContext;
use App\Content\Blocks\Registry;
use App\Content\Content;
use App\Models\Department;
use App\Models\Page;
use App\Models\PageSection;
use App\Models\User;
use App\Pages\PageRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use Tests\Unit\Content\Fakes\PageOnlyProbeBlock;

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
        return ['title' => 'About us', 'status' => 'published', 'departmentId' => null, ...$over];
    }

    private function page(string $slug, ?int $departmentId = null, string $status = Page::PUBLISHED): Page
    {
        return Page::query()->create(['title' => $slug, 'slug' => $slug, 'status' => $status, 'department_id' => $departmentId]);
    }

    /** An old section row (kept beside the document, never written by `pages.save`). */
    private function section(Page $page, string $type, int $position, array $over = []): PageSection
    {
        return PageSection::query()->create(['page_id' => $page->id, 'type' => $type, 'position' => $position, ...$over]);
    }

    /** A Block document as `pages.save` receives it. */
    private static function document(array $blocks): string
    {
        return (string) json_encode(['type' => 'sic-blocks', 'version' => 1, 'blocks' => $blocks]);
    }

    public function test_signed_out_calls_are_unauthorized(): void
    {
        foreach (['save', 'delete', 'assignRole', 'preview'] as $name) {
            $this->action(null, $name)->assertStatus(401)->assertJsonPath('error.code', 'UNAUTHORIZED');
        }
    }

    public function test_a_superadmin_creates_a_main_site_page_and_the_result_has_no_sections(): void
    {
        $json = self::document([['id' => 'a1', 'type' => 'paragraph', 'props' => ['text' => 'Founded in 1949.']]]);

        $response = $this->action($this->admin, 'save', $this->form(['content' => $json]))->assertOk();

        $this->assertSame(['id', 'slug', 'imageUrl'], array_keys($response->json('data')));
        $page = Page::query()->findOrFail($response->json('data.id'));
        $this->assertSame(['About us', 'about-us', Page::PUBLISHED, null], [$page->title, $page->slug, $page->status, $page->department_id]);
        $this->assertStringContainsString('Founded in 1949', $page->search_text);
        $this->assertSame(0, PageSection::query()->count());
    }

    public function test_a_page_stores_its_content_document_normalised_with_its_search_text(): void
    {
        $json = self::document([['id' => 'a1', 'type' => 'paragraph', 'props' => ['text' => 'Founded in **1949**.', 'junk' => 1]]]);

        $response = $this->action($this->admin, 'save', $this->form(['content' => $json]))->assertOk();

        $page = Page::query()->findOrFail($response->json('data.id'));
        $stored = Content::forStorage($json, DocumentContext::Page);
        $this->assertSame($stored->value, $page->content);
        $this->assertSame($stored->searchText, $page->search_text);
        $this->assertStringContainsString('Founded in 1949', $page->search_text);
        $this->assertStringNotContainsString('junk', (string) $page->content);

        // Emptied (`''` or null): no document and no search text.
        foreach (['', null] as $empty) {
            Page::query()->whereKey($page->id)->update(['content' => $json, 'search_text' => 'Founded']);
            $this->action($this->admin, 'save', $this->form(['id' => $page->id, 'slug' => $page->slug, 'content' => $empty]))->assertOk();
            $fresh = $page->fresh();
            $this->assertNull($fresh->content);
            $this->assertSame('', $fresh->search_text);
        }
    }

    public function test_an_invalid_content_document_is_a_field_error_and_changes_nothing(): void
    {
        $page = $this->page('about');
        $kept = $this->section($page, 'banner', 0);
        $nested = ['id' => 's1', 'type' => 'section', 'props' => (object) [], 'children' => [
            ['id' => 's2', 'type' => 'section', 'props' => (object) [], 'children' => [['id' => 'a1', 'type' => 'paragraph', 'props' => ['text' => 'Hi']]]],
        ]];

        foreach ([self::document([['id' => 'x1', 'type' => 'nope', 'props' => (object) []]]), self::document([$nested])] as $content) {
            $this->action($this->admin, 'save', $this->form(['id' => $page->id, 'title' => 'Changed', 'slug' => 'about', 'content' => $content]))
                ->assertStatus(400)->assertJsonStructure(['error' => ['fields' => ['content']]]);
        }

        $fresh = $page->fresh();
        $this->assertSame(['about', null, ''], [$fresh->title, $fresh->content, $fresh->search_text]);
        $this->assertSame([$kept->id], $page->sections()->pluck('id')->all());
    }

    public function test_a_page_only_block_is_accepted_on_a_page_and_refused_in_a_post(): void
    {
        Registry::fake([PageOnlyProbeBlock::TYPE => PageOnlyProbeBlock::class]);
        try {
            $json = self::document([['id' => 'p1', 'type' => PageOnlyProbeBlock::TYPE, 'props' => ['heading' => 'Only here']]]);

            $response = $this->action($this->admin, 'save', $this->form(['content' => $json]))->assertOk();
            $this->assertStringContainsString('"type":"probe"', (string) Page::query()->findOrFail($response->json('data.id'))->content);

            $this->actingAs($this->admin)->postJson('/_actions/posts.create', [
                'title' => 'Probe post', 'content' => $json, 'type' => 'article', 'isFeatured' => false, 'hideAuthor' => false, 'isHidden' => false,
            ])->assertStatus(400)->assertJsonStructure(['error' => ['fields' => ['content']]]);
        } finally {
            Registry::restore();
        }
    }

    public function test_an_absent_content_keeps_the_stored_document(): void
    {
        $json = self::document([['id' => 'a1', 'type' => 'paragraph', 'props' => ['text' => 'Kept words']]]);
        $page = $this->page('about');
        Page::query()->whereKey($page->id)->update(['content' => $json, 'search_text' => 'Kept words']);

        $this->action($this->admin, 'save', $this->form(['id' => $page->id, 'title' => 'Changed', 'slug' => 'about']))->assertOk();

        $fresh = $page->fresh();
        $this->assertSame(['Changed', $json, 'Kept words'], [$fresh->title, $fresh->content, $fresh->search_text]);
    }

    public function test_a_sent_sections_key_is_ignored_and_the_stored_rows_are_kept(): void
    {
        $page = $this->page('about');
        $kept = $this->section($page, 'rich', 0, ['content' => 'Old words', 'search_text' => 'Old words']);
        $json = self::document([['id' => 'a1', 'type' => 'paragraph', 'props' => ['text' => 'New words']]]);

        // An old editor's list: neither refused nor read.
        $response = $this->action($this->admin, 'save', $this->form(['id' => $page->id, 'slug' => 'about', 'content' => $json, 'sections' => [
            ['id' => $kept->id, 'type' => 'rich', 'enabled' => false, 'content' => 'Changed'],
            ['type' => 'banner', 'enabled' => true],
        ]]))->assertOk();

        $response->assertJsonMissingPath('data.sections');
        $this->assertSame([$kept->id], $page->sections()->pluck('id')->all());
        $this->assertSame(['Old words', true], [$kept->fresh()->content, $kept->fresh()->is_enabled]);
        $this->assertSame(Content::forStorage($json, DocumentContext::Page)->value, $page->fresh()->content);
        // A list that is not even a list is ignored as well.
        $this->action($this->admin, 'save', $this->form(['id' => $page->id, 'slug' => 'about', 'sections' => 'nope']))->assertOk();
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
        $response = $this->action($this->admin, 'save', $this->form(['title' => 'Downloads']))->assertOk();
        $this->assertSame('downloads-1', Page::query()->findOrFail($response->json('data.id'))->slug);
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

    public function test_an_org_chart_block_is_a_content_error_on_a_main_site_page_and_saves_on_a_department_page(): void
    {
        $content = self::document([
            ['id' => 'p1', 'type' => 'paragraph', 'props' => ['text' => 'Our people.']],
            ['id' => 'o1', 'type' => 'org-chart', 'props' => ['heading' => 'Leadership']],
            ['id' => 'd1', 'type' => 'department-cards', 'props' => (object) []],
        ]);
        $form = $this->form(['content' => $content]);

        $this->action($this->admin, 'save', $form)
            ->assertStatus(400)->assertJsonPath('error.fields.content', ["Org chart 2: This element can only be used on a Department's Page."]);
        $this->assertSame(0, Page::query()->count());

        $saved = $this->action($this->admin, 'save', [...$form, 'departmentId' => 10])->assertOk();
        $this->assertStringContainsString('"type":"org-chart"', (string) Page::query()->findOrFail($saved->json('data.id'))->content);

        // Department cards belong anywhere.
        $cards = [...$form, 'title' => 'Schools', 'content' => self::document([['id' => 'd1', 'type' => 'department-cards', 'props' => (object) []]])];
        $this->action($this->admin, 'save', $cards)->assertOk();
    }

    public function test_the_page_fields_are_validated(): void
    {
        $this->action($this->admin, 'save', $this->form(['status' => 'scheduled']))->assertStatus(400)->assertJsonPath('error.fields.status.0', 'Choose Draft or Published.');
        $this->action($this->admin, 'save', $this->form(['title' => '']))->assertStatus(400)->assertJsonPath('error.fields.title.0', 'The title is required.');
        $this->assertSame(0, Page::query()->count());
    }

    public function test_legacy_markdown_content_keeps_its_indentation_and_trailing_newlines(): void
    {
        $markdown = "    indented code\n\nA paragraph.\n\n";

        $response = $this->action($this->admin, 'save', $this->form(['content' => $markdown]))->assertOk();

        $this->assertSame($markdown, Page::query()->whereKey($response->json('data.id'))->value('content'));
    }

    public function test_a_multipart_form_sends_the_content_as_a_string_field_with_the_page_image(): void
    {
        $json = self::document([['id' => 'a1', 'type' => 'paragraph', 'props' => ['text' => 'With a picture']]]);
        $form = ['title' => 'Multipart', 'status' => 'draft', 'content' => "  kept as typed\n"];

        $this->actingAs($this->admin)->post('/_actions/pages.save', $form + ['image' => UploadedFile::fake()->image('a.png', 40, 30)], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonMissingPath('data.sections');
        $page = Page::query()->where('title', 'Multipart')->firstOrFail();
        $this->assertStringStartsWith('pages/', (string) $page->image_path);
        $this->assertSame("  kept as typed\n", $page->content);

        $this->actingAs($this->admin)->post('/_actions/pages.save', ['id' => (string) $page->id, 'slug' => $page->slug, 'content' => $json] + $form, ['Accept' => 'application/json'])->assertOk();
        $this->assertSame(Content::forStorage($json, DocumentContext::Page)->value, $page->fresh()->content);

        $this->actingAs($this->admin)->post('/_actions/pages.save', ['id' => (string) $page->id, 'slug' => $page->slug, 'removeImage' => 'true'] + $form, ['Accept' => 'application/json'])->assertOk();
        $this->assertNull($page->fresh()->image_path);

        $this->actingAs($this->admin)->post('/_actions/pages.save', ['title' => 'Bad file', 'image' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')] + $form, ['Accept' => 'application/json'])
            ->assertStatus(400)->assertJsonStructure(['error' => ['fields' => ['image']]]);
    }

    public function test_deleting_a_page_removes_its_old_sections(): void
    {
        $about = $this->page('about');
        $this->section($about, 'banner', 0);

        $this->action($this->admin, 'delete', ['id' => $about->id])->assertOk()->assertJsonPath('data.id', $about->id);

        $this->assertSame(0, Page::query()->count());
        $this->assertSame(0, PageSection::query()->count());
    }

    public function test_a_root_page_cannot_be_deleted_until_another_page_takes_its_role(): void
    {
        $home = $this->page('home');
        PageRoles::assignHome($home->id);
        $landing = $this->page('welcome', 10);
        PageRoles::assignLanding(10, $landing->id);

        $this->action($this->admin, 'delete', ['id' => $home->id])->assertStatus(409)
            ->assertJsonPath('error.message', 'The home page cannot be deleted. To replace it, open another Main site page and choose “Use as the home page”.');
        $this->action($this->cit, 'delete', ['id' => $landing->id])->assertStatus(409);
        $this->assertSame(2, Page::query()->count());

        // Another Page takes the role over; the old one is then an ordinary Page.
        $next = $this->page('new-home');
        $this->action($this->admin, 'assignRole', ['id' => $next->id, 'assigned' => true])->assertOk()->assertJsonPath('data.role', 'home');
        $this->action($this->admin, 'delete', ['id' => $home->id])->assertOk();
        $this->assertSame($next->id, PageRoles::homePageId());
    }

    public function test_a_published_page_takes_its_scopes_role_which_is_never_just_removed(): void
    {
        $home = $this->page('home');
        $draft = $this->page('draft', null, Page::DRAFT);
        $landing = $this->page('welcome', 10);

        $this->action($this->admin, 'assignRole', ['id' => $home->id, 'assigned' => true])->assertOk()->assertJsonPath('data.role', 'home');
        $this->action($this->cit, 'assignRole', ['id' => $landing->id, 'assigned' => true])->assertOk()->assertJsonPath('data.role', 'landing');
        $this->action($this->admin, 'assignRole', ['id' => $draft->id, 'assigned' => true])->assertStatus(400)->assertJsonPath('error.message', 'Publish the page first.');
        $this->assertSame($home->id, PageRoles::homePageId());
        $this->assertSame($landing->id, Department::query()->findOrFail(10)->landing_page_id);

        // Taking the role from a Page that does not hold it changes nothing; from its holder it is refused.
        $this->action($this->admin, 'assignRole', ['id' => $draft->id, 'assigned' => false])->assertOk()->assertJsonPath('data.role', null);
        $this->action($this->admin, 'assignRole', ['id' => $home->id, 'assigned' => false])->assertStatus(409);
        $this->action($this->cit, 'assignRole', ['id' => $landing->id, 'assigned' => false])->assertStatus(409);
        $this->assertSame($home->id, PageRoles::homePageId());
        $this->assertSame($landing->id, Department::query()->findOrFail(10)->landing_page_id);
    }

    public function test_a_root_page_stays_published_and_in_its_scope(): void
    {
        $home = $this->page('home');
        PageRoles::assignHome($home->id);
        $landing = $this->page('welcome', 10);
        PageRoles::assignLanding(10, $landing->id);

        $this->action($this->admin, 'save', $this->form(['id' => $home->id, 'slug' => 'home', 'status' => 'draft', 'departmentId' => 10]))
            ->assertStatus(400)
            ->assertJsonPath('error.fields.status.0', 'The home page stays published.')
            ->assertJsonPath('error.fields.departmentId.0', 'The home page stays on the Main site.');
        $this->action($this->admin, 'save', $this->form(['id' => $landing->id, 'slug' => 'welcome', 'departmentId' => 11]))
            ->assertStatus(400)->assertJsonPath('error.fields.departmentId.0', 'A department page stays in its department.');
        $this->assertSame(Page::PUBLISHED, $home->fresh()->status);
        $this->assertSame(10, $landing->fresh()->department_id);

        // Everything else saves as usual.
        $this->action($this->admin, 'save', $this->form(['id' => $home->id, 'slug' => 'home', 'title' => 'Welcome']))->assertOk();
        $this->assertSame('Welcome', $home->fresh()->title);
    }

    public function test_a_save_that_only_changes_the_content_moves_the_pages_updated_at(): void
    {
        $page = $this->page('about');
        Page::query()->whereKey($page->id)->update(['updated_at' => '2026-01-01 00:00:00']);

        $content = self::document([['id' => 'd1', 'type' => 'department-cards', 'props' => (object) []]]);
        $this->action($this->admin, 'save', $this->form(['id' => $page->id, 'title' => 'about', 'slug' => 'about', 'content' => $content]))->assertOk();

        $this->assertTrue($page->fresh()->updated_at->isAfter('2026-01-02'));
    }
}
