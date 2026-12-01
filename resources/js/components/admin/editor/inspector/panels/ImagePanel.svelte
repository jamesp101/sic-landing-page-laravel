<script lang="ts">
    import CheckField from '../CheckField.svelte';
    import ColorField from '../ColorField.svelte';
    import ContrastNote from '../ContrastNote.svelte';
    import Group from '../Group.svelte';
    import ImageEditor from '../ImageEditor.svelte';
    import TextField from '../TextField.svelte';
    import ChoiceField from '../ChoiceField.svelte';
    import { ALIGN_OPTIONS } from '../options';
    import { FOCUS_STEP, focusFromPointer, IMAGE_WIDTH, nudgeFocus } from '../image-layout';
    import { IMAGE_ASPECTS } from '@/lib/blocks/block-types/image';
    import { LIMITS } from '@/lib/blocks/types';
    import { inputClass, secondaryButtonClass } from '../../../shared/form-utils';
    import type { PanelProps } from '../panel';

    let { block, set, fid, errors }: PanelProps<'image'> = $props();

    const ASPECT_LABELS: Record<string, string> = {
        auto: 'Original shape',
        '1:1': 'Square (1:1)',
        '4:3': 'Landscape (4:3)',
        '3:2': 'Landscape (3:2)',
        '16:9': 'Wide (16:9)',
        '21:9': 'Panorama (21:9)',
        '3:4': 'Portrait (3:4)',
        '2:3': 'Portrait (2:3)',
    };
    const FIT_OPTIONS = [
        { value: 'cover', label: 'Fill the frame, cropping (cover)', short: 'Cover' },
        { value: 'contain', label: 'Show the whole image (contain)', short: 'Contain' },
        { value: 'fill', label: 'Stretch to the frame (fill)', short: 'Stretch' },
    ];
    // An Image is aligned left, centre or right (no "inherit").
    const IMAGE_ALIGN_OPTIONS = ALIGN_OPTIONS.filter((option) => option.value !== 'inherit');

    const cropped = $derived(block.props.aspect !== 'auto');
    const pannable = $derived(cropped && block.props.fit === 'cover' && block.props.src !== '');

    // Focus point: click or drag in the preview; arrow keys move it.
    let dragging = false;
    function focusAt(event: PointerEvent) {
        const focus = focusFromPointer(
            event.clientX,
            event.clientY,
            (event.currentTarget as HTMLElement).getBoundingClientRect(),
        );
        if (focus) set(focus);
    }
</script>

<Group title="Image">
    <ImageEditor
        idBase={fid('image')}
        ownerKey={block.id}
        src={block.props.src}
        onupload={(image) => set({ src: image.url, width: image.width, height: image.height })}
        ontype={(url) => set({ src: url, width: null, height: null })}
    />
