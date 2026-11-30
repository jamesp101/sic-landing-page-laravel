<script lang="ts">
    import Field from '../../../shared/Field.svelte';
    import Group from '../Group.svelte';
    import TextField from '../TextField.svelte';
    import { inputClass } from '../../../shared/form-utils';
    import { pageOptions } from '../../../pages/page-options';
    import { DOWNLOAD_LIST_LIMIT } from '@/lib/blocks/block-types/download-list';
    import { LIMITS } from '@/lib/blocks/types';
    import type { PanelProps } from '../panel';

    let { block, set, fid, errors }: PanelProps<'download-list'> = $props();

    const options = pageOptions();
    /** The directories of the Page's Department as it is now (Main site: those without a Department). */
    const directories = $derived(
        (options?.directories ?? []).filter((d) => d.departmentId === (options?.currentDepartmentId ?? null)),
    );
    const stored = $derived(block.props.directoryId);
    /** The Department field changed since the screen loaded: that scope's directories come after a save. */
    const moved = $derived(
        options !== null && (options.currentDepartmentId ?? null) !== options.directoriesDepartmentId,
    );
    /** A stored directory of another scope: the public list falls back to all directories. */
    const foreign = $derived(stored !== null && !directories.some((d) => d.id === stored));
</script>

<Group title="Download list">
    <TextField
        id={fid('heading')}
        label="Heading"
        value={block.props.heading}
        maxlength={LIMITS.label}
        hint="Leave empty for the usual heading."
        error={errors.heading}
        oninput={(v) => set({ heading: v })}
    />
    <Field
        label="Directory"
        id={fid('directoryId')}
        hint={options === null ? 'The list of directories is available in the page editor.' : ''}
        error={errors.directoryId}
    >
        {#snippet children(props)}
            <select
                {...props}
                value={foreign || stored === null ? '' : String(stored)}
                disabled={options === null}
                onchange={(event) => {
                    const value = event.currentTarget.value;
                    set({ directoryId: value === '' ? null : Number(value) });
                }}
                class={inputClass}
            >
                <option value="">All directories</option>
                {#each directories as directory (directory.id)}
                    <option value={String(directory.id)}>{directory.name}</option>
                {/each}
            </select>
        {/snippet}
    </Field>
    {#if moved}
        <p class="text-xs text-muted-foreground">
            The page's department changed. Save the page to choose from its directories.
        </p>
    {:else if options !== null && foreign}
        <p class="text-xs text-muted-foreground">
            The chosen directory belongs to another scope, so all directories are shown.
        </p>
    {/if}
    <Field
        label="How many to show"
        id={fid('limit')}
        hint="From {DOWNLOAD_LIST_LIMIT.min} to {DOWNLOAD_LIST_LIMIT.max}."
        error={errors.limit}
    >
        {#snippet children(props)}
            <input
                {...props}
                type="number"
                min={DOWNLOAD_LIST_LIMIT.min}
                max={DOWNLOAD_LIST_LIMIT.max}
                step="1"
                value={block.props.limit}
                oninput={(event) => {
                    const limit = event.currentTarget.valueAsNumber;
                    if (Number.isFinite(limit)) set({ limit });
                }}
                class={inputClass}
            />
        {/snippet}
    </Field>
</Group>
