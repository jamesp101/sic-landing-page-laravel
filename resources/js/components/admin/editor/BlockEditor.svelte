<script lang="ts">
    import {
        ArrowDown,
        ArrowUp,
        CircleAlert,
        ClipboardPaste,
        Copy,
        CopyPlus,
        CornerDownRight,
        CornerUpLeft,
        Eye,
        Keyboard,
        Layers,
        Maximize2,
        Minimize2,
        Monitor,
        PanelLeft,
        PanelRight,
        Redo2,
        Scissors,
        Shapes,
        Smartphone,
        Tablet,
        Trash,
        Undo2,
        WandSparkles as Wand,
        Sparkles,
        Loader2,
    } from '@lucide/svelte';
    import { onMount, untrack, type Snippet } from 'svelte';
    import { toast } from 'svelte-sonner';
    import { parseClip, prepareClip, serializeClip, textToBlocks } from '@/lib/blocks/clipboard';
    import { createDocument, duplicateBlock, findBlock, flatten, shiftBlock } from '@/lib/blocks/document';
    import type { DocumentContext } from '@/lib/blocks/block-type';
    import { editableBlocks } from '@/lib/blocks/content';
    import {
        canDrop,
        convertMarkdown,
        deleteBlock,
        failed,
        indentBlock,
        insertNew,
        outdentBlock,
        resolveDrop,
        type DropSource,
        type DropTarget,
        type EditFailure,
        type EditResult,
    } from '@/lib/blocks/edit';
    import { inlineEditPatch, itemsEditPatch } from '@/lib/blocks/inline-edit';
    import { renderBlocks } from '@/lib/blocks/render';
    import { renderPageCanvas, type ServerBlockHtml } from '@/lib/blocks/page-canvas';
    import type { BlockPreviewPort, BlockPreviewView, PageScope } from '@/lib/block-preview';
    import { scopeIssues, validateDocument } from '@/lib/blocks/schema';
    import { TEMPLATES, type BlockTemplate } from '@/lib/blocks/templates';
    import { BLOCK_REGISTRY } from '@/lib/blocks/registry';
    import { LIMITS, type Block, type BlockType } from '@/lib/blocks/types';
    import { buildSrcdoc, CanvasController, type CanvasHost, type CanvasSource } from './canvas';
    import { EditorSession } from './session';
    import Inspector from './Inspector.svelte';
    import LayerList from './LayerList.svelte';
    import Palette from './Palette.svelte';
    import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';
    import { actions } from '@/lib/actions';
    import { ariaKeys, displayKeys, resolveKey, SHORTCUTS } from './keymap';
    import { claimKeyboardDragTrigger } from '../shared/keyboard-drag-trigger';
    import { SLIDE_DESIGNER_SELECTOR, SLIDES_OVERLAY_SELECTOR } from '../shared/undo-keys';
    import { motion } from '../shared/motion';
    import { fade, fly, scale as grow, slide } from 'svelte/transition';
    import { cubicOut } from 'svelte/easing';

    let {
        value = $bindable(''),
        id = 'content',
        label = 'Content',
        error = '',
        context = 'post',
        onDepartment = true,
        pageScope,
        previewPort,
        onpreviews,
        header,
        toolbarEnd,
        details,
        detailsLabel = 'Details',
        detailsInvalid = false,
        fill = false,
        onactivate,
        ai,
        aiTitle = '',
    }: {
        /** Stored content: a block document (JSON string), legacy Markdown, or empty. */
        value?: string;
        id?: string;
        label?: string;
        error?: string;
        /**
         * Where the content is shown on the public site: decides the canvas column width, and `page` (a Page
         * document) is the only one that may hold page-only Blocks.
         */
        context?: 'post' | 'page';
        /**
         * The Page is a Department's (default): only then does the palette offer Department-only types. `pages.save`
         * refuses them on a Main site Page whatever this says.
         */
        onDepartment?: boolean;
        /** The Page as edited (page context): the scope the data Blocks' server previews print with. */
        pageScope?: PageScope;
        /**
         * Where the data Blocks' server previews come from (`pages.preview`; page context only). Without it the canvas
         * shows their placeholders.
         */
        previewPort?: BlockPreviewPort;
        /**
         * Called with the server previews whenever they change (page context with a `previewPort`): the Page editor
         * reads the hidden-heading answer from them.
         */
        onpreviews?: (previews: BlockPreviewView) => void;
        /** Printed above the canvas, inside the editor (the Page or Post title, typed in place). */
        header?: Snippet;
        /** Printed at the end of the toolbar (the screen's Save and Preview). */
        toolbarEnd?: Snippet;
        /**
         * The document's own details (title, address, status, image…): a tab of the right panel, shown while no Block
         * is selected. It stays mounted while hidden, so a chosen file is kept.
         */
        details?: Snippet;
        /** The details tab's name, e.g. "Page" or "Post". */
        detailsLabel?: string;
        /** A save was refused over the details: the details tab is shown, so its invalid field can take focus. */
        detailsInvalid?: boolean;
        /** The editor is the whole screen: it fills the window's height below the admin header, with no label. */
        fill?: boolean;
        /**
         * A Block with no text of its own was double-clicked, or Enter was pressed on it (a Carousel): the screen may
         * open its own editor. Returns whether it did.
         */
        onactivate?: (block: Block) => boolean;
        /** AI writing (`AiSettings::editorProps`): its button shows only while `enabled`. */
        ai?: { enabled: boolean };
        /** The post or page title, sent to the AI as context. */
        aiTitle?: string;
    } = $props();

    /** The document context the content is validated, rendered and offered in: only a Page document is `page`. */
    const documentContext: DocumentContext = $derived(context);

    // ---------------------------------------------------------------------------------------------
    // Document state (the editing session owns blocks, history and selection)
    // ---------------------------------------------------------------------------------------------

    const session = new EditorSession(
        untrack(() => editableBlocks(value, documentContext)),
        untrack(() => value),
        () => {
            const blocksChanged = view.blocks !== session.view.blocks;
            view = session.view;
            if (blocksChanged) value = session.value;
        },
        untrack(() =>
            context === 'page' && previewPort
                ? {
                      previews: {
                          port: previewPort,
                          scope: pageScope ?? { id: null, title: '', departmentId: null },
                      },
                  }
                : {},
        ),
    );
    let view = $state.raw(session.view);

    const blocks = $derived(view.blocks);
    const selectedId = $derived(view.selectedId);
    const canUndo = $derived(view.canUndo);
    const canRedo = $derived(view.canRedo);
    const undo = () => session.undo();
    const redo = () => session.redo();

    const selected = $derived(selectedId ? findBlock(blocks, selectedId) : null);
    const flat = $derived(flatten(blocks));
    const hasLegacy = $derived(flat.some(({ block }) => block.type === 'markdown' && block.props.source.trim() !== ''));
    const validation = $derived(validateDocument(createDocument(blocks), documentContext));
    /**
     * The document's problems. A Page document also lists its Department-only Blocks while the Page is on the Main site
     * (`onDepartment` false): derived, so the list follows the Department field before any save, and each one selects
     * its Block. `pages.save` refuses them whatever the list says.
     */
    const issues = $derived([
        ...(validation.ok ? [] : validation.issues),
        ...(context === 'page' ? scopeIssues(createDocument(blocks), onDepartment) : []),
    ]);

    const crumbs = $derived.by(() => {
        const trail: string[] = [];
        let current = selected;
        while (current) {
            trail.unshift(BLOCK_REGISTRY[current.block.type].meta.label);
            current = current.parentId ? findBlock(blocks, current.parentId) : null;
        }
        return trail;
    });

    // ---------------------------------------------------------------------------------------------
    // Editing operations
    // ---------------------------------------------------------------------------------------------

    let announcement = $state('');

    function announce(message: string) {
        announcement = '';
        queueMicrotask(() => (announcement = message));
    }

    function select(next: string | null) {
        session.select(next);
        if (next) canvas?.scrollToBlock(next);
    }

    /** Applies a command's result; announces `done` on success or the message for the failure. */
    function run(
        result: EditResult,
        messages: { done?: string } & Partial<Record<EditFailure['error'], string>>,
    ): boolean {
        if (failed(result)) {
            const message = messages[result.error];
            if (message) announce(message);
            return false;
        }
        session.apply(result);
        if (messages.done) announce(messages.done);
        return true;
    }

    function insertType(type: BlockType, target?: DropTarget) {
        const label = BLOCK_REGISTRY[type].meta.label;
        const result = target
            ? resolveDrop(blocks, { kind: 'new', type }, target)
            : insertNew(blocks, type, selectedId);
        run(result, { done: `${label} added.`, blocked: `${label} cannot be placed there.` });
    }

    function duplicate() {
        const result = selectedId ? duplicateBlock(blocks, selectedId) : null;
        if (!result) return;
        session.apply({ blocks: result.blocks, select: result.id });
        announce('Element duplicated.');
    }

    // ---------------------------------------------------------------------------------------------
    // Clipboard (the session copies, cuts and pastes; this side reads and writes the clipboard)
    // ---------------------------------------------------------------------------------------------

    /** Where a clip is also kept, for when reading the clipboard is refused. */
    const CLIP_STORAGE_KEY = 'sic-blocks-clip';

    function feedback(message: string, ok = true) {
        announce(message);
        if (ok) toast.success(message, { duration: 1500 });
        else toast.error(message);
    }

    function storedClip(): string {
        try {
            return localStorage.getItem(CLIP_STORAGE_KEY) ?? '';
        } catch {
            return '';
        }
    }

    function writeClip(clip: Block[]) {
        const text = serializeClip(clip, documentContext);
        try {
            localStorage.setItem(CLIP_STORAGE_KEY, text);
        } catch {
            // Storage full or blocked: the system clipboard still has it.
        }
        navigator.clipboard?.writeText(text).catch(() => {});
    }

    function copy() {
        const clip = session.copy();
        if (!clip) return;
        writeClip(clip);
        feedback('Copied');
    }

    function cut() {
        const clip = session.cut();
        if (!clip) return;
        writeClip(clip);
        feedback('Cut');
    }

    /** Pastes clipboard text: a clip, else plain text from outside the site as Paragraph Blocks. */
    function pasteText(text: string) {
        const raw = parseClip(text) ?? textToBlocks(text);
        if (raw.length === 0) return feedback('There is nothing to paste.', false);
        const prepared = prepareClip(raw, documentContext, onDepartment);
        if (!prepared.ok) return feedback(prepared.message, false);
        const failure = session.paste(prepared.blocks);
        if (failure) return feedback('Those elements cannot be placed there.', false);
        const count = prepared.blocks.length;
        feedback(count === 1 ? 'Pasted 1 element' : `Pasted ${count} elements`);
    }

    // ---------------------------------------------------------------------------------------------
    // AI writing (`ai.generate`): new content after the selection, or the selected element rewritten
    // ---------------------------------------------------------------------------------------------

    let aiOpen = $state(false);
    let aiPrompt = $state('');
    let aiMode = $state<'write' | 'rewrite'>('write');
    let aiBusy = $state(false);
    let aiError = $state('');
    let aiRequest = 0;

    function openAi() {
        aiError = '';
        aiMode = selectedId ? aiMode : 'write';
        aiOpen = true;
    }

    /** Asks the server for Blocks (validated there as a save would be); inserts them as one undo step. */
    async function generateAi(event?: SubmitEvent) {
        event?.preventDefault();
        const prompt = aiPrompt.trim();
        if (!prompt || aiBusy) return;
        const target = aiMode === 'rewrite' && selected ? selected.block : null;
        const request = ++aiRequest;
        aiBusy = true;
        aiError = '';
        const result = await actions.ai.generate({
            prompt,
            mode: target ? 'rewrite' : 'write',
            context: documentContext,
            selected: target ? JSON.stringify(target) : null,
            title: aiTitle,
        });
        // Cancelled (or a newer request started) while it ran: the answer is dropped.
        if (request !== aiRequest) return;
        aiBusy = false;
        if (result.error) {
            aiError = result.error.message || 'The AI could not write that. Try again.';
            return;
        }
        const prepared = prepareClip((result.data as { blocks: Block[] }).blocks, documentContext, onDepartment);
        if (!prepared.ok) {
            aiError = prepared.message;
            return;
        }
        const failure = target ? session.replace(target.id, prepared.blocks) : session.paste(prepared.blocks);
        if (failure) {
            aiError = 'That content cannot be placed there. Select another element and try again.';
            return;
        }
        aiOpen = false;
        aiPrompt = '';
        const count = prepared.blocks.length;
        feedback(target ? 'Element rewritten' : count === 1 ? 'Added 1 element' : `Added ${count} elements`);
    }

    function cancelAi() {
        aiRequest++;
        aiBusy = false;
        aiOpen = false;
    }

    /** Toolbar Paste: the system clipboard when it may be read, else the clip kept by the last copy. */
    async function pasteFromClipboard() {
        let text = '';
        try {
            text = (await navigator.clipboard?.readText()) ?? '';
        } catch {
            // Read permission refused.
        }
        pasteText(text.trim() === '' ? storedClip() : text);
    }

    /** A native `paste` in the editor root or the canvas; a field or a typed text keeps its own paste. */
    function handlePaste(event: ClipboardEvent) {
        if (previewing || event.defaultPrevented) return;
        const target = event.target as HTMLElement | null;
        if (target?.closest?.(`${SLIDE_DESIGNER_SELECTOR}, ${SLIDES_OVERLAY_SELECTOR}`)) return;
        const tag = target?.tagName ?? '';
        if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || target?.isContentEditable) return;
        if (canvas?.editing) return;
        event.preventDefault();
        const text = event.clipboardData?.getData('text/plain') ?? '';
        pasteText(text.trim() === '' ? storedClip() : text);
    }

    function remove() {
        if (selectedId) run(deleteBlock(blocks, selectedId), { done: 'Element deleted.' });
    }

    function shift(delta: -1 | 1) {
        if (!selectedId) return;
        const next = shiftBlock(blocks, selectedId, delta);
        if (next === blocks) return;
        session.apply({ blocks: next });
        announce(delta < 0 ? 'Moved up.' : 'Moved down.');
    }

    function outdent() {
        if (!selectedId) return;
        run(outdentBlock(blocks, selectedId), {
            done: 'Moved out of the container.',
            blocked: 'Cannot move out of this container.',
        });
    }

    function indent() {
        if (!selectedId) return;
        const moved = run(indentBlock(blocks, selectedId), {
            'no-target': 'There is no container before this element.',
            blocked: 'Cannot move into that container.',
        });
        const parentType = moved ? findBlock(session.view.blocks, selectedId)?.parentType : null;
        if (parentType) announce(`Moved into ${BLOCK_REGISTRY[parentType].meta.label}.`);
    }

    /** Canvas chip, Layers list and palette drags all end here. */
    function drop(source: DropSource, target: DropTarget) {
        if (source.kind === 'new') return insertType(source.type, target);
        const moved = run(resolveDrop(blocks, source, target), {
            done: 'Element moved.',
            blocked: 'That element cannot be placed there.',
        });
        if (!moved) session.resync();
    }

    function applyTemplate(template: BlockTemplate) {
        const created = template.create();
        session.apply({ blocks: created, select: created[0]?.id ?? null });
        announce(`${template.label} template added.`);
    }

    function convertMarkdownBlocks(blockId?: string) {
        run(convertMarkdown(blocks, blockId), { done: 'Markdown converted to blocks.' });
    }

    // ---------------------------------------------------------------------------------------------
    // Keyboard
    // ---------------------------------------------------------------------------------------------

    function handleKey(event: KeyboardEvent, editing = false) {
        if (previewing) return;
        // Events from the canvas iframe come from another realm, so avoid `instanceof`.
        const target = event.target as HTMLElement | null;
        // A Slide designer nested in this editor (a Carousel Block's full-screen overlay) keeps its keys, and so does
        // the rest of its overlay: Ctrl+Z there undoes a Layer, never a Block, and Escape never deselects the Block.
        if (target?.closest(`${SLIDE_DESIGNER_SELECTOR}, ${SLIDES_OVERLAY_SELECTOR}`)) return;
        const tag = target?.tagName ?? '';
        const typing =
            editing || tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || target?.isContentEditable === true;
        const command = resolveKey(event, {
            typing,
            // The layers list lends arrow keys to the drag & drop library.
            inList: Boolean(target?.closest('[data-editor-layers]')) || tag === 'BUTTON',
            hasSelection: Boolean(selectedId),
            hasParent: Boolean(selected?.parentId),
            hasChild: Boolean(selected?.block.children?.[0]),
        });
        if (!command) return;

        if (command === 'escape') {
            if (typing) {
                if (!editing) target?.blur();
            } else if (selectedId) select(null);
            else if (fullscreen) fullscreen = false;
            return;
        }
        // Ctrl+V goes on to the native `paste` event (`handlePaste`), which carries the clipboard's text.
        if (command === 'paste') return;
        event.preventDefault();

        const position = flat.findIndex(({ block }) => block.id === selectedId);
        switch (command) {
            case 'undo':
                return undo();
            case 'redo':
                return redo();
            case 'help':
                helpOpen = true;
                return;
            case 'duplicate':
                return duplicate();
            case 'copy':
                return copy();
            case 'cut':
                return cut();
            case 'moveUp':
                return shift(-1);
            case 'moveDown':
                return shift(1);
            case 'outdent':
                return outdent();
            case 'indent':
                return indent();
            case 'remove':
                return remove();
            case 'selectNext':
            case 'selectPrevious': {
                const next =
                    flat[position + (command === 'selectNext' ? 1 : -1)] ?? (position === -1 ? flat[0] : undefined);
                if (next) select(next.block.id);
                return;
            }
            case 'selectParent':
                return select(selected?.parentId ?? null);
            case 'selectChild':
                return select(selected?.block.children?.[0]?.id ?? null);
            case 'edit':
                if (canvas?.startEdit(selectedId!)) return;
                if (selected && onactivate?.(selected.block)) return;
                rightTab = 'element';
                inspectorEl
                    ?.querySelector<HTMLElement>('[data-inspector-element] :is(input, textarea, select)')
                    ?.focus();
                return;
        }
    }

    // ---------------------------------------------------------------------------------------------
    // Canvas
    // ---------------------------------------------------------------------------------------------

    let frame = $state<HTMLIFrameElement>();
    let canvas = $state.raw<CanvasController | null>(null);
    let inspectorEl = $state<HTMLElement>();
    let dragging = $state(false);
    let previewing = $state(false);
    let device = $state<'desktop' | 'tablet' | 'mobile'>('desktop');
    let zoom = $state<'fit' | '0.5' | '0.75' | '1'>('fit');
    let paneWidth = $state(600);
    let paneHeight = $state(480);
    let fullscreen = $state(false);
    let leftOpen = $state(true);
    let rightOpen = $state(true);
    let helpOpen = $state(false);
    /** Keys the canvas handles while a text is being typed (`canvas.ts`). */
    const TYPING_KEYS = [
        ['Next / previous text of the element', 'Tab / Shift+Tab'],
        ['Save a one-line text', 'Enter'],
        ['New line in a paragraph', 'Enter'],
        ['Line break in a heading, title or list item', 'Shift+Enter'],
        ['Save a paragraph', 'Ctrl+Enter'],
        ['New list item (pasted lines also become items)', 'Enter'],
        ['Join a list item to the one above', 'Backspace at its start'],
        ['Bold / italic / link', 'Ctrl+B / Ctrl+I / Ctrl+K'],
        ['Cancel typing', 'Esc'],
    ] as const;

    let leftTab = $state<'elements' | 'layers'>('elements');
    /** The right panel shows the selected Block's settings, or the document's details while none is selected. */
    let rightTab = $state<'details' | 'element'>('element');
    $effect.pre(() => {
        const next = selectedId || !details ? 'element' : 'details';
        untrack(() => (rightTab = next));
    });
    $effect.pre(() => {
        if (detailsInvalid && details) {
            untrack(() => {
                rightTab = 'details';
                rightOpen = true;
            });
        }
    });
    let showIssues = $state(false);

    const DEVICE_WIDTH = { desktop: 1024, tablet: 768, mobile: 390 } as const;
    const logicalWidth = $derived(DEVICE_WIDTH[device]);
    const scale = $derived(zoom === 'fit' ? Math.min(1, Math.max(0.3, (paneWidth - 24) / logicalWidth)) : Number(zoom));

    function renderSafe(list: Block[], editor: boolean): string {
        try {
            // Live preview of the in-memory draft: the one allowed direct block render (see AGENTS.md, Rich content).
            return renderBlocks(list, { editor, context: documentContext });
        } catch {
            return '<p class="text-sm text-destructive">This content could not be displayed.</p>';
        }
    }

    /** A Page document: laid out as the public page, with the server's HTML for its data Blocks. */
    function renderCanvasSafe(
        list: Block[],
        editor: boolean,
        previews: Readonly<Record<string, ServerBlockHtml>>,
    ): string {
        try {
            return renderPageCanvas(list, { editor, previews });
        } catch {
            return '<p class="text-sm text-destructive">This content could not be displayed.</p>';
        }
    }

    const html = $derived(
        context === 'page'
            ? renderCanvasSafe(blocks, !previewing, view.previews.blocks)
            : renderSafe(blocks, !previewing),
    );

    // The Page editor follows the previews (its hidden-heading notice); only a new preview object is reported.
    let reportedPreviews: BlockPreviewView | null = null;
    $effect(() => {
        const previews = view.previews;
        if (!onpreviews || previews === reportedPreviews) return;
        reportedPreviews = previews;
        untrack(() => onpreviews(previews));
    });

    // The Page's title and Department change what the data Blocks print.
    $effect(() => {
        if (!pageScope) return;
        const scope: PageScope = { id: pageScope.id, title: pageScope.title, departmentId: pageScope.departmentId };
        untrack(() => session.setPreviewScope(scope));
    });

    const host: CanvasHost = {
        select: (next) => select(next),
        commitText: (blockId, edit) => {
            const found = findBlock(session.view.blocks, blockId);
            const patch = found ? inlineEditPatch(found.block.props, edit) : null;
            if (patch) session.setProps(blockId, patch, false);
        },
        spliceItems: (blockId, edit) => {
            // Only List items are typed as `item` (`list.ts`), so the List limit applies.
            const found = findBlock(session.view.blocks, blockId);
            const patch = found ? itemsEditPatch(found.block.props, edit, LIMITS.listItems) : null;
            if (patch) session.setProps(blockId, patch, false);
            return patch !== null;
        },
        key: (event, editing) => handleKey(event, editing),
        paste: (event) => handlePaste(event),
        drop,
        canDrop: (source: CanvasSource, parentId) => canDrop(blocks, source, parentId),
        dragging: (active) => (dragging = active),
        activate: (blockId: string) => {
            const found = findBlock(session.view.blocks, blockId);
            if (found) onactivate?.(found.block);
        },
        imageLayout: (blockId, patch) => {
            session.setProps(blockId, patch, false);
            announce(patch.displayWidth !== undefined ? `Width ${patch.displayWidth}%.` : 'Focus point moved.');
        },
    };

    onMount(() => {
        // Several editors can share a screen (the page editor): the trigger is claimed, not set.
        const releaseKeyboardDrag = claimKeyboardDragTrigger();
        const controller = new CanvasController(frame!, host);
        const isDark = () => document.documentElement.classList.contains('dark');
        const onLoad = () => {
            controller.attach();
            controller.setDark(isDark());
            // A row move in the page editor reloads the iframe: put the selected-block outline back.
            controller.setSelected(previewing ? null : selectedId);
        };
        frame!.addEventListener('load', onLoad);
        frame!.srcdoc = buildSrcdoc({ frame: context === 'post' ? 'reading' : 'document', dark: isDark() });
        canvas = controller;

        const observer = new MutationObserver(() => controller.setDark(isDark()));
        observer.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
        return () => {
            observer.disconnect();
            frame?.removeEventListener('load', onLoad);
            controller.destroy();
            canvas = null;
            releaseKeyboardDrag();
            session.dispose();
        };
    });

    $effect(() => {
        canvas?.render(html);
    });
    $effect(() => {
        canvas?.setSelected(previewing ? null : selectedId);
    });
    // Full screen locks the page's scroll. Only the editor that is full screen touches it, and it puts back what it
    // found when it leaves full screen or unmounts, so other editors on the screen never clear its lock.
    $effect(() => {
        if (!fullscreen) return;
        const root = document.documentElement;
        const previous = root.style.overflow;
        root.style.overflow = 'hidden';
        return () => {
            root.style.overflow = previous;
        };
    });

    function beginPaletteDrag(type: BlockType, x: number, y: number) {
        canvas?.beginDrag({ kind: 'new', type, label: BLOCK_REGISTRY[type].meta.label }, x, y);
    }

    const btn =
        'inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-accent hover:text-accent-foreground disabled:pointer-events-none disabled:opacity-40';
    const toggleBtn = (active: boolean) => [btn, active && 'bg-accent text-accent-foreground'];
    const tabBtn = (active: boolean) => [
        'flex-1 rounded-md px-2 py-1.5 text-xs font-semibold transition-colors',
        active ? 'bg-accent text-accent-foreground' : 'text-muted-foreground hover:bg-accent/60',
    ];
