<script lang="ts">
    import Field from '../../../shared/Field.svelte';
    import AddButton from '../AddButton.svelte';
    import Group from '../Group.svelte';
    import ImageEditor from '../ImageEditor.svelte';
    import ItemToolbar from '../ItemToolbar.svelte';
    import TextField from '../TextField.svelte';
    import { moveItem, replaceItem } from '../list-utils';
    import { inputClass } from '../../../shared/form-utils';
    import { pageOptions } from '../../../pages/page-options';
    import { ORG_CHART_HEADING, ORG_CHART_MAX_PEOPLE, orgChart } from '@/lib/blocks/block-types/org-chart';
    import { LIMITS, type OrgChartSource, type OrgPerson } from '@/lib/blocks/types';
    import type { PanelProps } from '../panel';

    let { block, set, fid, errors }: PanelProps<'org-chart'> = $props();

    const options = pageOptions();
    const departments = $derived(options?.departments ?? []);
    const people = $derived(block.props.people);
    const onMainSite = $derived(options !== null && (options.currentDepartmentId ?? null) === null);

    const SOURCES: { value: OrgChartSource; label: string; hint: string }[] = [
        { value: 'page', label: "This page's department", hint: 'The People of the Department this page belongs to.' },
        { value: 'department', label: 'A department', hint: 'The People of the Department you choose.' },
        { value: 'custom', label: 'Custom chart', hint: 'People you add here.' },
    ];

    /** Each Person's problems by field, from the Block type's own rules (the save-time wording). */
    const personErrors = $derived.by(() => {
        const found: Record<number, Record<string, string>> = {};
        orgChart.rules?.(block.props, (message, path = []) => {
            if (path[0] !== 'people' || typeof path[1] !== 'number') return;
            const field = String(path[2] ?? '');
            found[path[1]] ??= {};
            found[path[1]][field] ??= message.replace(/^Person \d+: /, '');
        });
        return found;
    });

    /** Ids of `id` and everyone below it: a Person cannot report to any of them. */
    function below(id: string): Set<string> {
        const result = new Set([id]);
        let grew = true;
        while (grew) {
            grew = false;
            for (const p of people) {
                if (p.parentId !== null && result.has(p.parentId) && !result.has(p.id)) {
                    result.add(p.id);
                    grew = true;
                }
            }
        }
        return result;
    }

    function setPeople(next: OrgPerson[]) {
        set({ people: next });
    }

    function update(index: number, patch: Partial<OrgPerson>) {
        setPeople(replaceItem(people, index, { ...people[index], ...patch }));
    }

    function add() {
        const id = crypto.randomUUID().slice(0, 8);
        setPeople([...people, { id, name: '', role: '', imageUrl: '', parentId: null }]);
    }

    /** The removed Person's reports move up to its own manager (or the top). */
    function remove(index: number) {
        const gone = people[index];
        setPeople(
            people
                .filter((_, i) => i !== index)
                .map((p) => (p.parentId === gone.id ? { ...p, parentId: gone.parentId } : p)),
        );
    }

    function nameOf(person: OrgPerson, index: number): string {
        return person.name.trim() || `Person ${index + 1}`;
    }
</script>

