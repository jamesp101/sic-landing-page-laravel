<script lang="ts">
    import { actions, isInputError } from '@/lib/actions';
    import type { DesignerSlide } from '@/lib/designer-slide';
    import { navigate, reloadView } from '@/lib/navigation';
    import { PageEditorSession, type PagePort, type PageStatus } from '@/lib/page-editor-session';
    import type { PreviewPort } from '@/lib/page-preview';
    import type { SectionType } from '@/lib/page-sections';
    import { ExternalLink, Loader2, Redo2, Save, Undo2 } from '@lucide/svelte';
    import { onMount, tick, untrack } from 'svelte';
    import { toast } from 'svelte-sonner';
    import ConfirmDialog from '../ConfirmDialog.svelte';
    import BlockEditor from '../editor/BlockEditor.svelte';
    import { append, primaryButtonClass, secondaryButtonClass, type DepartmentField } from '../shared/form-utils';
    import { isTypingTarget, NESTED_EDITOR_SELECTOR, undoRedoOf } from '../shared/undo-keys';
    import UnsavedChangesGuard from '../shared/UnsavedChangesGuard.svelte';
    import { cardClass } from '../ui';
    import CarouselPanel from './CarouselPanel.svelte';
    import PageSettings from './PageSettings.svelte';
    import SectionList from './SectionList.svelte';
    import SectionPreview from './SectionPreview.svelte';
    import SectionSettings from './SectionSettings.svelte';

    interface SectionFormValues {
        id: number;
        type: SectionType;
        enabled: boolean;
        settings: Record<string, unknown> | null;
        content: string;
    }

    interface PageFormValues {
        id: number;
        title: string;
        slug: string;
        status: PageStatus;
        seoTitle: string;
        seoDescription: string;
        imageUrl: string | null;
        role: 'home' | 'landing' | null;
        sections: SectionFormValues[];
    }

    let {
        departmentField,
        page = null,
        slides = null,
    }: {
        /** `value` is the Page's Department, or the one a new Page starts in (null = Main site). */
        departmentField: DepartmentField;
        page?: PageFormValues | null;
        /** The Slides the Page's carousel sections show (`Slides::pageDesignerSlides`); null = a new Page. */
        slides?: DesignerSlide[] | null;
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
            // One JSON string: the sections keep their types (booleans, numbers) and Rich content is taken as typed.
            form.set('sections', JSON.stringify(input.sections));
            const { data, error } = await actions.pages.save(form);
            if (!error) return { ok: true, data };
            if (isInputError(error)) {
                // Every field keeps its full name (`sections.2.settings.title`): the session files it by section.
                const fields: Record<string, string> = {};
                for (const [name, messages] of Object.entries(error.fields)) {
                    if (messages[0]) fields[name] = messages[0];
                }
                return { ok: false, message: 'Some fields need your attention.', fields };
            }
            return { ok: false, message: error.message || 'The page could not be saved.', fields: {} };
        },
    };

    // The session owns the fields, the sections, the selection, undo history and dirty state; this component renders them.
    const initial = untrack(() => page);
    /** Live section previews: the server prints each section as the public page would (nothing is stored). */
    const previewPort: PreviewPort = {
        async preview(input) {
            const { data, error } = await actions.pages.preview(input);
            if (!error) return { ok: true, data };
            if (isInputError(error)) return { ok: false, message: 'Some fields need your attention.', fields: {} };
            return { ok: false, message: error.message || 'The preview could not be loaded.', fields: {} };
        },
    };

    const session = new PageEditorSession({
        page: initial ? { ...initial, departmentId: untrack(() => departmentField.value) } : null,
        departmentId: untrack(() => departmentField.value),
        port,
        preview: { port: previewPort },
        objectUrls: { create: (file) => URL.createObjectURL(file), revoke: (url) => URL.revokeObjectURL(url) },
        onchange: () => (view = session.view),
    });
    let view = $state.raw(session.view);

    /** Remounts the image field after a save, so it shows the stored image again. */
    let imageKey = $state(0);
    /** Status and scope as last saved: a role needs a Published Page, and belongs to the saved scope. */
    let savedStatus = $state<PageStatus | null>(initial?.status ?? null);
    let savedDepartmentId = $state(untrack(() => departmentField.value));
    /** The role the saved Page holds. Moving the Page to another scope gives it up (the server does the same). */
    let role = $state(initial?.role ?? null);
    let roleBusy = $state(false);
    /** Announced politely after a change the eye might miss (a section moved, removed or added). */
    let status = $state('');
    /** The scope `slides` were loaded for: the embedded Slide designer edits it until the screen reloads. */
    const loadedDepartmentId = untrack(() => departmentField.value);
    /** The open Slide designer has unsaved Slides (`CarouselPanel` reports false once it is gone). */
    let designerDirty = $state(false);
    /** What runs once the user agrees to discard the designer's unsaved Slides; non-null while the dialog asks. */
    let leaveDesigner = $state<(() => void) | null>(null);

    /** A Slide designer is mounted: the expanded section is a carousel and the Page exists (it has `slides`). */
    const designerOpen = $derived(
        slides !== null && view.sections.some((s) => s.key === view.expandedKey && s.type === 'carousel'),
    );

    /** The open designer holds unsaved Slides. A collapsed, discarded or undo-removed designer never counts. */
    const slidesDirty = $derived(designerOpen && designerDirty);

    /** The one leave prompt says what would be lost: the page, the slides, or both. */
    const leaveDescription = $derived(
        view.dirty && slidesDirty
            ? 'This page and some slides have changes that have not been saved. Leaving will lose them.'
            : slidesDirty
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

    async function setRole(assigned: boolean) {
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

    const focusSection = (key: string) =>
        tick().then(() => document.querySelector<HTMLElement>(`[data-section-key="${key}"]`)?.focus());
    /** After a move from the handle keys, focus stays on the handle so the arrows keep moving the section. */
    const focusHandle = (key: string) =>
        tick().then(() => document.querySelector<HTMLElement>(`[data-section-handle="${key}"]`)?.focus());

    function addSection(type: SectionType) {
        const result = session.add(type);
        if (result.status === 'full') toast.error('This page has as many sections as a page can hold.');
        else if (result.status === 'not-allowed') toast.error('That section belongs on a Department page.');
        else {
            status = 'Section added at the end.';
            void focusSection(result.key);
        }
    }

    /** One move is one undo step, whether it came from the up/down buttons, the handle keys or a drop. */
    function moveSection(key: string, index: number, via: 'button' | 'handle' | 'drag' = 'button') {
        session.move(key, index);
        status = `Section moved to position ${index + 1}.`;
        void (via === 'handle' ? focusHandle(key) : focusSection(key));
    }

    function removeSection(key: string) {
        const remove = () => {
            session.remove(key);
            status = 'Section removed. Undo brings it back.';
            void tick().then(() => document.getElementById('sections-heading')?.focus());
        };
        // Removing the expanded carousel section unmounts its Slide designer.
        if (key === view.expandedKey) confirmLeaveDesigner(remove);
        else remove();
    }

    /** Expanding another row, or collapsing, unmounts the open Slide designer (only one row is expanded). */
    function expandSection(key: string | null) {
        if (key === view.expandedKey) return;
        confirmLeaveDesigner(() => session.expand(key));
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

    /** Enter in a one-line field does not save the Page: only the Save button does. */
    function onFormKeydown(event: KeyboardEvent) {
        if (event.key === 'Enter' && event.target instanceof HTMLInputElement) event.preventDefault();
    }

    /** Page-level undo and redo. Fields, dialogs and the nested editors (Block editor, Slide designer) keep their own. */
    function onKeydown(event: KeyboardEvent) {
        if (event.defaultPrevented) return;
        const target = event.target;
        // A checkbox has no undo of its own: the keys stay with the Page after one is toggled.
        const toggle = target instanceof HTMLInputElement && (target.type === 'checkbox' || target.type === 'radio');
        if (isTypingTarget(target) && !toggle) return;
        if (target instanceof Element && target.closest(NESTED_EDITOR_SELECTOR)) return;
        const action = undoRedoOf(event);
        if (!action) return;
        event.preventDefault();
        if (action === 'undo') session.undo();
        else session.redo();
    }
</script>

<svelte:window onkeydown={onKeydown} />

<p class="sr-only" role="status">{status}</p>

<!-- The form only catches Enter bubbling up from its own one-line fields; it is never a key target itself. -->
<!-- svelte-ignore a11y_no_noninteractive_element_interactions -->
<form method="post" onsubmit={save} onkeydown={onFormKeydown} data-unsaved-own novalidate class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2">
            <button type="button" class={secondaryButtonClass} disabled={!view.canUndo} onclick={() => session.undo()}>
                <Undo2 class="h-4 w-4" aria-hidden="true" /> Undo
            </button>
            <button type="button" class={secondaryButtonClass} disabled={!view.canRedo} onclick={() => session.redo()}>
                <Redo2 class="h-4 w-4" aria-hidden="true" /> Redo
            </button>
        </div>
        <div class="flex items-center gap-2">
            {#if view.id !== null}
                <a href="/admin/pages/{view.id}/preview" target="_blank" rel="noopener" class={secondaryButtonClass}>
                    <ExternalLink class="h-4 w-4" aria-hidden="true" /> Preview saved page
                    <span class="sr-only">(opens in new tab)</span>
                </a>
            {/if}
            <a href="/admin/pages" class={secondaryButtonClass}>Cancel</a>
            <button type="submit" disabled={view.saving} class={primaryButtonClass}>
                {#if view.saving}
                    <Loader2 class="h-4 w-4 animate-spin" aria-hidden="true" /> Saving…
                {:else}
                    <Save class="h-4 w-4" aria-hidden="true" /> {view.id === null ? 'Create page' : 'Save page'}
                {/if}
            </button>
        </div>
    </div>

    {#if view.message}
        <p
            class="rounded-lg border border-destructive/30 bg-destructive/10 px-3 py-2 text-sm text-destructive"
            role="alert"
        >
            {view.message}
            {#if view.errors.sections}<span class="block">{view.errors.sections}</span>{/if}
        </p>
    {/if}

    <PageSettings
        fields={view.fields}
        errors={view.errors}
        {departmentField}
        isNew={view.id === null}
        imageUrl={view.imageUrl}
        {imageKey}
        onfield={(name, value) => session.setField(name, value)}
        onimage={(file) => session.chooseImage(file)}
        onremoveimage={() => session.removeImage()}
    />

    {#if view.id !== null}
        <div class="{cardClass} flex flex-wrap items-center justify-between gap-3 p-5">
            <div class="text-sm">
                {#if role}
                    <p class="font-semibold text-foreground">This page is the {roleName}.</p>
                    <p class="text-muted-foreground">Visitors see it at {roleAddress}.</p>
                {:else}
                    <p class="font-semibold text-foreground">Use this page as the {roleName}</p>
                    <p class="text-muted-foreground">
                        It is then shown at {roleAddress}. Publish and save the page first.
                    </p>
                {/if}
            </div>
            {#if role}
                <button
                    type="button"
                    class={secondaryButtonClass}
                    disabled={roleBusy || view.dirty || slidesDirty}
                    onclick={() => setRole(false)}
                >
                    Stop using as the {roleName}
                </button>
            {:else}
                <button
                    type="button"
                    class={secondaryButtonClass}
                    disabled={roleBusy || view.dirty || slidesDirty || savedStatus !== 'published'}
                    onclick={() => setRole(true)}
                >
                    Use as the {roleName}
                </button>
            {/if}
        </div>
    {/if}

    {#if view.previews.needsHeading}
        <p class="text-sm text-muted-foreground">
            The page prints a hidden heading: “{view.previews.heading}”
        </p>
    {/if}

    <SectionList
        sections={view.sections}
        selectedKey={view.selectedKey}
        expandedKey={view.expandedKey}
        allowedTypes={view.allowedTypes}
        full={view.full}
        onselect={(key) => session.select(key)}
        onexpand={expandSection}
        onmove={moveSection}
        onremove={removeSection}
        onenabled={(key, enabled) => session.setEnabled(key, enabled)}
        onadd={addSection}
    >
        {#snippet body({ section, index, selected, expanded })}
            {#if expanded && section.type === 'carousel'}
                <!-- The one expanded carousel row hosts the Slide designer; its Slides save on their own (`carousels.*`). -->
                <CarouselPanel
                    {slides}
                    {departmentField}
                    {loadedDepartmentId}
                    currentDepartmentId={view.fields.departmentId}
                    {savedDepartmentId}
                    pageDirty={view.dirty || slidesDirty}
                    ondirty={(dirty) => (designerDirty = dirty)}
                />
            {:else if section.type === 'rich'}
                <!-- Every Rich content section keeps its own Block editor, mounted as long as its row exists. -->
                <BlockEditor
                    bind:value={() => section.content, (value) => session.setContent(section.key, value)}
                    id="section-{section.key}"
                    label="Content of section {index + 1}"
                    error={section.errors.content ?? ''}
                    context="section"
                />
            {:else}
                <!-- Every other row shows its live preview; the selected one also shows its settings above it. -->
                <div class="space-y-4">
                    {#if selected}
                        <SectionSettings
                            {section}
                            departmentId={view.fields.departmentId}
                            onpatch={(patch, coalesceKey) => session.patchSettings(section.key, patch, coalesceKey)}
                        />
                    {/if}
                    <SectionPreview {section} previews={view.previews} />
                </div>
            {/if}
        {/snippet}
    </SectionList>
</form>

<UnsavedChangesGuard dirty={view.dirty || slidesDirty} description={leaveDescription} />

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
