<?php

declare(strict_types=1);

namespace App\Content\Blocks\Types;

use App\Content\Blocks\BlockType;
use App\Content\Blocks\Inline;
use App\Content\Blocks\Limits;
use App\Content\Blocks\RenderContext;
use App\Content\Blocks\RenderKit;
use App\Content\Blocks\TextKit;
use App\Content\Blocks\Z;
use App\Content\Js;
use stdClass;

final class ListBlock extends BlockType
{
    private const GAP = ['none' => 'space-y-0', 'sm' => 'space-y-1', 'md' => 'space-y-2', 'lg' => 'space-y-4'];

    private const SIZE = ['sm' => 'text-sm', 'base' => '', 'lg' => 'text-lg'];

    private const WEIGHT = ['normal' => '', 'medium' => 'font-medium', 'semibold' => 'font-semibold', 'bold' => 'font-bold'];

    private const FONT = ['sans' => '', 'serif' => 'font-serif'];

    public function meta(): array
    {
        return ['label' => 'List', 'group' => 'Content', 'description' => 'Bulleted or numbered list.'];
    }

    public function defaults(): array
    {
        return ['ordered' => false, 'items' => ['First item', 'Second item'], 'gap' => 'sm', 'size' => 'base', 'weight' => 'normal', 'font' => 'sans', 'align' => 'inherit'];
    }

    public function schema(): array
    {
        return Z::object([
            'ordered' => Z::bool(false),
            'items' => Z::array(Z::string(), Limits::LIST_ITEMS),
            'gap' => Z::enum(['none', 'sm', 'md', 'lg'], 'sm'),
            'size' => Z::enum(['sm', 'base', 'lg'], 'base'),
            'weight' => Z::enum(['normal', 'medium', 'semibold', 'bold'], 'normal'),
            'font' => Z::enum(['sans', 'serif'], 'sans'),
            'align' => Z::enum(['inherit', 'left', 'center', 'right', 'justify'], 'inherit'),
        ]);
    }

    public function html(array $block, RenderContext $ctx): string
    {
        $p = $block['props'];
        // The canvas also shows blank items (a fresh one after Enter must be typeable); the public page drops them.
        $items = $ctx->editor ? $p['items'] : array_filter($p['items'], static fn (string $item): bool => ! Js::blank($item));
        if ($items === []) {
            return '';
        }
        $tag = $p['ordered'] ? 'ol' : 'ul';
        // The defaults print the classes stored lists printed before these options existed.
        $classes = RenderKit::joinClasses(
            $p['ordered'] ? 'list-decimal' : 'list-disc',
            RenderKit::pick(self::GAP, $p['gap'], 'sm'),
            'pl-6 text-foreground marker:text-gold-600',
            RenderKit::pick(self::SIZE, $p['size'], 'base'),
            RenderKit::pick(self::WEIGHT, $p['weight'], 'normal'),
            RenderKit::pick(self::FONT, $p['font'], 'sans'),
            RenderKit::pick(RenderKit::TEXT_ALIGN, $p['align'], 'inherit'),
        );
        $lis = '';
        // `array_filter` keeps the stored index: the canvas writes typed text back to `items.<index>`.
        foreach ($items as $index => $item) {
            $lis .= '<li class="leading-relaxed"'.$ctx->field("items.{$index}", 'item').'>'.(Js::blank($item) ? '<br>' : Inline::inlineToHtml($item)).'</li>';
        }

        return "<{$tag} class=\"{$classes}\"".$ctx->hooks($block).'>'.$lis."</{$tag}>";
    }

    public function text(stdClass $props): array
    {
        return array_map(TextKit::richOf(...), TextKit::itemsOf($props->items ?? null));
    }
}
