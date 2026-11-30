/**
 * Rich content: the one place that decides whether a stored value is a Block document or Legacy Markdown
 * (posts, the Rich content sections of Pages and Page documents) and what comes out of it. A Block document is
 * validated and rendered in its `DocumentContext`: `post` (the default, Rich content sections included) or `page`;
 * only a Page document may hold page-only Blocks.
 *
 * Rule: content that opens with `{"type":"sic-blocks"` (leading whitespace ignored) is a Block document.
 * If it does not parse or validate it renders `''`, has an empty Excerpt and fails `check` - its JSON never
 * reaches a page. Anything else is Markdown / MDX-lite, whose headings already sit below the page's single
 * h1 (Markdown `#` renders as h2, block headings are h2-h4), so no further shifting happens here.
 *
 * `parseContent` classifies and parses once; `html`, `text`, `excerpt` and `check` share that work.
 */
import type { DocumentContext } from './block-type';
import { parseMarkdown } from '../markdown';
import { stripMarkdown } from '../markdown-strip';
import { createBlock, isBlockDocument } from './document';
import { documentToPlainText } from './plain-text';
import { ALBUM_ATTR } from './block-types/album';
import { renderBlocks } from './render';
import { parseBlockJson } from './schema';
import type { Block } from './types';

/** Longest Excerpt (characters, ellipsis included). */
export const EXCERPT_LENGTH = 200;

export type ContentCheck = { ok: true; value: string } | { ok: false; message: string };

export interface RichContent {
    readonly format: 'empty' | 'blocks' | 'markdown';
    /** Public HTML. */
    html(): string;
    /** Plain text with markup stripped and whitespace collapsed. */
    text(): string;
    /** Plain text cut to `EXCERPT_LENGTH`. */
    excerpt(): string;
    /**
     * Save-time gate: block documents are validated and re-serialised in normalised form (empty ones
     * become `''`), Markdown passes through untouched.
     */
    check(): ContentCheck;
}

const once = <T>(compute: () => T): (() => T) => {
    let done = false;
    let value: T;
    return () => {
        if (!done) {
            value = compute();
            done = true;
        }
        return value;
    };
};

export function clampExcerpt(text: string): string {
    return text.length <= EXCERPT_LENGTH ? text : `${text.slice(0, EXCERPT_LENGTH - 1).trimEnd()}…`;
}

export function parseContent(content: string | null | undefined, context: DocumentContext = 'post'): RichContent {
    const source = content ?? '';
    const format = !source ? 'empty' : isBlockDocument(source) ? 'blocks' : 'markdown';
    const excerpt = (text: () => string) => once(() => clampExcerpt(text()));

    if (format === 'blocks') {
        const parsed = once(() => parseBlockJson(source, context));
        const text = once(() => documentToPlainText(parsed().raw));
        return {
            format,
            html: once(() => {
                const { result } = parsed();
                return result.ok ? renderBlocks(result.document.blocks, { context }) : '';
            }),
            text,
            excerpt: excerpt(text),
            check: once((): ContentCheck => {
                const { result } = parsed();
                if (!result.ok) return { ok: false, message: result.issues[0]?.message ?? 'Invalid content.' };
                if (result.document.blocks.length === 0) return { ok: true, value: '' };
                return { ok: true, value: JSON.stringify(result.document) };
            }),
        };
    }

    const text = once(() => (format === 'empty' ? '' : stripMarkdown(source)));
    return {
        format,
        html: once(() => (format === 'empty' ? '' : parseMarkdown(source))),
        text,
        excerpt: excerpt(text),
        check: () => ({ ok: true, value: source }),
    };
}

/** Stored content → HTML for public pages. */
export const renderContent = (content: string | null | undefined, context: DocumentContext = 'post'): string =>
    parseContent(content, context).html();

/** Whether rendered content (`renderContent`/`html()`) contains an album, i.e. needs the public lightbox script. */
export const hasAlbum = (html: string): boolean => html.includes(` ${ALBUM_ATTR}`);

/** Stored content → Excerpt of at most `EXCERPT_LENGTH` characters. */
export const excerptOf = (content: string | null | undefined, context: DocumentContext = 'post'): string =>
    parseContent(content, context).excerpt();

/** Save-time gate for a content column (see `RichContent.check`). */
export const checkContent = (content: string, context: DocumentContext = 'post'): ContentCheck =>
    parseContent(content, context).check();

/**
 * Stored content → blocks for the editor. Empty → none; a valid block document → its blocks; a block document
 * that fails validation but still has a `blocks` array → those blocks as-is (nothing is lost, the editor lists
 * the issues); anything else (Markdown, unparseable block JSON) → one Markdown block holding the source.
 */
export function editableBlocks(content: string | null | undefined, context: DocumentContext = 'post'): Block[] {
    const source = content ?? '';
    const { format } = parseContent(source, context);
    if (format === 'empty' || !source.trim()) return [];
    if (format === 'blocks') {
        const { raw, result } = parseBlockJson(source, context);
        if (result.ok) return result.document.blocks;
        if (typeof raw === 'object' && raw !== null && 'blocks' in raw && Array.isArray(raw.blocks)) {
            return raw.blocks as Block[];
        }
    }
    return [createBlock('markdown', { source })];
}

/** Stored content → plain text (markup stripped, whitespace collapsed): the `searchText` column of posts and page sections, meta descriptions and feeds. */
export const searchTextOf = (content: string | null | undefined, context: DocumentContext = 'post'): string =>
    parseContent(content, context).text();
