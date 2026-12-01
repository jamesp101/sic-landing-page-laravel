<?php

declare(strict_types=1);

namespace App\Content\Blocks;

use App\Storage\Variants;

/**
 * Responsive sources (`srcset` / `sizes`) for the Image, Album and Card Blocks. Only images uploaded into Rich
 * content (`/storage/posts/inline/<name>`) have the smaller WebP variants (`App\Storage\Variants`), so every other
 * src prints no `srcset` and keeps its markup. Pure: it never touches the storage disk. TS twin:
 * `resources/js/lib/blocks/image-sources.ts` (fixture `tests/Unit/Content/fixtures/image-sources.json`).
 */
final class ImageSources
{
    /** Width declared for an Album or Card original: the `content` upload box (`ImageTargets`). */
    public const ORIGINAL_WIDTH = 1600;

    /** A Card spans at most the page frame (87rem inside the 90rem layout), else the viewport. */
    public const CARD_SIZES = '(min-width: 90rem) 87rem, 100vw';

    private const INLINE_UPLOAD = '~^/storage/(posts/inline/[^/?#]+\.(webp|jpe?g|png|gif|avif))$~iD';

    private const VARIANT_SUFFIX = '/\.w\d+\.webp$/iD';

    /**
     * `srcset` of an inline upload: each variant narrower than the original, then the original at `$originalWidth`
     * (`/storage/posts/inline/a.w640.webp 640w, /storage/posts/inline/a.webp 1600w`). Null when `$src` is not an
     * inline upload original or no variant is narrower.
     */
    public static function srcset(string $src, int $originalWidth): ?string
    {
        if (str_contains($src, '..') || preg_match(self::INLINE_UPLOAD, $src, $match) !== 1 || preg_match(self::VARIANT_SUFFIX, $match[1]) === 1) {
            return null;
        }
        $candidates = [];
        foreach (Variants::variantWidths($match[1]) as $width) {
            $variantKey = Variants::variantKeyOf($match[1], $width);
            if ($width < $originalWidth && $variantKey !== null) {
                $candidates[] = "/storage/{$variantKey} {$width}w";
            }
        }

        return $candidates === [] ? null : implode(', ', [...$candidates, "{$src} {$originalWidth}w"]);
    }

    /** ` srcset="…" sizes="…"` for an `<img>`, or `''` without a width, sizes or a srcset (the markup stays as it was). */
    public static function attrs(string $src, ?int $originalWidth, string $sizes): string
    {
        $srcset = $originalWidth !== null && $sizes !== '' ? self::srcset($src, $originalWidth) : null;

        return $srcset !== null ? ' srcset="'.RenderKit::esc($srcset).'" sizes="'.RenderKit::esc($sizes).'"' : '';
    }

    /**
     * An Image Block is shown at most at its own width; with a display width (percent of the column, 10 to 100) it
     * fills that share of the viewport until the slot reaches its own width.
     */
    public static function imageSizes(int $width, ?int $displayWidth = null): string
    {
        if ($displayWidth === null || $displayWidth >= 100 || $displayWidth < 1) {
            return "(min-width: {$width}px) {$width}px, 100vw";
        }
        $breakpoint = intdiv($width * 100 + $displayWidth - 1, $displayWidth);

        return "(min-width: {$breakpoint}px) {$width}px, {$displayWidth}vw";
    }

    /** Slot width of one Album item, following the `AlbumBlock::COLUMNS` grid (Tailwind `sm` = 40rem, `lg` = 64rem). */
    public static function albumSizes(int $columns): string
    {
        return match ($columns) {
            2 => '50vw',
            4 => '(min-width: 64rem) 25vw, (min-width: 40rem) 33vw, 50vw',
            default => '(min-width: 40rem) 33vw, 50vw',
        };
    }
}
