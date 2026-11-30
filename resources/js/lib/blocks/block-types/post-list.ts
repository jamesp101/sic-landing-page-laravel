import { z } from 'zod';
import type { BlockTypeModule } from '../block-type';
import { esc } from '../render-kit';
import { label } from '../schema-kit';

/** How many Posts a list shows; the Inspector uses it too. Same range as `PostListBlock::LIMIT`. */
export const POST_LIST_LIMIT = { min: 3, max: 12, default: 6 } as const;

/**
 * The newest Posts of the Page's scope. Its public HTML needs the Page (Department, Posts), which only the server
 * has, so here it prints `''` publicly and a placeholder card on the canvas, byte-identical to `PostListBlock.php`.
 */
export const postList: BlockTypeModule<'post-list'> = {
    meta: {
        label: 'Post list',
        group: 'Page',
        description: 'The newest Posts of this page’s Department or the Main site.',
    },
    rootOnly: true,
    pageOnly: true,
    serverPreview: true,
    defaults: () => ({ heading: '', limit: POST_LIST_LIMIT.default }),
    schema: z.object({
        heading: label,
        limit: z.number().int().min(POST_LIST_LIMIT.min).max(POST_LIST_LIMIT.max).default(POST_LIST_LIMIT.default),
    }),
    html(block, ctx) {
        if (!ctx.editor) return '';
        const p = block.props;
        const heading = p.heading.trim() ? `<p class="mt-1">${esc(p.heading)}</p>` : '';
        return `<div class="rounded-xl border border-dashed border-border bg-surface-alt p-6 text-center text-sm text-muted-foreground"${ctx.hooks(block)}><p class="font-semibold">Post list · ${p.limit} newest</p>${heading}</div>`;
    },
    // The list's heading never enters `search_text`: it is not the Page's own prose.
    text: () => [],
};
