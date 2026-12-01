import { describe, expect, it } from 'vitest';
import { parseClip, prepareClip, serializeClip, textToBlocks } from './clipboard';
import { createBlock, flatten } from './document';
import type { Block } from './types';

const ids = (blocks: Block[]) => flatten(blocks).map(({ block }) => block.id);

describe('serializeClip / parseClip', () => {
    it('round-trips Blocks through the clipboard text', () => {
        const blocks = [createBlock('heading', { text: 'Hello' }), createBlock('paragraph', { text: 'World' })];
        const text = serializeClip(blocks, 'post');
        expect(text.startsWith('sic-blocks-clip:')).toBe(true);
        expect(parseClip(text)).toEqual(blocks);
    });

    it('returns null for foreign text', () => {
        expect(parseClip('Hello there')).toBeNull();
        expect(parseClip('sic-blocks-clip:not json')).toBeNull();
        expect(parseClip('sic-blocks-clip:{"type":"other","version":1,"blocks":[]}')).toBeNull();
        expect(parseClip('sic-blocks-clip:{"type":"sic-blocks-clip","version":2,"blocks":[{}]}')).toBeNull();
        expect(parseClip('{"type":"sic-blocks","version":1,"blocks":[]}')).toBeNull();
    });
});

describe('prepareClip', () => {
    it('gives every Block fresh unique ids, nested children included', () => {
        const card = createBlock('card');
        card.children = [createBlock('heading', { text: 'Inside' }), createBlock('paragraph', { text: 'Too' })];
        const source = [card, createBlock('divider')];
        const prepared = prepareClip(parseClip(serializeClip(source, 'post'))!, 'post', true);
        if (!prepared.ok) throw new Error(prepared.message);
        const fresh = ids(prepared.blocks);
        expect(fresh).toHaveLength(4);
        expect(new Set(fresh).size).toBe(4);
        expect(fresh.some((id) => ids(source).includes(id))).toBe(false);
        expect(prepared.blocks[0].children?.[0].props).toMatchObject({ text: 'Inside' });
        const again = prepareClip(source, 'post', true);
        if (!again.ok) throw new Error(again.message);
        expect(ids(again.blocks).some((id) => fresh.includes(id))).toBe(false);
    });

    it('refuses a page-only Block in a Post, at any depth, and allows it on a Page', () => {
        expect(prepareClip([createBlock('banner')], 'post', true)).toEqual({
            ok: false,
            message: 'This element can only be used on a Page.',
        });
        const section = createBlock('section');
        section.children = [createBlock('post-list')];
        expect(prepareClip([section], 'post', true).ok).toBe(false);
        expect(prepareClip([createBlock('banner')], 'page', true).ok).toBe(true);
    });

    it('refuses invalid props and never returns them', () => {
        const bad = { id: 'x', type: 'heading', props: { text: 'Hi', level: 9 } } as unknown as Block;
        const prepared = prepareClip([bad], 'post', true);
        expect(prepared.ok).toBe(false);
        if (!prepared.ok) expect(prepared.message).toMatch(/^Cannot paste\. Heading 1:/);
        expect(prepareClip([{ id: 'x', type: 'nope', props: {} } as unknown as Block], 'post', true).ok).toBe(false);
    });
});

describe('textToBlocks', () => {
    it('makes one escaped Paragraph per blank-line-separated chunk', () => {
        const blocks = textToBlocks('First line\nsame chunk\r\n\r\n  \n*Second* [x]\n\n');
        expect(blocks.map((block) => block.type)).toEqual(['paragraph', 'paragraph']);
        expect(blocks.map((block) => Reflect.get(block.props, 'text'))).toEqual([
            'First line\nsame chunk',
            '\\*Second\\* \\[x\\]',
        ]);
        expect(textToBlocks('   \n\n ')).toEqual([]);
    });
});
