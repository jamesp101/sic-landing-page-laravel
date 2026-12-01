/**
 * The page-only rule with a probe type: refused, dropped and flagged in a post document, kept in a Page document.
 * Twin of `tests/Unit/Content/PageOnlyTest.php`. The probe is added to the real registry objects inside the
 * module mock, before `schema.ts` builds its type enum, so every registry export (lookups, `paletteGroups`)
 * sees it; it never enters the production registry or the parity fixtures.
 */
import { describe, expect, it, vi } from 'vitest';
import { allowedIn } from './block-type';
import { checkContent, editableBlocks, renderContent, searchTextOf } from './content';
import { renderBlocks } from './render';
import { BLOCK_TYPES, blockModule, paletteGroups } from './registry';
import { parseBlockDocument, validateDocument } from './schema';
import type { Block, BlockType } from './types';

vi.mock('./registry', async (importOriginal) => {
    const registry = await importOriginal<typeof import('./registry')>();
    const { z } = await import('zod');
    const { esc } = await import('./render-kit');
    const probe = {
        meta: { label: 'Probe', group: 'Content', description: 'Test-only page-only Block.' },
        pageOnly: true,
        defaults: () => ({ heading: 'Probe heading' }),
        schema: z.object({ heading: z.string().max(300).default('') }),
        html: (block: Block, ctx: { hooks(block: Block): string }) =>
            `<p data-probe${ctx.hooks(block)}>${esc((block.props as unknown as { heading: string }).heading)}</p>`,
        text: (props: Record<string, unknown>) => [typeof props.heading === 'string' ? props.heading : ''],
    };
    Object.assign(registry.BLOCK_REGISTRY, { probe });
    (registry.BLOCK_TYPES as string[]).push('probe');
    return { ...registry };
});

const PROBE = 'probe' as BlockType;
const REFUSED = 'Probe 1: This element can only be used on Pages.';
const NOTICE =
    '<div class="rounded-lg border border-dashed border-destructive px-3 py-2 text-sm text-destructive" data-block-id="p1" data-block-type="probe" data-block-label="Probe">Probe can only be used on Pages. Remove it.</div>';

const probe = (heading = 'Hello', id = 'p1') => ({ id, type: 'probe', props: { heading } });
const paragraph = { id: 'a1', type: 'paragraph', props: { text: 'Plain words' } };
const section = (children: unknown[]) => ({ id: 's1', type: 'section', props: {}, children });
const raw = (blocks: unknown[]) => ({ type: 'sic-blocks', version: 1, blocks });
const json = (blocks: unknown[]) => JSON.stringify(raw(blocks));

/** Normalised blocks, as the renderer receives them. */
function normalised(blocks: unknown[]): Block[] {
    const result = validateDocument(raw(blocks), 'page');
    if (!result.ok) throw new Error(JSON.stringify(result.issues));
    return result.document.blocks;
}

describe('allowedIn', () => {
    it('lets a page hold anything and a post only general types', () => {
        expect(allowedIn(blockModule(PROBE), 'post')).toBe(false);
        expect(allowedIn(blockModule(PROBE), 'page')).toBe(true);
        // Real page-only types (Phase 4 onward) are refused in a post too; compare against each module's own flag.
        for (const type of BLOCK_TYPES) {
            expect(allowedIn(blockModule(type), 'post')).toBe(!('pageOnly' in blockModule(type)));
            expect(allowedIn(blockModule(type), 'page')).toBe(true);
        }
    });
});

