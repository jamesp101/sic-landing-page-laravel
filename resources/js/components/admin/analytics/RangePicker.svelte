<script lang="ts">
    import { navigate } from '@/lib/navigation';
    import { rangeHref } from './analytics-format';
    import type { RangeValue } from './types';

    let {
        range,
        ranges,
    }: {
        range: RangeValue;
        ranges: { value: RangeValue; label: string }[];
    } = $props();

    let pending = $state<RangeValue | null>(null);
    const active = $derived(pending ?? range);

    function choose(value: RangeValue) {
        if (value === active) return;
        pending = value;
        void navigate(rangeHref(window.location.href, value));
    }
</script>

<div
    class="flex w-full flex-wrap items-center rounded-lg border border-border-strong bg-surface-alt p-1 sm:w-auto"
    role="group"
    aria-label="Date range"
    aria-busy={pending !== null}
>
    {#each ranges as option (option.value)}
        <button
            type="button"
            onclick={() => choose(option.value)}
            aria-pressed={active === option.value}
            class="flex-1 rounded-md px-3 py-1.5 text-xs font-semibold whitespace-nowrap transition-colors duration-150 ease-out focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:flex-none {active ===
            option.value
                ? 'bg-surface text-foreground shadow-brand-sm'
                : 'text-muted-foreground hover:text-foreground'}"
        >
            {option.label}
        </button>
    {/each}
</div>
