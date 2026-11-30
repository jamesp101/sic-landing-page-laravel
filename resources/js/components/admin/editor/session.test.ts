import { describe, expect, it, vi } from 'vitest';
import { IDLE_BLOCK_PREVIEW, type BlockPreviewInput, type BlockPreviewResult } from '@/lib/block-preview';
import { createBlock, createDocument, findBlock, serializeDocument } from '@/lib/blocks/document';
import { deleteBlock, failed, type EditResult } from '@/lib/blocks/edit';
import type { Block } from '@/lib/blocks/types';
import type { PortResult } from '@/lib/slide-designer-session';
import { EditorSession } from './session';

// A test-only data Block (`serverPreview`), added to the real registry objects; it never reaches the parity fixtures.
vi.mock('@/lib/blocks/registry', async (importOriginal) => {
    const registry = await importOriginal<typeof import('@/lib/blocks/registry')>();
    const { z } = await import('zod');
    const probe = {
        meta: { label: 'Data probe', group: 'Content', description: 'Test-only data Block.' },
        rootOnly: true,
        serverPreview: true,
        defaults: () => ({ heading: '' }),
        schema: z.object({ heading: z.string().max(300).default('') }),
        html: () => '<p>placeholder</p>',
        text: () => [],
    };
    Object.assign(registry.BLOCK_REGISTRY, { 'data-probe': probe });
    (registry.BLOCK_TYPES as string[]).push('data-probe');
    return { ...registry };
});

function setup(blocks: Block[], initialValue = '') {
    let now = 0;
    const emitted: string[] = [];
    let changes = 0;
    const session: EditorSession = new EditorSession(
        blocks,
        initialValue,
        () => {
            changes++;
            emitted.push(session.value);
        },
        { clock: () => now },
    );
    return { session, emitted, advance: (ms: number) => (now += ms), changes: () => changes };
}

function run(session: EditorSession, result: EditResult) {
    if (failed(result)) throw new Error(result.error);
    session.apply(result);
}

const texts = (session: EditorSession) => session.view.blocks.map((block) => Reflect.get(block.props, 'text'));

describe('EditorSession value', () => {
    it('emits the stored input untouched until the first edit', () => {
        const { session } = setup([createBlock('paragraph')], 'legacy *markdown*');
        expect(session.value).toBe('legacy *markdown*');
        session.apply({ blocks: [] });
        expect(session.value).toBe('');
    });

    it('serializes the blocks as a document once edited', () => {
        const paragraph = createBlock('paragraph', { text: 'a' });
        const { session } = setup([paragraph]);
        session.setProps(paragraph.id, { text: 'b' });
        expect(session.value).toBe(serializeDocument(createDocument(session.view.blocks)));
        expect(texts(session)).toEqual(['b']);
    });

    it('undo re-emits the previous value, redo the later one', () => {
        const paragraph = createBlock('paragraph', { text: 'a' });
        const { session, emitted } = setup([paragraph], 'original');
        session.setProps(paragraph.id, { text: 'b' }, false);
        session.undo();
        expect(session.value).toBe('original');
        expect(emitted.at(-1)).toBe('original');
        session.redo();
        expect(emitted.at(-1)).toBe(session.value);
        expect(texts(session)).toEqual(['b']);
    });

    it('undo and redo with nothing to travel to change nothing', () => {
        const { session, changes } = setup([createBlock('paragraph')]);
        session.undo();
        session.redo();
        expect(changes()).toBe(0);
        expect(session.view.canUndo).toBe(false);
        expect(session.view.canRedo).toBe(false);
    });
});

describe('EditorSession selection', () => {
    it('ignores ids that are not in the document', () => {
        const paragraph = createBlock('paragraph');
        const { session } = setup([paragraph]);
        session.select(paragraph.id);
        expect(session.view.selectedId).toBe(paragraph.id);
        session.select('missing');
        expect(session.view.selectedId).toBeNull();
    });

    it('is cleared when an edit removes the selected block, and applied when the edit names one', () => {
        const a = createBlock('paragraph');
        const b = createBlock('paragraph');
        const { session } = setup([a, b]);
        session.select(a.id);
        session.apply({ blocks: [b] });
        expect(session.view.selectedId).toBeNull();
        session.apply({ blocks: [b, a], select: a.id });
        expect(session.view.selectedId).toBe(a.id);
    });

    it('follows a delete to the neighbour and falls back to nothing when undo removes the selection', () => {
        const a = createBlock('paragraph');
        const b = createBlock('paragraph');
        const { session } = setup([a, b]);
        session.select(a.id);
        run(session, deleteBlock(session.view.blocks, a.id));
        expect(session.view.selectedId).toBe(b.id);
        session.undo();
        expect(session.view.blocks).toHaveLength(2);
        expect(session.view.selectedId).toBe(b.id);

        const added = createBlock('divider');
        session.apply({ blocks: [...session.view.blocks, added], select: added.id });
        expect(findBlock(session.view.blocks, added.id)).not.toBeNull();
        session.undo();
        expect(session.view.selectedId).toBeNull();
    });

    it('is cleared by redo when the redone state lacks the selected block', () => {
        const a = createBlock('paragraph');
        const b = createBlock('paragraph');
        const { session } = setup([a, b]);
        session.apply({ blocks: [b] });
        session.undo();
        session.select(a.id);
        session.redo();
        expect(session.view.selectedId).toBeNull();
    });
});

