<?php

namespace Tests\Feature\Storage;

use App\Storage\Storage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Unit\Storage\UsesUploadsDisk;

/** `media.list`: the Rich content images uploaded earlier, for "Choose from uploads" in the editor. */
class MediaLibraryTest extends TestCase
{
    use RefreshDatabase;
    use UsesUploadsDisk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useLocalUploads();
    }

    /** A stored file `$key`, last modified `$ago` seconds ago. */
    private function file(string $key, int $ago): void
    {
        $path = Storage::resolve($key);
        @mkdir(dirname($path), 0775, true);
        file_put_contents($path, 'x');
        touch($path, time() - $ago);
    }

    private function keys(array $items): array
    {
        return array_column($items, 'key');
    }

    public function test_it_lists_inline_image_originals_newest_first_without_variants_or_other_files(): void
    {
        $this->file('posts/inline/old.webp', 300);
        $this->file('posts/inline/new.webp', 10);
        $this->file('posts/inline/new.w640.webp', 10);
        $this->file('posts/inline/new.w960.webp', 10);
        $this->file('posts/inline/upload.webp.abc123.part', 5);
        $this->file('posts/inline/notes.txt', 5);
        $this->file('posts/highlight.webp', 5);
        $this->file('members/portrait.webp', 5);

        $this->actingAsSuperadmin();
        $data = $this->postAction('media.list')->assertOk()->json('data');

        $this->assertSame(['posts/inline/new.webp', 'posts/inline/old.webp'], $this->keys($data['items']));
        $this->assertNull($data['next']);
        $first = $data['items'][0];
        $this->assertStringEndsWith('posts/inline/new.webp', $first['url']);
        // The smallest stored variant is the thumbnail.
        $this->assertStringEndsWith('posts/inline/new.w640.webp', $first['thumbUrl']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $first['uploadedAt']);
    }

    public function test_it_pages_with_a_cursor_searches_by_file_name_and_caps_the_limit(): void
    {
        foreach (range(1, 5) as $n) {
            $this->file("posts/inline/campus-{$n}.webp", 100 - $n);
        }
        $this->file('posts/inline/seal.webp', 500);

        $this->actingAsDepartmentUser();
        $first = $this->postAction('media.list', ['limit' => 2])->assertOk()->json('data');
        $this->assertSame(['posts/inline/campus-5.webp', 'posts/inline/campus-4.webp'], $this->keys($first['items']));
        $this->assertNotNull($first['next']);
        $second = $this->postAction('media.list', ['limit' => 2, 'cursor' => $first['next']])->assertOk()->json('data');
        $this->assertSame(['posts/inline/campus-3.webp', 'posts/inline/campus-2.webp'], $this->keys($second['items']));

        $found = $this->postAction('media.list', ['q' => 'SEAL'])->assertOk()->json('data');
        $this->assertSame(['posts/inline/seal.webp'], $this->keys($found['items']));

        // A limit above the cap is served at the cap.
        $this->assertCount(6, $this->postAction('media.list', ['limit' => 10_000])->assertOk()->json('data.items'));
        $this->postAction('media.list', ['cursor' => 'not-a-cursor'])->assertStatus(400);
    }

    public function test_signed_out_callers_are_refused(): void
    {
        $this->postAction('media.list')->assertUnauthorized();
    }
}
