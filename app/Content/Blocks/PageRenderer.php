<?php

declare(strict_types=1);

namespace App\Content\Blocks;

use App\Content\Content;
use App\Content\RenderedPage;

/**
 * The validated top level of a Page document → its parts ({@see RenderedPage}). The page-wide plan
 * ({@see PagePlan}) is built first; then each top-level Block renders with the data context and the plan in the
 * `page` document context. A run of consecutive {@see Frame::Flow} Blocks becomes one flow part in the standard
 * `data-sic-blocks` wrapper (as {@see Renderer::renderBlocks()} prints it); each {@see Frame::Bleed} Block is a
 * part of its own. Parts that render `''` are dropped. {@see renderEach()} is the editor canvas's twin: the same
 * plan and context, one entry per Block.
 */
final class PageRenderer
{
    /** @param  list<array<string, mixed>>  $blocks  validated top level of a page-context document */
    public static function render(array $blocks, PageData $data, bool $editor = false): RenderedPage
    {
        $data = $data->withTopLevel($blocks);
        $plan = PagePlan::build($blocks, $data);
        $ctx = new RenderContext($editor, DocumentContext::Page, $data, $plan);

        $parts = [];
        $run = '';
        $flush = static function () use (&$parts, &$run): void {
            if ($run !== '') {
                $parts[] = ['frame' => 'flow', 'html' => '<div class="flex flex-col gap-5" data-sic-blocks>'.$run.'</div>'];
            }
            $run = '';
        };
        foreach ($blocks as $block) {
            $html = Renderer::renderBlock($block, $ctx);
            $frame = Registry::isBlockType($block['type'] ?? null) ? Registry::get($block['type'])->frame() : Frame::Flow;
            if ($frame === Frame::Bleed) {
                $flush();
                if ($html !== '') {
                    $parts[] = ['frame' => 'bleed', 'html' => $html];
                }
            } else {
                $run .= $html;
            }
        }
        $flush();

        $hasAlbum = false;
        foreach ($parts as $part) {
            $hasAlbum = $hasAlbum || Content::hasAlbum($part['html']);
        }

        return new RenderedPage($parts, $plan->headed, $hasAlbum, $data->notes(), $data);
    }

    /**
     * The same plan and context as {@see render()}, one entry per Block and no flow runs: the editor canvas
     * (`pages.preview`) splices each entry by its Block id and frames the flow ones itself. `frame` is the Block's
     * {@see BlockType::frame()}, lowercased.
     *
     * @param  list<array<string, mixed>>  $blocks  validated top-level Blocks, document order
     * @return list<array{id: string, html: string, frame: 'flow'|'bleed'}>
     */
    public static function renderEach(array $blocks, PageData $data, bool $editor = true): array
    {
        $data = $data->withTopLevel($blocks);
        $plan = PagePlan::build($blocks, $data);
        $ctx = new RenderContext($editor, DocumentContext::Page, $data, $plan);

        $entries = [];
        foreach ($blocks as $block) {
            $frame = Registry::isBlockType($block['type'] ?? null) ? Registry::get($block['type'])->frame() : Frame::Flow;
            $entries[] = ['id' => (string) $block['id'], 'html' => Renderer::renderBlock($block, $ctx), 'frame' => strtolower($frame->name)];
        }

        return $entries;
    }
}
