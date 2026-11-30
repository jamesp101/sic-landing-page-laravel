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
use App\Content\Js;
use stdClass;

/**
 * The page banner of a Page document: eyebrow, title (else the Page title) and lead, or the Department's name and
 * description when `departmentIntro` is on and the Page belongs to a Department. Its HTML needs the Page, so it
 * renders only with a data context (`$ctx->data`); without one it prints `''` publicly and a placeholder card on
 * the canvas, which the TS module prints byte-identically. The first Banner of a Page holds its h1.
 */
final class BannerBlock extends BlockType implements PageBlock
{
    /** Longest eyebrow, title and lead (characters), the Banner section's limits. */
    private const EYEBROW = 80;

    private const TITLE = 160;

    private const LEAD = 400;

    private const INTRO_NOTE = 'Department intro: shows the Department name and description.';

    public function meta(): array
    {
        return ['label' => 'Banner', 'group' => 'Page', 'description' => 'Page heading with an eyebrow and a lead.'];
    }

    public function rootOnly(): bool
    {
        return true;
    }

    public function pageOnly(): bool
    {
        return true;
    }

    /** The banner prints its own header and page frame, so it sits outside the framed content flow. */
    public function frame(): Frame
    {
        return Frame::Bleed;
    }

    public function defaults(): array
    {
        return ['eyebrow' => '', 'title' => '', 'lead' => '', 'departmentIntro' => false];
    }

    public function schema(): array
    {
        return Z::object([
            'eyebrow' => Z::str(self::EYEBROW),
            'title' => Z::str(self::TITLE),
            'lead' => Z::str(self::LEAD),
            'departmentIntro' => Z::bool(false),
        ]);
    }

    public function html(array $block, RenderContext $ctx): string
    {
        $data = $ctx->data;
        if ($data === null) {
            return $ctx->editor ? self::placeholder($block, $ctx) : '';
        }
        $p = $block['props'];
        $department = $data->department;
        $intro = $p['departmentIntro'] && $department !== null;
        $html = $data->reader->partial('banner', [
            'eyebrow' => self::orNull($intro ? 'Department' : $p['eyebrow']),
            'title' => $intro ? (string) $department['name'] : (Js::blank($p['title']) ? $data->title : $p['title']),
            'lead' => self::orNull($intro ? (string) ($department['description'] ?? '') : $p['lead']),
            'level' => $ctx->plan?->heading($block) ?? 'h2',
        ]);

        return $ctx->editor ? '<div'.$ctx->hooks($block).'>'.$html.'</div>' : $html;
    }

    /** Banner text never enters `search_text`: the Page description would repeat its title. */
    public function text(stdClass $props): array
    {
        return [];
    }

    /** A Banner always prints a title (the Page title at worst), so it claims the h1 wherever it sits. */
    public function headingClaim(array $block, PageData $data): HeadingClaim
    {
        return HeadingClaim::Primary;
    }

    public function priorityOffer(array $block, PageData $data, bool $h1): ?PriorityOffer
    {
        return null;
    }

    /** The canvas card without a data context; `banner.ts` prints the same bytes. */
    private static function placeholder(array $block, RenderContext $ctx): string
    {
        $p = $block['props'];
        $lead = ! Js::blank($p['lead']) ? '<p class="mt-2 text-sm text-muted-foreground">'.RenderKit::esc($p['lead']).'</p>' : '';
        $intro = $p['departmentIntro'] ? '<p class="mt-3 text-xs font-semibold text-muted-foreground">'.self::INTRO_NOTE.'</p>' : '';

        return '<div class="rounded-2xl border border-dashed border-border-strong bg-surface-alt p-6"'.$ctx->hooks($block).'>'
            .'<p class="text-xs font-semibold uppercase tracking-widest text-link">'.RenderKit::esc(Js::blank($p['eyebrow']) ? 'Banner' : $p['eyebrow']).'</p>'
            .'<p class="mt-2 text-2xl font-bold text-foreground">'.RenderKit::esc(Js::blank($p['title']) ? 'Page title' : $p['title']).'</p>'
            .$lead.$intro.'</div>';
    }

    private static function orNull(string $value): ?string
    {
        return $value !== '' ? $value : null;
    }
}
