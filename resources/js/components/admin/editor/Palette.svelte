<script lang="ts">
    import type { DocumentContext } from '@/lib/blocks/block-type';
    import { BLOCK_REGISTRY, paletteGroups } from '@/lib/blocks/registry';
    import type { BlockType } from '@/lib/blocks/types';
    import { EDITOR_BLOCKS } from './block-editors';

    let {
        idPrefix,
        context,
        onDepartment,
        onadd,
        onbegindrag,
    }: {
        /** Prefix of the heading ids (the editor's id), so several editors on one screen keep them unique. */
        idPrefix: string;
        /** The document's context: page-only types are offered only in a Page document. */
        context: DocumentContext;
        /** The Page is a Department's: Department-only types (the Org chart) are offered only then. */
        onDepartment: boolean;
        /** Click / Enter / Space: insert at the default position. */
        onadd: (type: BlockType) => void;
        /** Pointer drag started from a palette item (client coordinates). */
        onbegindrag: (type: BlockType, x: number, y: number) => void;
    } = $props();

    const groups = $derived(paletteGroups(context, onDepartment));

    let suppressClick = false;

    function pointerdown(event: PointerEvent, type: BlockType) {
        suppressClick = false;
        if (event.button !== 0 || event.pointerType === 'touch') return;
        const startX = event.clientX;
        const startY = event.clientY;
        const move = (e: PointerEvent) => {
            if (Math.hypot(e.clientX - startX, e.clientY - startY) < 6) return;
            cleanup();
            suppressClick = true;
            onbegindrag(type, e.clientX, e.clientY);
        };
        const cleanup = () => {
            window.removeEventListener('pointermove', move);
            window.removeEventListener('pointerup', cleanup);
        };
        window.addEventListener('pointermove', move);
        window.addEventListener('pointerup', cleanup);
    }

    function click(type: BlockType) {
        if (suppressClick) {
            suppressClick = false;
            return;
        }
        onadd(type);
    }
</script>

<div class="space-y-4" data-editor-palette>
    <p class="px-1 text-xs text-muted-foreground">Click an element to add it, or drag it onto the canvas.</p>
    {#each groups as { group, types } (group)}
        <section aria-labelledby={`${idPrefix}-palette-${group}`}>
            <h4
                id={`${idPrefix}-palette-${group}`}
                class="mb-1.5 px-1 text-xs font-bold tracking-wide text-muted-foreground uppercase"
            >
                {group}
            </h4>
            <ul class="flex flex-col gap-0.5">
                {#each types as type (type)}
                    {@const Icon = EDITOR_BLOCKS[type].icon}
                    <li>
                        <button
                            type="button"
                            class="flex w-full cursor-grab items-center gap-2.5 rounded-md px-2 py-1.5 text-left text-sm font-medium text-foreground transition-colors duration-150 ease-out hover:bg-accent focus-visible:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none active:cursor-grabbing motion-safe:active:scale-[0.98]"
                            aria-label={`Add ${BLOCK_REGISTRY[type].meta.label}`}
                            title={BLOCK_REGISTRY[type].meta.description}
                            onpointerdown={(event) => pointerdown(event, type)}
                            onclick={() => click(type)}
                        >
                            <Icon class="h-4 w-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                            <span class="min-w-0 break-words">{BLOCK_REGISTRY[type].meta.label}</span>
                        </button>
                    </li>
                {/each}
            </ul>
        </section>
    {/each}
</div>
