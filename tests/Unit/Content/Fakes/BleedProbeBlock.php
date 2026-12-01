<?php

declare(strict_types=1);

namespace Tests\Unit\Content\Fakes;

use App\Content\Blocks\Frame;

/** Test-only {@see PageProbeBlock} that sits full-bleed (`bleed-probe`): a part of its own on a Page. */
final class BleedProbeBlock extends PageProbeBlock
{
    public const TYPE = 'bleed-probe';

    public function meta(): array
    {
        return ['label' => 'Bleed probe', 'group' => 'Content', 'description' => 'Test-only full-bleed Page Block.'];
    }

    public function frame(): Frame
    {
        return Frame::Bleed;
    }
}
