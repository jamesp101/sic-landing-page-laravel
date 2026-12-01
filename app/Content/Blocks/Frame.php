<?php

declare(strict_types=1);

namespace App\Content\Blocks;

/**
 * How a top-level Block sits on a Page ({@see BlockType::frame()}): `Flow` joins the framed content flow (one
 * `data-sic-blocks` part per run of consecutive Flow Blocks), `Bleed` is a part of its own that prints its own
 * outer `<section>` and `page-frame`.
 */
enum Frame
{
    case Flow;
    case Bleed;
}
