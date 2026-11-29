<script lang="ts">
    import type { EditorSection } from '@/lib/page-editor-session';
    import {
        DOWNLOADS_LIMIT,
        POSTS_LIMIT,
        type BannerSettings,
        type HeadingSettings,
        type ListSettings,
    } from '@/lib/page-sections';
    import { ExternalLink } from '@lucide/svelte';
    import Field from '../shared/Field.svelte';
    import { inputClass, secondaryButtonClass } from '../shared/form-utils';

    let {
        section,
        departmentId,
        onpatch,
    }: {
        section: EditorSection;
        /** The Page's Department; null = Main site. */
        departmentId: number | null;
        /** Edits the settings; edits with the same `coalesceKey` merge into one undo step. */
        onpatch: (patch: Record<string, unknown>, coalesceKey?: string) => void;
    } = $props();

    const banner = $derived(section.settings as BannerSettings);
    const headed = $derived(section.settings as HeadingSettings);
    const list = $derived(section.settings as ListSettings);
    /** The types whose heading is a setting. */
    const hasHeading = $derived(
        section.type === 'posts' ||
            section.type === 'downloads' ||
            section.type === 'org-chart' ||
            section.type === 'departments',
    );
    const hasLimit = $derived(section.type === 'posts' || section.type === 'downloads');
    const limits = $derived(section.type === 'downloads' ? DOWNLOADS_LIMIT : POSTS_LIMIT);

    /** Where the rows a data section lists are edited. */
    const source = $derived.by((): { href: string; label: string } | null => {
        switch (section.type) {
            case 'posts':
                return { href: '/admin/posts', label: 'Manage posts' };
            case 'downloads':
                return { href: '/admin/downloads', label: 'Manage downloads' };
            case 'departments':
                return { href: '/admin/departments', label: 'Manage departments' };
            case 'org-chart':
                return departmentId === null
                    ? null
                    : { href: `/admin/departments/${departmentId}/members`, label: 'Edit the org chart' };
            default:
                return null;
        }
    });

    const text = (value: string | null) => value ?? '';
</script>

<div class="space-y-4">
    {#if section.type === 'banner'}
        {#if departmentId !== null}
            <label class="flex cursor-pointer items-start gap-2 text-sm font-semibold text-foreground">
                <input
                    type="checkbox"
                    checked={banner.departmentIntro}
                    onchange={(event) => onpatch({ departmentIntro: event.currentTarget.checked })}
                    class="mt-0.5 h-4 w-4 rounded border-border-strong accent-brand-800"
                />
                <span>
                    Show the department’s name and description
                    <span class="block text-xs font-normal text-muted-foreground">
                        The banner then follows the Department’s own details.
                    </span>
                </span>
            </label>
        {/if}
        {#if departmentId === null || !banner.departmentIntro}
            <Field label="Small label above the title" id="banner-eyebrow" error={section.errors['settings.eyebrow']}>
                {#snippet children(props)}
                    <input
                        {...props}
                        type="text"
                        maxlength="80"
                        value={text(banner.eyebrow)}
                        oninput={(event) => onpatch({ eyebrow: event.currentTarget.value }, 'eyebrow')}
                        class={inputClass}
                    />
                {/snippet}
            </Field>
            <Field
                label="Title"
                id="banner-title"
                error={section.errors['settings.title']}
                hint="The page title is used when empty."
            >
                {#snippet children(props)}
                    <input
                        {...props}
                        type="text"
                        maxlength="160"
                        value={text(banner.title)}
                        oninput={(event) => onpatch({ title: event.currentTarget.value }, 'title')}
                        class={inputClass}
                    />
                {/snippet}
            </Field>
            <Field label="Introduction" id="banner-lead" error={section.errors['settings.lead']}>
                {#snippet children(props)}
                    <textarea
                        {...props}
                        rows="3"
                        maxlength="400"
                        value={text(banner.lead)}
                        oninput={(event) => onpatch({ lead: event.currentTarget.value }, 'lead')}
                        class={inputClass}
                    ></textarea>
                {/snippet}
            </Field>
        {/if}
    {:else if section.type === 'carousel'}
        <p class="text-sm text-muted-foreground">
            {departmentId === null
                ? 'Shows the slides marked “show on the main page”.'
                : 'Shows this department’s slides.'}
        </p>
    {:else if hasHeading}
        <Field
            label="Heading"
            id="section-heading"
            error={section.errors['settings.heading']}
            hint="The usual heading is used when empty."
        >
            {#snippet children(props)}
                <input
                    {...props}
                    type="text"
                    maxlength="120"
                    value={text(headed.heading)}
                    oninput={(event) => onpatch({ heading: event.currentTarget.value }, 'heading')}
                    class={inputClass}
                />
            {/snippet}
        </Field>
        {#if hasLimit}
            <Field
                label="How many to show"
                id="list-limit"
                error={section.errors['settings.limit']}
                hint="From {limits.min} to {limits.max}."
            >
                {#snippet children(props)}
                    <input
                        {...props}
                        type="number"
                        min={limits.min}
                        max={limits.max}
                        step="1"
                        value={list.limit}
                        oninput={(event) => onpatch({ limit: event.currentTarget.valueAsNumber }, 'limit')}
                        class={inputClass}
                    />
                {/snippet}
            </Field>
        {:else if section.type === 'org-chart'}
            <p class="text-sm text-muted-foreground">
                Shows the department’s people. It is left out while there are none.
            </p>
        {:else}
            <p class="text-sm text-muted-foreground">Shows every department as a card.</p>
        {/if}
    {/if}

    {#if source}
        <a href={source.href} class={secondaryButtonClass}>
            <ExternalLink class="h-4 w-4" aria-hidden="true" />
            {source.label}
        </a>
        <p class="text-xs text-muted-foreground">Save the page first: leaving this screen loses unsaved changes.</p>
    {/if}
</div>
