import { z } from 'zod';
import type { BlockTypeModule } from '../block-type';

/**
 * A Page's Carousel: the shared Slides of the Page's scope, which only the server reads. Here it prints `''`
 * publicly and a placeholder card on the canvas, byte-identical to `CarouselBlock.php`; the server preview
 * (`pages.preview`) replaces the card with the Slides. It stores no props: the height and the label follow the scope.
 */
export const carousel: BlockTypeModule<'carousel'> = {
    meta: { label: 'Carousel', group: 'Page', description: 'The slides of this page.' },
    rootOnly: true,
    pageOnly: true,
    serverPreview: true,
    defaults: () => ({}),
    schema: z.object({}),
    html(block, ctx) {
        if (!ctx.editor) return '';
        return `<div class="rounded-xl border border-dashed border-border bg-surface-alt p-6 text-center text-sm text-muted-foreground"${ctx.hooks(block)}><p class="font-semibold">Carousel</p><p class="mt-1">The slides of this page show here.</p></div>`;
    },
    // Slide text never entered `search_text`, and the Block stores none.
    text: () => [],
};
