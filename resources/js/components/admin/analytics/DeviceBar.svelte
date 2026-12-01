<script lang="ts">
    import { cardClass } from '@/components/admin/ui';
    import { formatCount, formatPercent } from './analytics-format';
    import { shares } from './chart-geometry';
    import type { Screen } from './types';

    let { screens }: { screens: { screen: Screen; sessions: number }[] } = $props();

    const uid = $props.id();
    const ORDER: { screen: Screen; label: string; color: string }[] = [
        { screen: 'desktop', label: 'Desktop', color: 'bg-chart-1' },
        { screen: 'tablet', label: 'Tablet', color: 'bg-chart-2' },
        { screen: 'mobile', label: 'Mobile', color: 'bg-chart-4' },
    ];

    const rows = $derived(
        ORDER.map((item) => ({ ...item, sessions: screens.find((s) => s.screen === item.screen)?.sessions ?? 0 })),
    );
    const parts = $derived(shares(rows.map((row) => row.sessions)));
    const total = $derived(rows.reduce((sum, row) => sum + row.sessions, 0));
    const summary = $derived(
        total > 0
            ? rows.map((row, i) => `${row.label} ${formatPercent(parts[i])}`).join(', ')
            : 'No sessions in this period.',
    );
</script>

<section class="{cardClass} p-4 sm:p-6" aria-labelledby="{uid}-title">
    <h2 id="{uid}-title" class="text-lg font-bold tracking-tight text-foreground">Devices</h2>
    <p class="mt-1 text-xs text-muted-foreground">Sessions by screen size.</p>
    <div
        class="mt-4 flex h-4 w-full overflow-hidden rounded-full bg-surface-alt"
        role="img"
        aria-label={summary}
        data-devices
    >
        {#each rows as row, index (row.screen)}
            {#if parts[index] > 0}
                <div
                    class="h-full {row.color} motion-safe:transition-[width] motion-safe:duration-500 [&+&]:border-l-2 [&+&]:border-surface"
                    style:width="{parts[index] * 100}%"
                ></div>
            {/if}
        {/each}
    </div>
    <ul class="mt-4 space-y-2 text-sm">
        {#each rows as row, index (row.screen)}
            <li class="flex items-center justify-between gap-3">
                <span class="flex items-center gap-2 text-foreground">
                    <span class="inline-block h-3 w-3 rounded-sm {row.color}" aria-hidden="true"></span>
                    {row.label}
                </span>
                <span class="tabular-nums">
                    <span class="font-semibold text-foreground">{formatCount(row.sessions)}</span>
                    <span class="ml-1 text-muted-foreground">{formatPercent(parts[index])}</span>
                </span>
            </li>
        {/each}
    </ul>
</section>
