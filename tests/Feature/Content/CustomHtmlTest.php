<?php

namespace Tests\Feature\Content;

use App\Content\Content;
use App\Models\Department;
use App\Models\Page;
use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Custom HTML (`html` Blocks): only a Superadmin adds or changes one; anyone may save a document that keeps it. */
class CustomHtmlTest extends TestCase
{
    use RefreshDatabase;

    private Department $cit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cit = Department::query()->forceCreate(['name' => 'College of IT', 'slug' => 'cit']);
    }

    /** A Block document with an `html` Block (`$html` null: none) and a heading. */
    private static function document(?string $html, string $heading = 'Hello'): string
    {
        return json_encode(['type' => 'sic-blocks', 'version' => 1, 'blocks' => [
            ['id' => 'h1', 'type' => 'heading', 'props' => ['text' => $heading, 'level' => 2, 'align' => 'inherit', 'color' => '']],
            ...($html === null ? [] : [['id' => 'x1', 'type' => 'html', 'props' => ['html' => $html]]]),
        ]], JSON_THROW_ON_ERROR);
    }

    private function postInput(string $content, array $over = []): array
    {
        return ['title' => 'A post', 'content' => $content, 'type' => 'article', 'departmentId' => $this->cit->id,
            'isFeatured' => false, 'hideAuthor' => false, 'isHidden' => false, ...$over];
    }

    public function test_the_rule_compares_ids_and_props_and_ignores_removal(): void
    {
        $with = self::document('<b>a</b>');
        $this->assertTrue(Content::htmlChanges($with, null));
        $this->assertFalse(Content::htmlChanges($with, $with));
        $this->assertFalse(Content::htmlChanges(self::document('<b>a</b>', 'Other heading'), $with));
        $this->assertTrue(Content::htmlChanges(self::document('<b>b</b>'), $with));
        $this->assertFalse(Content::htmlChanges(self::document(null), $with));
    }

    public function test_a_department_user_cannot_add_custom_html_to_a_post_but_keeps_an_existing_one(): void
    {
        $this->actingAsDepartmentUser($this->cit);
        $this->postAction('posts.create', $this->postInput(self::document('<b>new</b>')))
            ->assertStatus(400)->assertJsonPath('error.fields.content.0', Content::HTML_SUPERADMIN_ONLY);
        $this->assertSame(0, Post::query()->count());

        // A Superadmin adds it; the Department user then edits the rest of the Post.
        $this->actingAsSuperadmin();
        $id = $this->postAction('posts.create', $this->postInput(self::document('<b>kept</b>')))->assertOk()->json('data.id');
        $this->actingAsDepartmentUser($this->cit);
        $this->postAction('posts.update', $this->postInput(self::document('<b>kept</b>', 'Edited'), ['id' => $id, 'slug' => 'a-post']))->assertOk();
        $this->assertStringContainsString('Edited', (string) Post::query()->findOrFail($id)->content);
        $this->postAction('posts.update', $this->postInput(self::document('<b>changed</b>'), ['id' => $id, 'slug' => 'a-post']))
            ->assertStatus(400)->assertJsonPath('error.fields.content.0', Content::HTML_SUPERADMIN_ONLY);
        $this->assertStringContainsString('kept', (string) Post::query()->findOrFail($id)->content);
    }

    public function test_the_same_rule_holds_for_pages(): void
    {
        $page = Page::query()->create(['title' => 'Labs', 'slug' => 'labs', 'status' => Page::PUBLISHED, 'department_id' => $this->cit->id]);
        $form = fn (string $content) => ['id' => $page->id, 'title' => 'Labs', 'slug' => 'labs', 'status' => 'published',
            'departmentId' => $this->cit->id, 'content' => $content];

        $this->actingAsDepartmentUser($this->cit);
        $this->postAction('pages.save', $form(self::document('<b>new</b>')))
            ->assertStatus(400)->assertJsonPath('error.fields.content.0', Content::HTML_SUPERADMIN_ONLY);

        $this->actingAsSuperadmin();
        $this->postAction('pages.save', $form(self::document('<b>new</b>')))->assertOk();
        $this->actingAsDepartmentUser($this->cit);
        $this->postAction('pages.save', $form(self::document('<b>new</b>', 'Renamed')))->assertOk();
        $this->get('/departments/cit/labs')->assertOk()->assertSee('<b>new</b>', false);
    }
}
