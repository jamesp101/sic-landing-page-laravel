/**
 * Copy and paste of Blocks between Block editors (the same one, a Post and a Page, two tabs). A clip is plain text,
 * `sic-blocks-clip:` followed by JSON, so it travels through the system clipboard and `localStorage`. A clip is
 * untrusted: `prepareClip` gives it fresh ids and validates it for the target document before anything is inserted.
 * No DOM.
 */
import { allowedIn, type DocumentContext } from './block-type';
import { createBlock, createDocument, newId } from './document';
import { escapeInline } from './inline';
import { blockModule, isBlockType } from './registry';
import { scopeIssues, validateDocument } from './schema';
import { LIMITS, type Block } from './types';

export const CLIP_TYPE = 'sic-blocks-clip';
export const CLIP_VERSION = 1;
const PREFIX = `${CLIP_TYPE}:`;

export type PreparedClip = { ok: true; blocks: Block[] } | { ok: false; message: string };

/** The clipboard text of these Blocks; `context` records the document they came from. */
export function serializeClip(blocks: Block[], context: DocumentContext): string {
    return PREFIX + JSON.stringify({ type: CLIP_TYPE, version: CLIP_VERSION, context, blocks });
}

const isObject = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);

/** The Blocks of a clip, not yet validated; `null` for any other text. */
export function parseClip(text: string): Block[] | null {
    if (!text.startsWith(PREFIX) || text.length > LIMITS.documentChars + PREFIX.length + 64) return null;
    try {
        const parsed: unknown = JSON.parse(text.slice(PREFIX.length));
        if (!isObject(parsed) || parsed.type !== CLIP_TYPE || parsed.version !== CLIP_VERSION) return null;
        if (!Array.isArray(parsed.blocks) || parsed.blocks.length === 0) return null;
        return parsed.blocks as Block[];
    } catch {
        return null;
    }
}

/** Paragraph Blocks for plain text from outside the site: one per blank-line-separated chunk. */
export function textToBlocks(text: string): Block[] {
    return text
        .replace(/\r\n?/g, '\n')
        .split(/\n\s*\n/)
        .map((chunk) => chunk.trim())
        .filter((chunk) => chunk !== '')
        .map((chunk) => createBlock('paragraph', { text: escapeInline(chunk) }));
}

/**
 * A deep copy of untrusted Blocks with fresh ids at every depth and no anchors (a pasted anchor would repeat the
 * original's); what is not an object is left to validation.
 */
function withNewIds(raw: unknown[]): unknown[] {
    return raw.map((item) => {
        if (!isObject(item)) return item;
        const { anchor: _anchor, ...rest } = item;
        const copy: Record<string, unknown> = { ...rest, id: newId() };
        if (Array.isArray(item.children)) copy.children = withNewIds(item.children);
        return copy;
    });
}

/** Whether every Block of an untrusted tree may appear in a document of this context. */
function allowedTree(raw: unknown[], context: DocumentContext): boolean {
    return raw.every(
        (item) =>
            !isObject(item) ||
            ((!isBlockType(item.type) || allowedIn(blockModule(item.type), context)) &&
                (!Array.isArray(item.children) || allowedTree(item.children, context))),
    );
}

/**
 * Makes a clip ready to insert into a document of `targetContext`: fresh unique ids at every depth, then the
 * document's validation (props normalised, invalid Blocks refused). A Page on the Main site (`onDepartment` false)
 * also refuses the Blocks only a Department's Page may hold.
 */
export function prepareClip(blocks: Block[], targetContext: DocumentContext, onDepartment: boolean): PreparedClip {
    if (blocks.length === 0) return { ok: false, message: 'There is nothing to paste.' };
    if (!allowedTree(blocks, targetContext)) return { ok: false, message: 'This element can only be used on a Page.' };
    const result = validateDocument(createDocument(withNewIds(blocks) as Block[]), targetContext);
    if (!result.ok) return { ok: false, message: `Cannot paste. ${result.issues[0]?.message ?? 'Invalid element.'}` };
    if (targetContext === 'page') {
        const issue = scopeIssues(result.document, onDepartment)[0];
        if (issue) return { ok: false, message: `Cannot paste. ${issue.message}` };
    }
    return { ok: true, blocks: result.document.blocks };
}