</script>

<!-- Escape closes the Keyboard shortcuts dialog (as in ConfirmDialog). -->
<svelte:window onkeydown={(event) => event.key === 'Escape' && helpOpen && (helpOpen = false)} />

<div class="space-y-1.5">
    <p id={`${id}-label`} class={fill ? 'sr-only' : 'text-sm font-semibold text-foreground'}>{label}</p>

    <!-- svelte-ignore a11y_no_noninteractive_element_interactions -->
    <div
        role="group"
        aria-labelledby={`${id}-label`}
        class={[
            'flex flex-col overflow-hidden border border-border-strong bg-surface shadow-brand-sm',
            fullscreen
                ? 'fixed inset-0 z-50 h-dvh rounded-none'
                : fill
                  ? 'h-[calc(100dvh-6rem)] min-h-[560px] rounded-xl'
                  : 'h-[min(78vh,820px)] min-h-[560px] rounded-xl',
        ]}
        onkeydown={(event) => handleKey(event)}
        onpaste={handlePaste}
        data-block-editor
    >
        <!-- Toolbar -->
        <div
            role="toolbar"
            aria-label="Editor toolbar"
            class="flex flex-wrap items-center gap-0.5 border-b border-border bg-surface-alt px-2 py-1.5"
        >
            <button
                type="button"
                class={btn}
                aria-label="Undo"
                title="Undo (Ctrl+Z)"
                aria-keyshortcuts={ariaKeys('undo')}
                disabled={!canUndo}
                onclick={undo}
            >
                <Undo2 class="h-4 w-4" aria-hidden="true" />
            </button>
            <button
                type="button"
                class={btn}
                aria-label="Redo"
                title="Redo (Ctrl+Shift+Z)"
                aria-keyshortcuts={ariaKeys('redo')}
                disabled={!canRedo}
                onclick={redo}
            >
                <Redo2 class="h-4 w-4" aria-hidden="true" />
            </button>
            <span class="mx-1 h-5 w-px bg-border-strong" aria-hidden="true"></span>
            <button
                type="button"
                class={btn}
                aria-label="Duplicate"
                title="Duplicate (Ctrl+D)"
                aria-keyshortcuts={ariaKeys('duplicate')}
                disabled={!selectedId}
                onclick={duplicate}
            >
                <CopyPlus class="h-4 w-4" aria-hidden="true" />
            </button>
            <button
                type="button"
                class={btn}
                aria-label="Copy"
                title="Copy (Ctrl+C)"
                aria-keyshortcuts={ariaKeys('copy')}
                disabled={!selectedId}
                onclick={copy}
            >
                <Copy class="h-4 w-4" aria-hidden="true" />
            </button>
            <button
                type="button"
                class={btn}
                aria-label="Cut"
                title="Cut (Ctrl+X)"
                aria-keyshortcuts={ariaKeys('cut')}
                disabled={!selectedId}
                onclick={cut}
            >
                <Scissors class="h-4 w-4" aria-hidden="true" />
            </button>
            <button
                type="button"
                class={btn}
                aria-label="Paste"
                title="Paste (Ctrl+V)"
                aria-keyshortcuts={ariaKeys('paste')}
                onclick={pasteFromClipboard}
            >
                <ClipboardPaste class="h-4 w-4" aria-hidden="true" />
            </button>
            {#if ai?.enabled}
                <span class="mx-1 h-5 w-px bg-border-strong" aria-hidden="true"></span>
                <button
                    type="button"
                    class={[btn, 'w-auto gap-1 px-2 text-xs font-semibold']}
                    aria-haspopup="dialog"
                    title="Write or rewrite with AI"
                    onclick={openAi}
                    data-ai-writing
                >
                    <Sparkles class="h-4 w-4 text-gold-600 dark:text-gold-400" aria-hidden="true" /> AI writing
                </button>
            {/if}
            <button
                type="button"
                class={btn}
                aria-label="Delete"
                title="Delete (Del)"
                aria-keyshortcuts={ariaKeys('remove')}
                disabled={!selectedId}
                onclick={remove}
            >
                <Trash class="h-4 w-4" aria-hidden="true" />
            </button>
            <button
                type="button"
                class={btn}
                aria-label="Move up"
                title="Move up (Alt+↑)"
                aria-keyshortcuts={ariaKeys('moveUp')}
                disabled={!selectedId}
                onclick={() => shift(-1)}
            >
                <ArrowUp class="h-4 w-4" aria-hidden="true" />
            </button>
            <button
                type="button"
                class={btn}
                aria-label="Move down"
                title="Move down (Alt+↓)"
                aria-keyshortcuts={ariaKeys('moveDown')}
                disabled={!selectedId}
                onclick={() => shift(1)}
            >
                <ArrowDown class="h-4 w-4" aria-hidden="true" />
            </button>
            <button
                type="button"
                class={btn}
                aria-label="Move out of container"
                title="Move out of container (Alt+←)"
                aria-keyshortcuts={ariaKeys('outdent')}
                disabled={!selected?.parentId}
                onclick={outdent}
            >
                <CornerUpLeft class="h-4 w-4" aria-hidden="true" />
            </button>
            <button
                type="button"
                class={btn}
                aria-label="Move into previous container"
                title="Move into previous container (Alt+→)"
                aria-keyshortcuts={ariaKeys('indent')}
                disabled={!selectedId}
                onclick={indent}
            >
                <CornerDownRight class="h-4 w-4" aria-hidden="true" />
            </button>

            <div class="ml-auto flex flex-wrap items-center gap-0.5">
                {#if issues.length > 0}
                    <button
                        type="button"
                        class="mr-1 inline-flex h-8 items-center gap-1 rounded-md px-2 text-xs font-semibold text-destructive transition-colors hover:bg-destructive/10"
                        aria-expanded={showIssues}
                        aria-controls={`${id}-issues`}
                        onclick={() => (showIssues = !showIssues)}
                    >
                        <CircleAlert class="h-4 w-4" aria-hidden="true" />
                        {issues.length}
                        {issues.length === 1 ? 'problem' : 'problems'}
                    </button>
                {/if}
                <button
                    type="button"
                    class={toggleBtn(device === 'desktop')}
                    aria-label="Desktop width"
                    title="Desktop width"
                    aria-pressed={device === 'desktop'}
                    onclick={() => (device = 'desktop')}
                >
                    <Monitor class="h-4 w-4" aria-hidden="true" />
                </button>
                <button
                    type="button"
                    class={toggleBtn(device === 'tablet')}
                    aria-label="Tablet width"
                    title="Tablet width"
                    aria-pressed={device === 'tablet'}
                    onclick={() => (device = 'tablet')}
                >
                    <Tablet class="h-4 w-4" aria-hidden="true" />
                </button>
                <button
                    type="button"
                    class={toggleBtn(device === 'mobile')}
                    aria-label="Mobile width"
                    title="Mobile width"
                    aria-pressed={device === 'mobile'}
                    onclick={() => (device = 'mobile')}
                >
                    <Smartphone class="h-4 w-4" aria-hidden="true" />
                </button>
                <label class="sr-only" for={`${id}-zoom`}>Zoom</label>
                <select
                    id={`${id}-zoom`}
                    bind:value={zoom}
                    class="h-8 rounded-md border border-border bg-surface px-1.5 text-xs text-foreground"
                    title="Canvas zoom"
                >
                    <option value="fit">Fit</option>
                    <option value="0.5">50%</option>
                    <option value="0.75">75%</option>
                    <option value="1">100%</option>
                </select>
                <span class="mx-1 h-5 w-px bg-border-strong" aria-hidden="true"></span>
                <button
                    type="button"
                    class={toggleBtn(previewing)}
                    aria-label="Preview"
                    title="Preview without editing chrome"
                    aria-pressed={previewing}
                    onclick={() => (previewing = !previewing)}
                >
                    <Eye class="h-4 w-4" aria-hidden="true" />
                </button>
                <button
                    type="button"
                    class={toggleBtn(leftOpen && !previewing)}
                    aria-label="Toggle elements panel"
                    title="Toggle elements panel"
                    aria-pressed={leftOpen}
                    disabled={previewing}
                    onclick={() => (leftOpen = !leftOpen)}
                >
                    <PanelLeft class="h-4 w-4" aria-hidden="true" />
                </button>
                <button
                    type="button"
                    class={toggleBtn(rightOpen && !previewing)}
                    aria-label="Toggle inspector panel"
                    title="Toggle inspector panel"
                    aria-pressed={rightOpen}
                    disabled={previewing}
                    onclick={() => (rightOpen = !rightOpen)}
                >
                    <PanelRight class="h-4 w-4" aria-hidden="true" />
                </button>
                <button
                    type="button"
                    class={btn}
                    aria-label="Keyboard shortcuts"
                    title="Keyboard shortcuts (?)"
                    aria-keyshortcuts={ariaKeys('help')}
                    aria-haspopup="dialog"
                    onclick={() => (helpOpen = true)}
                >
                    <Keyboard class="h-4 w-4" aria-hidden="true" />
                </button>
                <button
                    type="button"
                    class={btn}
                    aria-label={fullscreen ? 'Exit full screen' : 'Full screen'}
                    title={fullscreen ? 'Exit full screen' : 'Full screen editor'}
                    aria-keyshortcuts={fullscreen ? ariaKeys('escape') : undefined}
                    onclick={() => (fullscreen = !fullscreen)}
                >
                    {#if fullscreen}<Minimize2 class="h-4 w-4" aria-hidden="true" />{:else}<Maximize2
                            class="h-4 w-4"
                            aria-hidden="true"
                        />{/if}
                </button>
                {#if toolbarEnd}
                    <span class="mx-1 h-5 w-px bg-border-strong" aria-hidden="true"></span>
                    <div class="flex flex-wrap items-center gap-1.5" data-editor-actions>
                        {@render toolbarEnd()}
                    </div>
                {/if}
            </div>
        </div>

        {#if showIssues && issues.length > 0}
            <div
                id={`${id}-issues`}
                transition:slide={{ duration: motion(160), easing: cubicOut }}
                class="max-h-36 overflow-y-auto border-b border-destructive/30 bg-destructive/10 px-3 py-2 text-xs text-destructive"
            >
                <ul class="space-y-1">
                    {#each issues as issue, index (index)}
                        <li>
                            {#if issue.blockId}
                                <button
                                    type="button"
                                    class="text-left underline underline-offset-2"
                                    onclick={() => {
                                        select(issue.blockId ?? null);
                                        showIssues = false;
                                    }}>{issue.message}</button
                                >
                            {:else}
                                {issue.message}
                            {/if}
                        </li>
                    {/each}
                </ul>
            </div>
        {/if}

        {#if hasLegacy}
            <div
                transition:slide={{ duration: motion(160), easing: cubicOut }}
                class="flex flex-wrap items-center gap-2 border-b border-gold-500/30 bg-gold-500/10 px-3 py-2 text-xs text-foreground"
            >
                <p class="min-w-0 flex-1">
                    This content contains <strong>Markdown (legacy)</strong> blocks. It renders as before; keep it, or convert
                    it into editable blocks.
                </p>
                <button
                    type="button"
                    class="inline-flex items-center gap-1 rounded-md border border-border-strong bg-surface px-2.5 py-1 font-semibold hover:bg-surface-alt"
                    onclick={() => convertMarkdownBlocks()}
                >
                    <Wand class="h-3.5 w-3.5" aria-hidden="true" /> Convert to blocks
                </button>
            </div>
        {/if}

        <div class="flex min-h-0 flex-1 flex-col lg:flex-row">
            <!-- Left: elements + layers -->
            {#if leftOpen && !previewing}
                <div
                    role="group"
                    transition:fly={{ x: -16, duration: motion(180), easing: cubicOut }}
                    class="flex max-h-56 shrink-0 flex-col border-b border-border bg-surface lg:max-h-none lg:w-56 lg:border-r lg:border-b-0"
                    aria-label="Elements and layers"
                >
                    <div role="tablist" aria-label="Left panel" class="flex gap-1 border-b border-border p-1.5">
                        <button
                            type="button"
                            role="tab"
                            id={`${id}-tab-elements`}
                            aria-selected={leftTab === 'elements'}
                            aria-controls={`${id}-panel-left`}
                            class={tabBtn(leftTab === 'elements')}
                            onclick={() => (leftTab = 'elements')}
                        >
                            <Shapes class="mr-1 inline h-3.5 w-3.5" aria-hidden="true" />Elements
                        </button>
                        <button
                            type="button"
                            role="tab"
                            id={`${id}-tab-layers`}
                            aria-selected={leftTab === 'layers'}
                            aria-controls={`${id}-panel-left`}
                            class={tabBtn(leftTab === 'layers')}
                            onclick={() => (leftTab = 'layers')}
                        >
                            <Layers class="mr-1 inline h-3.5 w-3.5" aria-hidden="true" />Layers
                        </button>
                    </div>
                    <div
                        id={`${id}-panel-left`}
                        role="tabpanel"
                        aria-labelledby={`${id}-tab-${leftTab}`}
                        class="min-h-0 flex-1 overflow-y-auto p-2"
                    >
                        {#if leftTab === 'elements'}
                            <Palette
                                idPrefix={id}
                                context={documentContext}
                                {onDepartment}
                                onadd={(type) => insertType(type)}
                                onbegindrag={beginPaletteDrag}
                            />
                        {:else}
                            <div data-editor-layers>
                                {#if blocks.length === 0}
                                    <p class="px-1 text-xs text-muted-foreground">No elements yet.</p>
                                {/if}
                                <LayerList
                                    {blocks}
                                    dndType="layer-{id}"
                                    revision={view.revision}
                                    {selectedId}
                                    onselect={(blockId) => select(blockId)}
                                    onmove={(blockId, target) => drop({ kind: 'move', id: blockId }, target)}
                                    onhover={(blockId) => canvas?.setHover(blockId)}
                                />
                                <p class="mt-2 px-1 text-xs text-muted-foreground">
                                    Drag to reorder or nest. With the keyboard, focus a row, press Space to lift, arrow
                                    keys to move, Space to drop.
                                </p>
                            </div>
                        {/if}
                    </div>
                </div>
            {/if}

            <!-- Center: the document's header (its title), then the canvas -->
            <div class="flex min-h-72 min-w-0 flex-1 flex-col">
                {#if header && !previewing}
                    <div
                        class="shrink-0 border-b border-border bg-surface px-4 py-3"
                        transition:slide={{ duration: motion(160), easing: cubicOut }}
                        data-editor-header
                    >
                        {@render header()}
                    </div>
                {/if}
                <div
                    class="relative min-h-0 min-w-0 flex-1 overflow-hidden bg-surface-alt"
                    bind:clientWidth={paneWidth}
                    bind:clientHeight={paneHeight}
                >
                    <div class="absolute inset-0 overflow-x-auto overflow-y-hidden">
                        <div
                            class="mx-auto overflow-hidden"
                            style:width="{logicalWidth * scale}px"
                            style:height="{paneHeight}px"
                        >
                            <iframe
                                bind:this={frame}
                                title="Visual canvas"
                                class={['block border-0 bg-background shadow-brand-md', dragging && 'cursor-grabbing']}
                                style:width="{logicalWidth}px"
                                style:height="{paneHeight / scale}px"
                                style:transform="scale({scale})"
                                style:transform-origin="top left"
                            ></iframe>
                        </div>
                    </div>

                    {#if blocks.length === 0 && !previewing}
                        <div
                            class="pointer-events-none absolute inset-0 flex items-center justify-center p-4"
                            transition:fade={{ duration: motion(150) }}
                        >
                            <div
                                in:grow={{ start: 0.96, duration: motion(200), easing: cubicOut }}
                                class="pointer-events-auto w-full max-w-md rounded-2xl border border-border bg-surface p-5 shadow-brand-lg"
                                data-editor-empty
                            >
                                <h3 class="flex items-center gap-2 text-base font-bold text-foreground">
                                    <Wand class="h-4 w-4 text-gold-600" aria-hidden="true" /> Start with a template
                                </h3>
                                <p class="mt-1 text-xs text-muted-foreground">
                                    Pick a layout to edit, or add elements one by one from the Elements panel.
                                </p>
                                <ul class="mt-3 grid gap-2 sm:grid-cols-2">
                                    {#each TEMPLATES as template (template.id)}
                                        <li>
                                            <button
                                                type="button"
                                                class="h-full w-full rounded-lg border border-border bg-surface-alt p-2.5 text-left transition-colors hover:border-border-strong hover:bg-accent"
                                                onclick={() => applyTemplate(template)}
                                            >
                                                <span class="block text-sm font-semibold text-foreground"
                                                    >{template.label}</span
                                                >
                                                <span class="mt-0.5 block text-xs text-muted-foreground"
                                                    >{template.description}</span
                                                >
                                            </button>
                                        </li>
                                    {/each}
                                </ul>
                                <button
                                    type="button"
                                    class="mt-3 w-full rounded-lg bg-brand-800 px-3 py-2 text-sm font-semibold text-white hover:bg-brand-700 dark:bg-gold-500 dark:text-brand-950 dark:hover:bg-gold-400"
                                    onclick={() => insertType('paragraph')}
                                >
                                    Start with a text block
                                </button>
                            </div>
                        </div>
                    {/if}
                </div>
            </div>

            <!-- Right: the document's details and the inspector. Hidden, never unmounted: the details keep their state. -->
            <div
                role="group"
                bind:this={inspectorEl}
                hidden={!rightOpen || previewing}
                class={[
                    'max-h-80 shrink-0 flex-col border-t border-border bg-surface lg:max-h-none lg:border-t-0 lg:border-l',
                    details ? 'lg:w-80' : 'lg:w-72',
                    rightOpen && !previewing && 'flex',
                ]}
                aria-label="Inspector"
            >
                {#if details}
                    <div
                        role="tablist"
                        aria-label="Right panel"
                        class="flex shrink-0 gap-1 border-b border-border p-1.5"
                    >
                        <button
                            type="button"
                            role="tab"
                            id={`${id}-tab-details`}
                            aria-selected={rightTab === 'details'}
                            aria-controls={`${id}-panel-details`}
                            class={tabBtn(rightTab === 'details')}
                            onclick={() => (rightTab = 'details')}
                        >
                            {detailsLabel}
                        </button>
                        <button
                            type="button"
                            role="tab"
                            id={`${id}-tab-element`}
                            aria-selected={rightTab === 'element'}
                            aria-controls={`${id}-panel-element`}
                            class={tabBtn(rightTab === 'element')}
                            onclick={() => (rightTab = 'element')}
                        >
                            Element
                        </button>
                    </div>
                    <div
                        id={`${id}-panel-details`}
                        role="tabpanel"
                        aria-labelledby={`${id}-tab-details`}
                        hidden={rightTab !== 'details'}
                        class="min-h-0 flex-1 overflow-y-auto p-3 motion-safe:animate-in motion-safe:fade-in-0 motion-safe:slide-in-from-right-2 motion-safe:animation-duration-200"
                        data-editor-details
                    >
                        {@render details()}
                    </div>
                {/if}
                <div
                    id={`${id}-panel-element`}
                    role={details ? 'tabpanel' : undefined}
                    aria-labelledby={details ? `${id}-tab-element` : undefined}
                    hidden={rightTab !== 'element'}
                    class="min-h-0 flex-1 overflow-y-auto p-3 motion-safe:animate-in motion-safe:fade-in-0 motion-safe:slide-in-from-right-2 motion-safe:animation-duration-200"
                    data-inspector-element
                >
                    <!-- A new selection fades its settings in. -->
                    {#key selectedId}
                        <div in:fly={{ y: 4, duration: motion(150), easing: cubicOut }}>
                            <Inspector
                                block={selected?.block ?? null}
                                onupdate={(blockId, patch) => session.setProps(blockId, patch)}
                                onconvert={convertMarkdownBlocks}
                                onanchor={(blockId, anchor) => session.setAnchor(blockId, anchor)}
                                idPrefix={id}
                            />
                        </div>
                    {/key}
                </div>
            </div>
        </div>

        <!-- Status -->
        <div
            class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 border-t border-border bg-surface-alt px-3 py-1.5 text-xs text-muted-foreground"
        >
            <p class="min-w-0 truncate">{crumbs.length ? crumbs.join(' › ') : 'Nothing selected'}</p>
            <p class="hidden md:block">
                <kbd class="font-sans font-semibold">Del</kbd> delete ·
                <kbd class="font-sans font-semibold">Ctrl+D</kbd>
                duplicate · <kbd class="font-sans font-semibold">Ctrl+Z</kbd> undo ·
                <kbd class="font-sans font-semibold">Alt+↑↓</kbd>
                move · <kbd class="font-sans font-semibold">Enter</kbd> edit text
            </p>
        </div>
        <p class="sr-only" role="status" aria-live="polite">{announcement}</p>
    </div>

    {#if error}
        <p id={`${id}-error`} class="text-xs text-destructive" role="alert">{error}</p>
    {/if}

    {#if ai?.enabled}
        <Dialog
            bind:open={
                () => aiOpen,
                (open) => {
                    if (!open) cancelAi();
                }
            }
        >
            <DialogContent class="max-w-lg border-border bg-surface shadow-brand-xl">
                <DialogTitle>AI writing</DialogTitle>
                <form class="mt-4 space-y-4" onsubmit={generateAi}>
                    <fieldset class="space-y-2">
                        <legend class="text-sm font-semibold text-foreground">What should it do?</legend>
                        <label class="flex items-center gap-2 text-sm text-foreground">
                            <input
                                type="radio"
                                name="ai-mode"
                                value="write"
                                bind:group={aiMode}
                                class="accent-brand-700"
                            />
                            Write new content{selectedId ? ' after the selected element' : ''}
                        </label>
                        <label class="flex items-center gap-2 text-sm text-foreground">
                            <input
                                type="radio"
                                name="ai-mode"
                                value="rewrite"
                                bind:group={aiMode}
                                disabled={!selected}
                                class="accent-brand-700"
                            />
                            <span class={selected ? '' : 'text-muted-foreground'}>
                                Rewrite the selected element{selected
                                    ? ` (${BLOCK_REGISTRY[selected.block.type].meta.label})`
                                    : ': select one first'}
                            </span>
                        </label>
                    </fieldset>
                    <div class="space-y-1.5">
                        <label for={`${id}-ai-prompt`} class="text-sm font-semibold text-foreground">Prompt</label>
                        <textarea
                            id={`${id}-ai-prompt`}
                            rows="5"
                            maxlength="2000"
                            bind:value={aiPrompt}
                            placeholder={aiMode === 'rewrite'
                                ? 'e.g. Make it shorter and friendlier'
                                : 'e.g. An announcement that enrolment for the first semester opens on 1 June, with the steps and a short FAQ'}
                            class="w-full rounded-lg border border-input-border bg-surface px-3 py-2 text-sm text-foreground shadow-brand-sm outline-none placeholder:text-muted-foreground focus:border-brand-600 focus-visible:ring-2 focus-visible:ring-ring"
                        ></textarea>
                        <p class="text-xs text-muted-foreground">
                            Check every fact before you publish: the AI can be wrong. Ctrl+Z undoes what it adds.
                        </p>
                    </div>
                    {#if aiError}
                        <p class="rounded-lg bg-destructive/10 px-3 py-2 text-sm text-destructive" role="alert">
                            {aiError}
                        </p>
                    {/if}
                    <div class="flex justify-end gap-2">
                        <button
                            type="button"
                            class="rounded-lg border border-border-strong bg-surface px-4 py-2 text-sm font-semibold text-foreground hover:bg-surface-alt"
                            onclick={cancelAi}
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            disabled={aiBusy || aiPrompt.trim() === ''}
                            class="inline-flex items-center gap-2 rounded-lg bg-brand-800 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700 disabled:cursor-not-allowed disabled:opacity-60 dark:bg-gold-500 dark:text-brand-950 dark:hover:bg-gold-400"
                        >
                            {#if aiBusy}<Loader2 class="h-4 w-4 animate-spin" aria-hidden="true" /> Writing…{:else}<Sparkles
                                    class="h-4 w-4"
                                    aria-hidden="true"
                                /> Generate{/if}
                        </button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    {/if}

    <Dialog bind:open={helpOpen}>
        <DialogContent class="max-w-lg border-border bg-surface shadow-brand-xl">
            <DialogTitle>Keyboard shortcuts</DialogTitle>
            <dl class="mt-4 grid grid-cols-[1fr_auto] gap-x-6 gap-y-2 text-sm">
                {#each SHORTCUTS as shortcut (shortcut.command)}
                    <dt class="text-foreground">{shortcut.label}</dt>
                    <dd class="text-right"><kbd class="font-sans font-semibold">{displayKeys(shortcut)}</kbd></dd>
                {/each}
            </dl>
            <h3 class="mt-6 text-sm font-semibold text-foreground">Typing on the canvas</h3>
            <p class="mt-1 text-xs text-muted-foreground">
                Double-click any text, or click a text of the selected element, to type in place.
            </p>
            <dl class="mt-3 grid grid-cols-[1fr_auto] gap-x-6 gap-y-2 text-sm">
                {#each TYPING_KEYS as [label, keys] (label)}
                    <dt class="text-foreground">{label}</dt>
                    <dd class="text-right"><kbd class="font-sans font-semibold">{keys}</kbd></dd>
                {/each}
            </dl>
            <div class="mt-6 flex justify-end">
                <button type="button" class={btn} onclick={() => (helpOpen = false)}>Close</button>
            </div>
        </DialogContent>
    </Dialog>
</div>
