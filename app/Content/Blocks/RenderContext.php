<?php

declare(strict_types=1);

namespace App\Content\Blocks;

use App\Support\Html;

/**
 * What a Block type's `html` needs from the renderer. A Page document's render ({@see PageRenderer}) also carries
 * its data channel: `data` (what data Blocks read: title, Department, Department summaries, top level, the
 * per-render memo) and `plan` (the page-wide answers: h1, first-of-type, priority). Both are null for Posts and for
 * {@see Renderer::renderBlocks()}, so their HTML does not change. `children()` keeps both, but the plan only answers
 * for top-level Blocks.
 */
final class RenderContext
{
    /**
     * @param  bool  $editor  Admin canvas: adds editor hooks and placeholders.
     * @param  DocumentContext  $documentContext  The document's context: a post document drops page-only Blocks at every depth.
     * @param  ?PageData  $data  The Page document's render-time data; null outside a Page render.
     * @param  ?PagePlan  $plan  The Page document's page-wide plan; null outside a Page render.
     */
    public function __construct(
        public readonly bool $editor = false,
        public readonly DocumentContext $documentContext = DocumentContext::Post,
        public readonly ?PageData $data = null,
        public readonly ?PagePlan $plan = null,
    ) {}

    /**
     * The attributes of a Block's root element (leading space included): its anchor as `id` ({@see Anchors}), then
     * on the canvas the `data-block-*` hooks. Every Block type prints it on its root.
     *
     * @param  array<string, mixed>  $block
     */
    public function hooks(array $block, bool $empty = false): string
    {
        $anchor = is_string($block['anchor'] ?? null) && $block['anchor'] !== '' ? ' id="'.Html::escape($block['anchor']).'"' : '';
        if (! $this->editor) {
            return $anchor;
        }
        $label = Registry::get($block['type'])->meta()['label'];

        return $anchor.' data-block-id="'.Html::escape($block['id']).'" data-block-type="'.$block['type'].'" data-block-label="'.Html::escape($label).'"'.($empty ? ' data-empty="true"' : '');
    }

    /**
     * A data Block's partial in a `<div>` carrying {@see hooks()} (the canvas hooks, the anchor); the partial alone
     * when there is nothing to carry, and `''` publicly when the partial printed nothing.
     *
     * @param  array<string, mixed>  $block
     */
    public function wrap(array $block, string $html): string
    {
        $hooks = $this->hooks($block);

        return $hooks === '' || ($html === '' && ! $this->editor) ? $html : '<div'.$hooks.'>'.$html.'</div>';
    }

    /**
     * Marks the element holding a text prop as typeable on the canvas (leading space included), `''` on the public
     * site. `$path` is the prop's path (`'title'`, `'items.2.body'`); `rich` keeps bold, italic, links and line breaks;
     * `item` is rich text that is one entry of a string list (`items.<index>`): Enter and pasted lines make new entries;
     * `line` is plain text that keeps line breaks (Shift+Enter; printed by {@see RenderKit::lines()}).
     *
     * @param  'plain'|'rich'|'item'|'line'  $kind
     */
    public function field(string $path, string $kind): string
    {
        return $this->editor ? ' data-edit="'.Html::escape($path).'" data-edit-kind="'.$kind.'"' : '';
    }

    /**
     * Wraps escaped text that shares its element with other markup in a marked `<span>`; the text itself publicly.
     *
     * @param  'plain'|'rich'|'item'|'line'  $kind
     */
    public function editable(string $path, string $kind, string $html): string
    {
        return $this->editor ? '<span'.$this->field($path, $kind).'>'.$html.'</span>' : $html;
    }

    /** Renders child blocks in this context. */
    public function children(?array $children): string
    {
        $html = '';
        foreach ($children ?? [] as $child) {
            $html .= Renderer::renderBlock($child, $this);
        }

        return $html;
    }
}
