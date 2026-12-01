<?php

declare(strict_types=1);

namespace App\Content\Blocks\Types;

use App\Content\Blocks\BlockType;
use App\Content\Blocks\Frame;
use App\Content\Blocks\HeadingClaim;
use App\Content\Blocks\PageBlock;
use App\Content\Blocks\PageData;
use App\Content\Blocks\PriorityOffer;
use App\Content\Blocks\RenderContext;
use App\Content\Blocks\RenderKit;
use App\Content\Blocks\Z;
use stdClass;

/**
 * A Page's Carousel: the shared Slides of the Page's scope (its Department's Slides, or every Slide shown on the Main
 * site), read while the Page renders through the data context. It stores no Slides and no display options yet: the
 * height and the label follow the scope. Its Slides are edited in the Slide designer its Inspector opens and saved
 * on their own (`carousels.*`), never with the Page.
 *
 * Page-wide rules (`PagePlan`): it claims the h1 only as a fallback, so a Banner anywhere on the Page wins it.
 * Holding the h1, it prints the Page title as the carousel's hidden h1 when the scope has Slides, and the brand hero
 * (the site name as the h1) when a Main site Page has none. A Carousel with Slides takes the high-priority image
 * before anything else; the brand hero competes with pictured cards in document order. Every Carousel on a Page shows
 * the same Slides, read once ({@see MEMO}); the page SEO image reuses that read ({@see firstImage()}).
 *
 * Without a data context it prints `''` publicly and a placeholder card on the canvas, which `carousel.ts` prints
 * byte-identically.
 */
final class CarouselBlock extends BlockType implements PageBlock
{
    public const TYPE = 'carousel';

    /** Memo key ({@see PageData::once()}) of the scope's public Slides; the SEO image reads it too. */
    public const MEMO = 'slides';

    /** The carousel's accessible label on the Main site; a Department's is "{Department} highlights". */
    private const LABEL_MAIN = 'Featured highlights';

    public function meta(): array
    {
        return ['label' => 'Carousel', 'group' => 'Page', 'description' => 'The slides of this page.'];
    }

    public function rootOnly(): bool
    {
        return true;
    }

    public function pageOnly(): bool
    {
        return true;
    }

    /** The carousel prints its own full-width section, so it sits outside the framed content flow. */
    public function frame(): Frame
    {
        return Frame::Bleed;
    }

    public function defaults(): array
    {
        return [];
    }

    public function schema(): array
    {
        return Z::object([]);
    }

    public function html(array $block, RenderContext $ctx): string
    {
        $data = $ctx->data;
        if ($data === null) {
            return $ctx->editor ? self::card($block, $ctx, 'The slides of this page show here.') : '';
        }
        $department = $data->department;
        $slides = self::slides($data);
        $h1 = $ctx->plan?->heading($block) === 'h1';
        $html = trim($data->reader->partial('carousel', [
            'slides' => $slides,
            'pageTitle' => $h1 && $slides !== [] ? $data->title : null,
            'brandHero' => $h1 && $slides === [] && $department === null,
            'tall' => $department === null,
            'label' => $department === null ? self::LABEL_MAIN : $department['name'].' highlights',
            'priority' => $ctx->plan?->priority($block) !== null,
        ]));
        if (! $ctx->editor) {
            return $ctx->wrap($block, $html);
        }
        if ($html === '') {
            // No Slides and no brand hero print nothing; the canvas still needs something to select.
            $scope = $department === null ? 'on the Main site' : 'in '.RenderKit::esc((string) $department['name']);

            return self::card($block, $ctx, 'No slides '.$scope.'.');
        }

        return '<div'.$ctx->hooks($block).'>'.$html.'</div>';
    }

    /** Slide text never entered `search_text`, and the Block stores none. */
    public function text(stdClass $props): array
    {
        return [];
    }

    /** With Slides it prints the Page title; without, a Main site Page prints the brand hero. Both yield to a Banner. */
    public function headingClaim(array $block, PageData $data): HeadingClaim
    {
        return self::slides($data) !== [] || $data->department === null ? HeadingClaim::Fallback : HeadingClaim::None;
    }

    /** Tier 1 with Slides (its first photo); tier 2 for the brand hero's seal, which only the h1 holder prints. */
    public function priorityOffer(array $block, PageData $data, bool $h1): ?PriorityOffer
    {
        if (self::slides($data) !== []) {
            return new PriorityOffer(1);
        }

        return $h1 && $data->department === null ? new PriorityOffer(2) : null;
    }

    /**
     * The public Slides of the Page's scope, read once per render.
     *
     * @return list<array<string, mixed>>
     */
    public static function slides(PageData $data): array
    {
        return $data->once(self::MEMO, fn (): array => $data->reader->slides($data->departmentId()));
    }

    /**
     * The first Slide image when the document's top level holds a Carousel Block: the page SEO image and a
     * Department page's image. Null without one, without Slides, or without data. It reuses the render's read.
     */
    public static function firstImage(?PageData $data): ?string
    {
        if ($data === null || ! in_array(self::TYPE, array_column($data->topLevel(), 'type'), true)) {
            return null;
        }

        return self::slides($data)[0]['imageUrl'] ?? null;
    }

    /** The canvas card: the placeholder without data, or the "no slides" note; `carousel.ts` prints the placeholder too. */
    private static function card(array $block, RenderContext $ctx, string $noteHtml): string
    {
        return '<div class="rounded-xl border border-dashed border-border bg-surface-alt p-6 text-center text-sm text-muted-foreground"'.$ctx->hooks($block).'>'
            .'<p class="font-semibold">Carousel</p><p class="mt-1">'.$noteHtml.'</p></div>';
    }
}
