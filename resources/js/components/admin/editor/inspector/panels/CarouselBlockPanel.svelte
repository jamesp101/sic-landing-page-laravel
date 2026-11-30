<script lang="ts">
    import { GalleryHorizontal } from '@lucide/svelte';
    import { pageSlides } from '../../../carousels/page-slides';
    import { secondaryButtonClass } from '../../../shared/form-utils';
    import Group from '../Group.svelte';
    import type { PanelProps } from '../panel';

    // The Carousel stores no props: `set`, `fid` and `errors` are unused.
    let {}: PanelProps<'carousel'> = $props();

    /** The surrounding Page editor's Slides; null in an editor that is not a Page's. */
    const host = pageSlides();

    const slides = $derived(host?.slides ?? null);

    const scopeName = (id: number | null) =>
        id === null
            ? 'the Main site'
            : (host?.departmentField.options.find((option) => option.id === id)?.name ?? 'its department');

    /** The Department field changed since the Slides were loaded: they are not the ones the Page will show. */
    const stale = $derived(host !== null && host.currentDepartmentId !== host.loadedDepartmentId);
</script>

<Group title="Slides">
    {#if host === null}
        <p class="text-xs text-muted-foreground">Slides are edited in the page editor.</p>
    {:else if slides === null}
        <p class="text-xs text-muted-foreground" data-slides-create-first>
            Create the page first. Its slides can then be edited here.
        </p>
    {:else}
        <p class="text-xs text-muted-foreground">
            {slides.length}
            {slides.length === 1 ? 'slide' : 'slides'}
            {host.loadedDepartmentId === null ? 'shown on the Main site' : `of ${scopeName(host.loadedDepartmentId)}`}.
            Each slide is saved on its own, not with the page.
        </p>
        {#if stale}
            <p
                class="rounded-md bg-status-announcement-bg px-2 py-1.5 text-xs text-status-announcement-fg"
                role="status"
            >
                These are the slides of {scopeName(host.loadedDepartmentId)}. Once saved, the page shows the slides of
                {scopeName(host.currentDepartmentId)}.
            </p>
        {/if}
        <button
            type="button"
            class={secondaryButtonClass}
            data-carousel-edit
            aria-haspopup="dialog"
            aria-expanded={host.editing}
            onclick={() => host.open()}
        >
            <GalleryHorizontal class="h-4 w-4" aria-hidden="true" /> Edit slides
        </button>
        <p class="text-xs text-muted-foreground">Or double-click the carousel on the canvas.</p>
    {/if}
</Group>
