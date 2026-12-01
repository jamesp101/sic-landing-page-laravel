<?php

declare(strict_types=1);

namespace App\Content\Blocks;

/**
 * The page-wide rules of a Page document, decided once over its top level before any HTML ({@see build()}):
 *
 * - One h1: the first {@see HeadingClaim::Primary} claimant wherever it sits, else the first
 *   {@see HeadingClaim::Fallback} claimant; with neither, {@see $headed} is false and the page view prints a
 *   visually hidden h1.
 * - First-of-type: only the first top-level Block of each type carries the type's anchor id.
 * - One high-priority image: the lowest {@see PriorityOffer::$tier}, then the earliest Block in that tier. Each offer
 *   knows whether its Block holds the h1. Plain Blocks and Markdown images never take the slot.
 *
 * Only {@see PageBlock}s take part in the h1 and the priority slot. A Block's `html()` reads its answers here and
 * decides nothing about the rest of the Page. Answers are by Block id, so only top-level Blocks get any.
 */
final class PagePlan
{
    /**
     * @param  bool  $headed  a Block holds the Page's h1
     * @param  array<string, true>  $firstOfType  ids of the first top-level Block of each type
     */
    private function __construct(
        public readonly bool $headed,
        private readonly ?string $headingId,
        private readonly array $firstOfType,
        private readonly ?string $priorityId,
        private readonly int $priorityIndex,
    ) {}

    /** @param  list<array<string, mixed>>  $blocks  validated top-level Blocks, document order */
    public static function build(array $blocks, PageData $data): self
    {
        $firstOfType = [];
        $seenTypes = [];
        /** @var list<array{block: array<string, mixed>, kind: PageBlock}> $members */
        $members = [];
        $primary = null;
        $fallback = null;
        foreach ($blocks as $block) {
            $type = $block['type'] ?? null;
            if (! Registry::isBlockType($type)) {
                continue;
            }
            if (! isset($seenTypes[$type])) {
                $seenTypes[$type] = true;
                $firstOfType[$block['id']] = true;
            }
            $kind = Registry::get($type);
            if (! $kind instanceof PageBlock) {
                continue;
            }
            $members[] = ['block' => $block, 'kind' => $kind];
            $claim = $kind->headingClaim($block, $data);
            if ($claim === HeadingClaim::Primary) {
                $primary ??= $block['id'];
            } elseif ($claim === HeadingClaim::Fallback) {
                $fallback ??= $block['id'];
            }
        }
        $headingId = $primary ?? $fallback;

        $best = null;
        foreach ($members as ['block' => $block, 'kind' => $kind]) {
            $offer = $kind->priorityOffer($block, $data, $block['id'] === $headingId);
            if ($offer !== null && ($best === null || $offer->tier < $best['offer']->tier)) {
                $best = ['id' => $block['id'], 'offer' => $offer];
            }
        }

        return new self($headingId !== null, $headingId, $firstOfType, $best['id'] ?? null, $best['offer']->index ?? 0);
    }

    /**
     * `'h1'` for the Block holding the Page's h1, else null (the Block prints its usual level).
     *
     * @param  array<string, mixed>  $block
     */
    public function heading(array $block): ?string
    {
        return $this->headingId !== null && ($block['id'] ?? null) === $this->headingId ? 'h1' : null;
    }

    /**
     * The first top-level Block of its type (it carries the type's anchor id).
     *
     * @param  array<string, mixed>  $block
     */
    public function isFirstOfType(array $block): bool
    {
        return isset($this->firstOfType[$block['id'] ?? '']);
    }

    /**
     * Index of the item that loads eagerly with high fetch priority; null when this Block holds no slot.
     *
     * @param  array<string, mixed>  $block
     */
    public function priority(array $block): ?int
    {
        return $this->priorityId !== null && ($block['id'] ?? null) === $this->priorityId ? $this->priorityIndex : null;
    }
}
