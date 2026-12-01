import { z } from 'zod';
import type { BlockTypeModule } from '../block-type';
import { str } from '../schema-kit';
import { LIMITS } from '../types';

/**
 * Custom HTML, printed as written: the site's CSP (nonce scripts, no `unsafe-inline`) keeps its scripts and inline
 * handlers from running. Only a Superadmin may add or change one (`Content::htmlChanges`, enforced by `pages.save` and
 * `posts.*`). Its text never enters `search_text`. Twin: `App\Content\Blocks\Types\HtmlBlock`.
 */
export const html: BlockTypeModule<'html'> = {
    meta: { label: 'Custom HTML', group: 'Advanced', description: 'HTML printed as written (Superadmins only).' },
    defaults: () => ({ html: '' }),
    schema: z.object({ html: str(LIMITS.html) }),
    html(block, ctx) {
        const source = block.props.html;
        if (!source.trim())
            return ctx.editor
                ? `<div class="rounded-xl border border-dashed border-border-strong bg-surface-alt p-6 text-center text-sm text-muted-foreground"${ctx.hooks(block)}>Custom HTML. Write it in the inspector.</div>`
                : '';
        return `<div class="sic-html" data-sic-html${ctx.hooks(block)}>${source}</div>`;
    },
    text: () => [],
};
