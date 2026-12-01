<script lang="ts">
    import { actions, isInputError } from '@/lib/actions';
    import { IDLE_BLOCK_PREVIEW, type BlockPreviewPort, type BlockPreviewView } from '@/lib/block-preview';
    import type { DesignerSlide } from '@/lib/designer-slide';
    import { navigate, reloadView } from '@/lib/navigation';
    import { PageEditorSession, type PagePort, type PageStatus } from '@/lib/page-editor-session';
    import type { Block } from '@/lib/blocks/types';
    import {
        ArrowLeft,
        Eye,
        ExternalLink,
        Loader2,
        Monitor,
        RotateCw,
        Save,
        Smartphone,
        Tablet,
        X,
    } from '@lucide/svelte';
    import { onMount, tick, untrack } from 'svelte';
    import { fade, scale } from 'svelte/transition';
    import { cubicOut } from 'svelte/easing';
    import { motion } from '../shared/motion';
    import { focusScope } from '@/components/ui/dialog/focus-scope';
    import { toast } from 'svelte-sonner';
    import ConfirmDialog from '../ConfirmDialog.svelte';
    import { setPageSlides } from '../carousels/page-slides';
    import BlockEditor from '../editor/BlockEditor.svelte';
    import CarouselPanel from './CarouselPanel.svelte';
    import { append, primaryButtonClass, secondaryButtonClass, type DepartmentField } from '../shared/form-utils';
    import UnsavedChangesGuard from '../shared/UnsavedChangesGuard.svelte';
    import PageSettings from './PageSettings.svelte';
    import { setPageOptions, type PageOptions } from './page-options';

    interface PageFormValues {
        id: number;
        title: string;
        slug: string;
        status: PageStatus;
        seoTitle: string;
        seoDescription: string;
        imageUrl: string | null;
        role: 'home' | 'landing' | null;
        content: string;
    }

    let {
        departmentField,
        page = null,
        slides = null,
        options = { departments: [], directories: [], directoriesDepartmentId: null },
        ai = { enabled: false },
    }: {
        /** `value` is the Page's Department, or the one a new Page starts in (null = Main site). */
        departmentField: DepartmentField;
        page?: PageFormValues | null;
        /**
         * The Slides of the Page's scope (`Slides::pageDesignerSlides`), for its Carousel Block's designer; null = a new
         * Page.
         */
        slides?: DesignerSlide[] | null;
        /** The Departments and Download directories the data Blocks' panels choose from (`PageController`). */
        options?: Omit<PageOptions, 'currentDepartmentId'>;
        /** AI writing (`AiSettings::editorProps`): the editor shows it only while it is set up. */
        ai?: { enabled: boolean };
    } = $props();

    const port: PagePort = {
        async save(input) {
            const form = new FormData();
            append(form, 'id', input.id);
            append(form, 'title', input.title);
            append(form, 'slug', input.slug);
            append(form, 'status', input.status);
            append(form, 'departmentId', input.departmentId);
            append(form, 'seoTitle', input.seoTitle);
            append(form, 'seoDescription', input.seoDescription);
            append(form, 'image', input.image);
            append(form, 'removeImage', input.removeImage);
            // Always sent, `''` included (stored as null).
            form.set('content', input.content);
            const { data, error } = await actions.pages.save(form);
            if (!error) return { ok: true, data };
            if (isInputError(error)) {
                const fields: Record<string, string> = {};
                for (const [name, messages] of Object.entries(error.fields)) {
                    if (messages[0]) fields[name] = messages[0];
                }
                return { ok: false, message: 'Some fields need your attention.', fields };
            }
            return { ok: false, message: error.message || 'The page could not be saved.', fields: {} };
        },
    };

    /** Server previews of the document's data Blocks: the server prints each as the public page would (nothing is stored). */
    const previewPort: BlockPreviewPort = {
        async preview(input) {
            const { data, error } = await actions.pages.preview(input);
            if (!error) return { ok: true, data };
            if (isInputError(error)) return { ok: false, message: 'Some fields need your attention.', fields: {} };
            return { ok: false, message: error.message || 'The preview could not be loaded.', fields: {} };
        },
    };

    // The session owns the fields, the image, the content and dirty state; the Block editor owns the document's history.
    const initial = untrack(() => page);
    const session = new PageEditorSession({
        page: initial ? { ...initial, departmentId: untrack(() => departmentField.value) } : null,
        departmentId: untrack(() => departmentField.value),
        port,
        objectUrls: { create: (file) => URL.createObjectURL(file), revoke: (url) => URL.revokeObjectURL(url) },
        onchange: () => (view = session.view),
    });
    let view = $state.raw(session.view);

    /** The data Blocks' server previews as the Block editor last reported them (the hidden-heading notice). */
    let blockPreviews = $state.raw<BlockPreviewView>(IDLE_BLOCK_PREVIEW);

    /** Remounts the image field after a save, so it shows the stored image again. */
    let imageKey = $state(0);
    /** Status and scope as last saved: a role needs a Published Page, and belongs to the saved scope. */
    let savedStatus = $state<PageStatus | null>(initial?.status ?? null);
    let savedDepartmentId = $state(untrack(() => departmentField.value));
    /** The role the saved Page holds. Moving the Page to another scope gives it up (the server does the same). */
    let role = $state(initial?.role ?? null);
    let roleBusy = $state(false);
    /** The scope `slides` were loaded for: the Slide designer edits it until the screen reloads. */
    const loadedDepartmentId = untrack(() => departmentField.value);
    /**
     * The mounted Slide designer (a Carousel Block's overlay) has unsaved Slides. `CarouselPanel` reports false once it
     * is gone, so a closed designer never counts.
     */
    let designerDirty = $state(false);
    /** What runs once the user agrees to discard the designer's unsaved Slides; non-null while the dialog asks. */
    let leaveDesigner = $state<(() => void) | null>(null);
    /** The slides dialog (the Slide designer of the Page's Carousel Blocks) is open. */
    let slidesOpen = $state(false);

    /** "View page": the Page as edited, unsaved, printed by the server inside the site's layout. */
    let viewing = $state(false);
    let viewWidth = $state<'desktop' | 'tablet' | 'mobile'>('desktop');
    let viewLoading = $state(false);
    let viewForm = $state<HTMLFormElement>();
    const VIEW_WIDTH = { desktop: '100%', tablet: '768px', mobile: '390px' } as const;
    /** The admin page's CSRF token (`<meta name="csrf-token">`): the view is a plain form post into its frame. */
    const csrfToken = () => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';

    /** Sends the Page as it is now into the view's frame; again on "Refresh". */
    async function loadView() {
        await tick();
        viewLoading = true;
        viewForm?.submit();
    }

    async function openView() {
        viewing = true;
        await loadView();
    }

    /** Links in the viewed page leave the editor for the real page (the unsaved-changes prompt asks first). */
    function onViewLoad(event: Event) {
        viewLoading = false;
        try {
            const doc = (event.currentTarget as HTMLIFrameElement).contentDocument;
            if (doc?.head && !doc.querySelector('base[target]')) {
                const base = doc.createElement('base');
                base.target = '_top';
                doc.head.prepend(base);
            }
        } catch {
            // Not this site's document (a network error page): nothing to adjust.
        }
    }

    /** The one leave prompt says what would be lost: the page, the slides, or both. */
    const leaveDescription = $derived(
        view.dirty && designerDirty
            ? 'This page and some slides have changes that have not been saved. Leaving will lose them.'
            : designerDirty
              ? 'Some slides have changes that have not been saved. Leaving this page will lose them.'
              : 'This page has changes that have not been saved. Leaving it will lose them.',
    );

    const roleName = $derived(savedDepartmentId === null ? 'home page' : 'department page');
    const roleAddress = $derived(savedDepartmentId === null ? 'the site address (/)' : "the department's own address");

    onMount(() => () => session.dispose());

    async function save(event: SubmitEvent) {
        event.preventDefault();
        const result = await session.save();
        if (result.status === 'failed') {
            toast.error(result.message);
            return;
        }
        if (result.status !== 'saved') return;
        if (result.created) {
            // The server queued "Page created" for the next page: the edit screen of the new Page.
            await navigate(`/admin/pages/${result.id}/edit`, { history: 'replace' });
            return;
        }
        savedStatus = session.view.fields.status;
        if (savedDepartmentId !== session.view.fields.departmentId) role = null;
        savedDepartmentId = session.view.fields.departmentId;
        imageKey += 1;
        toast.success('Page saved.');
    }

    async function setRole(assigned: true) {
        if (view.id === null) return;
        roleBusy = true;
        const { error } = await actions.pages.assignRole({ id: view.id, assigned });
        if (error) {
            roleBusy = false;
            toast.error(error.message || 'The role could not be changed.');
            return;
        }
        // The server queued the confirmation; the reload shows it with the Page's new role.
        await reloadView();
    }

    /**
     * Runs `run`, which unmounts the Slide designer, at once while no Slide has unsaved changes; otherwise asks
     * first. Saved Slides are already stored (`carousels.*`), so only drafts are lost.
     */
    function confirmLeaveDesigner(run: () => void) {
        if (designerDirty) leaveDesigner = run;
        else run();
    }

    function discardDesigner() {
        const run = leaveDesigner;
        leaveDesigner = null;
        designerDirty = false;
        run?.();
    }

    /** Opens the slides dialog: from a Carousel Block's Inspector, or by double-clicking it on the canvas. */
    function openSlides() {
        if (slides !== null) slidesOpen = true;
    }

    /** Closes the slides dialog; asks first about unsaved Slides. Focus goes back where it was (`focusScope`). */
    function closeSlides() {
        confirmLeaveDesigner(() => (slidesOpen = false));
    }

    /** Double-click or Enter on a Block with no text: a Carousel opens its slides. */
    function activate(block: Block): boolean {
        if (block.type !== 'carousel' || slides === null) return false;
        openSlides();
        return true;
    }

    // The Department cards and Download list panels choose from these; the directories follow the Department field.
    setPageOptions({
        get departments() {
            return options.departments;
        },
        get directories() {
            return options.directories;
        },
        get directoriesDepartmentId() {
            return options.directoriesDepartmentId;
        },
        get currentDepartmentId() {
            return view.fields.departmentId;
        },
    });

    // A Carousel Block's Inspector shows how many Slides there are and opens them in the page's slides dialog.
    setPageSlides({
        get slides() {
            return slides;
        },
        get departmentField() {
            return departmentField;
        },
        loadedDepartmentId,
        get currentDepartmentId() {
            return view.fields.departmentId;
        },
        get editing() {
            return slidesOpen;
        },
        open: openSlides,
    });

    /** Enter in a one-line field does not save the Page: only the Save button does. */
    function onFormKeydown(event: KeyboardEvent) {
        if (event.key === 'Enter' && event.target instanceof HTMLInputElement) event.preventDefault();
    }
