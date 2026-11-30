<script lang="ts">
    import Group from '../Group.svelte';
    import TextField from '../TextField.svelte';
    import { secondaryButtonClass } from '../../../shared/form-utils';
    import { pageOptions } from '../../../pages/page-options';
    import { DEPARTMENT_CARDS_HEADING } from '@/lib/blocks/block-types/department-cards';
    import { LIMITS } from '@/lib/blocks/types';
    import type { PanelProps } from '../panel';

    let { block, set, fid, errors }: PanelProps<'department-cards'> = $props();

    const options = pageOptions();
    const departments = $derived(options?.departments ?? []);
    const stored = $derived(block.props.departmentIds);

    /** `null` ticks every box (also Departments added later). */
    function shown(id: number): boolean {
        return stored === null || stored.includes(id);
    }

    /** Stores the ticked Departments in the site's order; every box ticked stores `null`. */
    function toggle(id: number, checked: boolean) {
        const ticked = departments.filter((d) => (d.id === id ? checked : shown(d.id))).map((d) => d.id);
        set({ departmentIds: ticked.length === departments.length ? null : ticked });
    }
</script>

<Group title="Department cards">
    <TextField
        id={fid('heading')}
        label="Heading"
        value={block.props.heading}
        maxlength={LIMITS.label}
        placeholder={DEPARTMENT_CARDS_HEADING}
        hint="Leave empty for the usual heading."
        error={errors.heading}
        oninput={(v) => set({ heading: v })}
    />
    <fieldset class="space-y-2" aria-describedby={fid('departmentIds-hint')}>
        <legend class="text-sm font-semibold text-foreground">Departments to show</legend>
        {#if options === null}
            <p id={fid('departmentIds-hint')} class="text-xs text-muted-foreground">
                The list of Departments is available in the page editor.
            </p>
        {:else}
            <div class="flex gap-2">
                <button
                    type="button"
                    class="{secondaryButtonClass} !px-3 !py-1 text-xs"
                    onclick={() => set({ departmentIds: null })}
                >
                    Select all
                </button>
                <button
                    type="button"
                    class="{secondaryButtonClass} !px-3 !py-1 text-xs"
                    onclick={() => set({ departmentIds: [] })}
                >
                    Clear
                </button>
            </div>
            {#if departments.length === 0}
                <p class="text-xs text-muted-foreground">There are no Departments yet.</p>
            {:else}
                <ul class="space-y-1.5">
                    {#each departments as department (department.id)}
                        <li class="flex items-center gap-2">
                            <input
                                id={fid(`department-${department.id}`)}
                                type="checkbox"
                                checked={shown(department.id)}
                                class="h-4 w-4 rounded border-border-strong accent-brand-700 focus-visible:ring-2 focus-visible:ring-ring/40 focus-visible:outline-none"
                                onchange={(event) => toggle(department.id, event.currentTarget.checked)}
                            />
                            <label for={fid(`department-${department.id}`)} class="text-sm text-foreground">
                                {department.name}
                            </label>
                        </li>
                    {/each}
                </ul>
            {/if}
            <p id={fid('departmentIds-hint')} class="text-xs text-muted-foreground">
                Cards follow the site's Department order. With every box ticked, Departments added later show too.
            </p>
        {/if}
    </fieldset>
</Group>
