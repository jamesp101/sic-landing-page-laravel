<script lang="ts">
    import { ArrowDown, ArrowUp, GripVertical, Plus, Trash2 } from '@lucide/svelte';
    import { untrack } from 'svelte';
    import { flip } from 'svelte/animate';
    import { dndzone, type DndEvent } from 'svelte-dnd-action';
    import { toast } from 'svelte-sonner';
    import { actions } from '@/lib/actions';
    import type { LinkSuggestion } from '@/lib/nav-tree';
    import { e164, footerErrors } from '@/lib/site-details';
    import UnsavedChangesGuard from '../shared/UnsavedChangesGuard.svelte';
    import { unsavedChanges } from '../shared/unsaved-changes.svelte';
    import { actionForm } from '../shared/action-form.svelte';
    import Field from '../shared/Field.svelte';
    import NavLinkPicker from '../navlinks/NavLinkPicker.svelte';
    import { dangerIconButtonClass, inputClass, primaryButtonClass, secondaryButtonClass } from '../shared/form-utils';
    import { cardClass } from '../ui';

    export interface FooterValues {
        tagline: string;
        streetAddress: string;
        addressLocality: string;
        addressRegion: string;
        postalCode: string;
        email: string;
        telephone: string;
        socials: { label: string; url: string }[];
        quickLinks: { label: string; url: string; pageId: number | null; pageStatus: string | null }[];
        showDepartments: boolean;
        copyright: string;
    }

    let { values, suggestions }: { values: FooterValues; suggestions: LinkSuggestion[] } = $props();

    const MAX_SOCIALS = 8;
    const MAX_QUICK_LINKS = 12;
    const flipDurationMs = 150;

    interface SocialRow {
        id: number;
        label: string;
        url: string;
    }
    interface QuickLinkRow {
        id: number;
        label: string;
        url: string;
        pageId: number | null;
        pageStatus: string | null;
    }

    let nextId = 1;
    const initial = untrack(() => values);
    let tagline = $state(initial.tagline);
    let streetAddress = $state(initial.streetAddress);
    let addressLocality = $state(initial.addressLocality);
    let addressRegion = $state(initial.addressRegion);
    let postalCode = $state(initial.postalCode);
    let email = $state(initial.email);
    let telephone = $state(initial.telephone);
    let socials = $state<SocialRow[]>(initial.socials.map((s) => ({ id: nextId++, ...s })));
    let quickLinks = $state<QuickLinkRow[]>(initial.quickLinks.map((l) => ({ id: nextId++, ...l })));
    let showDepartments = $state(initial.showDepartments);
    let copyright = $state(initial.copyright);
    let dragDisabled = $state(true);
    let announcement = $state('');

    const telephoneLink = $derived(e164(telephone));

    function payload() {
        return {
            tagline,
            streetAddress,
            addressLocality,
            addressRegion,
            postalCode,
            email,
            telephone,
            socials: socials.map(({ label, url }) => ({ label, url })),
            quickLinks: quickLinks.map(({ label, url, pageId }) => ({ label, url, pageId })),
            showDepartments,
            copyright,
        };
    }

    const unsaved = unsavedChanges(payload);
    let saved: FooterValues | null = null;

    const form = actionForm({
        parse: footerErrors,
        async run() {
            const result = await actions.footer.save(payload());
            if (!result.error) saved = (result.data as { values: FooterValues }).values;
            return result;
        },
        onSuccess() {
            if (saved) {
                // A Page target shows its current address and status after the save.
                quickLinks = saved.quickLinks.map((l) => ({ id: nextId++, ...l }));
            }
            unsaved.markSaved();
            toast.success('Footer saved.');
        },
    });

    // ---- rows -------------------------------------------------------------------------------------------

    function move<T>(list: T[], from: number, to: number): T[] {
        const next = [...list];
        const [item] = next.splice(from, 1);
        next.splice(to, 0, item);
        return next;
    }

    function moveSocial(index: number, delta: -1 | 1) {
        socials = move(socials, index, index + delta);
        announcement = `${socials[index + delta].label || 'Link'} moved to position ${index + delta + 1}.`;
    }

    function moveQuickLink(index: number, delta: -1 | 1) {
        quickLinks = move(quickLinks, index, index + delta);
        announcement = `${quickLinks[index + delta].label || 'Link'} moved to position ${index + delta + 1}.`;
    }

    function startDrag(event: Event) {
        event.preventDefault();
        dragDisabled = false;
    }

    const dragOptions = <T extends { id: number }>(items: T[], type: string) => ({
        items,
        flipDurationMs,
        dragDisabled,
        type,
        zoneTabIndex: -1,
        zoneItemTabIndex: -1,
        dropTargetStyle: {},
    });

    function onpick(row: QuickLinkRow, suggestion: LinkSuggestion) {
        row.pageId = suggestion.pageId ?? null;
        row.pageStatus = suggestion.pageId ? 'published' : null;
        if (!row.label.trim()) row.label = suggestion.label;
    }

    const err = (path: string) => form.errors[path] ?? '';
    const moveButtonClass =
        'inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-muted-foreground transition-colors hover:bg-surface-alt hover:text-foreground disabled:cursor-not-allowed disabled:opacity-40';
    const handleClass =
        'inline-flex h-8 w-8 shrink-0 cursor-grab touch-none items-center justify-center rounded-lg text-muted-foreground hover:bg-surface-alt hover:text-foreground active:cursor-grabbing';
    const sectionTitle = 'font-sans text-base font-semibold text-foreground';