describe('validateDocument in a document context', () => {
    it('refuses a page-only block at the top level of a post document, by default', () => {
        expect(validateDocument(raw([probe()]))).toEqual({ ok: false, issues: [{ blockId: 'p1', message: REFUSED }] });
        expect(validateDocument(raw([probe()]), 'post')).toEqual(validateDocument(raw([probe()])));
    });

    it('refuses it nested in a container of a post document', () => {
        expect(validateDocument(raw([section([probe()])]))).toEqual({
            ok: false,
            issues: [{ blockId: 'p1', message: 'Probe 2: This element can only be used on Pages.' }],
        });
    });

    it('accepts it at any depth in a page document', () => {
        expect(validateDocument(raw([probe()]), 'page').ok).toBe(true);
        const nested = validateDocument(raw([section([probe()])]), 'page');
        expect(nested.ok && nested.document.blocks[0]?.children?.[0]?.props).toEqual({ heading: 'Hello' });
    });

    it('threads the context through parseBlockDocument', () => {
        expect(parseBlockDocument(json([probe()])).ok).toBe(false);
        expect(parseBlockDocument(json([probe()]), 'page').ok).toBe(true);
    });
});

describe('renderBlocks in a document context', () => {
    it('drops it publicly and flags it on the canvas of a post document', () => {
        const publicHtml = renderBlocks(normalised([paragraph, probe()]));
        expect(publicHtml).toContain('Plain words');
        expect(publicHtml).not.toContain('data-probe');
        expect(renderBlocks(normalised([probe()]))).toBe('');
        expect(renderBlocks(normalised([probe()]), { editor: true })).toBe(
            `<div class="flex flex-col gap-5" data-sic-blocks>${NOTICE}</div>`,
        );
    });

    it('drops it inside a container of a post document', () => {
        expect(renderBlocks(normalised([section([probe()])]))).not.toContain('data-probe');
    });

    it('prints it in a page document', () => {
        const blocks = normalised([probe('Tom & Jerry')]);
        expect(renderBlocks(blocks, { context: 'page' })).toBe(
            '<div class="flex flex-col gap-5" data-sic-blocks><p data-probe>Tom &amp; Jerry</p></div>',
        );
        expect(renderBlocks(blocks, { editor: true, context: 'page' })).toContain('<p data-probe data-block-id="p1"');
    });
});

describe('content in a document context', () => {
    it('checks and renders per context, in either order', () => {
        const value = json([probe()]);
        expect(checkContent(value)).toEqual({ ok: false, message: REFUSED });
        expect(checkContent(value, 'page').ok).toBe(true);
        expect(checkContent(value)).toEqual({ ok: false, message: REFUSED });
        expect(renderContent(value)).toBe('');
        expect(renderContent(value, 'page')).toContain('<p data-probe>Hello</p>');
    });

    it('stores the normalised value and its search text in page context', () => {
        const value =
            '{"type":"sic-blocks","version":1,"blocks":[{"id":"p1","type":"probe","props":{"heading":"Hello","junk":1}}]}';
        expect(checkContent(value, 'page')).toEqual({
            ok: true,
            value: '{"type":"sic-blocks","version":1,"blocks":[{"id":"p1","type":"probe","props":{"heading":"Hello"}}]}',
        });
        expect(searchTextOf(value, 'page')).toBe('Hello');
    });

    it('loads a page document into the editor as normalised blocks, a post document as raw blocks', () => {
        const value = json([{ id: 'p1', type: 'probe', props: {} }]);
        expect(editableBlocks(value, 'page')).toEqual([{ id: 'p1', type: 'probe', props: { heading: '' } }]);
        expect(editableBlocks(value)).toEqual([{ id: 'p1', type: 'probe', props: {} }]);
    });
});

describe('paletteGroups', () => {
    it('offers the page-only type only in a page document', () => {
        const typesOf = (context: 'post' | 'page') => paletteGroups(context).flatMap((entry) => entry.types);
        expect(typesOf('post')).not.toContain(PROBE);
        expect(typesOf('page')).toContain(PROBE);
        expect(paletteGroups('page').find((entry) => entry.types.includes(PROBE))?.group).toBe('Content');
        // Grouped order differs from palette order, so compare as sets.
        expect([...typesOf('post')].sort()).toEqual(
            BLOCK_TYPES.filter((type) => !('pageOnly' in blockModule(type))).sort(),
        );
    });
});
