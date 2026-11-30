import { describe, expect, it } from 'vitest';
import { fixture } from '../parity/fixtures';
import { createBlock } from './document';
import { flowPart, renderPageCanvas, type ServerBlockHtml } from './page-canvas';
import { renderBlocks } from './render';

const FLOW = (html: string) => flowPart(html);
const words = (id: string, text: string) => {
    const block = createBlock('paragraph', { text });
    block.id = id;
    return block;
};
const a = words('a', 'First words');
const b = words('b', 'Placeholder of b');
const c = words('c', 'Last words');
const flowOf = (...blocks: ReturnType<typeof words>[]) => renderBlocks(blocks, { editor: true, context: 'page' });

describe('flowPart', () => {
    it('frames a flow part as page-document.blade.php does (page-flow-frame.json)', () => {
        const { html, expected } = fixture<{ html: string; expected: string }>('Content', 'page-flow-frame');
        expect(flowPart(html)).toBe(expected);
    });
});

describe('renderPageCanvas', () => {
    it('is empty for an empty document', () => {
        expect(renderPageCanvas([], { editor: true, previews: {} })).toBe('');
    });

    it('keeps every Block in one framed flow part without previews', () => {
        expect(renderPageCanvas([a, b, c], { editor: true, previews: {} })).toBe(FLOW(flowOf(a, b, c)));
    });

    it('splits the flow around a bleed entry and prints the entry raw', () => {
        const bleed = '<section data-block-id="b">Server b</section>';
        const html = renderPageCanvas([a, b, c], { editor: true, previews: { b: { html: bleed, frame: 'bleed' } } });
        expect(html).toBe(FLOW(flowOf(a)) + bleed + FLOW(flowOf(c)));
        expect(html).not.toContain('Placeholder of b');
    });

    it('splices a flow entry by id inside the flow part', () => {
        const server = '<div data-block-id="b">Server b</div>';
        const html = renderPageCanvas([a, b, c], { editor: true, previews: { b: { html: server, frame: 'flow' } } });
        expect(html).toBe(FLOW(renderBlocks([a, b, c], { editor: true, context: 'page', serverHtml: { b: server } })));
        expect(html).toContain('Server b');
        expect(html).not.toContain('Placeholder of b');
    });

    it('keeps a Block whose entry has no HTML, or that has no entry, in the flow with its TS HTML', () => {
        const previews: Record<string, ServerBlockHtml> = {
            b: { html: '', frame: 'bleed' },
            gone: { html: 'x', frame: 'bleed' },
        };
        expect(renderPageCanvas([a, b, c], { editor: true, previews })).toBe(FLOW(flowOf(a, b, c)));
    });

    it('prints only bleed entries when the document holds nothing else', () => {
        const bleed = '<section>Server</section>';
        expect(renderPageCanvas([b], { editor: false, previews: { b: { html: bleed, frame: 'bleed' } } })).toBe(bleed);
    });
});
