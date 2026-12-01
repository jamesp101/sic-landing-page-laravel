<?php

declare(strict_types=1);

namespace App\Content;

/**
 * The editor canvas's server previews of a Page document ({@see Content::previewPage()}): one entry per valid
 * top-level `serverPreview` Block, in document order, rendered in editor mode with the page-wide plan, and whether a
 * Block holds the Page's h1.
 */
final class PagePreview
{
    /**
     * @param  list<array{id: string, html: string, frame: 'flow'|'bleed'}>  $blocks
     * @param  bool  $headed  a sent Block holds the Page's h1 (else the page prints a visually hidden one)
     */
    public function __construct(
        public readonly array $blocks,
        public readonly bool $headed,
    ) {}
}
