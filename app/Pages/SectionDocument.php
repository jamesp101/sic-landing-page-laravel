<?php

namespace App\Pages;

use App\Content\Blocks\Limits;
use App\Content\Blocks\Schema;

/** What {@see SectionDocuments::convert()} made of a Page's sections: the document's Blocks and what was left out. */
final class SectionDocument
{
    /**
     * @param  list<array<string, mixed>>  $blocks  top-level Blocks, in document order
     * @param  list<int>  $kept  indexes of the input sections that produced Blocks
     * @param  int  $switchedOff  sections with `enabled` false, left out
     * @param  list<int>  $unreadable  indexes of Rich sections whose Block document does not validate, left out
     */
    public function __construct(
        public readonly array $blocks,
        public readonly array $kept,
        public readonly int $switchedOff,
        public readonly array $unreadable,
    ) {}

    /**
     * The document as stored (`{"type":"sic-blocks","version":1,"blocks":[…]}`), every `props` an object (a Carousel's
     * empty props are `{}`, never `[]`); null when there are no Blocks.
     */
    public function content(): ?string
    {
        if ($this->blocks === []) {
            return null;
        }

        return Schema::serialize([
            'type' => Limits::DOCUMENT_TYPE,
            'version' => Limits::DOCUMENT_VERSION,
            'blocks' => array_map(self::encode(...), $this->blocks),
        ]);
    }

    /** @return array<string, mixed> */
    private static function encode(array $block): array
    {
        $out = ['id' => $block['id'], 'type' => $block['type'], 'props' => (object) $block['props']];
        if (array_key_exists('children', $block)) {
            $out['children'] = array_map(self::encode(...), $block['children']);
        }

        return $out;
    }
}
