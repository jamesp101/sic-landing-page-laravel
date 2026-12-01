import { z } from 'zod';
import type { BlockTypeModule } from '../block-type';
import { checkColors, colorParts, styleAttr, type ColorParts } from '../colors';
import { imageSizes, responsiveAttrs } from '../image-sources';
import { esc, joinClasses } from '../render-kit';
import { color, label, url } from '../schema-kit';
import { isExternalHref, safeHref, safeImageSrc } from '../urls';

/** CSS `aspect-ratio` of each `aspect` choice (`auto` keeps the image's own shape). */
export const IMAGE_ASPECTS = {
    auto: '',
    '1:1': '1/1',
    '4:3': '4/3',
    '3:2': '3/2',
    '16:9': '16/9',
    '21:9': '21/9',
    '3:4': '3/4',
    '2:3': '2/3',
} as const;

/** `object-fit` class of each `fit` choice. */
export const IMAGE_FITS = { cover: 'object-cover', contain: 'object-contain', fill: 'object-fill' } as const;

/** Figure class of each `align` choice; used only with a `displayWidth`. */
export const IMAGE_ALIGNS = { left: 'mr-auto', center: 'mx-auto', right: 'ml-auto' } as const;

export type ImageAspect = keyof typeof IMAGE_ASPECTS;
export type ImageFit = keyof typeof IMAGE_FITS;
export type ImageAlign = keyof typeof IMAGE_ALIGNS;

const keys = <T extends object>(map: T) => Object.keys(map) as [keyof T & string, ...(keyof T & string)[]];

/** ` style="…"` from declarations, `''` without any. */
function style(declarations: string[]): string {
    return declarations.length === 0 ? '' : ` style="${esc(declarations.join(';'))}"`;
}

/** `width` / `height` attributes when both sizes are known (they reserve the space before the image loads). */
function sizeAttrs(width: number | null, height: number | null): string {
    if (width === null || height === null || !Number.isInteger(width) || !Number.isInteger(height)) return '';
    return width > 0 && height > 0 ? ` width="${width}" height="${height}"` : '';
}

/** The image inside its link, if it has a valid one; external links open in a new tab. */
function linkedImage(img: string, link: string, block: boolean): string {
    const href = link ? safeHref(link) : null;
    if (href === null) return img;
    const anchorClass = block ? 'block rounded-xl' : 'inline-block rounded-xl';
    if (isExternalHref(href)) {
        return `<a href="${esc(href)}" target="_blank" rel="noopener noreferrer" class="${anchorClass}">${img}<span class="sr-only"> (opens in a new tab)</span></a>`;
    }
    return `<a href="${esc(href)}" class="${anchorClass}">${img}</a>`;
}

function captionHtml(caption: string, text: ColorParts | null, field: string): string {
    if (!caption.trim()) return '';
    const classes = joinClasses('mt-2 text-sm', text ? text.className : 'text-muted-foreground');
    return `<figcaption class="${classes}"${styleAttr(text)}${field}>${esc(caption)}</figcaption>`;
}

export const image: BlockTypeModule<'image'> = {
    meta: {
        label: 'Image',
        group: 'Media',
        description: 'Uploaded or linked image with alt text, caption and link.',
    },
    defaults: () => ({
        src: '',
        alt: '',
        decorative: false,
        caption: '',
        width: null,
        height: null,
        link: '',
        color: '',
        background: '',
        displayWidth: null,
        aspect: 'auto',
        fit: 'cover',
        focusX: 50,
        focusY: 50,
        align: 'center',
    }),
    schema: z.object({
        src: url,
        alt: label,
        decorative: z.boolean().default(false),
        caption: label,
        width: z.number().int().min(1).max(20_000).nullable().default(null),
        height: z.number().int().min(1).max(20_000).nullable().default(null),
        link: url,
        color,
        background: color,
        displayWidth: z.number().int().min(10).max(100).nullable().default(null),
        aspect: z.enum(keys(IMAGE_ASPECTS)).default('auto'),
        fit: z.enum(keys(IMAGE_FITS)).default('cover'),
        focusX: z.number().int().min(0).max(100).default(50),
        focusY: z.number().int().min(0).max(100).default(50),
        align: z.enum(keys(IMAGE_ALIGNS)).default('center'),
    }),
    rules(props, report) {
        if (!props.src) report('Choose an image.', ['src']);
        else if (!safeImageSrc(props.src)) report('This image address is not allowed.', ['src']);
        if (!props.decorative && !props.alt.trim()) {
            report('Describe the image in the alt text, or mark it as decorative.', ['alt']);
        }
        if (props.link) {
            if (!safeHref(props.link)) report('Enter a valid link (https://, /path, mailto: or tel:).', ['link']);
            else if (props.decorative) report('A linked image needs alt text that names the link target.', ['link']);
        }
        checkColors(props, ['color', 'background'], report);
    },
    html(block, ctx) {
        const p = block.props;
        const src = safeImageSrc(p.src);
        if (src === null)
            return ctx.editor
                ? `<figure class="rounded-xl border border-dashed border-border-strong bg-surface-alt p-8 text-center text-sm text-muted-foreground"${ctx.hooks(block)}>Choose an image in the inspector.</figure>`
                : '';
        const alt = p.decorative ? '' : p.alt;
        const caption = captionHtml(p.caption, colorParts(p.color, 'text'), ctx.field('caption', 'plain'));
        const width = p.width !== null && Number.isInteger(p.width) && p.width > 0 ? p.width : null;
        const display = p.displayWidth !== null && Number.isInteger(p.displayWidth) ? p.displayWidth : null;
        const sources = responsiveAttrs(src, width, width === null ? '' : imageSizes(width, display));
        const ratio: string = IMAGE_ASPECTS[p.aspect] ?? '';
        const imgStyles: string[] = [];
        let imgClass = 'h-auto max-w-full rounded-xl';
        if (display !== null) imgClass += ' w-full';
        if (ratio !== '') {
            imgClass += ` ${IMAGE_FITS[p.fit] ?? 'object-cover'}`;
            imgStyles.push(`aspect-ratio:${ratio}`);
            if (p.fit === 'cover' && (p.focusX !== 50 || p.focusY !== 50)) {
                imgStyles.push(`object-position:${p.focusX}% ${p.focusY}%`);
            }
        }
        const img = `<img src="${esc(src)}" alt="${esc(alt)}"${sizeAttrs(p.width, p.height)}${sources} loading="lazy" decoding="async" class="${imgClass}"${style(imgStyles)}>`;
        const bg = colorParts(p.background, 'bg');
        const figureClass = joinClasses(
            bg ? joinClasses('rounded-2xl p-4', bg.className) : '',
            display !== null ? (IMAGE_ALIGNS[p.align] ?? 'mx-auto') : '',
        );
        const figureStyles = [bg?.style ?? '', display !== null ? `width:${display}%` : ''].filter((s) => s !== '');
        const frame = `${figureClass ? ` class="${figureClass}"` : ''}${style(figureStyles)}`;
        return `<figure${frame}${ctx.hooks(block)}>${linkedImage(img, p.link, display !== null)}${caption}</figure>`;
    },
    text: () => [],
};
