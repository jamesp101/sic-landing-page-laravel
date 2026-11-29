<script lang="ts">
    import type { Snippet } from 'svelte';
    import { flip } from 'svelte/animate';
    import { dndzone, type DndEvent } from 'svelte-dnd-action';
    import { excerptOf } from '@/lib/blocks/content';
    import { expandable, type EditorSection } from '@/lib/page-editor-session';
    import {
        SECTION_LABELS,
        type BannerSettings,
        type HeadingSettings,
        type ListSettings,
        type SectionType,
    } from '@/lib/page-sections';
    import { ArrowDown, ArrowUp, ChevronDown, GripVertical, Plus, Trash2 } from '@lucide/svelte';
    import { dangerIconButtonClass, secondaryButtonClass } from '../shared/form-utils';
    import { cardClass, iconLinkClass, pillClass } from '../ui';

    /** Where a move came from: the page editor puts focus back on the handle after a handle key, else on the row. */
    type MoveVia = 'button' | 'handle' | 'drag';

    let {
        sections,
        selectedKey,
        expandedKey,
        allowedTypes,
        full,
        onselect,
        onexpand,
        onmove,
        onremove,
        onenabled,
        onadd,
        body,
    }: {
        sections: EditorSection[];
        selectedKey: string | null;
        /** The one expanded section (an expandable type), else null. */
        expandedKey: string | null;
        allowedTypes: SectionType[];
        /** The Page holds as many sections as it can. */
        full: boolean;
        onselect: (key: string) => void;
        /** Expands a row, or collapses with null. */
        onexpand: (key: string | null) => void;
        /** Moves a section to `index`. A drop calls it once, and only when the section landed somewhere else. */
        onmove: (key: string, index: number, via: MoveVia) => void;
        onremove: (key: string) => void;
        onenabled: (key: string, enabled: boolean) => void;
        onadd: (type: SectionType) => void;
        /** Rendered under every row's header, in `#section-panel-{key}`: the page editor decides what (Block editor, settings, panel). */
        body: Snippet<[{ section: EditorSection; index: number; selected: boolean; expanded: boolean }]>;
    } = $props();

    // ---- drag and drop (pointer) ------------------------------------------------------------------
    // The drag lives here: while it runs the list shows `dragItems`, and the session only sees the drop (one
    // `onmove`, so one undo step). Items wrap the section because a dnd item needs a unique `id` and an unsaved
    // section has none; its key is unique and never reused.

    interface DragItem {
        id: string;
        section: EditorSection;
    }

    const flipDurationMs = 150;
    /** Non-null only while a drag runs. */
    let dragItems = $state.raw<DragItem[] | null>(null);
    /** Only the handle turns dragging on, for the press that follows. */
    let dragDisabled = $state(true);
    /** A `consider` has fired since the handle was pressed. */
    let dragging = false;

    const items = $derived(dragItems ?? sections.map((section) => ({ id: section.key, section })));
    // Its own type: a section never drops into a Block editor's Layers list (`layer-<id>`), nor a Layer here.
    const zoneOptions = $derived({
        items,
        flipDurationMs,
        dragDisabled,
        type: 'page-section',
        zoneTabIndex: -1,
        zoneItemTabIndex: -1,
        dropTargetStyle: {},
        dropTargetClasses: ['bg-surface-alt'],
    });

    function consider(event: CustomEvent<DndEvent<DragItem>>) {
        dragging = true;
        dragItems = event.detail.items;
    }

    function finalize(event: CustomEvent<DndEvent<DragItem>>) {
        const key = event.detail.info.id;
        const to = event.detail.items.findIndex((item) => item.id === key);
        const from = sections.findIndex((section) => section.key === key);
        dragItems = null;
        dragDisabled = true;
        dragging = false;
        if (to >= 0 && from >= 0 && from !== to) onmove(key, to, 'drag');
    }

    function startDrag(event: Event) {
        event.preventDefault();
        dragDisabled = false;
    }

    /** A press on the handle that never became a drag: the row stops being draggable. */
    function stopDrag() {
        if (!dragging) dragDisabled = true;
    }

    // ---- keyboard on the handle -------------------------------------------------------------------

    function onHandleKeydown(event: KeyboardEvent, key: string, index: number) {
        // Chords (Ctrl/Cmd+Z, …) stay with the page editor.
        if (event.altKey || event.ctrlKey || event.metaKey) return;
        const targets: Record<string, number | undefined> = {
            ArrowUp: index - 1,
            ArrowDown: index + 1,
            Home: 0,
            End: sections.length - 1,
        };
        const to = targets[event.key];
        if (to === undefined) return;
        event.preventDefault();
        if (to < 0 || to >= sections.length || to === index) return;
        onmove(key, to, 'handle');
    }

    /** One line that tells sections of the same type apart. */
    function summary(section: EditorSection): string {
        switch (section.type) {
            case 'banner': {
                const settings = section.settings as BannerSettings;
                return settings.departmentIntro ? 'Department name and description' : settings.title || 'Page title';
            }
            case 'rich':
                return excerptOf(section.content) || 'No content yet';
            case 'posts':
            case 'downloads': {
                const settings = section.settings as ListSettings;
                return settings.heading || 'Default heading';
            }
            case 'carousel':
                return 'Slides of this page’s site or department';
            case 'org-chart':
                return (section.settings as HeadingSettings).heading || 'The department’s people';
            case 'departments':
                return (section.settings as HeadingSettings).heading || 'Every department as a card';
        }
    }
