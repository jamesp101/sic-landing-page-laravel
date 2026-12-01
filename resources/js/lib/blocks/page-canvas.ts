/**
 * The editor canvas of a Page document, laid out as the public page lays it out (`PageRenderer` and
 * `components/site/page-document.blade.php`): a run of flow Blocks is one framed flow part, a Block the server
 * reported as `bleed` prints its own section and frame. Data Blocks show the HTML the server printed for them
 * (`pages.preview`, by Block id); a Block without an entry (just added, invalid, or before the first answer) shows its
 * TS `html()`, its placeholder, and stays in the flow. Svelte-free.
 *
 * Change `flowPart` with `page-document.blade.php`: both print the fixture `tests/Unit/Content/fixtures/page-flow-frame.json`.
 */
import { renderBlocks } from './render';
import type { Block } from './types';

/** One Block's server preview: its editor HTML and how it sits on the Page. */
export interface ServerBlockHtml {
    html: string;
    frame: 'flow' | 'bleed';
}

/** The flow part's frame, as `page-document.blade.php` prints it (fixture `page-flow-frame.json`). */
export function flowPart(html: string): string {
    return `<section data-content-section class="border-b border-border bg-surface py-16 md:py-24"><div class="page-frame"><div class="text-base leading-relaxed text-foreground">${html}</div></div></section>`;
}

/** A page-context document laid out as the public page: flow runs framed, bleed entries raw. `''` when nothing renders. */
export function renderPageCanvas(
    blocks: Block[],
    options: { editor: boolean; previews: Readonly<Record<string, ServerBlockHtml>> },
): string {
    const entryOf = (id: string): ServerBlockHtml | null =>
        Object.hasOwn(options.previews, id) && options.previews[id].html !== '' ? options.previews[id] : null;
    const serverHtml: Record<string, string> = {};
    for (const block of blocks) {
        const entry = entryOf(block.id);
        if (entry) serverHtml[block.id] = entry.html;
    }

    let out = '';
    let run: Block[] = [];
    const flush = () => {
        if (run.length === 0) return;
        const html = renderBlocks(run, { editor: options.editor, context: 'page', serverHtml });
        if (html) out += flowPart(html);
        run = [];
    };
    for (const block of blocks) {
        const entry = entryOf(block.id);
        if (entry?.frame === 'bleed') {
            flush();
            out += entry.html;
        } else {
            run.push(block);
        }
    }
    flush();
    return out;
}
