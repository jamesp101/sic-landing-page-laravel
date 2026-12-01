/**
 * The contract of one Block type. Every Block type is a module in `block-types/` that implements
 * `BlockTypeModule` and is listed once in `registry.ts`, whose type makes the compiler reject a Block type
 * without a module. Pure TypeScript: no Svelte, no DOM (the editor's icon and Inspector panel live in the
 * editor module of the same name in `components/admin/editor/block-types/`).
 */
import type { z } from 'zod';
import type { Block, BlockMeta, BlockType, PropsByType } from './types';

/** Reports a cross-field problem on a prop (`path` = the prop's path, e.g. `['images', 1, 'alt']`). */
export type Report = (message: string, path?: (string | number)[]) => void;

/**
 * Where a Block document is shown: a post (Rich content sections count as posts) or a Page. A page-only Block type
 * is refused by validation, dropped by rendering and hidden from the palette in a post document. Twin of
 * `App\Content\Blocks\DocumentContext`.
 */
export type DocumentContext = 'post' | 'page';

/** What a Block type's `html` needs from the renderer. */
export interface RenderContext {
    /** Admin canvas: adds editor hooks and placeholders. */
    editor: boolean;
    /** The document's context: a post document drops page-only Blocks at every depth. */
    documentContext: DocumentContext;
    /**
     * The attributes of a Block's root element (leading space included): its anchor as `id` (`anchors.ts`), then on
     * the canvas the `data-block-*` hooks. Every Block type prints it on its root.
     */
    hooks(block: Block, empty?: boolean): string;
    /** Renders child blocks in this context. */
    children(children: Block[] | undefined): string;
    /**
     * Marks the element holding a text prop as typeable on the canvas (leading space included), `''` on the public
     * site. `path` is the prop's path (`'title'`, `'items.2.body'`); `rich` keeps bold, italic, links and line breaks;
     * `item` is rich text that is one entry of a string list (`items.<index>`): Enter and pasted lines make new entries;
     * `line` is plain text that keeps line breaks (Shift+Enter; printed by `lines` in `render-kit.ts`).
     */
    field(path: string, kind: EditKind): string;
    /** Wraps escaped text that shares its element with other markup in a marked `<span>`; the text itself publicly. */
    editable(path: string, kind: EditKind, html: string): string;
}

export type EditKind = 'plain' | 'rich' | 'item' | 'line';

/** Stored JSON of unknown shape, as seen by plain-text extraction. */
export type Json = Record<string, unknown>;

export interface BlockTypeModule<T extends BlockType> {
    /** Palette label, group and description. */
    meta: BlockMeta;
    /** Holds child blocks. */
    container?: true;
    /** Can only be placed at the top level of a document. */
    rootOnly?: true;
    /** Only allowed in a Page document: refused by validation, dropped by rendering and hidden from the palette in a post document. */
    pageOnly?: true;
    /** Only a Department's Page may hold it: refused by `pages.save` on a Main site Page and hidden from its palette. */
    departmentOnly?: true;
    /**
     * Why a Block with these validated props may not sit on a Main site Page; null when it may (`pages.save` refuses
     * it there). Without it, a `departmentOnly` type never may. `BlockType::mainSiteIssue()` in PHP.
     */
    mainSiteIssue?(props: PropsByType[T]): string | null;
    /**
     * The editor canvas shows the server's HTML for it (`pages.preview`): its HTML needs data only the server has, and
     * `html()` is its placeholder until the answer arrives. `BlockType::serverPreview()` in PHP.
     */
    serverPreview?: true;
    /** Props of a freshly created block. */
    defaults(): PropsByType[T];
    /** Shape of the props: whitelisted values, limits, defaults for missing props. */
    schema: z.ZodType;
    /** Cross-field rules that need more than a shape check; run on schema-normalised props. */
    rules?(props: PropsByType[T], report: Report): void;
    /** Public HTML (or the canvas HTML when `ctx.editor`); every string escaped, every URL filtered. */
    html(block: Block<T>, ctx: RenderContext): string;
    /** Readable texts for search and excerpts, from stored props of unknown shape. Tolerates anything. */
    text(props: Json): string[];
}

/** Whether a Block of this type may appear in a document of this context (`DocumentContext::allows` in PHP). */
export function allowedIn(kind: BlockTypeModule<BlockType>, context: DocumentContext): boolean {
    return context === 'page' || kind.pageOnly !== true;
}

/**
 * Whether a Block of this type may be placed on a Page of this scope (`onDepartment`: a Department's Page). A scope
 * rule beside the document context: the palette asks it, `scopeIssues` reports the misplaced Blocks.
 */
export function allowedOn(kind: BlockTypeModule<BlockType>, onDepartment: boolean): boolean {
    return onDepartment || kind.departmentOnly !== true;
}

/** Why a Block may not sit on a Main site Page, or null (`BlockType::mainSiteIssue()` in PHP). */
export function mainSiteIssue<T extends BlockType>(kind: BlockTypeModule<T>, props: PropsByType[T]): string | null {
    if (kind.mainSiteIssue) return kind.mainSiteIssue(props);
    return kind.departmentOnly ? "This element can only be used on a Department's Page." : null;
}
