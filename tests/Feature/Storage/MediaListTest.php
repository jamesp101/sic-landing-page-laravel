<?php

namespace Tests\Feature\Storage;

use App\Storage\Storage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Unit\Storage\UsesUploadsDisk;

class MediaListTest extends TestCase
{
    use RefreshDatabase;
    use UsesUploadsDisk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useLocalUploads();
    }

    /** Stores an image under `$key` modified `$ageSeconds` ago. */
    private function stored(string $key, int $ageSeconds, int $width = 40, int $height = 20): void
    {
        Storage::putBytes($key, $this->imageBytes($width, $height, 'webp'), 'image/webp');
        touch(Storage::resolve($key), time() - $ageSeconds);
    }

    private function keys(array $input = []): array
    {
        $response = $this->postAction('media.list', $input)->assertOk();

        return array_column($response->json('data.items'), 'key');
    }

    public function test_it_lists_content_image_originals_newest_first_with_url_size_date_and_smallest_variant(): void
    {
        $this->actingAsDepartmentUser();
        $this->stored('posts/inline/old.webp', 300);
        $this->stored('posts/inline/new.webp', 100, 80, 60);
        $this->stored('posts/inline/new.w640.webp', 100);
        $this->stored('posts/inline/new.w960.webp', 100);
        $this->stored('posts/highlight.webp', 10);
        $this->stored('carousels/slide.webp', 10);
        Storage::putBytes('posts/inline/notes.txt', 'x', 'text/plain');

        $response = $this->postAction('media.list')->assertOk();
        $this->assertSame(['posts/inline/new.webp', 'posts/inline/old.webp'], array_column($response->json('data.items'), 'key'));
        $first = $response->json('data.items.0');
        $this->assertSame('/storage/posts/inline/new.webp', $first['url']);
        $this->assertSame('/storage/posts/inline/new.w640.webp', $first['thumbUrl']);
        $this->assertSame([80, 60], [$first['width'], $first['height']]);
        $this->assertSame(gmdate('Y-m-d\TH:i:s\Z', filemtime(Storage::resolve('posts/inline/new.webp'))), $first['uploadedAt']);
        $this->assertSame('/storage/posts/inline/old.webp', $response->json('data.items.1.thumbUrl'));
        $this->assertNull($response->json('data.next'));
    }

    public function test_variants_are_never_listed(): void
    {
        $this->actingAsSuperadmin();
        $this->stored('posts/inline/a.webp', 50);
        $this->stored('posts/inline/a.w640.webp', 10);
        $this->stored('posts/inline/orphan.w960.webp', 10);

        $this->assertSame(['posts/inline/a.webp'], $this->keys());
    }

    public function test_the_search_matches_the_file_name_case_insensitively(): void
    {
        $this->actingAsSuperadmin();
        $this->stored('posts/inline/campus-Gate.webp', 30);
        $this->stored('posts/inline/library.webp', 20);

        $this->assertSame(['posts/inline/campus-Gate.webp'], $this->keys(['q' => 'GATE']));
        $this->assertSame([], $this->keys(['q' => 'inline']));
        $this->postAction('media.list', ['q' => str_repeat('a', 101)])->assertStatus(400);
    }

    public function test_the_cursor_pages_through_every_item_once(): void
    {
        $this->actingAsSuperadmin();
        foreach (['a', 'b', 'c', 'd', 'e'] as $i => $name) {
            $this->stored("posts/inline/{$name}.webp", 100 - $i * 10);
        }
        // Two files with the same time (c and f): ordered by key, across the page boundary.
        $this->stored('posts/inline/f.webp', 80);

        $seen = [];
        $cursor = null;
        $pages = 0;
        do {
            $data = $this->postAction('media.list', ['limit' => 2, 'cursor' => $cursor])->assertOk()->json('data');
            $this->assertLessThanOrEqual(2, count($data['items']));
            array_push($seen, ...array_column($data['items'], 'key'));
            $cursor = $data['next'];
            $pages++;
        } while ($cursor !== null && $pages < 10);

        $this->assertSame(array_map(fn ($n) => "posts/inline/{$n}.webp", ['e', 'd', 'c', 'f', 'b', 'a']), $seen);
        $this->assertSame(3, $pages);
        $this->postAction('media.list', ['cursor' => 'not-a-cursor'])->assertStatus(400);
    }

    public function test_the_limit_defaults_to_48_and_is_capped_at_96(): void
    {
        $this->actingAsSuperadmin();
        for ($i = 0; $i < 100; $i++) {
            Storage::putBytes(sprintf('posts/inline/i%03d.webp', $i), 'x', 'image/webp');
        }

        $default = $this->postAction('media.list')->assertOk()->json('data');
        $this->assertCount(48, $default['items']);
        $this->assertNotNull($default['next']);
        $this->assertNull($default['items'][0]['width']);
        $this->assertCount(96, $this->postAction('media.list', ['limit' => 500])->assertOk()->json('data.items'));
        $this->postAction('media.list', ['limit' => 0])->assertStatus(400);
    }

    public function test_a_signed_out_visitor_gets_401(): void
    {
        $this->stored('posts/inline/a.webp', 10);
        $this->postAction('media.list')->assertStatus(401);
    }
}
