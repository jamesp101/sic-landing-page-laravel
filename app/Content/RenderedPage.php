<?php

declare(strict_types=1);

namespace App\Content;

use App\Content\Blocks\PageData;

/**
 * A rendered Page document ({@see Content::renderPage()}): its parts in document order, whether a Block holds the
 * Page's h1, whether any part has an album, and what the Blocks noted for the caller (`PageData::note()`, by
 * channel, in render order). `data` is the data context the render used, with its top level and its memo, so a
 * caller reads what the Blocks read without a second query (null when no Block document was rendered).
 */
final class RenderedPage
{
    /**
     * @param  list<array{frame: 'flow'|'bleed', html: string}>  $parts
     * @param  array<string, list<mixed>>  $notes
     */
    public function __construct(
        public readonly array $parts,
        public readonly bool $headed,
        public readonly bool $hasAlbum,
        public readonly array $notes = [],
        public readonly ?PageData $data = null,
    ) {}

    /** @return array{parts: list<array{frame: 'flow'|'bleed', html: string}>, hasAlbum: bool} */
    public function toView(): array
    {
        return ['parts' => $this->parts, 'hasAlbum' => $this->hasAlbum];
    }
}
