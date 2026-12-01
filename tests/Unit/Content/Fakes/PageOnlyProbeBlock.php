<?php

declare(strict_types=1);

namespace Tests\Unit\Content\Fakes;

use App\Content\Blocks\BlockType;
use App\Content\Blocks\Limits;
use App\Content\Blocks\RenderContext;
use App\Content\Blocks\RenderKit;
use App\Content\Blocks\TextKit;
use App\Content\Blocks\Z;
use stdClass;

/**
 * Test-only page-only leaf type (`probe`): one `heading` string, printed as `<p data-probe>`. Registered through
 * `Registry::fake`, never in the production registry or the parity fixtures.
 */
final class PageOnlyProbeBlock extends BlockType
{
    public const TYPE = 'probe';

    public function meta(): array
    {
        return ['label' => 'Probe', 'group' => 'Content', 'description' => 'Test-only page-only Block.'];
    }

    public function pageOnly(): bool
    {
        return true;
    }

    public function defaults(): array
    {
        return ['heading' => 'Probe heading'];
    }

    public function schema(): array
    {
        return Z::object(['heading' => Z::str(Limits::LABEL)]);
    }

    public function html(array $block, RenderContext $ctx): string
    {
        return '<p data-probe'.$ctx->hooks($block).'>'.RenderKit::esc($block['props']['heading']).'</p>';
    }

    public function text(stdClass $props): array
    {
        return [TextKit::textOf($props->heading ?? null)];
    }
}
