<script lang="ts">
    import { Loader2, Search } from '@lucide/svelte';
    import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';
    import { actions } from '@/lib/actions';
    import { inputClass, secondaryButtonClass } from '../../shared/form-utils';
    import { mediaLabel, parseMediaPage, type MediaItem } from './media-library';

    let {
        open = $bindable(false),
        onpick,
    }: {
        open?: boolean;
        /** Called with the picked image; the dialog closes itself. */
        onpick: (item: MediaItem) => void;
    } = $props();

    const id = $props.id();
    let query = $state('');
    let items = $state<MediaItem[]>([]);
    let next = $state<string | null>(null);
    let loading = $state(false);
    let loaded = $state(false);
    let error = $state('');
    /** Bumped by every new search: a slower, older answer is dropped. */
    let request = 0;
    let searchTimer: ReturnType<typeof setTimeout> | undefined;

    async function load(more: boolean) {
        const mine = ++request;
        loading = true;
        error = '';
        const q = query.trim();
        const { data, error: failed } = await actions.media.list({
            q: q === '' ? null : q,
            cursor: more ? next : null,
        });
        if (mine !== request) return;
        loading = false;
        const page = failed ? null : parseMediaPage(data);
        if (!page) {
            error = failed?.message ?? 'The uploads could not be loaded. Please try again.';
            return;
        }
        items = more ? [...items, ...page.items] : page.items;
        next = page.next;
        loaded = true;
    }

    // Each opening starts from the newest uploads.
    $effect(() => {
        if (open) {
            query = '';
            items = [];
            next = null;
            loaded = false;
            load(false);
        }
    });

    function onsearch(value: string) {
        query = value;
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => load(false), 250);
    }

    function pick(item: MediaItem) {
        onpick(item);
        open = false;
    }

    function onKeydown(event: KeyboardEvent) {
        if (event.key === 'Escape' && open) {
            // Escape closes the dialog only, never deselects the Block behind it.
            event.stopPropagation();
            open = false;
        }
    }
</script>

<svelte:window onkeydown={onKeydown} />

<Dialog bind:open>
    <DialogContent class="flex max-h-[85vh] max-w-3xl flex-col border-border bg-surface shadow-brand-xl">
        <div class="space-y-2">
            <DialogTitle>Choose from uploads</DialogTitle>
            <DialogDescription>Images uploaded earlier into posts and pages. Pick one to reuse it.</DialogDescription>
        </div>
        <div class="relative mt-4">
            <Search
                class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground"
                aria-hidden="true"
            />
            <label for={`${id}-search`} class="sr-only">Search by file name</label>
            <input
                id={`${id}-search`}
                type="search"
                class={[inputClass, 'pl-9']}
                placeholder="Search by file name"
                maxlength={100}
                value={query}
                oninput={(event) => onsearch(event.currentTarget.value)}
            />
        </div>
        <div class="mt-4 min-h-40 flex-1 overflow-y-auto" aria-busy={loading}>
            {#if error}
                <p role="alert" class="text-sm text-destructive">{error}</p>
            {:else if loaded && items.length === 0}
                <p class="text-sm text-muted-foreground">
                    {query.trim() ? 'No uploads match this name.' : 'No images have been uploaded yet.'}
                </p>
            {/if}
            {#if items.length > 0}
                <ul class="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4" aria-label="Uploaded images">
                    {#each items as item (item.key)}
                        <li>
                            <button
                                type="button"
                                class="block aspect-square w-full overflow-hidden rounded-lg border border-border bg-surface-alt transition-colors hover:border-brand-600 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                aria-label={mediaLabel(item)}
                                onclick={() => pick(item)}
                            >
                                <img
                                    src={item.thumbUrl}
                                    alt=""
                                    loading="lazy"
                                    decoding="async"
                                    class="h-full w-full object-cover"
                                />
                            </button>
                        </li>
                    {/each}
                </ul>
            {/if}
            {#if loading}
                <p role="status" class="mt-3 flex items-center gap-2 text-sm text-muted-foreground">
                    <Loader2 class="h-4 w-4 animate-spin" aria-hidden="true" />Loading uploads…
                </p>
            {/if}
        </div>
        <div class="mt-4">
            <DialogFooter>
                {#if next && !loading}
                    <button type="button" class={secondaryButtonClass} onclick={() => load(true)}>Load more</button>
                {/if}
                {#if error}
                    <button type="button" class={secondaryButtonClass} onclick={() => load(false)}>Try again</button>
                {/if}
                <button type="button" class={secondaryButtonClass} onclick={() => (open = false)}>Cancel</button>
            </DialogFooter>
        </div>
    </DialogContent>
</Dialog>
