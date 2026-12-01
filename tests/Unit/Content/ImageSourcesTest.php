<?php

declare(strict_types=1);

namespace Tests\Unit\Content;

use App\Content\Blocks\ImageSources;
use App\Storage\ImageTargets;
use App\Storage\Storage;

final class ImageSourcesTest extends FixtureTestCase
{
    public function test_every_candidate_is_the_storage_variant_url_and_the_original_comes_last(): void
    {
        $checked = 0;
        foreach (self::fixture('image-sources')['cases'] as $case) {
            if ($case['srcset'] === null) {
                continue;
            }
            $candidates = explode(', ', $case['srcset']);
            $this->assertSame("{$case['input']} {$case['originalWidth']}w", array_pop($candidates), $case['name']);
            foreach ($candidates as $candidate) {
                [$url, $descriptor] = explode(' ', $candidate);
                $width = (int) rtrim($descriptor, 'w');
                $this->assertLessThan($case['originalWidth'], $width, $case['name']);
                $this->assertSame(Storage::variantUrl($case['input'], $width), $url, $case['name']);
                $checked++;
            }
        }
        $this->assertGreaterThan(0, $checked);
    }

    public function test_the_declared_original_width_is_the_content_upload_box(): void
    {
        $this->assertSame(ImageTargets::get('content')['maxWidth'], ImageSources::ORIGINAL_WIDTH);
    }

    public function test_attrs_print_the_escaped_srcset_and_sizes(): void
    {
        $this->assertSame(
            ' srcset="/storage/posts/inline/a.w640.webp 640w, /storage/posts/inline/a.webp 800w" sizes="(min-width: 800px) 800px, 100vw"',
            ImageSources::attrs('/storage/posts/inline/a.webp', 800, ImageSources::imageSizes(800)),
        );
    }

    public function test_attrs_are_empty_without_a_width_sizes_or_a_variant(): void
    {
        $this->assertSame('', ImageSources::attrs('/storage/posts/inline/a.webp', null, '50vw'));
        $this->assertSame('', ImageSources::attrs('/storage/posts/inline/a.webp', 1600, ''));
        $this->assertSame('', ImageSources::attrs('/storage/posts/a.webp', 1600, '50vw'));
        $this->assertSame('', ImageSources::attrs('https://example.com/a.webp', 1600, '50vw'));
    }
}
