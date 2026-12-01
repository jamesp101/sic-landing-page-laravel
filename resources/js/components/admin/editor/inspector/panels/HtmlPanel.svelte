<script lang="ts">
    import Field from '../../../shared/Field.svelte';
    import Group from '../Group.svelte';
    import { inputClass } from '../../../shared/form-utils';
    import { LIMITS } from '@/lib/blocks/types';
    import type { PanelProps } from '../panel';

    let { block, set, fid, errors }: PanelProps<'html'> = $props();
</script>

<Group title="Source">
    <Field
        label="HTML"
        id={fid('html')}
        hint="Printed as written. Scripts do not run on this site. Only superadmins can add or change custom HTML."
        error={errors.html}
    >
        {#snippet children(props)}
            <textarea
                {...props}
                rows={14}
                maxlength={LIMITS.html}
                spellcheck="false"
                value={block.props.html}
                class={[inputClass, 'resize-y font-mono']}
                oninput={(event) => set({ html: event.currentTarget.value })}
            ></textarea>
        {/snippet}
    </Field>
</Group>
