<script lang="ts">
    import { sparklinePath } from './chart-geometry';

    let { values, class: className = 'stroke-chart-1' }: { values: (number | null)[]; class?: string } = $props();

    const WIDTH = 120;
    const HEIGHT = 32;
    const d = $derived(sparklinePath(values, WIDTH, HEIGHT));
</script>

<!-- Decorative: the card's value and change carry the information. -->
<svg
    viewBox="0 0 {WIDTH} {HEIGHT}"
    preserveAspectRatio="none"
    class="h-8 w-full overflow-visible"
    aria-hidden="true"
    focusable="false"
>
    {#if d}
        <path
            {d}
            fill="none"
            class="{className} motion-safe:animate-in motion-safe:fade-in-0 motion-safe:animation-duration-500"
            stroke-width="1.75"
            stroke-linecap="round"
            stroke-linejoin="round"
            vector-effect="non-scaling-stroke"
        />
    {/if}
</svg>
