<script lang="ts">
    import CheckField from '../CheckField.svelte';
    import ChoiceField from '../ChoiceField.svelte';
    import Group from '../Group.svelte';
    import StringListEditor from '../StringListEditor.svelte';
    import { LIMITS } from '@/lib/blocks/types';
    import { FONT_OPTIONS, FONT_WEIGHT_OPTIONS, GAP_OPTIONS, TEXT_ALIGN_OPTIONS, TEXT_SIZE_OPTIONS } from '../options';
    import type { PanelProps } from '../panel';

    let { block, set, fid }: PanelProps<'list'> = $props();
</script>

<Group title="Content">
    <CheckField
        id={fid('ordered')}
        label="Numbered list"
        checked={block.props.ordered}
        onchange={(v) => set({ ordered: v })}
    />
    <StringListEditor
        idBase={fid('item')}
        legend="Items"
        noun="item"
        items={block.props.items}
        max={LIMITS.listItems}
        lines
        onchange={(items) => set({ items })}
    />
</Group>
<Group title="Appearance">
    <ChoiceField
        id={fid('gap')}
        label="Space between items"
        value={block.props.gap}
        options={GAP_OPTIONS}
        onchange={(v) => set({ gap: v })}
    />
    <ChoiceField
        id={fid('size')}
        label="Text size"
        value={block.props.size}
        options={TEXT_SIZE_OPTIONS}
        onchange={(v) => set({ size: v })}
    />
    <ChoiceField
        id={fid('weight')}
        label="Font weight"
        value={block.props.weight}
        options={FONT_WEIGHT_OPTIONS}
        onchange={(v) => set({ weight: v })}
    />
    <ChoiceField
        id={fid('font')}
        label="Font"
        value={block.props.font}
        options={FONT_OPTIONS}
        onchange={(v) => set({ font: v })}
    />
    <ChoiceField
        id={fid('align')}
        label="Text alignment"
        value={block.props.align}
        options={TEXT_ALIGN_OPTIONS}
        onchange={(v) => set({ align: v })}
    />
</Group>