</script>

{#snippet pageHeader()}
    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
        <label class="sr-only" for="title">Page title</label>
        <input
            id="title"
            type="text"
            required
            value={view.fields.title}
            oninput={(event) => session.setField('title', event.currentTarget.value)}
            aria-invalid={view.errors.title ? true : undefined}
            aria-describedby={view.errors.title ? 'title-error' : undefined}
            placeholder="Page title"
            class="min-w-0 flex-1 border-0 bg-transparent p-0 font-serif text-2xl font-bold tracking-tight text-foreground outline-none placeholder:text-muted-foreground focus-visible:ring-0"
        />
        {#if role}
            <span
                class="inline-flex items-center rounded-full bg-file-archive-bg px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap text-file-archive-fg"
            >
                {savedDepartmentId === null ? 'Home page' : 'Department page'}
            </span>
        {/if}
        <span class="text-xs font-semibold whitespace-nowrap text-muted-foreground">
            {view.fields.status === 'published' ? 'Published' : 'Draft'}
        </span>
    </div>
    {#if view.errors.title}
        <p id="title-error" class="mt-1 text-xs text-destructive" role="alert">{view.errors.title}</p>
    {/if}
{/snippet}

{#snippet pageActions()}
    <button type="button" class={[secondaryButtonClass, '!px-3 !py-1.5']} aria-haspopup="dialog" onclick={openView}>
        <Eye class="h-4 w-4" aria-hidden="true" /> View page
    </button>
    <a href="/admin/pages" class={[secondaryButtonClass, '!px-3 !py-1.5']}>
        <ArrowLeft class="h-4 w-4" aria-hidden="true" /> Cancel
    </a>
    {#if view.id !== null}
        <a
            href="/admin/pages/{view.id}/preview"
            target="_blank"
            rel="noopener"
            class={[secondaryButtonClass, '!px-3 !py-1.5']}
        >
            <ExternalLink class="h-4 w-4" aria-hidden="true" /> Preview saved page
            <span class="sr-only">(opens in new tab)</span>
        </a>
    {/if}
    <button type="submit" disabled={view.saving} class={[primaryButtonClass, '!px-3 !py-1.5']}>
        {#if view.saving}
            <Loader2 class="h-4 w-4 animate-spin" aria-hidden="true" /> Saving…
        {:else}
            <Save class="h-4 w-4" aria-hidden="true" /> {view.id === null ? 'Create page' : 'Save page'}
        {/if}
    </button>
{/snippet}

{#snippet pageDetails()}
    <div class="space-y-5">
        {#if view.message}
            <p
                class="rounded-lg border border-destructive/30 bg-destructive/10 px-3 py-2 text-sm text-destructive"
                role="alert"
            >
                {view.message}
            </p>
        {/if}

        <PageSettings
            fields={view.fields}
            errors={view.errors}
            {departmentField}
            isNew={view.id === null}
            root={role !== null}
            imageUrl={view.imageUrl}
            {imageKey}
            onfield={(name, value) => session.setField(name, value)}
            onimage={(file) => session.chooseImage(file)}
            onremoveimage={() => session.removeImage()}
        />

        {#if view.id !== null}
            <div class="space-y-2 border-t border-border pt-4 text-sm" data-page-role>
                {#if role}
                    <p class="font-semibold text-foreground">This page is the {roleName}, a root page.</p>
                    <p class="text-muted-foreground">
                        Visitors see it at {roleAddress}. It stays published and cannot be deleted or moved to another
                        department. To replace it, open another page and choose “Use as the {roleName}”.
                    </p>
                {:else}
                    <p class="font-semibold text-foreground">Use this page as the {roleName}</p>
                    <p class="text-muted-foreground">
                        It is then shown at {roleAddress}. Publish and save the page first.
                    </p>
                    <button
                        type="button"
                        class={[secondaryButtonClass, 'w-full']}
                        disabled={roleBusy || view.dirty || designerDirty || savedStatus !== 'published'}
                        onclick={() => setRole(true)}
                    >
                        Use as the {roleName}
                    </button>
                {/if}
            </div>
        {/if}

        <div class="border-t border-border pt-4 text-xs text-muted-foreground">
            {#if blockPreviews.status === 'idle'}
                <!-- Nothing is sent without a data Block, and only a data Block can print the h1. -->
                <p data-hidden-heading>
                    No element on this page shows the main heading, so the page prints a hidden one.
                </p>
            {:else if blockPreviews.needsHeading}
                <p data-hidden-heading>The page prints a hidden heading: “{blockPreviews.heading}”</p>
            {:else}
                <p>An element on this page shows the main heading.</p>
            {/if}
        </div>
    </div>
{/snippet}

<!-- The form only catches Enter bubbling up from its own one-line fields; it is never a key target itself. -->
<!-- svelte-ignore a11y_no_noninteractive_element_interactions -->
<form method="post" onsubmit={save} onkeydown={onFormKeydown} data-unsaved-own novalidate>
    <BlockEditor
        {ai}
        aiTitle={view.fields.title}
        bind:value={() => view.content, (value) => session.setContent(value)}
        id="page-content"
        label="Page content"
        error={view.errors.content ?? ''}
        context="page"
        pageScope={{ id: view.id, title: view.fields.title, departmentId: view.fields.departmentId }}
        {previewPort}
        onDepartment={view.fields.departmentId !== null}
        onpreviews={(previews) => (blockPreviews = previews)}
        fill
        header={pageHeader}
        toolbarEnd={pageActions}
        details={pageDetails}
        detailsLabel="Page"
        detailsInvalid={Object.keys(view.errors).some((name) => name !== 'title' && name !== 'content') ||
            (view.message !== '' && Object.keys(view.errors).length === 0)}
        onactivate={activate}
    />
</form>

{#if slidesOpen && slides !== null}
    <!-- The Slide designer of the Page's Carousel Blocks, over the editor. Escape stays the designer's (it deselects
         a Layer), so only Close leaves; focus moves in and goes back to what opened it. -->
    <div class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div class="fixed inset-0 bg-black/50" aria-hidden="true" transition:fade={{ duration: motion(150) }}></div>
        <div
            transition:scale={{ start: 0.97, duration: motion(180), easing: cubicOut }}
            role="dialog"
            aria-modal="true"
            aria-labelledby="slides-title"
            tabindex="-1"
            data-slides-overlay
            class="relative z-10 flex h-[min(92dvh,1000px)] w-full max-w-7xl flex-col overflow-hidden rounded-xl border border-border bg-background shadow-brand-xl"
            use:focusScope
        >
            <header class="flex items-center justify-between gap-3 border-b border-border bg-surface px-4 py-3">
                <h2 id="slides-title" class="text-base font-semibold text-foreground">Carousel slides</h2>
                <button type="button" class={secondaryButtonClass} onclick={closeSlides}>
                    <X class="h-4 w-4" aria-hidden="true" /> Close
                </button>
            </header>
            <div class="min-h-0 flex-1 overflow-y-auto p-4">
                <CarouselPanel
                    {slides}
                    {departmentField}
                    {loadedDepartmentId}
                    currentDepartmentId={view.fields.departmentId}
                    {savedDepartmentId}
                    pageDirty={view.dirty || designerDirty}
                    ondirty={(dirty) => (designerDirty = dirty)}
                />
            </div>
        </div>
    </div>
{/if}

<!-- What "View page" posts into its frame: the Page as edited (`PageController::livePreview`, stores nothing). -->
<form
    bind:this={viewForm}
    method="post"
    action="/admin/pages/live-preview"
    target="page-live-view"
    class="hidden"
    data-unsaved-own
    aria-hidden="true"
>
    <input type="hidden" name="_token" value={viewing ? csrfToken() : ''} />
    {#if view.id !== null}<input type="hidden" name="id" value={view.id} />{/if}
    <input type="hidden" name="title" value={view.fields.title} />
    <input type="hidden" name="slug" value={view.fields.slug} />
    <input type="hidden" name="departmentId" value={view.fields.departmentId ?? ''} />
    <input type="hidden" name="seoTitle" value={view.fields.seoTitle} />
    <input type="hidden" name="seoDescription" value={view.fields.seoDescription} />
    <input type="hidden" name="content" value={view.content} />
</form>

{#if viewing}
    <!-- The Page as visitors would see it, unsaved; the editor stays mounted underneath. Escape or "Back to editing"
         returns, and focus goes back to "View page". -->
    <div
        role="dialog"
        aria-modal="true"
        aria-labelledby="page-view-title"
        tabindex="-1"
        data-page-view
        class="fixed inset-0 z-50 flex flex-col bg-surface-alt"
        transition:fade={{ duration: motion(150) }}
        use:focusScope
        onkeydown={(event) => {
            if (event.key === 'Escape') viewing = false;
        }}
    >
        <header class="flex flex-wrap items-center gap-2 border-b border-border bg-surface px-3 py-2">
            <button type="button" class={[secondaryButtonClass, '!px-3 !py-1.5']} onclick={() => (viewing = false)}>
                <ArrowLeft class="h-4 w-4" aria-hidden="true" /> Back to editing
            </button>
            <h2 id="page-view-title" class="min-w-0 flex-1 truncate text-sm font-semibold text-foreground">
                {view.fields.title || 'Untitled page'}
                <span class="font-normal text-muted-foreground">· as visitors will see it, not saved yet</span>
            </h2>
            <div class="flex items-center gap-0.5" role="group" aria-label="View width">
                {#each [['desktop', 'Desktop width', Monitor], ['tablet', 'Tablet width', Tablet], ['mobile', 'Mobile width', Smartphone]] as const as [width, label, Icon] (width)}
                    <button
                        type="button"
                        class={[
                            'inline-flex h-8 w-8 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-accent hover:text-accent-foreground',
                            viewWidth === width && 'bg-accent text-accent-foreground',
                        ]}
                        aria-label={label}
                        title={label}
                        aria-pressed={viewWidth === width}
                        onclick={() => (viewWidth = width)}
                    >
                        <Icon class="h-4 w-4" aria-hidden="true" />
                    </button>
                {/each}
            </div>
            <button
                type="button"
                class="inline-flex h-8 w-8 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-accent hover:text-accent-foreground"
                aria-label="Refresh"
                title="Refresh"
                onclick={loadView}
            >
                <RotateCw class={['h-4 w-4', viewLoading && 'motion-safe:animate-spin']} aria-hidden="true" />
            </button>
        </header>
        <div class="relative min-h-0 flex-1 overflow-auto">
            <iframe
                name="page-live-view"
                title="The page as visitors will see it"
                class="mx-auto block h-full border-0 bg-background shadow-brand-md transition-[width] duration-300 ease-out"
                style:width={VIEW_WIDTH[viewWidth]}
                onload={onViewLoad}
            ></iframe>
            {#if viewLoading}
                <div
                    class="pointer-events-none absolute inset-0 flex items-center justify-center bg-surface-alt/60"
                    transition:fade={{ duration: motion(120) }}
                >
                    <Loader2 class="h-6 w-6 text-muted-foreground motion-safe:animate-spin" aria-hidden="true" />
                    <span class="sr-only">Loading the page…</span>
                </div>
            {/if}
        </div>
    </div>
{/if}

<UnsavedChangesGuard dirty={view.dirty || designerDirty} description={leaveDescription} />

<ConfirmDialog
    bind:open={
        () => leaveDesigner !== null,
        (value) => {
            if (!value) leaveDesigner = null;
        }
    }
    title="Discard unsaved slide changes?"
    description="Some slides have changes that have not been saved. Closing the slide designer will lose them."
    confirmLabel="Discard"
    destructive
    onConfirm={discardDesigner}
/>
