<script lang="ts">
    import { ArrowDown, ArrowUp, Minus } from '@lucide/svelte';
    import { cardClass } from '@/components/admin/ui';
    import { compareMetric, formatMetric, formatPercent, type MetricDef } from './analytics-format';
    import Sparkline from './Sparkline.svelte';

    let {
        metric,
        value,
        previous,
        series,
        share = undefined,
    }: {
        metric: MetricDef;
        value: number | null;
        previous: number | null;
        /** The chart's points for this metric (daily, weekly or monthly). */
        series: (number | null)[];
        /** Returning visitors only: their share of unique visitors (0..1). */
        share?: number | null;
    } = $props();

    const change = $derived(compareMetric(value, previous, metric.lowerIsBetter));
    const TONE_CLASS = {
        good: 'bg-status-article-bg text-status-article-fg',
        bad: 'bg-status-announcement-bg text-status-announcement-fg',
        neutral: 'bg-surface-alt text-muted-foreground',
    } as const;
    const TONE_WORD = { good: ', an improvement', bad: ', a decline', neutral: '' } as const;
    const toneClass = $derived(TONE_CLASS[change.tone]);
    const changeLabel = $derived(
        change.ratio == null
            ? 'No comparison with the previous period'
            : `${change.text} versus the previous period${TONE_WORD[change.tone]}`,
    );
</script>

<article class="{cardClass} flex flex-col p-4 sm:p-5" data-metric={metric.key}>
    <h3 class="font-sans text-xs font-semibold tracking-wider text-muted-foreground uppercase">{metric.label}</h3>
    <p class="mt-3 text-3xl font-extrabold text-foreground tabular-nums">{formatMetric(metric.kind, value)}</p>
    <div class="mt-2 flex flex-wrap items-center gap-2 text-xs">
        <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 font-semibold tabular-nums {toneClass}">
            {#if change.direction === 'up'}
                <ArrowUp class="h-3 w-3" aria-hidden="true" />
            {:else if change.direction === 'down'}
                <ArrowDown class="h-3 w-3" aria-hidden="true" />
            {:else if change.ratio != null}
                <Minus class="h-3 w-3" aria-hidden="true" />
            {/if}
            <span aria-hidden="true">{change.text}</span>
            <span class="sr-only">{changeLabel}</span>
        </span>
        <span class="text-muted-foreground" aria-hidden="true">vs previous period</span>
    </div>
    {#if share !== undefined}
        <p class="mt-1 text-xs text-muted-foreground">
            <span class="font-semibold text-foreground tabular-nums">{formatPercent(share)}</span> of unique visitors
        </p>
    {/if}
    <div class="mt-auto pt-3">
        <Sparkline values={series} />
    </div>
</article>
