<script lang="ts">
    import { actions } from '@/lib/actions';
    import { navigate } from '@/lib/navigation';
    import { untrack } from 'svelte';
    import { actionForm } from '@/components/admin/shared/action-form.svelte';
    import BlockEditor from '@/components/admin/editor/BlockEditor.svelte';
    import Field from '@/components/admin/shared/Field.svelte';
    import ImageField from '@/components/admin/shared/ImageField.svelte';
    import {
        append,
        inputClass,
        primaryButtonClass,
        secondaryButtonClass,
        type DepartmentField,
    } from '@/components/admin/shared/form-utils';
    import { ArrowLeft, Loader2, Save } from '@lucide/svelte';
    import UnsavedChangesGuard from '@/components/admin/shared/UnsavedChangesGuard.svelte';
    import { unsavedChanges } from '@/components/admin/shared/unsaved-changes.svelte';
    import { selectClass } from '@/components/admin/ui';
    import { slugify } from '@/lib/slug';

    interface PostValues {
        id: number;
        title: string;
        slug: string;
        content: string;
        type: string;
        /** ISO strings */
        startDate: string | null;
        endDate: string | null;
        isFeatured: boolean;
        hideAuthor: boolean;
        isHidden: boolean;
        highlightImageUrl: string | null;
    }

    let {
        departmentField,
        post = null,
        ai = { enabled: false },
    }: {
        departmentField: DepartmentField;
        post?: PostValues | null;
        /** AI writing (`AiSettings::editorProps`): the editor shows it only while it is set up. */
        ai?: { enabled: boolean };
    } = $props();

    /** ISO instant -> `YYYY-MM-DDTHH:mm` in the browser's timezone for datetime-local inputs. */
    function toLocalInput(iso: string | null): string {
        if (!iso) return '';
        const date = new Date(iso);
        return new Date(date.getTime() - date.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
    }

    const initial = untrack(() => post);
    let title = $state(initial?.title ?? '');
    let slug = $state(initial?.slug ?? '');
    let content = $state(initial?.content ?? '');
    let type = $state(initial?.type ?? 'article');
    let startDate = $state(toLocalInput(initial?.startDate ?? null));
    let endDate = $state(toLocalInput(initial?.endDate ?? null));
    let departmentId = $state(String(untrack(() => departmentField.value) ?? ''));
    let isFeatured = $state(initial?.isFeatured ?? false);
    let hideAuthor = $state(initial?.hideAuthor ?? false);
    let isHidden = $state(initial?.isHidden ?? false);
    let highlightImage = $state<File | null>(null);
    let slugEdited = $state(initial !== null);

    $effect(() => {
        if (!slugEdited) slug = slugify(title);
    });

    const isoOrEmpty = (local: string) => (local ? new Date(local).toISOString() : '');

    const unsaved = unsavedChanges(() => [
        title,
        slug,
        content,
        type,
        startDate,
        endDate,
        departmentId,
        isFeatured,
        hideAuthor,
        isHidden,
        highlightImage !== null,
    ]);

    const form = actionForm({
        run() {
            const data = new FormData();
            if (post) data.append('id', String(post.id));
            append(data, 'title', title);
            append(data, 'slug', slug);
            append(data, 'content', content);
            append(data, 'type', type);
            append(data, 'startDate', type === 'event' ? isoOrEmpty(startDate) : '');
            append(data, 'endDate', type === 'event' ? isoOrEmpty(endDate) : '');
            append(data, 'departmentId', departmentId);
            append(data, 'isFeatured', isFeatured);
            append(data, 'hideAuthor', hideAuthor);
            append(data, 'isHidden', isHidden);
            append(data, 'highlightImage', highlightImage);
            return post ? actions.posts.update(data) : actions.posts.create(data);
        },
        onSuccess: () => {
            unsaved.markSaved();
            return navigate('/admin/posts');
        },
    });
</script>

{#snippet postHeader()}
    <label class="sr-only" for="title">Post title</label>
    <input
        id="title"
        type="text"
        required
        bind:value={title}
        aria-invalid={form.errors.title ? true : undefined}
        aria-describedby={form.errors.title ? 'title-error' : undefined}
        placeholder="Post title"
        class="w-full border-0 bg-transparent p-0 font-serif text-2xl font-bold tracking-tight text-foreground outline-none placeholder:text-muted-foreground focus-visible:ring-0"
    />
    {#if form.errors.title}
        <p id="title-error" class="mt-1 text-xs text-destructive" role="alert">{form.errors.title}</p>
    {/if}
{/snippet}

{#snippet postActions()}
    <a href="/admin/posts" class={[secondaryButtonClass, '!px-3 !py-1.5']}>
        <ArrowLeft class="h-4 w-4" aria-hidden="true" /> Cancel
    </a>
    <button type="submit" disabled={form.processing} class={[primaryButtonClass, '!px-3 !py-1.5']}>
        {#if form.processing}
            <Loader2 class="h-4 w-4 animate-spin" aria-hidden="true" /> Saving…
        {:else}
            <Save class="h-4 w-4" aria-hidden="true" /> {post ? 'Save changes' : 'Publish post'}
        {/if}
    </button>
{/snippet}

{#snippet postDetails()}
    <div class="space-y-5">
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

        <Field
            label="Post slug (URL path)"
            id="slug"
            error={form.errors.slug}
            hint={post ? 'Leave empty to regenerate from the title.' : 'Generated from the title. Edit to customize.'}
        >
            {#snippet children(props)}
                <input
                    {...props}
                    type="text"
                    bind:value={slug}
                    oninput={() => (slugEdited = true)}
                    class={inputClass}
                    placeholder="e.g. enrollment-details"
                />
            {/snippet}
        </Field>

        <Field label="Post type" id="type" error={form.errors.type}>
            {#snippet children(props)}
                <select {...props} bind:value={type} class="{selectClass} w-full">
                    <option value="article">Article / Story</option>
                    <option value="event">Campus Event</option>
                    <option value="announcement">Official Announcement</option>
                </select>
            {/snippet}
        </Field>

        <Field label="Department" id="departmentId" error={form.errors.departmentId}>
            {#snippet children(props)}
                <select {...props} bind:value={departmentId} class="{selectClass} w-full">
                    {#if departmentField.allowMain}<option value="">General landing page</option>{/if}
                    {#each departmentField.options as dept (dept.id)}
                        <option value={String(dept.id)}>{dept.name}</option>
                    {/each}
                </select>
            {/snippet}
        </Field>

        {#if type === 'event'}
            <div class="space-y-5 border-t border-border pt-4">
                <Field label="Event start" id="startDate" error={form.errors.startDate}>
                    {#snippet children(props)}
                        <input {...props} type="datetime-local" bind:value={startDate} class={inputClass} />
                    {/snippet}
                </Field>
                <Field label="Event end" id="endDate" error={form.errors.endDate}>
                    {#snippet children(props)}
                        <input {...props} type="datetime-local" bind:value={endDate} class={inputClass} />
                    {/snippet}
                </Field>
            </div>
        {/if}

        <div class="border-t border-border pt-4">
            <ImageField
                bind:file={highlightImage}
                id="highlightImage"
                target="highlight"
                label="Highlight image"
                existingUrl={initial?.highlightImageUrl ?? null}
                cropTitle="Crop highlight image"
                hint="PNG, JPG, WebP or GIF, up to 5 MB"
                error={form.errors.highlightImage}
                fit="cover"
            />
        </div>

        <div class="space-y-3 border-t border-border pt-4">
            <label class="flex cursor-pointer items-center gap-2 text-sm font-semibold text-foreground">
                <input
                    type="checkbox"
                    bind:checked={isFeatured}
                    class="h-4 w-4 rounded border-border-strong accent-brand-800"
                />
                Feature on landing page
            </label>
            <label class="flex cursor-pointer items-center gap-2 text-sm font-semibold text-foreground">
                <input
                    type="checkbox"
                    bind:checked={hideAuthor}
                    class="h-4 w-4 rounded border-border-strong accent-brand-800"
                />
                Hide author on the public post
            </label>
            <label class="flex cursor-pointer items-start gap-2 text-sm font-semibold text-foreground">
                <input
                    type="checkbox"
                    bind:checked={isHidden}
                    aria-describedby="isHidden-hint"
                    class="mt-0.5 h-4 w-4 rounded border-border-strong accent-brand-800"
                />
                <span>
                    Hide from post lists
                    <span id="isHidden-hint" class="block text-xs font-normal text-muted-foreground">
                        Left out of News &amp; Events, the home page and Department pages. Its link still opens.
                    </span>
                </span>
            </label>
        </div>
    </div>
{/snippet}

<form method="post" onsubmit={form.submit} data-unsaved-own>
    <BlockEditor
        {ai}
        aiTitle={title}
        bind:value={content}
        id="content"
        label="Post content"
        error={form.errors.content}
        context="post"
        fill
        header={postHeader}
        toolbarEnd={postActions}
        details={postDetails}
        detailsLabel="Post"
        detailsInvalid={Object.keys(form.errors).some((name) => name !== 'title' && name !== 'content') ||
            (form.message !== '' && Object.keys(form.errors).length === 0)}
    />
</form>

<UnsavedChangesGuard dirty={unsaved.dirty} />
