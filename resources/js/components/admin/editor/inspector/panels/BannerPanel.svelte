<script lang="ts">
    import CheckField from '../CheckField.svelte';
    import Group from '../Group.svelte';
    import TextField from '../TextField.svelte';
    import { BANNER_LIMITS } from '@/lib/blocks/block-types/banner';
    import type { PanelProps } from '../panel';

    let { block, set, fid, errors }: PanelProps<'banner'> = $props();
</script>

<Group title="Banner">
    <TextField
        id={fid('eyebrow')}
        label="Eyebrow"
        value={block.props.eyebrow}
        maxlength={BANNER_LIMITS.eyebrow}
        error={errors.eyebrow}
        oninput={(v) => set({ eyebrow: v })}
    />
    <TextField
        id={fid('title')}
        label="Title"
        value={block.props.title}
        maxlength={BANNER_LIMITS.title}
        placeholder="Page title"
        hint="Empty: the Page title."
        error={errors.title}
        oninput={(v) => set({ title: v })}
    />
    <TextField
        id={fid('lead')}
        label="Lead"
        value={block.props.lead}
        maxlength={BANNER_LIMITS.lead}
        error={errors.lead}
        oninput={(v) => set({ lead: v })}
    />
</Group>
<Group title="Department">
    <CheckField
        id={fid('departmentIntro')}
        label="Department intro"
        checked={block.props.departmentIntro}
        onchange={(v) => set({ departmentIntro: v })}
    />
    <p class="text-xs text-muted-foreground">
        On a Department page, shows the Department's name and description instead.
    </p>
</Group>
