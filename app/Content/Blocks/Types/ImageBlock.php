<?php

declare(strict_types=1);

namespace App\Content\Blocks\Types;

use App\Content\Blocks\BlockType;
use App\Content\Blocks\Colors;
use App\Content\Blocks\ImageSources;
use App\Content\Blocks\Limits;
use App\Content\Blocks\RenderContext;
use App\Content\Blocks\RenderKit;
use App\Content\Blocks\Urls;
use App\Content\Blocks\Z;
use App\Content\Js;
use Closure;
use stdClass;

final class ImageBlock extends BlockType
{
    /** CSS `aspect-ratio` of each `aspect` choice (`auto` keeps the image's own shape). */
    public const ASPECTS = ['auto' => '', '1:1' => '1/1', '4:3' => '4/3', '3:2' => '3/2', '16:9' => '16/9', '21:9' => '21/9', '3:4' => '3/4', '2:3' => '2/3'];

    /** `object-fit` class of each `fit` choice. */
    public const FITS = ['cover' => 'object-cover', 'contain' => 'object-contain', 'fill' => 'object-fill'];

    /** Figure class of each `align` choice; used only with a `displayWidth`. */
    public const ALIGNS = ['left' => 'mr-auto', 'center' => 'mx-auto', 'right' => 'ml-auto'];

    public function meta(): array
    {
        return ['label' => 'Image', 'group' => 'Media', 'description' => 'Uploaded or linked image with alt text, caption and link.'];
    }

    public function defaults(): array
    {
        return ['src' => '', 'alt' => '', 'decorative' => false, 'caption' => '', 'width' => null, 'height' => null, 'link' => '', 'color' => '', 'background' => '', 'displayWidth' => null, 'aspect' => 'auto', 'fit' => 'cover', 'focusX' => 50, 'focusY' => 50, 'align' => 'center'];
    }

    public function schema(): array
    {
        return Z::object([
            'src' => Z::str(Limits::URL),
            'alt' => Z::str(Limits::LABEL),
            'decorative' => Z::bool(false),
            'caption' => Z::str(Limits::LABEL),
            'width' => Z::int(1, 20_000, null, true),
            'height' => Z::int(1, 20_000, null, true),
            'link' => Z::str(Limits::URL),
            'color' => Z::str(Limits::LABEL),
            'background' => Z::str(Limits::LABEL),
            'displayWidth' => Z::int(10, 100, null, true),
            'aspect' => Z::enum(array_keys(self::ASPECTS), 'auto'),
            'fit' => Z::enum(array_keys(self::FITS), 'cover'),
            'focusX' => Z::int(0, 100, 50),
            'focusY' => Z::int(0, 100, 50),
            'align' => Z::enum(array_keys(self::ALIGNS), 'center'),
        ]);
    }

    public function rules(array $props, Closure $report): void
    {
        if ($props['src'] === '') {
            $report('Choose an image.', ['src']);
        } elseif (Urls::safeImageSrc($props['src']) === null) {
            $report('This image address is not allowed.', ['src']);
        }
        if (! $props['decorative'] && Js::blank($props['alt'])) {
            $report('Describe the image in the alt text, or mark it as decorative.', ['alt']);
        }
        if ($props['link'] !== '') {
            if (Urls::safeHref($props['link']) === null) {
                $report('Enter a valid link (https://, /path, mailto: or tel:).', ['link']);
            } elseif ($props['decorative']) {
                $report('A linked image needs alt text that names the link target.', ['link']);
            }
        }
        Colors::check($props, ['color', 'background'], $report);
    }

    public function html(array $block, RenderContext $ctx): string
    {
        $p = $block['props'];
        $src = Urls::safeImageSrc($p['src']);
        if ($src === null) {
            return $ctx->editor
                ? '<figure class="rounded-xl border border-dashed border-border-strong bg-surface-alt p-8 text-center text-sm text-muted-foreground"'.$ctx->hooks($block).'>Choose an image in the inspector.</figure>'
                : '';
        }
        $alt = $p['decorative'] ? '' : $p['alt'];
        $size = is_int($p['width']) && is_int($p['height']) && $p['width'] > 0 && $p['height'] > 0
            ? ' width="'.$p['width'].'" height="'.$p['height'].'"'
            : '';
        $text = Colors::parts($p['color'], 'text');
        $bg = Colors::parts($p['background'], 'bg');
        $caption = ! Js::blank($p['caption'])
            ? '<figcaption class="'.RenderKit::joinClasses('mt-2 text-sm', $text !== null ? $text['className'] : 'text-muted-foreground').'"'.Colors::styleAttr($text).$ctx->field('caption', 'plain').'>'.RenderKit::esc($p['caption']).'</figcaption>'
            : '';
        $width = is_int($p['width']) && $p['width'] > 0 ? $p['width'] : null;
        $display = is_int($p['displayWidth']) ? $p['displayWidth'] : null;
        $sources = ImageSources::attrs($src, $width, $width === null ? '' : ImageSources::imageSizes($width, $display));
        $ratio = self::ASPECTS[$p['aspect']] ?? '';
        $imgStyles = [];
        $imgClass = 'h-auto max-w-full rounded-xl';
        if ($display !== null) {
            $imgClass .= ' w-full';
        }
        if ($ratio !== '') {
            $imgClass .= ' '.(self::FITS[$p['fit']] ?? 'object-cover');
            $imgStyles[] = 'aspect-ratio:'.$ratio;
            if ($p['fit'] === 'cover' && ($p['focusX'] !== 50 || $p['focusY'] !== 50)) {
                $imgStyles[] = 'object-position:'.$p['focusX'].'% '.$p['focusY'].'%';
            }
        }
        $img = '<img src="'.RenderKit::esc($src).'" alt="'.RenderKit::esc($alt).'"'.$size.$sources.' loading="lazy" decoding="async" class="'.$imgClass.'"'.self::style($imgStyles).'>';
        $href = $p['link'] !== '' ? Urls::safeHref($p['link']) : null;
        $anchorClass = $display !== null ? 'block rounded-xl' : 'inline-block rounded-xl';
        $linked = match (true) {
            $href === null => $img,
            Urls::isExternalHref($href) => '<a href="'.RenderKit::esc($href).'" target="_blank" rel="noopener noreferrer" class="'.$anchorClass.'">'.$img.'<span class="sr-only"> (opens in a new tab)</span></a>',
            default => '<a href="'.RenderKit::esc($href).'" class="'.$anchorClass.'">'.$img.'</a>',
        };

        $figureClass = RenderKit::joinClasses(
            $bg !== null ? RenderKit::joinClasses('rounded-2xl p-4', $bg['className']) : '',
            $display !== null ? (self::ALIGNS[$p['align']] ?? 'mx-auto') : '',
        );
        $figureStyles = array_values(array_filter([$bg['style'] ?? '', $display !== null ? 'width:'.$display.'%' : ''], static fn (string $s): bool => $s !== ''));
        $frame = ($figureClass !== '' ? ' class="'.$figureClass.'"' : '').self::style($figureStyles);

        return '<figure'.$frame.$ctx->hooks($block).'>'.$linked.$caption.'</figure>';
    }

    /**
     * ` style="…"` from declarations, `''` without any.
     *
     * @param  list<string>  $declarations
     */
    private static function style(array $declarations): string
    {
        return $declarations === [] ? '' : ' style="'.RenderKit::esc(implode(';', $declarations)).'"';
    }

    public function text(stdClass $props): array
    {
        return [];
    }
}
