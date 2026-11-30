import { z } from 'zod';
import type { BlockTypeModule } from '../block-type';
import { esc } from '../render-kit';
import { label } from '../schema-kit';
import { LIMITS } from '../types';

/** How many Downloads a list shows; the Inspector uses it too. Same range as `DownloadListBlock::LIMIT`. */
export const DOWNLOAD_LIST_LIMIT = { min: 3, max: 24, default: 6 } as const;

/**
 * The newest Downloads of the Page's scope, or of one of its directories (`directoryId`; one of another scope counts
 * as null, so moving the Page never shows another scope's files). Its public HTML needs the Page (Department, Downloads), which only the
 * server has, so here it prints `''` publicly and a placeholder card on the canvas, byte-identical to
 * `DownloadListBlock.php`.
 */
export const downloadList: BlockTypeModule<'download-list'> = {
    meta: {
        label: 'Download list',
        group: 'Page',
        description: 'The newest Downloads with a link to all files.',
    },
    rootOnly: true,
    pageOnly: true,
    serverPreview: true,
    defaults: () => ({ heading: '', limit: DOWNLOAD_LIST_LIMIT.default, directoryId: null }),
    schema: z.object({
        heading: label,
        limit: z
            .number()
            .int()
            .min(DOWNLOAD_LIST_LIMIT.min)
            .max(DOWNLOAD_LIST_LIMIT.max)
            .default(DOWNLOAD_LIST_LIMIT.default),
        directoryId: z.number().int().min(1).max(LIMITS.id).nullable().default(null),
    }),
    html(block, ctx) {
        if (!ctx.editor) return '';
        const p = block.props;
        const heading = p.heading.trim() ? `<p class="mt-1">${esc(p.heading)}</p>` : '';
        return `<div class="rounded-xl border border-dashed border-border bg-surface-alt p-6 text-center text-sm text-muted-foreground"${ctx.hooks(block)}><p class="font-semibold">Download list · ${p.limit} newest</p>${heading}</div>`;
    },
    // The list's heading never enters `search_text`: it is not the Page's own prose.
    text: () => [],
};
