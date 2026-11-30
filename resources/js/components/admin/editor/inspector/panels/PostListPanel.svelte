<script lang="ts">
    import Field from '../../../shared/Field.svelte';
    import Group from '../Group.svelte';
    import TextField from '../TextField.svelte';
    import { inputClass } from '../../../shared/form-utils';
    import { POST_LIST_LIMIT } from '@/lib/blocks/block-types/post-list';
    import { LIMITS } from '@/lib/blocks/types';
    import type { PanelProps } from '../panel';

    let { block, set, fid, errors }: PanelProps<'post-list'> = $props();
</script>

<Group title="Post list">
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
        label="How many to show"
        id={fid('limit')}
        hint="From {POST_LIST_LIMIT.min} to {POST_LIST_LIMIT.max}."
        error={errors.limit}
    >
        {#snippet children(props)}
            <input
                {...props}
                type="number"
                min={POST_LIST_LIMIT.min}
                max={POST_LIST_LIMIT.max}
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
