<script lang="ts">
    import { Table2 } from '@lucide/svelte';
    import { fade } from 'svelte/transition';
    import { cardClass, thClass } from '@/components/admin/ui';
    import { motion } from '@/components/admin/shared/motion';
    import {
        formatMetric,
        formatPercent,
        formatDuration,
        METRICS,
        TREND_METRICS,
        type MetricKey,
    } from './analytics-format';
    import type { Bucket, Granularity } from './analytics-series';
    import { areaPath, indexTicks, linearScale, linePath, nearestIndex, pointX, valueTicks } from './chart-geometry';

    let { buckets, granularity }: { buckets: Bucket[]; granularity: Granularity } = $props();

    type TrendKey = Exclude<MetricKey, 'returningVisitors'>;

    let metricKey = $state<TrendKey>('pageViews');
    let showTable = $state(false);
    let active = $state<number | null>(null);
    let width = $state(0);

    const HEIGHT = 260;
    const M = { top: 12, right: 16, bottom: 28, left: 56 };
    const uid = $props.id();

    const metric = $derived(METRICS[metricKey]);
    const w = $derived(width > 0 ? width : 640);
    const left = M.left;
    const right = $derived(Math.max(M.left + 1, w - M.right));
    const bottom = HEIGHT - M.bottom;

    const values = $derived(buckets.map((bucket) => bucket[metricKey]));
    const max = $derived(Math.max(0, ...values.filter((v): v is number => v != null)));
    const ticks = $derived(valueTicks(max, metric.kind));
    const y = $derived(linearScale([0, ticks[ticks.length - 1]], [bottom, M.top]));
    const points = $derived(
        values.map((v, i) => ({ x: pointX(i, values.length, left, right), y: v == null ? null : y(v) })),
    );
    const line = $derived(linePath(points));
    const area = $derived(areaPath(points, bottom));
    const xTicks = $derived(indexTicks(buckets.length, Math.max(2, Math.floor((right - left) / 90))));

    const unit = $derived(granularity === 'day' ? 'day' : granularity);
    const summary = $derived.by(() => {
        if (buckets.length === 0) return `${metric.short}: no data.`;
        const present = values.map((v, i) => ({ v, i })).filter((p): p is { v: number; i: number } => p.v != null);
        if (present.length === 0) return `${metric.short} per ${unit}: no values in this period.`;
        const peak = present.reduce((best, p) => (p.v > best.v ? p : best));
        const first = buckets[0].title;
        const last = buckets[buckets.length - 1].title;
        return `${metric.short} per ${unit} from ${first} to ${last}. Highest: ${formatMetric(metric.kind, peak.v)} (${buckets[peak.i].title}).`;
    });

    function anchor(index: number): 'start' | 'middle' | 'end' {
        if (index === 0 && buckets.length > 1) return 'start';
        if (index === buckets.length - 1 && buckets.length > 1) return 'end';
        return 'middle';
    }

    function axisLabel(value: number): string {
        if (metric.kind === 'percent') return formatPercent(value, 0);
        if (metric.kind === 'duration') return formatDuration(value);
        return formatMetric('count', value);
    }

    const valueText = $derived(
        active == null || !buckets[active]
            ? `Use the arrow keys to read ${metric.short.toLowerCase()} per ${unit}.`
            : `${buckets[active].title}: ${formatMetric(metric.kind, values[active])} ${metric.short.toLowerCase()}`,
    );

    function onPointer(event: PointerEvent) {
        const box = (event.currentTarget as HTMLElement).getBoundingClientRect();
        const x = ((event.clientX - box.left) / box.width) * w;
        active = nearestIndex(x, buckets.length, left, right);
    }

    function onKeydown(event: KeyboardEvent) {
        const last = buckets.length - 1;
        if (last < 0) return;
        const current = active ?? -1;
        const step = event.shiftKey || event.key === 'PageUp' || event.key === 'PageDown' ? 7 : 1;
        let next: number | null = null;
        if (event.key === 'ArrowRight' || event.key === 'ArrowUp' || event.key === 'PageUp')
            next = Math.min(last, current < 0 ? 0 : current + step);
        else if (event.key === 'ArrowLeft' || event.key === 'ArrowDown' || event.key === 'PageDown')
            next = Math.max(0, current < 0 ? last : current - step);
        else if (event.key === 'Home') next = 0;
        else if (event.key === 'End') next = last;
        else if (event.key === 'Escape') active = null;
        if (next == null) return;
        event.preventDefault();
        active = next;
    }

    const tabs = TREND_METRICS as TrendKey[];
    let tabEls: HTMLButtonElement[] = $state([]);

    function onTabKeydown(event: KeyboardEvent, index: number) {
        let next: number | null = null;
        if (event.key === 'ArrowRight') next = (index + 1) % tabs.length;
        else if (event.key === 'ArrowLeft') next = (index - 1 + tabs.length) % tabs.length;
        else if (event.key === 'Home') next = 0;
        else if (event.key === 'End') next = tabs.length - 1;
        if (next == null) return;
        event.preventDefault();
        metricKey = tabs[next];
        tabEls[next]?.focus();
    }

    const tooltipLeft = $derived(active == null ? 0 : (points[active]?.x ?? 0) / w);
