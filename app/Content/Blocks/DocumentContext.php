<?php

declare(strict_types=1);

namespace App\Content\Blocks;

/**
 * Where a Block document is shown: a Post (Rich content sections count as Posts) or a Page. A page-only Block
 * type ({@see BlockType::pageOnly()}) is refused by validation, dropped by rendering and hidden from the palette
 * in a post document. Twin of `DocumentContext` / `allowedIn` in `resources/js/lib/blocks/block-type.ts`.
 */
enum DocumentContext: string
{
    case Post = 'post';
    case Page = 'page';

    /** Whether a Block of this type may appear in a document of this context. */
    public function allows(BlockType $kind): bool
    {
        return $this === self::Page || ! $kind->pageOnly();
    }
}
