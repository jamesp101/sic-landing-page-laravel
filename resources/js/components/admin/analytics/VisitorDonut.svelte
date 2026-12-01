<script lang="ts">
    import { cardClass } from '@/components/admin/ui';
    import { formatCount, formatPercent } from './analytics-format';
    import { donutArcs, shares } from './chart-geometry';

    let { newVisitors, returningVisitors }: { newVisitors: number; returningVisitors: number } = $props();

    const uid = $props.id();
    const SIZE = 160;
    const C = SIZE / 2;

    const items = $derived([
        { label: 'New visitors', value: newVisitors, fill: 'fill-chart-1', dot: 'bg-chart-1' },
        { label: 'Returning visitors', value: returningVisitors, fill: 'fill-chart-2', dot: 'bg-chart-2' },
    ]);
    const parts = $derived(shares(items.map((item) => item.value)));
    const arcs = $derived(
        donutArcs(
            items.map((item) => item.value),
            C,
            C,
            C - 2,
            C - 26,
        ),
    );
    const total = $derived(newVisitors + returningVisitors);
    const summary = $derived(
        total > 0
            ? `New visitors ${formatPercent(parts[0])}, returning visitors ${formatPercent(parts[1])} of ${formatCount(total)} visitors.`
            : 'No visitors in this period.',
    );
</script>

<section class="{cardClass} p-4 sm:p-6" aria-labelledby="{uid}-title">
    <h2 id="{uid}-title" class="text-lg font-bold tracking-tight text-foreground">New vs returning visitors</h2>
    <div class="mt-4 flex flex-col items-center gap-6 sm:flex-row lg:flex-col xl:flex-row">
        <div class="relative h-40 w-40 shrink-0">
            <svg viewBox="0 0 {SIZE} {SIZE}" class="h-full w-full" role="img" aria-label={summary}>
                <circle cx={C} cy={C} r={C - 14} fill="none" class="stroke-surface-alt" stroke-width="24" />
                <g
                    class="motion-safe:animate-in motion-safe:fade-in-0 motion-safe:zoom-in-95 motion-safe:animation-duration-500"
                >
                    {#each arcs as arc (arc.index)}
                        <path d={arc.d} class="{items[arc.index].fill} stroke-surface" stroke-width="2" />
                    {/each}
                </g>
            </svg>
            <div
                class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center"
                aria-hidden="true"
            >
                <span class="text-2xl font-extrabold text-foreground tabular-nums">{formatCount(total)}</span>
                <span class="text-xs text-muted-foreground">visitors</span>
            </div>
        </div>
        <ul class="w-full space-y-3 text-sm">
            {#each items as item, index (item.label)}
                <li class="flex items-center justify-between gap-3">
                    <span class="flex items-center gap-2 text-foreground">
                        <span class="inline-block h-3 w-3 rounded-sm {item.dot}" aria-hidden="true"></span>
                        {item.label}
                    </span>
                    <span class="text-right tabular-nums">
                        <span class="font-semibold text-foreground">{formatCount(item.value)}</span>
                        <span class="ml-1 text-muted-foreground">{formatPercent(parts[index])}</span>
                    </span>
                </li>
            {/each}
        </ul>
    </div>
</section>
