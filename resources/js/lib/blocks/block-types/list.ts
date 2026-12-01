import { z } from 'zod';
import type { BlockTypeModule } from '../block-type';
import { inlineToHtml } from '../inline';
import { joinClasses, pick, TEXT_ALIGN } from '../render-kit';
import { strings, textAlign } from '../schema-kit';
import { itemsOf, richOf } from '../text-kit';
import { LIMITS } from '../types';

const GAP = { none: 'space-y-0', sm: 'space-y-1', md: 'space-y-2', lg: 'space-y-4' } as const;
const SIZE = { sm: 'text-sm', base: '', lg: 'text-lg' } as const;
const WEIGHT = { normal: '', medium: 'font-medium', semibold: 'font-semibold', bold: 'font-bold' } as const;
const FONT = { sans: '', serif: 'font-serif' } as const;

export const list: BlockTypeModule<'list'> = {
    meta: { label: 'List', group: 'Content', description: 'Bulleted or numbered list.' },
    defaults: () => ({
        ordered: false,
        items: ['First item', 'Second item'],
        gap: 'sm',
        size: 'base',
        weight: 'normal',
        font: 'sans',
        align: 'inherit',
    }),
    schema: z.object({
        ordered: z.boolean().default(false),
        items: strings(LIMITS.listItems, z.string()),
        gap: z.enum(['none', 'sm', 'md', 'lg']).default('sm'),
        size: z.enum(['sm', 'base', 'lg']).default('base'),
        weight: z.enum(['normal', 'medium', 'semibold', 'bold']).default('normal'),
        font: z.enum(['sans', 'serif']).default('sans'),
        align: textAlign,
    }),
    html(block, ctx) {
        const p = block.props;
        // Keep each item's stored index: the canvas writes typed text back to `items.<index>`. The canvas also shows
        // blank items (a fresh one after Enter must be typeable); the public page drops them.
        const items = p.items.flatMap((item, index) => (item.trim() || ctx.editor ? [{ item, index }] : []));
        if (items.length === 0) return '';
        const tag = p.ordered ? 'ol' : 'ul';
        // The defaults print the classes stored lists printed before these options existed.
        const classes = joinClasses(
            p.ordered ? 'list-decimal' : 'list-disc',
            pick(GAP, p.gap, 'sm'),
            'pl-6 text-foreground marker:text-gold-600',
            pick(SIZE, p.size, 'base'),
            pick(WEIGHT, p.weight, 'normal'),
            pick(FONT, p.font, 'sans'),
            pick(TEXT_ALIGN, p.align, 'inherit'),
        );
        const lis = items
            .map(
                ({ item, index }) =>
                    `<li class="leading-relaxed"${ctx.field(`items.${index}`, 'item')}>${item.trim() ? inlineToHtml(item) : '<br>'}</li>`,
            )
            .join('');
        return `<${tag} class="${classes}"${ctx.hooks(block)}>${lis}</${tag}>`;
    },
    text: (props) => itemsOf(props.items).map(richOf),
};