</Group>
<Group title="Size and crop">
    <div class="space-y-1.5">
        <div class="flex items-center justify-between gap-2">
            <label for={fid('displayWidth')} class="text-sm font-semibold text-foreground">Width</label>
            <span class="text-xs text-muted-foreground tabular-nums" aria-hidden="true">
                {block.props.displayWidth === null ? 'Full width' : `${block.props.displayWidth}%`}
            </span>
        </div>
        <input
            id={fid('displayWidth')}
            type="range"
            min={IMAGE_WIDTH.min}
            max={IMAGE_WIDTH.max}
            step="1"
            value={block.props.displayWidth ?? IMAGE_WIDTH.max}
            aria-valuetext={block.props.displayWidth === null ? 'Full width' : `${block.props.displayWidth} percent`}
            oninput={(event) => set({ displayWidth: Number(event.currentTarget.value) })}
            class="w-full accent-brand-700"
        />
        <p class="text-xs text-muted-foreground">Or drag the handle on the right edge of the image on the canvas.</p>
        {#if block.props.displayWidth !== null}
            <button
                type="button"
                class="{secondaryButtonClass} !px-3 !py-1 text-xs"
                onclick={() => set({ displayWidth: null })}
            >
                Full width
            </button>
        {/if}
    </div>
    {#if block.props.displayWidth !== null}
        <ChoiceField
            id={fid('align')}
            label="Alignment"
            value={block.props.align}
            options={IMAGE_ALIGN_OPTIONS}
            onchange={(v) => set({ align: v as 'left' | 'center' | 'right' })}
        />
    {/if}
    <div class="space-y-1.5">
        <label for={fid('aspect')} class="text-sm font-semibold text-foreground">Shape</label>
        <select
            id={fid('aspect')}
            value={block.props.aspect}
            onchange={(event) => set({ aspect: event.currentTarget.value as keyof typeof IMAGE_ASPECTS })}
            class={inputClass}
        >
            {#each Object.keys(IMAGE_ASPECTS) as aspect (aspect)}
                <option value={aspect}>{ASPECT_LABELS[aspect] ?? aspect}</option>
            {/each}
        </select>
    </div>
    {#if cropped}
        <ChoiceField
            id={fid('fit')}
            label="Image fit"
            value={block.props.fit}
            options={FIT_OPTIONS}
            onchange={(v) => set({ fit: v as 'cover' | 'contain' | 'fill' })}
        />
    {/if}
    {#if pannable}
        <div class="space-y-1.5">
            <p id={fid('focus-label')} class="text-sm font-semibold text-foreground">Focus point</p>
            <!-- Click or drag to choose which part of the image the crop keeps; arrow keys move it. -->
            <div
                role="slider"
                tabindex="0"
                aria-labelledby={fid('focus-label')}
                aria-valuemin="0"
                aria-valuemax="100"
                aria-valuenow={block.props.focusX}
                aria-valuetext={`${block.props.focusX}% across, ${block.props.focusY}% down`}
                class="relative cursor-crosshair touch-none overflow-hidden rounded-lg border border-border-strong focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                onpointerdown={(event) => {
                    dragging = true;
                    event.currentTarget.setPointerCapture(event.pointerId);
                    focusAt(event);
                }}
                onpointermove={(event) => dragging && focusAt(event)}
                onpointerup={() => (dragging = false)}
                onkeydown={(event) => {
                    const next = nudgeFocus(block.props, event.key);
                    if (!next) return;
                    event.preventDefault();
                    set(next);
                }}
            >
                <img src={block.props.src} alt="" class="block w-full select-none" draggable="false" />
                <span
                    class="pointer-events-none absolute size-4 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-surface bg-gold-500 shadow-brand-md"
                    style:left="{block.props.focusX}%"
                    style:top="{block.props.focusY}%"
                    aria-hidden="true"
                ></span>
            </div>
            <p class="text-xs text-muted-foreground">
                Arrow keys move it by {FOCUS_STEP}%. On the canvas, Alt+drag the image to pan it.
            </p>
            {#if block.props.focusX !== 50 || block.props.focusY !== 50}
                <button
                    type="button"
                    class="{secondaryButtonClass} !px-3 !py-1 text-xs"
                    onclick={() => set({ focusX: 50, focusY: 50 })}
                >
                    Centre the focus
                </button>
            {/if}
        </div>
    {/if}
</Group>
<Group title="Accessibility">
    <CheckField
        id={fid('decorative')}
        label="Decorative image (no alt text)"
        checked={block.props.decorative}
        onchange={(v) => set({ decorative: v })}
    />
    <TextField
        id={fid('alt')}
        label="Alt text"
        value={block.props.alt}
        maxlength={LIMITS.label}
        required={!block.props.decorative}
        disabled={block.props.decorative}
        error={errors.alt}
        oninput={(v) => set({ alt: v })}
    />
</Group>
<Group title="Caption">
    <TextField
        id={fid('caption')}
        label="Caption"
        value={block.props.caption}
        maxlength={LIMITS.label}
        oninput={(v) => set({ caption: v })}
    />
</Group>
<Group title="Appearance">
    <ColorField
        id={fid('background')}
        label="Frame background"
        value={block.props.background}
        defaultLabel="No frame"
        error={errors.background}
        onchange={(v) => set({ background: v })}
    />
    <ColorField
        id={fid('color')}
        label="Caption colour"
        value={block.props.color}
        error={errors.color}
        onchange={(v) => set({ color: v })}
    />
    {#if block.props.caption.trim()}
        <ContrastNote
            text={block.props.color}
            background={block.props.background}
            textFallback="text-muted-foreground"
            backgroundFallback="bg-background"
        />
    {/if}
</Group>
<Group title="Link">
    <TextField
        id={fid('link')}
        label="Link (optional)"
        value={block.props.link ?? ''}
        maxlength={LIMITS.url}
        hint="Makes the image clickable. Accepted: https://…, /path, mailto: or tel:. External links open in a new tab."
        error={errors.link}
        oninput={(v) => set({ link: v })}
    />
</Group>
