<script lang="ts">
    import type { EditorSection } from '@/lib/page-editor-session';
    import type { PreviewView } from '@/lib/page-preview';

    let {
        section,
        previews,
    }: {
        section: EditorSection;
        /** The session's previews: the server-printed HTML of each section, by key. */
        previews: PreviewView;
    } = $props();

    /** The last good HTML for this section (`''` when the server printed nothing or has not answered yet). */
    const html = $derived(previews.html[section.key] ?? '');
</script>

<div class="space-y-2">
    {#if !section.enabled}
        <p class="text-xs text-muted-foreground">Hidden: not shown on the page.</p>
    {:else}
        {#if previews.status === 'failed'}
            <p class="text-xs text-destructive">Preview unavailable.</p>
        {:else if previews.status === 'loading'}
            <p class="text-xs text-muted-foreground" aria-live="polite">Updating…</p>
        {:else if html === ''}
            <p class="text-xs text-muted-foreground">Shows nothing yet.</p>
        {/if}
        {#if html !== ''}
            <!-- The public markup as the server prints it (`pages.preview`): never focused, clicked or announced. -->
            <div data-section-preview inert aria-hidden="true" class="overflow-hidden rounded-lg border border-border">
                {@html html}
            </div>
        {/if}
    {/if}
</div>
