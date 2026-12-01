<?php

declare(strict_types=1);

namespace App\Content\Blocks\Types;

use App\Content\Blocks\BlockType;
use App\Content\Blocks\Limits;
use App\Content\Blocks\RenderContext;
use App\Content\Blocks\Z;
use App\Content\Content;
use App\Content\Js;
use stdClass;

/**
 * Custom HTML, printed as written: the site's CSP (nonce scripts, no `unsafe-inline`) keeps its scripts and inline
 * handlers from running. Only a Superadmin may add or change one ({@see Content::htmlChanges()}, enforced
 * by `pages.save` and `posts.*`). Its text never enters `search_text`. Twin: `lib/blocks/block-types/html.ts`.
 */
final class HtmlBlock extends BlockType
{
    public const TYPE = 'html';

    public function meta(): array
    {
        return ['label' => 'Custom HTML', 'group' => 'Advanced', 'description' => 'HTML printed as written (Superadmins only).'];
    }

    public function defaults(): array
    {
        return ['html' => ''];
    }

    public function schema(): array
    {
        return Z::object(['html' => Z::str(Limits::HTML)]);
    }

    public function html(array $block, RenderContext $ctx): string
    {
        $html = $block['props']['html'];
        if (Js::blank($html)) {
            return $ctx->editor
                ? '<div class="rounded-xl border border-dashed border-border-strong bg-surface-alt p-6 text-center text-sm text-muted-foreground"'.$ctx->hooks($block).'>Custom HTML. Write it in the inspector.</div>'
                : '';
        }

        return '<div class="sic-html" data-sic-html'.$ctx->hooks($block).'>'.$html.'</div>';
    }

    public function text(stdClass $props): array
    {
        return [];
    }
}
