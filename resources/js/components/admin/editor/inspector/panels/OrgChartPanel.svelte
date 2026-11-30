<script lang="ts">
    import Group from '../Group.svelte';
    import TextField from '../TextField.svelte';
    import { ORG_CHART_HEADING } from '@/lib/blocks/block-types/org-chart';
    import { LIMITS } from '@/lib/blocks/types';
    import type { PanelProps } from '../panel';

    let { block, set, fid, errors }: PanelProps<'org-chart'> = $props();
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
    <p class="text-xs text-muted-foreground">
        The People come from the Department's Org chart. Only a Department's page can show it.
    </p>
</Group>