</script>

<section class="{cardClass} p-4 sm:p-6" aria-labelledby="{uid}-title" data-trend-chart>
    <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
        <h2 id="{uid}-title" class="text-lg font-bold tracking-tight text-foreground">Trend</h2>
        <div class="flex flex-wrap items-center gap-2">
            <div
                class="flex flex-wrap items-center rounded-lg border border-border-strong bg-surface-alt p-1"
                role="tablist"
                aria-label="Trend metric"
            >
                {#each tabs as key, index (key)}
                    <button
                        bind:this={tabEls[index]}
                        type="button"
                        role="tab"
                        id="{uid}-tab-{key}"
                        aria-selected={metricKey === key}
                        aria-controls="{uid}-panel"
                        tabindex={metricKey === key ? 0 : -1}
                        onclick={() => (metricKey = key)}
                        onkeydown={(event) => onTabKeydown(event, index)}
                        class="rounded-md px-3 py-1.5 text-xs font-semibold whitespace-nowrap transition-colors duration-150 ease-out focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none {metricKey ===
                        key
                            ? 'bg-surface text-foreground shadow-brand-sm'
                            : 'text-muted-foreground hover:text-foreground'}"
                    >
                        {METRICS[key].short}
                    </button>
                {/each}
            </div>
            <button
                type="button"
                aria-pressed={showTable}
                onclick={() => (showTable = !showTable)}
                class="inline-flex items-center gap-1.5 rounded-lg border border-border-strong px-3 py-1.5 text-xs font-semibold text-muted-foreground transition-colors hover:bg-accent hover:text-accent-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none aria-pressed:bg-accent aria-pressed:text-accent-foreground"
            >
                <Table2 class="h-3.5 w-3.5" aria-hidden="true" /> Show as table
            </button>
        </div>
    </div>

    <div id="{uid}-panel" role="tabpanel" aria-labelledby="{uid}-tab-{metricKey}" class="mt-4">
        {#if showTable}
            <div class="max-h-96 overflow-auto rounded-lg border border-border" in:fade={{ duration: motion(150) }}>
                <table class="w-full text-left text-sm" data-trend-table>
                    <caption class="sr-only">Visits per {unit}</caption>
                    <thead class="sticky top-0 bg-surface-alt">
                        <tr>
                            <th scope="col" class={thClass}>{granularity === 'day' ? 'Day' : 'Period'}</th>
                            {#each tabs as key (key)}
                                <th scope="col" class="{thClass} text-right">{METRICS[key].short}</th>
                            {/each}
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        {#each buckets as bucket (bucket.start)}
                            <tr class="hover:bg-surface-alt">
                                <th scope="row" class="px-4 py-2 font-medium whitespace-nowrap text-foreground">
                                    {bucket.title}
                                </th>
                                {#each tabs as key (key)}
                                    <td
                                        class="px-4 py-2 text-right whitespace-nowrap tabular-nums {key === metricKey
                                            ? 'font-semibold text-foreground'
                                            : 'text-muted-foreground'}"
                                    >
                                        {formatMetric(METRICS[key].kind, bucket[key])}
                                    </td>
                                {/each}
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
        {:else}
            <div class="relative" bind:clientWidth={width} in:fade={{ duration: motion(150) }}>
                <svg
                    viewBox="0 0 {w} {HEIGHT}"
                    preserveAspectRatio="none"
                    class="block h-[260px] w-full overflow-visible"
                    role="img"
                    aria-label={summary}
                >
                    <g aria-hidden="true">
                        {#each ticks as tick (tick)}
                            <line
                                x1={left}
                                x2={right}
                                y1={y(tick)}
                                y2={y(tick)}
                                class={tick === 0 ? 'stroke-border-strong' : 'stroke-border'}
                                stroke-dasharray={tick === 0 ? undefined : '3 4'}
                            />
                            <text
                                x={left - 8}
                                y={y(tick)}
                                text-anchor="end"
                                dominant-baseline="middle"
                                class="fill-muted-foreground text-[11px] tabular-nums">{axisLabel(tick)}</text
                            >
                        {/each}
                        {#each xTicks as index (index)}
                            <text
                                x={points[index]?.x}
                                y={HEIGHT - 8}
                                text-anchor={anchor(index)}
                                class="fill-muted-foreground text-[11px]">{buckets[index].label}</text
                            >
                        {/each}
                        {#key metricKey}
                            <g class="motion-safe:animate-in motion-safe:fade-in-0 motion-safe:animation-duration-300">
                                <path d={area} class="fill-chart-1/10" />
                                <path
                                    d={line}
                                    fill="none"
                                    class="stroke-chart-1"
                                    stroke-width="2.25"
                                    stroke-linejoin="round"
                                    stroke-linecap="round"
                                />
                                {#if buckets.length <= 31}
                                    {#each points as point, index (index)}
                                        {#if point.y != null}
                                            <circle cx={point.x} cy={point.y} r="2.5" class="fill-chart-1" />
                                        {/if}
                                    {/each}
                                {/if}
                            </g>
                        {/key}
                        {#if active != null && points[active]}
                            <line
                                x1={points[active].x}
                                x2={points[active].x}
                                y1={M.top}
                                y2={bottom}
                                class="stroke-muted-foreground"
                                stroke-dasharray="2 3"
                            />
                            {#if points[active].y != null}
                                <circle
                                    cx={points[active].x}
                                    cy={points[active].y}
                                    r="5"
                                    class="fill-surface stroke-chart-1"
                                    stroke-width="2.5"
                                />
                            {/if}
                        {/if}
                    </g>
                </svg>

                <!-- The pointer and keyboard layer: a slider over the bucket index, announced through aria-valuetext. -->
                <div
                    class="absolute inset-0 cursor-crosshair rounded-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    role="slider"
                    tabindex="0"
                    aria-label="{metric.short} per {unit}"
                    aria-valuemin={buckets.length ? 1 : 0}
                    aria-valuemax={buckets.length}
                    aria-valuenow={active == null ? undefined : active + 1}
                    aria-valuetext={valueText}
                    aria-orientation="horizontal"
                    onpointermove={onPointer}
                    onpointerdown={onPointer}
                    onpointerleave={() => (active = null)}
                    onkeydown={onKeydown}
                    onblur={() => (active = null)}
                ></div>

                {#if active != null && buckets[active]}
                    <div
                        class="pointer-events-none absolute top-2 z-10 min-w-36 rounded-lg border border-border bg-popover px-3 py-2 text-xs text-popover-foreground shadow-brand-md"
                        style:left="{tooltipLeft * 100}%"
                        style:transform="translateX({tooltipLeft > 0.6 ? 'calc(-100% - 12px)' : '12px'})"
                        aria-hidden="true"
                        data-trend-tooltip
                        transition:fade={{ duration: motion(100) }}
                    >
                        <p class="font-semibold text-foreground">{buckets[active].title}</p>
                        <p class="mt-0.5 flex items-center gap-1.5 text-muted-foreground">
                            <span class="inline-block h-2 w-2 rounded-full bg-chart-1"></span>
                            {metric.short}:
                            <span class="font-semibold text-foreground tabular-nums">
                                {formatMetric(metric.kind, values[active])}
                            </span>
                        </p>
                    </div>
                {/if}
            </div>
            {#if granularity !== 'day' && metricKey === 'visitors'}
                <p class="mt-2 text-xs text-muted-foreground">
                    Each point adds up the {granularity}'s daily visitors, so a visitor who came on several days counts
                    once per day.
                </p>
            {/if}
        {/if}
    </div>
</section>
