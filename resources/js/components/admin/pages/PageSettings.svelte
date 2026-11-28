<script lang="ts">
    import type { PageFields } from '@/lib/page-editor-session';
    import { Trash2 } from '@lucide/svelte';
    import Field from '../shared/Field.svelte';
    import { inputClass, secondaryButtonClass, type DepartmentField } from '../shared/form-utils';
    import ImageField from '../shared/ImageField.svelte';
    import { cardClass, selectClass } from '../ui';

    let {
        fields,
        errors,
        departmentField,
        isNew,
        imageUrl,
        imageKey,
        onfield,
        onimage,
        onremoveimage,
    }: {
        fields: PageFields;
        /** Messages of the last refused save, by field name. */
        errors: Record<string, string>;
        departmentField: DepartmentField;
        isNew: boolean;
        /** The Page's image as the session shows it (stored, or null once removed). */
        imageUrl: string | null;
        /** Changes after each save: the image field starts over from the stored image. */
        imageKey: number;
        onfield: <K extends keyof PageFields>(name: K, value: PageFields[K]) => void;
        onimage: (file: File | null) => void;
        onremoveimage: () => void;
    } = $props();

    let file = $state<File | null>(null);

    $effect(() => {
        void imageKey;
        file = null;
    });

</script>

<div class="{cardClass} grid gap-8 p-6 lg:grid-cols-3">
    <div class="space-y-5 lg:col-span-2">
        <Field label="Page title" id="title" error={errors.title} required>
            {#snippet children(props)}
                <input
                    {...props}
                    type="text"
                    required
                    value={fields.title}
                    oninput={(event) => onfield('title', event.currentTarget.value)}
                    class={inputClass}
                    placeholder="e.g. Admissions"
                />
            {/snippet}
        </Field>

        <Field
            label="Page slug (URL path)"
            id="slug"
            error={errors.slug}
            hint={isNew
                ? 'The last part of the page address. Generated from the title; edit to customise.'
                : 'The last part of the page address. Navigation links to this page follow a change.'}
        >
            {#snippet children(props)}
                <input
                    {...props}
                    type="text"
                    value={fields.slug}
                    oninput={(event) => onfield('slug', event.currentTarget.value)}
                    class={inputClass}
                    placeholder="e.g. admissions"
                />
            {/snippet}
        </Field>

        <div class="grid gap-5 md:grid-cols-2">
            <Field
                label="Status"
                id="status"
                error={errors.status}
                hint="A draft is visible only in the admin preview."
            >
                {#snippet children(props)}
                    <select
                        {...props}
                        value={fields.status}
                        onchange={(event) =>
                            onfield('status', event.currentTarget.value === 'published' ? 'published' : 'draft')}
                        class="{selectClass} w-full"
                    >
                        <option value="draft">Draft</option>
                        <option value="published">Published</option>
                    </select>
                {/snippet}
            </Field>

            <Field label="Department" id="departmentId" error={errors.departmentId}>
                {#snippet children(props)}
                    <select
                        {...props}
                        value={String(fields.departmentId ?? '')}
                        disabled={departmentField.locked}
                        onchange={(event) =>
                            onfield(
                                'departmentId',
                                event.currentTarget.value === '' ? null : Number(event.currentTarget.value),
                            )}
                        class="{selectClass} w-full"
                    >
                        {#if departmentField.allowMain}<option value="">Main site</option>{/if}
                        {#each departmentField.options as department (department.id)}
                            <option value={String(department.id)}>{department.name}</option>
                        {/each}
                    </select>
                {/snippet}
            </Field>
        </div>

        <Field
            label="Search title"
            id="seoTitle"
            error={errors.seoTitle}
            hint="Shown in search results and browser tabs. The page title is used when empty."
        >
            {#snippet children(props)}
                <input
                    {...props}
                    type="text"
                    maxlength="255"
                    value={fields.seoTitle}
                    oninput={(event) => onfield('seoTitle', event.currentTarget.value)}
                    class={inputClass}
                />
            {/snippet}
        </Field>

        <Field
            label="Search description"
            id="seoDescription"
            error={errors.seoDescription}
            hint="One or two sentences for search results and link previews."
        >
            {#snippet children(props)}
                <textarea
                    {...props}
                    rows="3"
                    maxlength="500"
                    value={fields.seoDescription}
                    oninput={(event) => onfield('seoDescription', event.currentTarget.value)}
                    class={inputClass}
                ></textarea>
            {/snippet}
        </Field>
    </div>

    <div class="space-y-3">
        {#key imageKey}
            <ImageField
                bind:file={
                    () => file,
                    (next) => {
                        file = next;
                        onimage(next);
                    }
                }
                id="image"
                target="highlight"
                label="Page image"
                existingUrl={imageUrl}
                cropTitle="Crop page image"
                hint="Shown when the page is shared. PNG, JPG, WebP or GIF, up to 5 MB"
                error={errors.image}
                fit="cover"
            />
        {/key}
        {#if imageUrl && !file}
            <button
                type="button"
                class={[secondaryButtonClass, '!px-3 !py-1.5 text-xs text-destructive']}
                onclick={onremoveimage}
            >
                <Trash2 class="h-3.5 w-3.5" aria-hidden="true" /> Remove image
            </button>
        {/if}
    </div>
</div>
