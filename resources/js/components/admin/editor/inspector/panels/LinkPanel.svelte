<script lang="ts">
    import CheckField from '../CheckField.svelte';
    import ChoiceField from '../ChoiceField.svelte';
    import ColorField from '../ColorField.svelte';
    import ContrastNote from '../ContrastNote.svelte';
    import Group from '../Group.svelte';
    import TextField from '../TextField.svelte';
    import { LIMITS } from '@/lib/blocks/types';
    import { ALIGN_OPTIONS, TEXT_SIZE_OPTIONS } from '../options';
    import type { PanelProps } from '../panel';

    let { block, set, fid, errors }: PanelProps<'link'> = $props();
</script>

<Group title="Content">
    <TextField
        id={fid('label')}
        label="Link text"
        value={block.props.label}
        maxlength={LIMITS.label}
        error={errors.label}
        lines
        oninput={(v) => set({ label: v })}
    />
    <TextField
        id={fid('href')}
        label="Link address"
        value={block.props.href}
        maxlength={LIMITS.url}
        hint="Accepted: https://…, /path, #anchor, mailto: or tel:"
        error={errors.href}
        oninput={(v) => set({ href: v })}
    />
    <CheckField
        id={fid('newTab')}
        label="Open in a new tab"
        checked={block.props.newTab}
        onchange={(v) => set({ newTab: v })}
    />
</Group>
<Group title="Appearance">
    <ChoiceField
        id={fid('size')}
        label="Text size"
        value={block.props.size}
        options={TEXT_SIZE_OPTIONS}
        onchange={(v) => set({ size: v })}
    />
    <ChoiceField
        id={fid('align')}
        label="Alignment"
        value={block.props.align}
        options={ALIGN_OPTIONS}
        onchange={(v) => set({ align: v })}
    />
    <ColorField
        id={fid('color')}
        label="Paragraph colour"
        value={block.props.color}
        error={errors.color}
        onchange={(v) => set({ color: v })}
    />
    <ContrastNote
        text={block.props.color}
        background=""
        textFallback="text-foreground"
        backgroundFallback="bg-background"
    />
</Group>
