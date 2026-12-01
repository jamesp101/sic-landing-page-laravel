/**
 * Block document → semantic HTML. Pure TypeScript: runs during SSR, in tests and inside
 * the admin canvas, so the editor shows exactly what visitors get. Every string is escaped, every URL is
 * filtered, every colour is a design token or a validated `#rrggbb` (`colors.ts`) and headings are clamped to h2–h4 (the page owns its single h1).
 * Each Block type renders itself (`html` of its module in `block-types/`); this file walks the tree.
 */
import { allowedIn, type DocumentContext, type RenderContext } from './block-type';
import { BLOCK_REGISTRY, isBlockType, blockModule } from './registry';
import { esc } from './render-kit';
import type { Block } from './types';

export interface RenderOptions {
    /** Adds `data-block-*` hooks, drop-target hints and video placeholders for the admin canvas. */
    editor?: boolean;
    /** The document's context (default `post`): a post document drops page-only Blocks. */
    context?: DocumentContext;
    /**
     * Server-printed HTML by Block id (`pages.preview`), printed instead of the type's `html()`: editor canvas only.
     * The server HTML carries the same `data-block-*` hooks, so the canvas selects it like any other Block.
     */
    serverHtml?: Readonly<Record<string, string>>;
}

type ServerHtml = RenderOptions['serverHtml'];

function renderBlock(block: Block, ctx: RenderContext, serverHtml: ServerHtml): string {
    if (!isBlockType(block.type)) return '';
    if (serverHtml && Object.hasOwn(serverHtml, block.id)) return serverHtml[block.id];
    const kind = blockModule(block.type);
    if (!allowedIn(kind, ctx.documentContext)) {
        // Dropped publicly; on the canvas it stays selectable so it can be deleted.
        return ctx.editor
            ? `<div class="rounded-lg border border-dashed border-destructive px-3 py-2 text-sm text-destructive"${ctx.hooks(block)}>${esc(kind.meta.label)} can only be used on Pages. Remove it.</div>`
            : '';
    }
    const html = kind.html(block as never, ctx);
    if (html || !ctx.editor) return html;
    // Blocks that render nothing publicly (e.g. an empty heading) still need a canvas element so they can be selected.
    return `<div class="rounded-lg border border-dashed border-border-strong px-3 py-2 text-sm text-muted-foreground"${ctx.hooks(block)}>Empty ${esc(BLOCK_REGISTRY[block.type].meta.label.toLowerCase())}. Fill it in using the inspector.</div>`;
}

function contextFor(editor: boolean, documentContext: DocumentContext, serverHtml: ServerHtml): RenderContext {
    const ctx: RenderContext = {
        editor,
        documentContext,
        hooks(block, empty = false) {
            const anchor = typeof block.anchor === 'string' && block.anchor ? ` id="${esc(block.anchor)}"` : '';
            if (!editor) return anchor;
            const { label } = BLOCK_REGISTRY[block.type].meta;
            return `${anchor} data-block-id="${esc(block.id)}" data-block-type="${block.type}" data-block-label="${esc(label)}"${empty ? ' data-empty="true"' : ''}`;
        },
        children: (children) => (children ?? []).map((child) => renderBlock(child, ctx, serverHtml)).join(''),
        field: (path, kind) => (editor ? ` data-edit="${esc(path)}" data-edit-kind="${kind}"` : ''),
        editable: (path, kind, html) => (editor ? `<span${ctx.field(path, kind)}>${html}</span>` : html),
    };
    return ctx;
}

/** Renders a list of blocks inside the standard vertical flow wrapper. Returns `''` when nothing renders. */
export function renderBlocks(blocks: Block[], options: RenderOptions = {}): string {
    const ctx = contextFor(options.editor === true, options.context ?? 'post', options.serverHtml);
    const inner = ctx.children(blocks);
    return inner ? `<div class="flex flex-col gap-5" data-sic-blocks>${inner}</div>` : '';
}
