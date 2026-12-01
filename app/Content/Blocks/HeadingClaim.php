<?php

declare(strict_types=1);

namespace App\Content\Blocks;

/**
 * What a top-level {@see PageBlock} asks of the Page's one h1 ({@see PagePlan}): the first `Primary` claimant gets
 * it wherever it sits; without one, the first `Fallback` claimant; without either, the page view prints a visually
 * hidden h1.
 */
enum HeadingClaim
{
    case None;
    case Fallback;
    case Primary;
}
