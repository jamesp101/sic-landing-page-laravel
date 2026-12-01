import { z } from 'zod';
import type { BlockTypeModule } from '../block-type';
import { checkColors, colorParts, styleAttr } from '../colors';
import { esc, joinClasses, lines, pick } from '../render-kit';
import { boxAlign, color, label, url } from '../schema-kit';
import { isExternalHref, safeHref } from '../urls';

const SIZE = { sm: 'text-sm', base: 'text-base', lg: 'text-lg' } as const;
const ALIGN = { inherit: '', left: 'text-left', center: 'text-center', right: 'text-right' } as const;
const LINK = 'text-link underline-offset-4 hover:underline font-semibold';

/** A plain text link in its own paragraph. Twin: `App\Content\Blocks\Types\LinkBlock`. */
export const link: BlockTypeModule<'link'> = {
    meta: { label: 'Link', group: 'Content', description: 'A plain text link.' },
    defaults: () => ({ label: 'Read more', href: '/', newTab: false, align: 'inherit', size: 'base', color: '' }),
    schema: z.object({
        label,
        href: url,
        newTab: z.boolean().default(false),
        align: boxAlign,
        size: z.enum(['sm', 'base', 'lg']).default('base'),
        color,
    }),
    rules(props, report) {
        if (!props.label.trim()) report('Give the link a label.', ['label']);
        if (!safeHref(props.href)) report('Enter a valid link (https://, /path, mailto: or tel:).', ['href']);
        checkColors(props, ['color'], report);
    },
    html(block, ctx) {
        const p = block.props;
        const href = safeHref(p.href);
        if (!p.label.trim() || href === null) return '';
        const target = p.newTab || isExternalHref(href) ? ' target="_blank" rel="noopener noreferrer"' : '';
        const text = colorParts(p.color, 'text');
        const classes = joinClasses(pick(SIZE, p.size, 'base'), text?.className, pick(ALIGN, p.align, 'inherit'));
        return `<p class="${classes}"${styleAttr(text)}${ctx.hooks(block)}><a href="${esc(href)}" class="${LINK}"${target}${ctx.field('label', 'line')}>${lines(p.label)}</a></p>`;
    },
    text: () => [],
};