</script>

<!-- A press on the handle may end outside it (a drag that never started): the row stops being draggable then too. -->
<svelte:window onmouseup={stopDrag} ontouchend={stopDrag} />

<section class="{cardClass} p-5" aria-labelledby="sections-heading">
    <h2 id="sections-heading" tabindex="-1" class="text-lg font-semibold text-foreground outline-none">Sections</h2>
    <p class="mt-1 text-sm text-muted-foreground">Shown on the page from top to bottom.</p>

    {#if sections.length === 0}
        <p
            class="mt-4 rounded-lg border border-dashed border-border-strong p-6 text-center text-sm text-muted-foreground"
        >
            This page has no sections yet. Add one below.
        </p>
    {:else}
        <ol class="mt-4 space-y-2" use:dndzone={zoneOptions} onconsider={consider} onfinalize={finalize}>
            {#each items as item, index (item.id)}
                {@const section = item.section}
                {@const errors = Object.entries(section.errors).filter(([path]) => path !== 'content')}
                {@const selected = selectedKey === section.key}
                {@const expanded = expandedKey === section.key}
                <!-- `errors` leaves out `content`: the row's Block editor shows that message. -->
                <li
                    class={[
                        'rounded-lg border p-3 transition-colors',
                        selected ? 'border-brand-600 bg-surface-alt' : 'border-border bg-surface',
                    ]}
                    animate:flip={{ duration: flipDurationMs }}
                >
                    <div class="flex items-start gap-3">
                        <!-- Only this handle starts a drag: presses anywhere else in the row (and in its editor) never do. -->
                        <button
                            type="button"
                            class={[
                                iconLinkClass,
                                'cursor-grab touch-none active:cursor-grabbing disabled:cursor-not-allowed disabled:opacity-50',
                            ]}
                            data-section-handle={section.key}
                            aria-label="Reorder section {index +
                                1} ({section.label}). Drag with the pointer, or press the up and down arrow keys."
                            title="Drag to reorder"
                            disabled={sections.length < 2}
                            onmousedowncapture={startDrag}
                            ontouchstartcapture={startDrag}
                            onmouseup={stopDrag}
                            ontouchend={stopDrag}
                            onkeydown={(event) => onHandleKeydown(event, section.key, index)}
                        >
                            <GripVertical class="h-4 w-4" aria-hidden="true" />
                        </button>

                        <button
                            type="button"
                            class="min-w-0 flex-1 rounded text-left outline-none focus-visible:ring-2 focus-visible:ring-ring"
                            data-section-key={section.key}
                            aria-current={selected ? 'true' : undefined}
                            onclick={() => onselect(section.key)}
                        >
                            <span class="flex flex-wrap items-center gap-2">
                                <span class="text-sm font-semibold text-foreground">{index + 1}. {section.label}</span>
                                {#if !section.enabled}
                                    <span class="{pillClass} bg-surface-alt text-muted-foreground">Hidden</span>
                                {/if}
                            </span>
                            <span class="mt-0.5 block truncate text-xs text-muted-foreground">{summary(section)}</span>
                        </button>

                        <div class="flex shrink-0 items-center gap-1">
                            {#if expandable(section.type)}
                                <button
                                    type="button"
                                    class={iconLinkClass}
                                    data-section-expand={section.key}
                                    aria-expanded={expanded}
                                    aria-controls="section-panel-{section.key}"
                                    aria-label="Expand section {index + 1}"
                                    onclick={() => onexpand(expanded ? null : section.key)}
                                >
                                    <ChevronDown
                                        class="h-4 w-4 transition-transform {expanded ? 'rotate-180' : ''}"
                                        aria-hidden="true"
                                    />
                                </button>
                            {/if}
                            <button
                                type="button"
                                class={iconLinkClass}
                                disabled={index === 0}
                                aria-label="Move section {index + 1} up"
                                onclick={() => onmove(section.key, index - 1, 'button')}
                            >
                                <ArrowUp class="h-4 w-4" aria-hidden="true" />
                            </button>
                            <button
                                type="button"
                                class={iconLinkClass}
                                disabled={index === sections.length - 1}
                                aria-label="Move section {index + 1} down"
                                onclick={() => onmove(section.key, index + 1, 'button')}
                            >
                                <ArrowDown class="h-4 w-4" aria-hidden="true" />
                            </button>
                            <button
                                type="button"
                                class={dangerIconButtonClass}
                                aria-label="Remove section {index + 1} ({section.label})"
                                onclick={() => onremove(section.key)}
                            >
                                <Trash2 class="h-4 w-4" aria-hidden="true" />
                            </button>
                        </div>
                    </div>

                    <label class="mt-2 flex cursor-pointer items-center gap-2 text-xs font-semibold text-foreground">
                        <input
                            type="checkbox"
                            checked={section.enabled}
                            onchange={(event) => onenabled(section.key, event.currentTarget.checked)}
                            class="h-4 w-4 rounded border-border-strong accent-brand-800"
                        />
                        Show on the page<span class="sr-only"> (section {index + 1})</span>
                    </label>

                    {#if section.misplaced}
                        <p class="mt-2 text-xs text-destructive" role="alert">
                            This section belongs on a Department page. Remove it, or choose a Department for the page.
                        </p>
                    {/if}
                    {#each errors as [path, message] (path)}
                        <p class="mt-2 text-xs text-destructive" role="alert">{message}</p>
                    {/each}

                    <div id="section-panel-{section.key}" class="mt-3 empty:hidden">
                        {@render body({ section, index, selected, expanded })}
                    </div>
                </li>
            {/each}
        </ol>
    {/if}

    <div class="mt-5 border-t border-border pt-4">
        <p class="text-sm font-semibold text-foreground">Add a section</p>
        <div class="mt-2 flex flex-wrap gap-2">
            {#each allowedTypes as type (type)}
                <button
                    type="button"
                    class={[secondaryButtonClass, '!px-3 !py-1.5 text-xs']}
                    disabled={full}
                    onclick={() => onadd(type)}
                >
                    <Plus class="h-3.5 w-3.5" aria-hidden="true" />
                    {SECTION_LABELS[type]}
                </button>
            {/each}
        </div>
    </div>
</section>
