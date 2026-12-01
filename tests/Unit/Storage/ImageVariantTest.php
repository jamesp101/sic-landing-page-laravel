<?php

namespace Tests\Unit\Storage;

use App\Storage\ImageVariant;
use App\Storage\Storage;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\TestCase;

class ImageVariantTest extends TestCase
{
    use UsesUploadsDisk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useLocalUploads();
    }

    private function image(int $width): string
    {
        return $this->imageBytes($width, intdiv($width, 2), 'webp');
    }

    private function widthOf(string $key): int
    {
        return $this->sizeOf(Storage::read($key)->contents())[0];
    }

    public function test_variant_of_scales_down_to_640_px_wide_and_never_up(): void
    {
        $this->assertSame(640, $this->sizeOf(ImageVariant::variantOf($this->image(1600), 640))[0]);
        $this->assertSame(300, $this->sizeOf(ImageVariant::variantOf($this->image(300), 640))[0]);
    }

    public function test_put_variants_of_writes_the_inline_variants_from_the_stored_file_and_logs_instead_of_throwing(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'sic-test-');
        file_put_contents($path, $this->image(1600));
        ImageVariant::putVariantsOf('posts/inline/p.webp', $path);
        $this->assertSame(640, $this->widthOf('posts/inline/p.w640.webp'));
        $this->assertSame(960, $this->widthOf('posts/inline/p.w960.webp'));

        Log::spy();
        file_put_contents($path, 'not an image');
        ImageVariant::putVariantsOf('posts/inline/q.webp', $path);
        @unlink($path);
        ImageVariant::putVariantsOf('posts/inline/r.webp', $path);
        Log::shouldHaveReceived('error')->with('Image variant failed: posts/inline/q.webp', Mockery::type('array'))->once();
        Log::shouldHaveReceived('error')->with('Image variant failed: posts/inline/r.webp', Mockery::type('array'))->once();
        $this->assertNull(Storage::head('posts/inline/q.w640.webp'));
        $this->assertNull(Storage::head('posts/inline/r.w640.webp'));
    }

    public function test_backfill_creates_missing_variants_of_highlight_and_inline_content_images_and_a_second_run_changes_nothing(): void
    {
        Storage::putBytes('posts/a.webp', $this->image(1600), 'image/webp');
        Storage::putBytes('posts/b.webp', $this->image(1200), 'image/webp');
        Storage::putBytes('posts/b.w640.webp', $this->image(640), 'image/webp');
        Storage::putBytes('posts/inline/c.webp', $this->image(1600), 'image/webp');
        Storage::putBytes('posts/broken.webp', 'not an image', 'image/webp');

        $first = ImageVariant::backfillVariants();
        $this->assertSame(3, $first['created']);
        $this->assertSame(1, $first['existing']);
        $this->assertSame(['posts/broken.webp'], array_column($first['skipped'], 'key'));
        $this->assertNotNull(Storage::head('posts/a.w640.webp'));
        $this->assertSame(640, $this->widthOf('posts/inline/c.w640.webp'));
        $this->assertSame(960, $this->widthOf('posts/inline/c.w960.webp'));
        $this->assertNull(Storage::head('posts/a.w960.webp'));

        $second = ImageVariant::backfillVariants();
        $this->assertSame(0, $second['created']);
        $this->assertSame(4, $second['existing']);
    }

    public function test_backfill_creates_the_960_px_variant_of_the_given_slide_photos_only(): void
    {
        Storage::putBytes('carousels/s.webp', $this->image(1920), 'image/webp');
        Storage::putBytes('carousels/layer.webp', $this->image(800), 'image/webp');

        $report = ImageVariant::backfillVariants(['carousels/s.webp']);
        $this->assertSame(1, $report['created']);
        $this->assertSame(960, $this->widthOf('carousels/s.w960.webp'));
        $this->assertNull(Storage::head('carousels/layer.w960.webp'));
    }

    public function test_backfill_creates_the_128_px_variant_of_every_department_logo_and_member_portrait_but_never_for_other_folders(): void
    {
        Storage::putBytes('departments/logo.webp', $this->image(512), 'image/webp');
        Storage::putBytes('members/face.webp', $this->image(480), 'image/webp');
        Storage::putBytes('downloads/scan.webp', $this->image(900), 'image/webp');

        $report = ImageVariant::backfillVariants();
        $this->assertSame(2, $report['created']);
        foreach (['departments/logo.w128.webp', 'members/face.w128.webp'] as $key) {
            $this->assertSame(128, $this->widthOf($key));
        }
        $this->assertNull(Storage::head('downloads/scan.w128.webp'));
    }
}
