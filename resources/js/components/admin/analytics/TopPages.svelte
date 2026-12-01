<script lang="ts">
    import { ExternalLink } from '@lucide/svelte';
    import { cardClass, thClass } from '@/components/admin/ui';
    import { formatCount } from './analytics-format';

    let { pages }: { pages: { path: string; pageViews: number; visitors: number }[] } = $props();

    const uid = $props.id();
    const max = $derived(Math.max(1, ...pages.map((page) => page.pageViews)));
</script>

<section class="{cardClass} overflow-hidden" aria-labelledby="{uid}-title">
    <h2 id="{uid}-title" class="px-4 pt-4 text-lg font-bold tracking-tight text-foreground sm:px-6 sm:pt-6">
        Top pages
    </h2>
    {#if pages.length === 0}
        <p class="px-4 py-6 text-sm text-muted-foreground sm:px-6">No page views in this period.</p>
    {:else}
        <div class="mt-3 overflow-x-auto">
            <table class="w-full text-left text-sm" data-top-pages>
                <thead class="border-y border-border bg-surface-alt">
                    <tr>
                        <th scope="col" class="{thClass} w-full">Page</th>
                        <th scope="col" class="{thClass} text-right">Page views</th>
                        <th scope="col" class="{thClass} text-right">Visitors</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    {#each pages as page (page.path)}
                        <tr class="hover:bg-surface-alt">
                            <td class="max-w-0 px-4 py-2.5">
                                <div class="relative">
                                    <span
                                        class="absolute inset-y-0 left-0 rounded bg-chart-1/10 motion-safe:transition-[width] motion-safe:duration-500"
                                        style:width="{(page.pageViews / max) * 100}%"
                                        aria-hidden="true"
                                    ></span>
                                    <a
                                        href={page.path}
                                        target="_blank"
                                        rel="noopener"
                                        class="relative flex items-center gap-1.5 truncate px-2 py-0.5 font-medium text-link hover:underline"
                                        title={page.path}
                                    >
                                        <span class="truncate">{page.path}</span>
                                        <ExternalLink class="h-3 w-3 shrink-0 opacity-60" aria-hidden="true" />
                                        <span class="sr-only">(opens in a new tab)</span>
                                    </a>
                                </div>
                            </td>
                            <td class="px-4 py-2.5 text-right font-semibold text-foreground tabular-nums">
                                {formatCount(page.pageViews)}
                            </td>
                            <td class="px-4 py-2.5 text-right text-muted-foreground tabular-nums">
                                {formatCount(page.visitors)}
                            </td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
    {/if}
</section>
