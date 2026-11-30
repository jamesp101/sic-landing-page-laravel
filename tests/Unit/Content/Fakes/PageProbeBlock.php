<?php

declare(strict_types=1);

namespace Tests\Unit\Content\Fakes;

use App\Content\Blocks\BlockType;
use App\Content\Blocks\HeadingClaim;
use App\Content\Blocks\Limits;
use App\Content\Blocks\PageBlock;
use App\Content\Blocks\PageData;
use App\Content\Blocks\PriorityOffer;
use App\Content\Blocks\RenderContext;
use App\Content\Blocks\RenderKit;
use App\Content\Blocks\TextKit;
use App\Content\Blocks\Z;
use stdClass;

/**
 * Test-only Flow {@see PageBlock} (`page-probe`), registered through `Registry::fake`. Its props drive the page-wide
 * rules: `claim` (`none`, `fallback`, `primary`), `tier` (0 = no offer) and `index` of its priority offer, `memo` (a
 * `PageData::once` key read through the reader's `partial`) and `note` (a channel it notes its id on, publicly).
 * It prints `<p data-probe="id">text</p>`, `<h1>` when it holds the h1, `''` without text, and logs what the
 * renderer passed it ({@see $seen}) and the h1 flag each offer received ({@see $offers}).
 */
class PageProbeBlock extends BlockType implements PageBlock
{
    public const TYPE = 'page-probe';

    /** @var list<array{id: string, data: bool, plan: bool, heading: ?string, first: ?bool, priority: ?int}> */
    public static array $seen = [];

    /** @var array<string, bool> block id → the `$h1` its offer received */
    public static array $offers = [];

    public static function reset(): void
    {
        self::$seen = [];
        self::$offers = [];
    }

    public function meta(): array
    {
        return ['label' => 'Page probe', 'group' => 'Content', 'description' => 'Test-only Page Block.'];
    }

    public function defaults(): array
    {
        return ['text' => '', 'claim' => 'none', 'tier' => 0, 'index' => 0, 'memo' => '', 'note' => ''];
    }

    public function schema(): array
    {
        return Z::object([
            'text' => Z::str(Limits::LABEL),
            'claim' => Z::enum(['none', 'fallback', 'primary'], 'none'),
            'tier' => Z::int(0, 9, 0),
            'index' => Z::int(0, 9, 0),
            'memo' => Z::str(Limits::LABEL),
            'note' => Z::str(Limits::LABEL),
        ]);
    }

    public function headingClaim(array $block, PageData $data): HeadingClaim
    {
        return match ($block['props']['claim']) {
            'primary' => HeadingClaim::Primary,
            'fallback' => HeadingClaim::Fallback,
            default => HeadingClaim::None,
        };
    }

    public function priorityOffer(array $block, PageData $data, bool $h1): ?PriorityOffer
    {
        static::$offers[$block['id']] = $h1;
        $tier = $block['props']['tier'];

        return $tier > 0 ? new PriorityOffer($tier, $block['props']['index']) : null;
    }

    public function html(array $block, RenderContext $ctx): string
    {
        $p = $block['props'];
        $heading = $ctx->plan?->heading($block);
        static::$seen[] = [
            'id' => $block['id'],
            'data' => $ctx->data !== null,
            'plan' => $ctx->plan !== null,
            'heading' => $heading,
            'first' => $ctx->plan?->isFirstOfType($block),
            'priority' => $ctx->plan?->priority($block),
        ];
        $data = $ctx->data;
        if ($data !== null && $p['memo'] !== '') {
            $data->once($p['memo'], fn () => $data->reader->partial($p['memo'], []));
        }
        if ($data !== null && $p['note'] !== '' && ! $ctx->editor) {
            $data->note($p['note'], $block['id']);
        }
        if ($p['text'] === '') {
            return '';
        }
        $tag = $heading ?? 'p';

        return '<'.$tag.' data-probe="'.RenderKit::esc($block['id']).'"'.$ctx->hooks($block).'>'.RenderKit::esc($p['text']).'</'.$tag.'>';
    }

    public function text(stdClass $props): array
    {
        return [TextKit::textOf($props->text ?? null)];
    }
}
