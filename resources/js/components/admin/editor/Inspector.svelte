<script lang="ts">
    import { BLOCK_REGISTRY } from '@/lib/blocks/registry';
    import { anchorIssue, normaliseAnchor } from '@/lib/blocks/anchors';
    import { blockFieldErrors } from '@/lib/blocks/schema';
    import type { Block } from '@/lib/blocks/types';
    import { inspectorPanel } from './block-editors';
    import Group from './inspector/Group.svelte';
    import TextField from './inspector/TextField.svelte';

    let {
        block,
        onupdate,
        idPrefix,
        onconvert,
        onanchor,
    }: {
        block: Block | null;
        onupdate: (id: string, patch: Record<string, unknown>) => void;
        idPrefix?: string;
        /** Shown only for markdown blocks: converts the legacy source into blocks. */
        onconvert?: (id: string) => void;
        /** Sets the selected block's anchor (`''` removes it); without it the Anchor ID field is not shown. */
        onanchor?: (id: string, anchor: string) => void;
    } = $props();

    function set(patch: Record<string, unknown>) {
        if (block) onupdate(block.id, patch);
    }

    /** Unique control id for the selected block. */
    function fid(field: string): string {
        return `${idPrefix ?? 'insp'}-${block?.id ?? 'none'}-${field}`;
    }
</script>

<div class="space-y-4 text-sm">
    {#if !block}
        <p class="text-sm text-muted-foreground">
            Select an element on the canvas or in Layers to edit its properties.
        </p>
    {:else}
        {@const Panel = inspectorPanel(block.type)}
        <h3 class="text-sm font-bold text-foreground">{BLOCK_REGISTRY[block.type].meta.label} properties</h3>
        <Panel {block} {set} {fid} errors={blockFieldErrors(block.type, block.props)} {onconvert} />
        {#if onanchor}
            {@const selected = block}
            <Group title="Link target">
                <TextField
                    id={fid('anchor')}
                    label="Anchor ID"
                    value={selected.anchor ?? ''}
                    maxlength={64}
                    hint="Link to it with #your-id"
                    error={anchorIssue(normaliseAnchor(selected.anchor ?? '')) ?? ''}
                    oninput={(v) => onanchor(selected.id, v)}
                />
            </Group>
        {/if}
    {/if}
</div>
