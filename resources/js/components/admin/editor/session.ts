/**
 * The block editor's editing session: the blocks, their undo history, the selection and the value to
 * store. It is plain TypeScript (no runes, no DOM): the component subscribes with `onchange` and
 * renders `view`, a fresh immutable snapshot after every change.
 *
 * Invariants: the selection always names a block that exists; every document change (edit, undo,
 * redo) bumps `revision` (the Layers list re-syncs on it) and emits the new `value`.
 *
 * A Page document's session may also own the server previews of its data Blocks (`previews` option,
 * `block-preview.ts`): every document change and scope change feeds them, `view.previews` holds their result. They are
 * derived from the blocks, so they are never undo steps.
 */
import { createDocument, findBlock, serializeDocument, setAnchor, updateBlock } from '@/lib/blocks/document';
import { deleteBlock, failed, pasteBlocks, replaceBlock, type Edit, type EditFailure } from '@/lib/blocks/edit';
import type { Block } from '@/lib/blocks/types';
import {
    BlockPreviews,
    IDLE_BLOCK_PREVIEW,
    type BlockPreviewPort,
    type BlockPreviewView,
    type PageScope,
} from '@/lib/block-preview';
import { canRedo, canUndo, commit, createHistory, redo, undo, type UndoHistory } from '@/lib/undo-history';

export interface SessionView {
    blocks: Block[];
    selectedId: string | null;
    /** Bumped on every document change and `resync()`. */
    revision: number;
    canUndo: boolean;
    canRedo: boolean;
    /** The server previews of the data Blocks (`IDLE_BLOCK_PREVIEW` without the `previews` option). */
    previews: BlockPreviewView;
}

export interface EditorSessionOptions {
    /** Time source for merging consecutive edits into one undo step. */
    clock?: () => number;
    /** Server previews of the top-level data Blocks (page context): where to ask and the Page's scope. */
    previews?: { port: BlockPreviewPort; scope: PageScope };
}

export class EditorSession {
    #blocks: Block[];
    #selectedId: string | null = null;
    #revision = 0;
    #history: UndoHistory<Block[]>;
    #view: SessionView;
    readonly #clock: () => number;
    readonly #previews: BlockPreviews | null = null;
    #scope: PageScope | null = null;

    /**
     * @param initialValue stored content the blocks came from; it is emitted unchanged until the first edit.
     * @param onchange called after every change of `view`; `value` is current by then.
     */
    constructor(
        private readonly initialBlocks: Block[],
        private readonly initialValue: string,
        private readonly onchange: () => void,
        options: EditorSessionOptions = {},
    ) {
        this.#clock = options.clock ?? Date.now;
        this.#blocks = initialBlocks;
        this.#history = createHistory(initialBlocks);
        if (options.previews) {
            this.#scope = options.previews.scope;
            this.#previews = new BlockPreviews({ port: options.previews.port, onchange: () => this.#publish() });
            this.#previews.update(initialBlocks, this.#scope);
        }
        this.#view = this.#snapshot();
    }

    get view(): SessionView {
        return this.#view;
    }

    /** Content to store: the untouched input before the first edit, `''` for an empty document, else the JSON document. */
    get value(): string {
        const blocks = this.#blocks;
        if (blocks === this.initialBlocks) return this.initialValue;
        return blocks.length ? serializeDocument(createDocument(blocks)) : '';
    }

    /** Selects a block; an unknown id clears the selection. */
    select(id: string | null): void {
        const next = id !== null && findBlock(this.#blocks, id) ? id : null;
        if (next === this.#selectedId) return;
        this.#selectedId = next;
        this.#publish();
    }

    /** Applies an edit as one undo step (`key`: consecutive edits with the same key within a short window merge). */
    apply(edit: Edit, key: string | null = null): void {
        if (edit.blocks === this.#blocks) return;
        this.#history = commit(this.#history, edit.blocks, key, this.#clock());
        this.#commit(edit.blocks, edit.select);
    }

    /** Edits a block's properties; typing in the same fields of the same block coalesces into one step. */
    setProps(id: string, patch: Record<string, unknown>, coalesce = true): void {
        const key = coalesce ? `props:${id}:${Object.keys(patch).join(',')}` : null;
        this.apply({ blocks: updateBlock(this.#blocks, id, patch) }, key);
    }

    /** The selected block as a clip (a one-block list), or `null` when nothing is selected. Changes nothing. */
    copy(): Block[] | null {
        const found = this.#selectedId === null ? null : findBlock(this.#blocks, this.#selectedId);
        return found ? [found.block] : null;
    }

    /** Copies the selected block, then deletes it as one undo step. */
    cut(): Block[] | null {
        const clip = this.copy();
        if (!clip) return null;
        const result = deleteBlock(this.#blocks, clip[0].id);
        if (failed(result)) return null;
        this.apply(result);
        return clip;
    }

    /**
     * Inserts prepared blocks (`prepareClip`: validated, fresh ids) after the selected block at the same level, or
     * at the end when nothing is selected, as one undo step; the first is selected. A failure changes nothing.
     */
    paste(clip: Block[]): EditFailure | null {
        const result = pasteBlocks(this.#blocks, clip, this.#selectedId);
        if (failed(result)) return result;
        this.apply(result);
        return null;
    }

    /** Sets a block's anchor (`''` removes it); typing in the same block's anchor coalesces into one step. */
    setAnchor(id: string, anchor: string): void {
        this.apply({ blocks: setAnchor(this.#blocks, id, anchor) }, `anchor:${id}`);
    }

    /**
     * Replaces block `id` with prepared blocks (`prepareClip`: validated, fresh ids) at its place, as one undo step;
     * the first is selected (AI writing's rewrite). A failure changes nothing.
     */
    replace(id: string, blocks: Block[]): EditFailure | null {
        const result = replaceBlock(this.#blocks, id, blocks);
        if (failed(result)) return result;
        this.apply(result);
        return null;
    }

    undo(): void {
        this.#travel(undo);
    }

    redo(): void {
        this.#travel(redo);
    }

    /** Makes the Layers list rebuild from the blocks (e.g. after a rejected drop). */
    resync(): void {
        this.#revision++;
        this.#publish();
    }

    /** Replaces the Page's scope (title, Department) the previews print with; a Department change re-sends at once. */
    setPreviewScope(scope: PageScope): void {
        if (!this.#previews) return;
        this.#scope = scope;
        this.#previews.update(this.#blocks, scope);
        if (this.#previews.view !== this.#view.previews) this.#publish();
    }

    /** Stops the previews: no request is sent and no answer is taken after this. */
    dispose(): void {
        this.#previews?.dispose();
    }

    #travel(change: (history: UndoHistory<Block[]>) => UndoHistory<Block[]>): void {
        const next = change(this.#history);
        if (next === this.#history) return;
        this.#history = next;
        this.#commit(next.present);
    }

    #commit(blocks: Block[], select?: string | null): void {
        this.#blocks = blocks;
        this.#revision++;
        if (select !== undefined) this.#selectedId = select;
        if (this.#selectedId !== null && !findBlock(blocks, this.#selectedId)) this.#selectedId = null;
        if (this.#previews && this.#scope) this.#previews.update(blocks, this.#scope);
        this.#publish();
    }

    #snapshot(): SessionView {
        return {
            blocks: this.#blocks,
            selectedId: this.#selectedId,
            revision: this.#revision,
            canUndo: canUndo(this.#history),
            canRedo: canRedo(this.#history),
            previews: this.#previews?.view ?? IDLE_BLOCK_PREVIEW,
        };
    }

    #publish(): void {
        this.#view = this.#snapshot();
        this.onchange();
    }
}