describe('EditorSession history', () => {
    it('coalesces rapid edits to the same field of the same block into one undo step', () => {
        const paragraph = createBlock('paragraph', { text: 'a' });
        const { session, advance } = setup([paragraph]);
        for (const text of ['ab', 'abc', 'abcd']) {
            session.setProps(paragraph.id, { text });
            advance(100);
        }
        expect(texts(session)).toEqual(['abcd']);
        session.undo();
        expect(texts(session)).toEqual(['a']);
        expect(session.view.canUndo).toBe(false);
    });

    it('keeps separate steps after the coalescing window, for other fields, or when not coalescing', () => {
        const paragraph = createBlock('paragraph', { text: 'a' });
        const { session, advance } = setup([paragraph]);
        session.setProps(paragraph.id, { text: 'b' });
        advance(5000);
        session.setProps(paragraph.id, { text: 'c' });
        session.setProps(paragraph.id, { tone: 'muted' });
        session.setProps(paragraph.id, { text: 'd' }, false);
        session.setProps(paragraph.id, { text: 'e' }, false);
        session.undo();
        expect(texts(session)).toEqual(['d']);
        session.undo(); // tone
        session.undo(); // c
        session.undo(); // b
        expect(texts(session)).toEqual(['b']);
        session.undo();
        expect(texts(session)).toEqual(['a']);
    });

    it('records no step for an edit that changes nothing', () => {
        const paragraph = createBlock('paragraph');
        const { session, changes } = setup([paragraph]);
        session.apply({ blocks: session.view.blocks });
        expect(session.view.canUndo).toBe(false);
        expect(changes()).toBe(0);
    });

    it('bumps the revision on every document change and on resync, but not on selection', () => {
        const paragraph = createBlock('paragraph');
        const { session } = setup([paragraph]);
        const start = session.view.revision;
        session.select(paragraph.id);
        expect(session.view.revision).toBe(start);
        session.apply({ blocks: [] });
        session.undo();
        session.resync();
        expect(session.view.revision).toBe(start + 3);
    });
});

describe('EditorSession previews', () => {
    const dataBlock = (id: string, heading = ''): Block =>
        ({ id, type: 'data-probe', props: { heading } }) as unknown as Block;
    const settle = () => new Promise((resolve) => setTimeout(resolve, 0));

    function withPreviews(blocks: Block[]) {
        const sent: BlockPreviewInput[] = [];
        const answers: ((result: PortResult<BlockPreviewResult>) => void)[] = [];
        let changes = 0;
        const session = new EditorSession(blocks, '', () => changes++, {
            clock: () => 0,
            previews: {
                port: {
                    preview(input) {
                        sent.push(input);
                        return new Promise((resolve) => answers.push(resolve));
                    },
                },
                scope: { id: 1, title: 'About', departmentId: null },
            },
        });
        return {
            session,
            sent,
            reply: (i: number, r: PortResult<BlockPreviewResult>) => answers[i](r),
            changes: () => changes,
        };
    }

    const answer = (id: string, html: string): PortResult<BlockPreviewResult> => ({
        ok: true,
        data: { heading: 'About', needsHeading: false, blocks: [{ id, html, frame: 'bleed' }] },
    });

    it('is idle without the option', () => {
        const { session } = setup([createBlock('paragraph')]);
        expect(session.view.previews).toBe(IDLE_BLOCK_PREVIEW);
        session.setPreviewScope({ id: 1, title: 'x', departmentId: 2 });
        expect(session.view.previews).toBe(IDLE_BLOCK_PREVIEW);
    });

    it('sends the first document, takes the answer into the view and stays out of undo', async () => {
        const { session, sent, reply } = withPreviews([dataBlock('d1')]);
        expect(session.view.previews.status).toBe('loading');
        await settle();
        expect(sent).toHaveLength(1);
        reply(0, answer('d1', '<div>D1</div>'));
        await settle();
        expect(session.view.previews.blocks).toEqual({ d1: { html: '<div>D1</div>', frame: 'bleed' } });
        // The answer is no document change: nothing to undo, the revision stays.
        expect(session.view.canUndo).toBe(false);
        expect(session.view.revision).toBe(0);
    });

    it('feeds every document change, undo included', async () => {
        const { session, sent } = withPreviews([dataBlock('d1')]);
        await settle();
        session.setProps('d1', { heading: 'News' }, false);
        await new Promise((resolve) => setTimeout(resolve, 450));
        expect(JSON.parse(sent[1].content).blocks[0].props.heading).toBe('News');
        session.undo();
        await new Promise((resolve) => setTimeout(resolve, 450));
        expect(JSON.parse(sent[2].content).blocks[0].props.heading).toBe('');
    });

    it('`setPreviewScope` re-sends at once on a Department change', async () => {
        const { session, sent, changes } = withPreviews([dataBlock('d1')]);
        await settle();
        const before = changes();
        session.setPreviewScope({ id: 1, title: 'About', departmentId: 5 });
        expect(sent.map((input) => input.departmentId)).toEqual([null, 5]);
        expect(session.view.previews.status).toBe('loading');
        expect(changes()).toBeGreaterThan(before);
    });

    it('`dispose` ignores the answers still to come', async () => {
        const { session, reply } = withPreviews([dataBlock('d1')]);
        await settle();
        session.dispose();
        reply(0, answer('d1', '<div>D1</div>'));
        await settle();
        expect(session.view.previews.blocks).toEqual({});
    });
});