</script>

{#snippet rowControls(
    label: string,
    index: number,
    count: number,
    onmove: (index: number, delta: -1 | 1) => void,
    onremove: () => void,
)}
    <div class="flex items-center gap-1">
        <button
            type="button"
            class={moveButtonClass}
            aria-label={`Move ${label || 'link'} up`}
            disabled={index === 0}
            onclick={() => onmove(index, -1)}
        >
            <ArrowUp class="h-4 w-4" aria-hidden="true" />
        </button>
        <button
            type="button"
            class={moveButtonClass}
            aria-label={`Move ${label || 'link'} down`}
            disabled={index === count - 1}
            onclick={() => onmove(index, 1)}
        >
            <ArrowDown class="h-4 w-4" aria-hidden="true" />
        </button>
        <button type="button" class={dangerIconButtonClass} aria-label={`Remove ${label || 'link'}`} onclick={onremove}>
            <Trash2 class="h-4 w-4" aria-hidden="true" />
        </button>
    </div>
{/snippet}

<form method="post" onsubmit={form.submit} data-unsaved-own class="space-y-6">
    <p class="sr-only" aria-live="polite">{announcement}</p>

    <section class="{cardClass} space-y-4 p-6" aria-labelledby="footer-about">
        <h2 id="footer-about" class={sectionTitle}>About</h2>
        <Field
            id="tagline"
            label="Tagline"
            required
            error={err('tagline')}
            hint="Shown under the college name in the footer and on the home page."
        >
            {#snippet children(props)}
                <textarea {...props} rows="2" required maxlength="300" bind:value={tagline} class={inputClass}
                ></textarea>
            {/snippet}
        </Field>
    </section>

    <section class="{cardClass} space-y-4 p-6" aria-labelledby="footer-contact">
        <h2 id="footer-contact" class={sectionTitle}>Contact</h2>
        <Field id="streetAddress" label="Street address" required error={err('streetAddress')}>
            {#snippet children(props)}
                <input {...props} type="text" required maxlength="120" bind:value={streetAddress} class={inputClass} />
            {/snippet}
        </Field>
        <div class="grid gap-4 md:grid-cols-3">
            <Field id="addressLocality" label="City or town" required error={err('addressLocality')}>
                {#snippet children(props)}
                    <input
                        {...props}
                        type="text"
                        required
                        maxlength="120"
                        bind:value={addressLocality}
                        class={inputClass}
                    />
                {/snippet}
            </Field>
            <Field id="addressRegion" label="Province" required error={err('addressRegion')}>
                {#snippet children(props)}
                    <input
                        {...props}
                        type="text"
                        required
                        maxlength="120"
                        bind:value={addressRegion}
                        class={inputClass}
                    />
                {/snippet}
            </Field>
            <Field id="postalCode" label="Postal code" error={err('postalCode')}>
                {#snippet children(props)}
                    <input {...props} type="text" maxlength="20" bind:value={postalCode} class={inputClass} />
                {/snippet}
            </Field>
        </div>
        <div class="grid gap-4 md:grid-cols-2">
            <Field id="email" label="Email" required error={err('email')}>
                {#snippet children(props)}
                    <input {...props} type="email" required maxlength="255" bind:value={email} class={inputClass} />
                {/snippet}
            </Field>
            <Field
                id="telephone"
                label="Phone"
                required
                error={err('telephone')}
                hint={telephoneLink
                    ? `Dials ${telephoneLink}.`
                    : 'Write it as visitors should read it, e.g. (088) 813-5541 or +63 88 813 5541.'}
            >
                {#snippet children(props)}
                    <input {...props} type="tel" required maxlength="40" bind:value={telephone} class={inputClass} />
                {/snippet}
            </Field>
        </div>
    </section>

    <section class="{cardClass} space-y-4 p-6" aria-labelledby="footer-socials">
        <div>
            <h2 id="footer-socials" class={sectionTitle}>Social links</h2>
            <p class="text-sm text-muted-foreground">Shown under the contact details, and listed in search results.</p>
        </div>
        {#if err('socials')}<p class="text-xs text-destructive" role="alert">{err('socials')}</p>{/if}
        <ul
            aria-label="Social links"
            class="space-y-3"
            use:dndzone={dragOptions(socials, 'footer-social')}
            onconsider={(event: CustomEvent<DndEvent<SocialRow>>) => (socials = event.detail.items)}
            onfinalize={(event: CustomEvent<DndEvent<SocialRow>>) => {
                socials = event.detail.items;
                dragDisabled = true;
            }}
        >
            {#each socials as row, index (row.id)}
                <li
                    animate:flip={{ duration: flipDurationMs }}
                    data-testid="footer-social"
                    class="flex flex-wrap items-start gap-2 rounded-lg border border-border bg-surface p-3"
                >
                    <button
                        type="button"
                        class="{handleClass} mt-7"
                        aria-label={`Drag ${row.label || 'link'} to reorder`}
                        tabindex="-1"
                        onmousedowncapture={startDrag}
                        ontouchstartcapture={startDrag}
                    >
                        <GripVertical class="h-4 w-4" aria-hidden="true" />
                    </button>
                    <Field
                        id={`social-${row.id}-label`}
                        label="Label"
                        required
                        error={err(`socials.${index}.label`)}
                        class="min-w-40 flex-1"
                    >
                        {#snippet children(props)}
                            <input
                                {...props}
                                type="text"
                                required
                                maxlength="60"
                                bind:value={row.label}
                                class={inputClass}
                                placeholder="e.g. Facebook"
                            />
                        {/snippet}
                    </Field>
                    <Field
                        id={`social-${row.id}-url`}
                        label="URL"
                        required
                        error={err(`socials.${index}.url`)}
                        class="min-w-56 flex-[2]"
                    >
                        {#snippet children(props)}
                            <input
                                {...props}
                                type="url"
                                required
                                maxlength="255"
                                bind:value={row.url}
                                class={inputClass}
                                placeholder="https://"
                            />
                        {/snippet}
                    </Field>
                    <div class="mt-7">
                        {@render rowControls(
                            row.label,
                            index,
                            socials.length,
                            moveSocial,
                            () => (socials = socials.filter((s) => s.id !== row.id)),
                        )}
                    </div>
                </li>
            {/each}
        </ul>
        <button
            type="button"
            class={secondaryButtonClass}
            disabled={socials.length >= MAX_SOCIALS}
            onclick={() => (socials = [...socials, { id: nextId++, label: '', url: '' }])}
        >
            <Plus class="h-4 w-4" aria-hidden="true" /> Add social link
        </button>
    </section>

    <section class="{cardClass} space-y-4 p-6" aria-labelledby="footer-quick-links">
        <div>
            <h2 id="footer-quick-links" class={sectionTitle}>Quick links</h2>
            <p class="text-sm text-muted-foreground">
                The footer’s Quick links column. A link to a page follows the page’s address and is hidden while the
                page is a draft.
            </p>
        </div>
        {#if err('quickLinks')}<p class="text-xs text-destructive" role="alert">{err('quickLinks')}</p>{/if}
        <ul
            aria-label="Quick links"
            class="space-y-3"
            use:dndzone={dragOptions(quickLinks, 'footer-quick-link')}
            onconsider={(event: CustomEvent<DndEvent<QuickLinkRow>>) => (quickLinks = event.detail.items)}
            onfinalize={(event: CustomEvent<DndEvent<QuickLinkRow>>) => {
                quickLinks = event.detail.items;
                dragDisabled = true;
            }}
        >
            {#each quickLinks as row, index (row.id)}
                <li
                    animate:flip={{ duration: flipDurationMs }}
                    data-testid="footer-quick-link"
                    class="flex flex-wrap items-start gap-2 rounded-lg border border-border bg-surface p-3"
                >
                    <button
                        type="button"
                        class="{handleClass} mt-7"
                        aria-label={`Drag ${row.label || 'link'} to reorder`}
                        tabindex="-1"
                        onmousedowncapture={startDrag}
                        ontouchstartcapture={startDrag}
                    >
                        <GripVertical class="h-4 w-4" aria-hidden="true" />
                    </button>
                    <Field
                        id={`quick-${row.id}-label`}
                        label="Label"
                        required
                        error={err(`quickLinks.${index}.label`)}
                        class="min-w-40 flex-1"
                    >
                        {#snippet children(props)}
                            <input
                                {...props}
                                type="text"
                                required
                                maxlength="80"
                                bind:value={row.label}
                                class={inputClass}
                                placeholder="e.g. Admissions"
                            />
                        {/snippet}
                    </Field>
                    <Field
                        id={`quick-${row.id}-url`}
                        label="Target"
                        required
                        error={err(`quickLinks.${index}.url`) || err(`quickLinks.${index}.pageId`)}
                        class="min-w-56 flex-[2]"
                    >
                        {#snippet children(props)}
                            <NavLinkPicker
                                id={props.id}
                                bind:value={row.url}
                                {suggestions}
                                invalid={props['aria-invalid'] === true}
                                describedBy={props['aria-describedby']}
                                onpick={(suggestion) => onpick(row, suggestion)}
                                ontype={() => {
                                    row.pageId = null;
                                    row.pageStatus = null;
                                }}
                            />
                        {/snippet}
                    </Field>
                    <div class="mt-7">
                        {@render rowControls(
                            row.label,
                            index,
                            quickLinks.length,
                            moveQuickLink,
                            () => (quickLinks = quickLinks.filter((l) => l.id !== row.id)),
                        )}
                    </div>
                    {#if row.pageStatus === 'draft'}
                        <p class="basis-full pl-10 text-xs text-muted-foreground">
                            This page is a draft: the link is hidden until it is published.
                        </p>
                    {:else if row.pageStatus === 'missing'}
                        <p class="basis-full pl-10 text-xs text-destructive">
                            The page this link pointed to was deleted. Choose another target or remove the link.
                        </p>
                    {/if}
                </li>
            {/each}
        </ul>
        <button
            type="button"
            class={secondaryButtonClass}
            disabled={quickLinks.length >= MAX_QUICK_LINKS}
            onclick={() =>
                (quickLinks = [...quickLinks, { id: nextId++, label: '', url: '', pageId: null, pageStatus: null }])}
        >
            <Plus class="h-4 w-4" aria-hidden="true" /> Add quick link
        </button>
    </section>

    <section class="{cardClass} space-y-4 p-6" aria-labelledby="footer-columns">
        <h2 id="footer-columns" class={sectionTitle}>Footer columns</h2>
        <label class="flex cursor-pointer items-center gap-3 text-sm text-foreground">
            <input
                type="checkbox"
                bind:checked={showDepartments}
                class="h-4 w-4 rounded border-border-strong accent-brand-800"
            />
            <span>Show the Departments column</span>
        </label>
        <Field
            id="copyright"
            label="Copyright text"
            error={err('copyright')}
            hint={`Leave empty for “© ${new Date().getFullYear()} San Isidro College. All rights reserved.”`}
        >
            {#snippet children(props)}
                <input {...props} type="text" maxlength="200" bind:value={copyright} class={inputClass} />
            {/snippet}
        </Field>
    </section>

    {#if form.message}
        <p
            class="rounded-lg border border-destructive/30 bg-destructive/10 px-3 py-2 text-sm text-destructive"
            role="alert"
            tabindex="-1"
            data-form-message
        >
            {form.message}
        </p>
    {/if}
    <div class="flex justify-end">
        <button type="submit" class={primaryButtonClass} disabled={form.processing}>
            {form.processing ? 'Saving…' : 'Save footer'}
        </button>
    </div>
</form>

<UnsavedChangesGuard dirty={unsaved.dirty} />
