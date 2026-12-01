<script lang="ts">
    import type { DesignerSlide } from '@/lib/designer-slide';
    import { reloadView } from '@/lib/navigation';
    import { onMount } from 'svelte';
    import CarouselDesigner from '../carousels/CarouselDesigner.svelte';
    import { secondaryButtonClass, type DepartmentField } from '../shared/form-utils';

    let {
        slides,
        departmentField,
        loadedDepartmentId,
        currentDepartmentId,
        savedDepartmentId,
        pageDirty,
        ondirty,
    }: {
        /** The Slides the Page showed when the screen was served; null = the Page is not created yet. */
        slides: DesignerSlide[] | null;
        /** The Page's Department field: its `value` is the loaded scope, where a new Slide starts. */
        departmentField: DepartmentField;
        /** The scope the Slides were loaded for (null = Main site). */
        loadedDepartmentId: number | null;
        /** The Department field as it is now, saved or not. */
        currentDepartmentId: number | null;
        /** The Page's Department as last saved. */
        savedDepartmentId: number | null;
        /** The Page has unsaved changes: Reload waits until they are saved. */
        pageDirty: boolean;
        /** Whether some Slide has unsaved changes; false once the designer is gone. */
        ondirty: (dirty: boolean) => void;
    } = $props();

    const scopeName = (id: number | null) =>
        id === null
            ? 'the Main site'
            : (departmentField.options.find((option) => option.id === id)?.name ?? 'its department');

    /** The Department field changed since the Slides were loaded: they are not the ones the Page will show. */
    const stale = $derived(currentDepartmentId !== loadedDepartmentId || savedDepartmentId !== loadedDepartmentId);
    /** The Page is saved in another scope: a reload loads that scope's Slides. */
    const savedElsewhere = $derived(savedDepartmentId !== loadedDepartmentId);

    // The designer's unsaved Slides go with it: the page editor stops asking about them once the row collapses.
    onMount(() => () => ondirty(false));
</script>

<div class="space-y-3" data-carousel-panel>
    <p class="text-sm text-muted-foreground">
        {#if loadedDepartmentId === null}
            Slides shown on the Main site (every slide marked Show on the main page).
        {:else}
            Slides of {scopeName(loadedDepartmentId)}.
        {/if}
        Each slide is saved on its own, not with the page.
    </p>

    {#if stale}
        <div
            class="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-status-announcement-bg px-3 py-2 text-sm text-status-announcement-fg"
            role="status"
        >
            <p>
                These are the slides of {scopeName(loadedDepartmentId)}.
                {#if savedElsewhere}
                    The page is now saved in {scopeName(savedDepartmentId)}: reload to edit the slides it shows.
                {:else}
                    Once saved, the page shows the slides of {scopeName(currentDepartmentId)}.
                {/if}
            </p>
            {#if savedElsewhere}
                <button
                    type="button"
                    class={[secondaryButtonClass, '!px-3 !py-1.5 text-xs']}
                    disabled={pageDirty}
                    title={pageDirty ? 'Save the page first' : undefined}
                    onclick={() => reloadView()}
                >
                    Reload
                </button>
            {/if}
        </div>
    {/if}

    {#if slides === null}
        <p class="rounded-lg border border-dashed border-border-strong p-6 text-center text-sm text-muted-foreground">
            Create the page first. Its slides can then be edited here.
        </p>
    {:else}
        <CarouselDesigner embedded {slides} {departmentField} initialId={null} scopeName={null} {ondirty} />
    {/if}
</div>