<Group title="Org chart">
    <TextField
        id={fid('heading')}
        label="Heading"
        value={block.props.heading}
        maxlength={LIMITS.label}
        placeholder={ORG_CHART_HEADING}
        hint="Leave empty for the usual heading."
        error={errors.heading}
        oninput={(v) => set({ heading: v })}
    />
    <fieldset class="space-y-1.5" aria-describedby={errors.source ? fid('source-error') : undefined}>
        <legend class="text-sm font-semibold text-foreground">Source</legend>
        {#each SOURCES as source (source.value)}
            <label class="flex items-start gap-2 rounded-lg p-1 text-sm text-foreground">
                <input
                    type="radio"
                    name={fid('source')}
                    value={source.value}
                    checked={block.props.source === source.value}
                    onchange={() => set({ source: source.value })}
                    class="mt-0.5 accent-primary"
                />
                <span>
                    <span class="block font-medium">{source.label}</span>
                    <span class="block text-xs text-muted-foreground">{source.hint}</span>
                </span>
            </label>
        {/each}
        {#if errors.source}
            <p id={fid('source-error')} class="text-xs text-destructive" role="alert">{errors.source}</p>
        {/if}
    </fieldset>
    {#if block.props.source === 'page' && onMainSite}
        <p class="text-xs text-destructive" role="alert">
            This page belongs to the Main site, which has no People of its own. Choose a department or a custom chart.
        </p>
    {/if}
    {#if block.props.source === 'department'}
        <Field
            label="Department"
            id={fid('departmentId')}
            required
            hint={options === null ? 'The list of departments is available in the page editor.' : ''}
            error={errors.departmentId}
        >
            {#snippet children(props)}
                <select
                    {...props}
                    value={block.props.departmentId === null ? '' : String(block.props.departmentId)}
                    disabled={options === null}
                    onchange={(event) => {
                        const value = event.currentTarget.value;
                        set({ departmentId: value === '' ? null : Number(value) });
                    }}
                    class={inputClass}
                >
                    <option value="">Choose a department</option>
                    {#each departments as department (department.id)}
                        <option value={String(department.id)}>{department.name}</option>
                    {/each}
                </select>
            {/snippet}
        </Field>
    {/if}
</Group>

{#if block.props.source === 'custom'}
    <Group title="People">
        {#if errors.people && Object.keys(personErrors).length === 0}
            <p class="text-xs text-destructive" role="alert">{errors.people}</p>
        {/if}
        {#if people.length === 0}
            <p class="text-xs text-muted-foreground">No People yet. Add the first one.</p>
        {/if}
        {#each people as person, index (person.id)}
            {@const rowErrors = personErrors[index] ?? {}}
            {@const blocked = below(person.id)}
            <fieldset class="space-y-2 rounded-lg border border-border bg-surface p-3">
                <legend class="px-1 text-xs font-semibold text-muted-foreground">{nameOf(person, index)}</legend>
                <div class="flex justify-end">
                    <ItemToolbar
                        noun="person"
                        n={index + 1}
                        count={people.length}
                        onmove={(d) => setPeople(moveItem(people, index, index + d))}
                        onremove={() => remove(index)}
                    />
                </div>
                <TextField
                    id={fid(`person-${person.id}-name`)}
                    label="Name"
                    value={person.name}
                    maxlength={LIMITS.label}
                    required
                    error={rowErrors.name}
                    oninput={(v) => update(index, { name: v })}
                />
                <TextField
                    id={fid(`person-${person.id}-role`)}
                    label="Role"
                    value={person.role}
                    maxlength={LIMITS.label}
                    error={rowErrors.role}
                    oninput={(v) => update(index, { role: v })}
                />
                <Field label="Reports to" id={fid(`person-${person.id}-parent`)}>
                    {#snippet children(props)}
                        <select
                            {...props}
                            value={person.parentId ?? ''}
                            onchange={(event) => {
                                const value = event.currentTarget.value;
                                update(index, { parentId: value === '' ? null : value });
                            }}
                            class={inputClass}
                        >
                            <option value="">Nobody (top)</option>
                            {#each people as other, otherIndex (other.id)}
                                {#if !blocked.has(other.id)}
                                    <option value={other.id}>{nameOf(other, otherIndex)}</option>
                                {/if}
                            {/each}
                        </select>
                    {/snippet}
                </Field>
                <div class="space-y-1.5">
                    <p class="text-sm font-semibold text-foreground">Photo</p>
                    <ImageEditor
                        idBase={fid(`person-${person.id}-photo`)}
                        ownerKey={`${block.id}:${person.id}`}
                        src={person.imageUrl}
                        urlLabel="Photo URL"
                        onupload={(image) => update(index, { imageUrl: image.url })}
                        ontype={(url) => update(index, { imageUrl: url })}
                    />
                    {#if rowErrors.imageUrl}
                        <p class="text-xs text-destructive" role="alert">{rowErrors.imageUrl}</p>
                    {/if}
                </div>
            </fieldset>
        {/each}
        <AddButton label="Add person" disabled={people.length >= ORG_CHART_MAX_PEOPLE} onclick={add} />
        <p class="text-xs text-muted-foreground">At most {ORG_CHART_MAX_PEOPLE} People.</p>
    </Group>
{/if}
