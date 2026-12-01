/**
 * Responsive sources (`srcset` / `sizes`) for the Image, Album and Card Blocks. Only images uploaded into Rich
 * content (`/storage/posts/inline/<name>`) have the smaller WebP variants, so every other src prints no `srcset` and
 * keeps its markup. Twin of `app/Content/Blocks/ImageSources.php` (fixture `tests/Unit/Content/fixtures/image-sources.json`).
 */
import { esc } from './render-kit';

/** Widths of the Rich content image variants (`App\Storage\Variants::CONTENT_WIDTHS`; the fixture checks both). */
export const CONTENT_IMAGE_WIDTHS = [640, 960] as const;

/** Width declared for an Album or Card original: the `content` upload box (`ImageTargets`). */
export const ORIGINAL_WIDTH = 1600;

/** A Card spans at most the page frame (87rem inside the 90rem layout), else the viewport. */
export const CARD_SIZES = '(min-width: 90rem) 87rem, 100vw';

const INLINE_UPLOAD = /^\/storage\/(posts\/inline\/[^/?#]+\.(webp|jpe?g|png|gif|avif))$/i;
const VARIANT_SUFFIX = /\.w\d+\.webp$/i;

/**
 * `srcset` of an inline upload: each variant narrower than the original, then the original at `originalWidth`
 * (`/storage/posts/inline/a.w640.webp 640w, /storage/posts/inline/a.webp 1600w`). Null when `src` is not an inline
 * upload original or no variant is narrower.
 */
export function srcset(src: string, originalWidth: number): string | null {
    const match = src.includes('..') ? null : INLINE_UPLOAD.exec(src);
    if (match === null || VARIANT_SUFFIX.test(match[1])) return null;
    const stem = match[1].replace(/\.[^./]+$/, '');
    const candidates = CONTENT_IMAGE_WIDTHS.filter((width) => width < originalWidth).map(
        (width) => `/storage/${stem}.w${width}.webp ${width}w`,
    );
    return candidates.length === 0 ? null : [...candidates, `${src} ${originalWidth}w`].join(', ');
}

/** ` srcset="…" sizes="…"` for an `<img>`, or `''` without a width, sizes or a srcset (the markup stays as it was). */
export function responsiveAttrs(src: string, originalWidth: number | null, sizes: string): string {
    const sources = originalWidth !== null && sizes !== '' ? srcset(src, originalWidth) : null;
    return sources !== null ? ` srcset="${esc(sources)}" sizes="${esc(sizes)}"` : '';
}

/**
 * An Image Block is shown at most at its own width; with a display width (percent of the column, 10 to 100) it fills
 * that share of the viewport until the slot reaches its own width.
 */
export function imageSizes(width: number, displayWidth: number | null = null): string {
    if (displayWidth === null || displayWidth >= 100 || displayWidth < 1) {
        return `(min-width: ${width}px) ${width}px, 100vw`;
    }
    const breakpoint = Math.floor((width * 100 + displayWidth - 1) / displayWidth);
    return `(min-width: ${breakpoint}px) ${width}px, ${displayWidth}vw`;
}

/** Slot width of one Album item, following the album `COLUMNS` grid (Tailwind `sm` = 40rem, `lg` = 64rem). */
export function albumSizes(columns: number): string {
    if (columns === 2) return '50vw';
    if (columns === 4) return '(min-width: 64rem) 25vw, (min-width: 40rem) 33vw, 50vw';
    return '(min-width: 40rem) 33vw, 50vw';
}
