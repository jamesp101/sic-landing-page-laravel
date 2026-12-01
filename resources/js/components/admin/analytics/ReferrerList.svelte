<script lang="ts">
    import { cardClass } from '@/components/admin/ui';
    import { formatCount, formatPercent } from './analytics-format';

    let {
        referrers,
        totalSessions,
    }: { referrers: { host: string | null; sessions: number }[]; totalSessions: number } = $props();

    const uid = $props.id();
    const max = $derived(Math.max(1, ...referrers.map((row) => row.sessions)));
</script>

<section class="{cardClass} p-4 sm:p-6" aria-labelledby="{uid}-title">
    <h2 id="{uid}-title" class="text-lg font-bold tracking-tight text-foreground">Referrers</h2>
    <p class="mt-1 text-xs text-muted-foreground">Sessions by where the visitor came from.</p>
    {#if referrers.length === 0}
        <p class="mt-4 text-sm text-muted-foreground">No sessions in this period.</p>
    {:else}
        <ul class="mt-4 space-y-3" data-referrers>
            {#each referrers as row (row.host ?? '')}
                <li>
                    <div class="flex items-baseline justify-between gap-3 text-sm">
                        <span class="truncate {row.host ? 'text-foreground' : 'text-muted-foreground italic'}">
                            {row.host ?? 'Direct / none'}
                        </span>
                        <span class="shrink-0 tabular-nums">
                            <span class="font-semibold text-foreground">{formatCount(row.sessions)}</span>
                            {#if totalSessions > 0}
                                <span class="ml-1 text-xs text-muted-foreground">
                                    {formatPercent(row.sessions / totalSessions)}
                                </span>
                            {/if}
                        </span>
                    </div>
                    <div class="mt-1 h-2 overflow-hidden rounded-full bg-surface-alt" aria-hidden="true">
                        <div
                            class="h-full rounded-full bg-chart-3 motion-safe:transition-[width] motion-safe:duration-500"
                            style:width="{(row.sessions / max) * 100}%"
                        ></div>
                    </div>
                </li>
            {/each}
        </ul>
    {/if}
</section>
