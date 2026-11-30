<?php

declare(strict_types=1);

namespace App\Content\Blocks;

/**
 * A {@see PageBlock}'s bid for the Page's one high-priority image ({@see PagePlan}): the lowest tier wins, then the
 * earliest Block within that tier.
 */
final class PriorityOffer
{
    /**
     * @param  int  $tier  lower wins (1 = a Carousel with Slides, 2 = a brand hero or a pictured card)
     * @param  int  $index  the item that takes the slot (`0` for a single image)
     */
    public function __construct(public readonly int $tier, public readonly int $index = 0) {}
}
