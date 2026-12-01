<script lang="ts">
    import { ChartLine, Info } from '@lucide/svelte';
    import { cardClass } from '@/components/admin/ui';
    import { CARD_METRICS, formatDay, formatPeriod, METRICS, returningShare } from './analytics-format';
    import { bucketSeries, granularityFor } from './analytics-series';
    import DeviceBar from './DeviceBar.svelte';
    import MetricCard from './MetricCard.svelte';
    import RangePicker from './RangePicker.svelte';
    import ReferrerList from './ReferrerList.svelte';
    import TopPages from './TopPages.svelte';
    import TrendChart from './TrendChart.svelte';
    import type { AnalyticsProps } from './types';
    import VisitorDonut from './VisitorDonut.svelte';

    let { range, ranges, scopeLabel, report }: AnalyticsProps = $props();

    const granularity = $derived(granularityFor(range));
    const buckets = $derived(bucketSeries(report.daily, granularity));
    const empty = $derived(report.totals.pageViews === 0);
    const period = $derived(formatPeriod(report.from, report.to));
</script>

<div class="space-y-6" data-analytics>
    <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
        <p class="text-sm text-muted-foreground" data-analytics-period>
            <span class="font-semibold text-foreground">{scopeLabel}</span>
            <span aria-hidden="true"> · </span><span class="sr-only">, </span>{period}
        </p>
        <RangePicker {range} {ranges} />
    </div>

    {#if empty}
        <section
            class="{cardClass} flex flex-col items-center px-6 py-14 text-center motion-safe:animate-in motion-safe:fade-in-0 motion-safe:animation-duration-300"
            data-analytics-empty
        >
            <div class="rounded-full bg-gold-500/10 p-3 text-gold-600 dark:text-gold-400">
                <ChartLine class="h-6 w-6" aria-hidden="true" />
            </div>
            <h2 class="mt-4 text-lg font-bold text-foreground">No visits in this period yet</h2>
            <p class="mt-2 max-w-md text-sm leading-relaxed text-muted-foreground">
                Visits appear here once visitors browse the public site. Signed-in staff are not counted, so your own
                visits while signed in do not show.
            </p>
        </section>
    {:else}
        {#if report.approximateBefore}
            <p
                class="flex items-start gap-2 rounded-lg border border-border bg-surface-alt px-3 py-2 text-xs text-muted-foreground"
                data-analytics-approximate
            >
                <Info class="mt-0.5 h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                <span>
                    Unique and returning visitors before {formatDay(report.approximateBefore)} are daily totals added together,
                    so a visitor who came on several days counts once per day.
                </span>
            </p>
        {/if}

        <section aria-label="Key metrics">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
                {#each CARD_METRICS as key (key)}
                    <MetricCard
                        metric={METRICS[key]}
                        value={report.totals[key]}
                        previous={report.previous[key]}
                        series={buckets.map((bucket) => bucket[key])}
                        share={key === 'returningVisitors' ? returningShare(report.totals) : undefined}
                    />
                {/each}
            </div>
        </section>

        <TrendChart {buckets} {granularity} />

        <div class="grid gap-6 lg:grid-cols-3">
            <div class="lg:col-span-2">
                <TopPages pages={report.topPages} />
            </div>
            <VisitorDonut newVisitors={report.totals.newVisitors} returningVisitors={report.totals.returningVisitors} />
        </div>

        <div class="grid gap-6 lg:grid-cols-2">
            <ReferrerList referrers={report.referrers} totalSessions={report.totals.sessions} />
            <DeviceBar screens={report.screens} />
        </div>
    {/if}
</div>
