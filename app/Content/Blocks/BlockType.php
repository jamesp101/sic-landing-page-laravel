<?php

declare(strict_types=1);

namespace App\Content\Blocks;

use Closure;
use stdClass;

/**
 * One Block type: defaults, props schema, rules, HTML and plain text. Every type is a class in `Types/`
 * listed once in {@see Registry}, whose order is the palette order.
 */
abstract class BlockType
{
    /** @return array{label: string, group: string, description: string} */
    abstract public function meta(): array;

    /** Holds child blocks. */
    public function container(): bool
    {
        return false;
    }

    /** Can only be placed at the top level of a document. */
    public function rootOnly(): bool
    {
        return false;
    }

    /**
     * Only allowed in a Page document: refused by validation, dropped by rendering and hidden from the palette in
     * a post document ({@see DocumentContext::allows()}).
     */
    public function pageOnly(): bool
    {
        return false;
    }

    /**
     * Only a Department's Page may hold it: `pages.save` refuses it on a Main site Page ({@see Schema::scopeIssues()})
     * and the palette hides it there. A scope rule, separate from the document context: a Page document is valid
     * whatever its scope.
     */
    public function departmentOnly(): bool
    {
        return false;
    }

    /**
     * Why this Block, with these validated props, may not sit on a Main site Page; null when it may. `pages.save`
     * refuses it there ({@see Schema::scopeIssues()}). A {@see departmentOnly()} type never may; a type whose props
     * decide (the Org chart of the Page's own Department) overrides this. Twin of `mainSiteIssue` in `block-type.ts`.
     *
     * @param  array<string, mixed>  $props
     */
    public function mainSiteIssue(array $props): ?string
    {
        return $this->departmentOnly() ? "This element can only be used on a Department's Page." : null;
    }

    /**
     * How a top-level Block sits on a Page ({@see PageRenderer}): in the framed content flow, or full-bleed printing
     * its own outer `<section>` and `page-frame`. PHP only: it does not change the Block's HTML.
     */
    public function frame(): Frame
    {
        return Frame::Flow;
    }

    /**
     * Printed on the editor canvas by the server (`pages.preview`): its HTML needs render-time data, so the canvas
     * shows the server's HTML in place of the type's placeholder. Every {@see PageBlock} is one, because the canvas
     * sends only these Blocks and the page-wide plan must come out as on the public page; a data Block that takes no
     * part in the plan overrides this. Twin of `serverPreview` in `resources/js/lib/blocks/block-type.ts`.
     */
    public function serverPreview(): bool
    {
        return $this instanceof PageBlock;
    }

    /** Props of a freshly created block. */
    abstract public function defaults(): array;

    /** Shape of the props ({@see Z::object()}): whitelisted values, limits, defaults for missing props. */
    abstract public function schema(): array;

    /**
     * Cross-field rules that need more than a shape check; run on schema-normalised props.
     *
     * @param  Closure(string, list<string|int>=): void  $report
     */
    public function rules(array $props, Closure $report): void {}

    /**
     * Public HTML (or the canvas HTML when `$ctx->editor`); every string escaped, every URL filtered.
     *
     * @param  array<string, mixed>  $block
     */
    abstract public function html(array $block, RenderContext $ctx): string;

    /**
     * Readable texts for search and excerpts, from stored props of unknown shape. Tolerates anything.
     *
     * @return list<string>
     */
    abstract public function text(stdClass $props): array;
}
