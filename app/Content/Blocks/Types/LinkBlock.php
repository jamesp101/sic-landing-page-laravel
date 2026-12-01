<?php

declare(strict_types=1);

namespace App\Content\Blocks\Types;

use App\Content\Blocks\BlockType;
use App\Content\Blocks\Colors;
use App\Content\Blocks\Limits;
use App\Content\Blocks\RenderContext;
use App\Content\Blocks\RenderKit;
use App\Content\Blocks\Urls;
use App\Content\Blocks\Z;
use App\Content\Js;
use Closure;
use stdClass;

/** A plain text link in its own paragraph. Twin: `lib/blocks/block-types/link.ts`. */
final class LinkBlock extends BlockType
{
    private const SIZE = ['sm' => 'text-sm', 'base' => 'text-base', 'lg' => 'text-lg'];

    private const ALIGN = ['inherit' => '', 'left' => 'text-left', 'center' => 'text-center', 'right' => 'text-right'];

    private const LINK = 'text-link underline-offset-4 hover:underline font-semibold';

    public function meta(): array
    {
        return ['label' => 'Link', 'group' => 'Content', 'description' => 'A plain text link.'];
    }

    public function defaults(): array
    {
        return ['label' => 'Read more', 'href' => '/', 'newTab' => false, 'align' => 'inherit', 'size' => 'base', 'color' => ''];
    }

    public function schema(): array
    {
        return Z::object([
            'label' => Z::str(Limits::LABEL),
            'href' => Z::str(Limits::URL),
            'newTab' => Z::bool(false),
            'align' => Z::enum(['inherit', 'left', 'center', 'right'], 'inherit'),
            'size' => Z::enum(['sm', 'base', 'lg'], 'base'),
            'color' => Z::str(Limits::LABEL),
        ]);
    }

    public function rules(array $props, Closure $report): void
    {
        if (Js::blank($props['label'])) {
            $report('Give the link a label.', ['label']);
        }
        if (Urls::safeHref($props['href']) === null) {
            $report('Enter a valid link (https://, /path, mailto: or tel:).', ['href']);
        }
        Colors::check($props, ['color'], $report);
    }

    public function html(array $block, RenderContext $ctx): string
    {
        $p = $block['props'];
        $href = Urls::safeHref($p['href']);
        if (Js::blank($p['label']) || $href === null) {
            return '';
        }
        $target = $p['newTab'] || Urls::isExternalHref($href) ? ' target="_blank" rel="noopener noreferrer"' : '';
        $text = Colors::parts($p['color'], 'text');
        $classes = RenderKit::joinClasses(RenderKit::pick(self::SIZE, $p['size'], 'base'), $text['className'] ?? null, RenderKit::pick(self::ALIGN, $p['align'], 'inherit'));

        return '<p class="'.$classes.'"'.Colors::styleAttr($text).$ctx->hooks($block).'><a href="'.RenderKit::esc($href).'" class="'.self::LINK.'"'.$target.$ctx->field('label', 'line').'>'.RenderKit::lines($p['label']).'</a></p>';
    }

    public function text(stdClass $props): array
    {
        return [];
    }
}
