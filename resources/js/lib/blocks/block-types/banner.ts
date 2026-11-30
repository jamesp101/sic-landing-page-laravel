import { z } from 'zod';
import type { BlockTypeModule } from '../block-type';
import { esc } from '../render-kit';
import { str } from '../schema-kit';

/** Longest eyebrow, title and lead (characters), the Banner section's limits; the Inspector uses them too. */
export const BANNER_LIMITS = { eyebrow: 80, title: 160, lead: 400 } as const;

const INTRO_NOTE = 'Department intro: shows the Department name and description.';

/**
 * The page banner of a Page document. Its public HTML needs the Page (title, Department), which only the server
 * has, so here it prints `''` publicly and a placeholder card on the canvas, byte-identical to `BannerBlock.php`.
 */
export const banner: BlockTypeModule<'banner'> = {
    meta: { label: 'Banner', group: 'Page', description: 'Page heading with an eyebrow and a lead.' },
    rootOnly: true,
    pageOnly: true,
    serverPreview: true,
    defaults: () => ({ eyebrow: '', title: '', lead: '', departmentIntro: false }),
    schema: z.object({
        eyebrow: str(BANNER_LIMITS.eyebrow),
        title: str(BANNER_LIMITS.title),
        lead: str(BANNER_LIMITS.lead),
        departmentIntro: z.boolean().default(false),
    }),
    html(block, ctx) {
        if (!ctx.editor) return '';
        const p = block.props;
        const lead = p.lead.trim() ? `<p class="mt-2 text-sm text-muted-foreground">${esc(p.lead)}</p>` : '';
        const intro = p.departmentIntro
            ? `<p class="mt-3 text-xs font-semibold text-muted-foreground">${INTRO_NOTE}</p>`
            : '';
        return `<div class="rounded-2xl border border-dashed border-border-strong bg-surface-alt p-6"${ctx.hooks(block)}><p class="text-xs font-semibold uppercase tracking-widest text-link">${esc(p.eyebrow.trim() ? p.eyebrow : 'Banner')}</p><p class="mt-2 text-2xl font-bold text-foreground">${esc(p.title.trim() ? p.title : 'Page title')}</p>${lead}${intro}</div>`;
    },
    // Banner text never enters `search_text`: the Page description would repeat its title.
    text: () => [],
};
