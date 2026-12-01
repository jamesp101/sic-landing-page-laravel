/**
 * Server previews of a Page document's data Blocks for the Block editor canvas: sends the top-level `serverPreview`
 * Blocks (in document order) with the Page's scope to `pages.preview` a short while after the last change, and keeps
 * the editor HTML and frame the server printed for each Block id. Plain TypeScript (no runes, no DOM): the editing
 * session (`components/admin/editor/session.ts`) owns one and puts its `view` in its own.
 *
 * Only data Blocks are sent: the page-wide plan (one h1, first-of-type, one priority image) reads only them, so the
 * server builds the public page's plan; typing in a plain Block leaves the input unchanged and sends nothing. A
 * document without data Blocks sends nothing and has no entries. A Department change re-sends at once. The request
 * rules are `PreviewQueue`'s (`preview-queue.ts`).
 */
import type { ServerBlockHtml } from './blocks/page-canvas';
import { createDocument, serializeDocument } from './blocks/document';
import { blockModule, isBlockType } from './blocks/registry';
import type { Block } from './blocks/types';
import { IDLE_QUEUE_VIEW, PreviewQueue, type QueueView, type Scheduler } from './preview-queue';
import type { PortResult } from './slide-designer-session';

/** The Page as the preview needs it. */
export interface PageScope {
    /** null for a Page not saved yet. */
    id: number | null;
    title: string;
    /** null = Main site. */
    departmentId: number | null;
}

/** What `pages.preview` takes on the content path. */
export interface BlockPreviewInput extends PageScope {
    /** A block document of the top-level serverPreview Blocks, document order. */
    content: string;
}

/** What `pages.preview` answers on the content path (`sections` is `[]` there and not read). */
export interface BlockPreviewResult {
    heading: string;
    /** True when no sent Block prints the Page's h1, so the page prints a hidden one with `heading`. */
    needsHeading: boolean;
    blocks: { id: string; html: string; frame: 'flow' | 'bleed' }[];
}

export interface BlockPreviewPort {
    preview(input: BlockPreviewInput): Promise<PortResult<BlockPreviewResult>>;
}

export interface BlockPreviewView {
    status: QueueView<BlockPreviewResult>['status'];
    heading: string;
    needsHeading: boolean;
    /** Editor HTML and frame by Block id, from the last good answer. */
    blocks: Readonly<Record<string, ServerBlockHtml>>;
    /** Message of the last failure (`''` when the latest answer was good). */
    message: string;
}

export const IDLE_BLOCK_PREVIEW: BlockPreviewView = Object.freeze({
    status: 'idle',
    heading: '',
    needsHeading: false,
    blocks: Object.freeze({}),
    message: '',
});

/** The request for these Blocks and scope; null when the document has no data Block (nothing to send). */
export function blockPreviewInput(blocks: Block[], scope: PageScope): BlockPreviewInput | null {
    const sent = blocks.filter((block) => isBlockType(block.type) && blockModule(block.type).serverPreview === true);
    if (sent.length === 0) return null;
    return {
        id: scope.id,
        title: scope.title,
        departmentId: scope.departmentId,
        content: serializeDocument(createDocument(sent)),
    };
}

export interface BlockPreviewsOptions {
    port: BlockPreviewPort;
    /** Called after every later change of `view` (not from `update` or `refresh`). */
    onchange: () => void;
    schedule?: Scheduler;
    delay?: number;
}

export class BlockPreviews {
    readonly #queue: PreviewQueue<BlockPreviewInput, BlockPreviewResult>;
    /** The Department of the last scope seen; undefined before the first `update`. */
    #departmentId: number | null | undefined = undefined;
    #source: QueueView<BlockPreviewResult> = IDLE_QUEUE_VIEW;
    #entriesOf: BlockPreviewResult | null = null;
    #entries: Readonly<Record<string, ServerBlockHtml>> = IDLE_BLOCK_PREVIEW.blocks;
    #view: BlockPreviewView = IDLE_BLOCK_PREVIEW;

    constructor(options: BlockPreviewsOptions) {
        this.#queue = new PreviewQueue({
            send: (input) => options.port.preview(input),
            onchange: options.onchange,
            schedule: options.schedule,
            delay: options.delay,
        });
    }

    /** Rebuilt only when the queue's view changed, so an unchanged preview keeps its object. */
    get view(): BlockPreviewView {
        const source = this.#queue.view;
        if (source !== this.#source) {
            this.#source = source;
            this.#view = this.#build(source);
        }
        return this.#view;
    }

    /**
     * Takes the latest document and scope. No data Block: the entries are dropped and nothing is sent. A Department
     * change sends at once: the same Blocks print another Department's data.
     */
    update(blocks: Block[], scope: PageScope): void {
        const moved = this.#departmentId !== undefined && scope.departmentId !== this.#departmentId;
        this.#departmentId = scope.departmentId;
        const input = blockPreviewInput(blocks, scope);
        if (input === null) {
            this.#queue.clear();
            return;
        }
        this.#queue.update(input);
        if (moved) this.#queue.refresh();
    }

    /** Sends the latest input now, even when it equals the last one sent. */
    refresh(): void {
        this.#queue.refresh();
    }

    /** Stops any waiting send and ignores answers still to come. */
    dispose(): void {
        this.#queue.dispose();
    }

    #build(source: QueueView<BlockPreviewResult>): BlockPreviewView {
        if (source === IDLE_QUEUE_VIEW) return IDLE_BLOCK_PREVIEW;
        const result = source.result;
        if (result !== this.#entriesOf) {
            this.#entriesOf = result;
            this.#entries = result
                ? Object.fromEntries(result.blocks.map((entry) => [entry.id, { html: entry.html, frame: entry.frame }]))
                : IDLE_BLOCK_PREVIEW.blocks;
        }
        return {
            status: source.status,
            heading: result?.heading ?? '',
            needsHeading: result?.needsHeading ?? false,
            blocks: this.#entries,
            message: source.message,
        };
    }
}
