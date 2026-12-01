<?php

declare(strict_types=1);

namespace App\Content\Blocks;

/**
 * A top-level Block that takes part in the page-wide rules of a Page document ({@see PagePlan}): the one h1 and the
 * one high-priority image. A Block type opts in by implementing it; plain Blocks never take part.
 */
interface PageBlock
{
    /** @param  array<string, mixed>  $block */
    public function headingClaim(array $block, PageData $data): HeadingClaim;

    /**
     * @param  array<string, mixed>  $block
     * @param  bool  $h1  this Block holds the Page's h1
     */
    public function priorityOffer(array $block, PageData $data, bool $h1): ?PriorityOffer;
}
