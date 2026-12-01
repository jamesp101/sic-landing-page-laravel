<?php

namespace Tests\Unit\Admin\Core;

use App\Admin\FormValues;
use App\Models\Page;
use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The edit form islands declare the values they start from (`PostValues`, `PageFormValues`); the keys must be the mapper's keys. */
class FormValuesTest extends TestCase
{
    // FormValues::footer reads the `site_details` setting.
    use RefreshDatabase;

    /** Keys of `interface <name> { … }` declared in an island. */
    private function interfaceKeys(string $island, string $name): array
    {
        $source = (string) file_get_contents(base_path("resources/js/components/admin/{$island}.svelte"));
        $this->assertSame(1, preg_match("/interface {$name} \\{(.*?)\\n    \\}/s", $source, $body), "{$name} not found in {$island}");
        preg_match_all('/^\s+(\w+)\??:/m', $body[1], $keys);

        return $keys[1];
    }

    private function assertSameKeys(array $expected, array $actual): void
    {
        sort($expected);
        sort($actual);
        $this->assertSame($expected, $actual);
    }

    public function test_post_values_have_the_keys_of_the_post_form_island(): void
    {
        $post = (new Post)->forceFill(['id' => 3, 'title' => 'T', 'slug' => 't', 'content' => 'C', 'type' => 'event']);

        $this->assertSameKeys($this->interfaceKeys('posts/PostForm', 'PostValues'), array_keys(FormValues::post($post)));
    }

    public function test_page_values_have_the_keys_of_the_page_editor_island(): void
    {
        $page = (new Page)->forceFill(['id' => 3, 'title' => 'T', 'slug' => 't', 'status' => 'draft']);

        $values = FormValues::page($page, null);
        $this->assertSameKeys($this->interfaceKeys('pages/PageEditor', 'PageFormValues'), array_keys($values));
        $this->assertArrayNotHasKey('sections', $values);
    }

    public function test_footer_values_have_the_keys_of_the_footer_form_island(): void
    {
        $this->assertSameKeys($this->interfaceKeys('footer/FooterForm', 'FooterValues'), array_keys(FormValues::footer()));
    }

    public function test_page_values_use_empty_text_for_missing_seo_fields_and_content(): void
    {
        $page = (new Page)->forceFill(['id' => 3, 'title' => 'T', 'slug' => 't', 'status' => 'published']);

        $values = FormValues::page($page, 'home');
        $this->assertSame(['', '', null, 'home', ''], [$values['seoTitle'], $values['seoDescription'], $values['imageUrl'], $values['role'], $values['content']]);
    }

    public function test_page_values_return_the_stored_content_as_stored(): void
    {
        $content = '{"type":"sic-blocks","version":1,"blocks":[]}';
        $page = (new Page)->forceFill(['id' => 3, 'title' => 'T', 'slug' => 't', 'status' => 'draft', 'content' => $content]);

        $this->assertSame($content, FormValues::page($page, null)['content']);
    }

    public function test_post_values_format_instants_as_iso_strings(): void
    {
        $post = (new Post)->forceFill([
            'id' => 3, 'title' => 'T', 'slug' => 't', 'content' => 'C', 'type' => 'event',
            'start_date' => '2026-05-01 08:30:00', 'end_date' => null, 'is_featured' => true, 'hide_author' => false,
        ]);

        $values = FormValues::post($post);
        $this->assertSame('2026-05-01T08:30:00.000000Z', $values['startDate']);
        $this->assertNull($values['endDate']);
        $this->assertNull($values['highlightImageUrl']);
    }
}
