/**
 * The page editor's editing session: the Page's fields, its sections in display order, the selected section, the
 * one expanded section, undo history and dirty state, plus the commands that change them and the save. Plain
 * TypeScript (no runes, no DOM): the component subscribes with `onchange`, renders `view` and keeps focus, toasts and
 * navigation.
 *
 * Undo covers the structure of the Page: which sections exist, their order, whether each is shown and its
 * settings. The Rich content of a section is not an undo step: its Block editor keeps its own history, and the
 * content of a section survives being removed and brought back. The Page's own fields (title, slug, …) are plain
 * form fields outside the history.
 *
 * Invariants: section keys are unique and never reused; the selected and the expanded section always exist in the
 * current list; every Rich content section is always editable; at most one expandable section is expanded, and only
 * a type in EXPANDABLE_TYPES can be; a Page holds at most MAX_SECTIONS sections; a type only a Department's Page may
 * hold cannot be added to a Main site Page.
 */
import {
    SECTION_LABELS,
    SECTION_TYPES,
    defaultSettings,
    departmentOnly,
    hasContent,
    normaliseSettings,
    type SectionSettings,
    type SectionType,
} from './page-sections';
import {
    IDLE_PREVIEW,
    PagePreviews,
    type PagePreviewInput,
    type PreviewPort,
    type PreviewView,
    type Scheduler,
} from './page-preview';
import type { ObjectUrls, PortResult } from './slide-designer-session';
import { slugify } from './slug';
import { commit, createHistory, redo, undo, type UndoHistory } from './undo-history';

/** Same limit as the server (App\Pages\SectionInput::MAX_SECTIONS). */
export const MAX_SECTIONS = 40;

/**
 * Section types whose row expands to a panel in the section list: a carousel row holds the Slide designer. A Rich
 * content section is always open, so it is not one.
 */
export const EXPANDABLE_TYPES: readonly SectionType[] = ['carousel'];

export function expandable(type: SectionType): boolean {
    return EXPANDABLE_TYPES.includes(type);
}

export type PageStatus = 'draft' | 'published';

/** The Page's own fields. */
export interface PageFields {
    title: string;
    slug: string;
    status: PageStatus;
    /** null = Main site. */
    departmentId: number | null;
    seoTitle: string;
    seoDescription: string;
}

/** What the history holds for one section. */
interface SectionItem {
    key: string;
    type: SectionType;
    enabled: boolean;
    settings: SectionSettings;
}

/** One section as the component renders it. */
export interface EditorSection extends SectionItem {
    /** null until the section has been saved. */
    id: number | null;
    label: string;
    /** Rich content (`''` for a type that carries none). */
    content: string;
    /** True for a section its Page's scope cannot hold (an Org chart on a Main site Page): the server refuses the save. */
    misplaced: boolean;
    /** Messages of the last refused save, by path under the section (`type`, `settings.title`, `content`). */
    errors: Record<string, string>;
}

/** A stored Page as the session starts from it. */
export interface InitialPage extends PageFields {
    id: number;
    imageUrl: string | null;
    sections: { id: number; type: SectionType; enabled: boolean; settings: unknown; content: string }[];
}

export interface PageSave extends PageFields {
    /** null creates the Page. */
    id: number | null;
    image: File | null;
    removeImage: boolean;
    sections: {
        id: number | null;
        type: SectionType;
        enabled: boolean;
        settings: SectionSettings;
        content: string | null;
    }[];
}

/** What a save answers: the Page's id and stored slug, its image, and the ids of its sections in the order sent. */
export interface PageSaved {
    id: number;
    slug: string;
    imageUrl: string | null;
    sections: number[];
}

export interface PagePort {
    save(input: PageSave): Promise<PortResult<PageSaved>>;
}

export interface PageEditorOptions {
    /** The Page to edit; null starts a new one. */
    page: InitialPage | null;
    /** Scope a new Page starts in (null = Main site). */
    departmentId: number | null;
    port: PagePort;
    /** Live section previews (`pages.preview`); without it `view.previews` stays idle. */
    preview?: { port: PreviewPort; schedule?: Scheduler };
    objectUrls: ObjectUrls;
    /** Called after every change of `view`. */
    onchange: () => void;
    clock?: () => number;
    newKey?: () => string;
}

export interface PageEditorView {
    /** null until the Page has been saved once. */
    id: number | null;
    fields: PageFields;
    sections: EditorSection[];
    selectedKey: string | null;
    selected: EditorSection | null;
    /** The one expanded section (an expandable type), else null. */
    expandedKey: string | null;
    /** Section types the Page's scope may hold, in palette order. */
    allowedTypes: SectionType[];
    full: boolean;
    /** The chosen image's preview, else the stored image, else null. */
    imageUrl: string | null;
    canUndo: boolean;
    canRedo: boolean;
    dirty: boolean;
    saving: boolean;
    /** Message of the last refused save (`''` when there is none). */
    message: string;
    /** Messages of the last refused save for the Page's own fields (`title`, `slug`, `image`, `sections`, …). */
    errors: Record<string, string>;
    /** The server-printed preview of each section (idle when the session has no preview port). */
    previews: PreviewView;
}

export type AddResult = { status: 'added'; key: string } | { status: 'full' } | { status: 'not-allowed' };

export type SaveResult =
    { status: 'saved'; id: number; created: boolean } | { status: 'failed'; message: string } | { status: 'busy' };

export class PageEditorSession {
    #id: number | null;
    #fields: PageFields;
    /** False while the slug still follows the title (a new Page whose slug was not typed). */
    #slugEdited: boolean;
    #history: UndoHistory<SectionItem[]>;
    /** Saved id by section key. A section brought back by undo after a save that deleted it has none. */
    #ids = new Map<string, number>();
    /** Rich content by section key, kept for removed sections too so undo can bring them back whole. */
    #content = new Map<string, string>();
    #selectedKey: string | null = null;
    #expandedKey: string | null = null;
    #storedImageUrl: string | null;
    #file: File | null = null;
    #previewUrl: string | null = null;
    #removeImage = false;
    #saving = false;
    #message = '';
    #errors: Record<string, string> = {};
    /** Section keys in the order of the last refused save: `sections.<index>.…` errors point into it. */
    #errorKeys: string[] = [];
    #baseline: string;
    #count = 0;
    #previews: PagePreviews | null = null;
    #view: PageEditorView;

    constructor(private readonly options: PageEditorOptions) {
        const page = options.page;
        this.#id = page?.id ?? null;
        this.#fields = {
            title: page?.title ?? '',
            slug: page?.slug ?? '',
            status: page?.status ?? 'draft',
            departmentId: page ? page.departmentId : options.departmentId,
            seoTitle: page?.seoTitle ?? '',
            seoDescription: page?.seoDescription ?? '',
        };
        this.#slugEdited = page !== null;
        this.#storedImageUrl = page?.imageUrl ?? null;
        const items = (page?.sections ?? []).map((section): SectionItem => {
            const key = this.#newKey();
            this.#ids.set(key, section.id);
            this.#content.set(key, section.content);
            return {
                key,
                type: section.type,
                enabled: section.enabled,
                settings: normaliseSettings(section.type, section.settings),
            };
        });
        this.#history = createHistory(items);
        this.#baseline = this.#serialize();
        if (options.preview) {
            this.#previews = new PagePreviews({
                port: options.preview.port,
                schedule: options.preview.schedule,
                onchange: () => this.#render(),
            });
            this.#previews.update(this.previewInput());
        }
        this.#view = this.#snapshot();
    }

    get view(): PageEditorView {
        return this.#view;
    }

    /** Releases the object URL of an unsaved image choice and stops the previews. */
    dispose(): void {
        if (this.#previewUrl) this.options.objectUrls.revoke(this.#previewUrl);
        this.#previews?.dispose();
    }

    /** What the section previews are made from: the Page as edited, every section in order, without Rich content. */
    previewInput(): PagePreviewInput {
        return {
            id: this.#id,
            title: this.#fields.title,
            departmentId: this.#fields.departmentId,
            sections: this.#history.present.map((item) => ({
                key: item.key,
                type: item.type,
                enabled: item.enabled,
                settings: normaliseSettings(item.type, item.settings),
            })),
        };
    }

    // --------------------------------------------------------------- Page fields

    /** Edits one of the Page's fields. A new Page's slug follows its title until the slug is typed. */
    setField<K extends keyof PageFields>(name: K, value: PageFields[K]): void {
        this.#fields = { ...this.#fields, [name]: value };
        if (name === 'slug') this.#slugEdited = true;
        if (name === 'title' && !this.#slugEdited) this.#fields.slug = slugify(this.#fields.title);
        this.#publish();
    }

    /** Chooses a replacement image (null takes the choice back). */
    chooseImage(file: File | null): void {
        if (this.#previewUrl) this.options.objectUrls.revoke(this.#previewUrl);
        this.#file = file;
        this.#previewUrl = file ? this.options.objectUrls.create(file) : null;
        if (file) this.#removeImage = false;
        this.#publish();
    }

    /** Removes the Page's image, stored or chosen. */
    removeImage(): void {
        if (this.#previewUrl) this.options.objectUrls.revoke(this.#previewUrl);
        this.#file = null;
        this.#previewUrl = null;
        this.#removeImage = this.#storedImageUrl !== null;
        this.#publish();
    }

    // ------------------------------------------------------------------ selection

    /** Selects a section; an unknown key (or null) clears the selection. */
    select(key: string | null): void {
        this.#selectedKey = key;
        this.#publish();
    }

    /**
     * Expands an expandable section's row (and selects it); null, an unknown key or another type collapses. Not an
     * undo step.
     */
    expand(key: string | null): void {
        const section = this.#history.present.find((item) => item.key === key);
        const next = section && expandable(section.type) ? section.key : null;
        // A collapsed carousel's Slides may have changed through its designer (`carousels.*`): preview it again.
        const collapsed = this.#expandedKey !== null && this.#expandedKey !== next;
        this.#expandedKey = next;
        if (this.#expandedKey) this.#selectedKey = this.#expandedKey;
        this.#publish(collapsed);
    }

    // ------------------------------------------------------------- section edits

    /** Adds a section of `type` at `index` (the end by default) and selects it. */
    add(type: SectionType, index?: number): AddResult {
        const sections = this.#history.present;
        if (sections.length >= MAX_SECTIONS) return { status: 'full' };
        if (!this.#allowed(type)) return { status: 'not-allowed' };
        const key = this.#newKey();
        const at = Math.max(0, Math.min(sections.length, index ?? sections.length));
        const item: SectionItem = { key, type, enabled: true, settings: defaultSettings(type) };
        this.#selectedKey = key;
        this.#apply([...sections.slice(0, at), item, ...sections.slice(at)]);
        return { status: 'added', key };
    }

    /** Removes a section. Its Rich content is kept, so undo brings the section back whole. */
    remove(key: string): void {
        const sections = this.#history.present;
        if (!sections.some((item) => item.key === key)) return;
        this.#apply(sections.filter((item) => item.key !== key));
    }

    /** Moves a section to `index` of the list. */
    move(key: string, index: number): void {
        const sections = this.#history.present;
        const from = sections.findIndex((item) => item.key === key);
        const to = Math.max(0, Math.min(sections.length - 1, index));
        if (from < 0 || from === to) return;
        const next = sections.filter((item) => item.key !== key);
        next.splice(to, 0, sections[from]);
        this.#apply(next);
    }

    /** Shows or hides a section on the public Page. */
    setEnabled(key: string, enabled: boolean): void {
        this.#patch(key, (item) => (item.enabled === enabled ? item : { ...item, enabled }));
    }

    /** Edits a section's settings as typed (they are normalised when saved). Same `coalesceKey` edits merge into one undo step. */
    patchSettings(key: string, patch: Record<string, unknown>, coalesceKey?: string): void {
        this.#patch(
            key,
            (item) => ({ ...item, settings: { ...item.settings, ...patch } as SectionSettings }),
            coalesceKey ? `${key}:${coalesceKey}` : undefined,
        );
    }

    /** Stores a section's Rich content as its Block editor reports it. Not an undo step. */
    setContent(key: string, content: string): void {
        if (this.#content.get(key) === content) return;
        this.#content.set(key, content);
        this.#publish();
    }

    undo(): void {
        this.#history = undo(this.#history);
        this.#publish();
    }

    redo(): void {
        this.#history = redo(this.#history);
        this.#publish();
    }

    // ----------------------------------------------------------------------- save

    /** Saves the Page with all its sections. A refusal keeps every edit and puts its messages in `view`. */
    async save(): Promise<SaveResult> {
        if (this.#saving) return { status: 'busy' };
        const sections = this.#history.present;
        const keys = sections.map((item) => item.key);
        const sent = this.#serialize();
        const sentFile = this.#file;
        const sentRemove = this.#removeImage;
        const sentSlug = this.#fields.slug;
        const created = this.#id === null;
        this.#saving = true;
        this.#message = '';
        this.#errors = {};
        this.#errorKeys = [];
        this.#publish();

        const result = await this.options.port.save({
            ...this.#fields,
            id: this.#id,
            image: this.#file,
            removeImage: this.#removeImage,
            sections: sections.map((item) => ({
                id: this.#ids.get(item.key) ?? null,
                type: item.type,
                enabled: item.enabled,
                settings: normaliseSettings(item.type, item.settings),
                content: hasContent(item.type) ? (this.#content.get(item.key) ?? '') : null,
            })),
        });

        this.#saving = false;
        if (!result.ok) {
            this.#message = result.message;
            this.#errors = result.fields;
            this.#errorKeys = keys;
            this.#publish();
            return { status: 'failed', message: result.message };
        }

        this.#id = result.data.id;
        this.#ids = new Map(keys.map((key, index) => [key, result.data.sections[index]]));
        this.#storedImageUrl = result.data.imageUrl;
        // What was sent is saved. Anything changed while the save was under way stays as it is, and unsaved.
        if (this.#file === sentFile) {
            if (this.#previewUrl) this.options.objectUrls.revoke(this.#previewUrl);
            this.#file = null;
            this.#previewUrl = null;
        }
        if (this.#removeImage === sentRemove) this.#removeImage = false;
        if (this.#fields.slug === sentSlug) this.#fields = { ...this.#fields, slug: result.data.slug };
        this.#slugEdited = true;
        const saved = JSON.parse(sent) as { fields: PageFields; image: boolean; removeImage: boolean };
        this.#baseline = JSON.stringify({
            ...saved,
            fields: { ...saved.fields, slug: result.data.slug },
            image: false,
            removeImage: false,
        });
        this.#publish(true);
        return { status: 'saved', id: result.data.id, created };
    }

    // ------------------------------------------------------------------- internals

    #newKey(): string {
        return this.options.newKey?.() ?? `section-${++this.#count}`;
    }

    #now(): number {
        return this.options.clock?.() ?? Date.now();
    }

    #allowed(type: SectionType): boolean {
        return this.#fields.departmentId !== null || !departmentOnly(type);
    }

    #apply(next: SectionItem[], coalesceKey?: string): void {
        this.#history = commit(this.#history, next, coalesceKey ?? null, this.#now());
        this.#publish();
    }

    #patch(key: string, change: (item: SectionItem) => SectionItem, coalesceKey?: string): void {
        const sections = this.#history.present;
        const index = sections.findIndex((item) => item.key === key);
        if (index < 0) return;
        const changed = change(sections[index]);
        if (changed === sections[index]) return;
        this.#apply(
            sections.map((item, at) => (at === index ? changed : item)),
            coalesceKey,
        );
    }

    /** Everything a save would send, as one string: the dirty check compares it with the last saved one. */
    #serialize(): string {
        return JSON.stringify({
            fields: this.#fields,
            image: this.#file !== null,
            removeImage: this.#removeImage,
            sections: this.#history.present.map((item) => ({
                key: item.key,
                type: item.type,
                enabled: item.enabled,
                settings: normaliseSettings(item.type, item.settings),
                content: hasContent(item.type) ? (this.#content.get(item.key) ?? '') : null,
            })),
        });
    }

    /** Settles the selection, hands the previews the latest input (re-sending it when `refreshPreviews`) and renders. */
    #publish(refreshPreviews = false): void {
        const keys = new Set(this.#history.present.map((item) => item.key));
        if (this.#selectedKey !== null && !keys.has(this.#selectedKey)) this.#selectedKey = null;
        if (this.#expandedKey !== null && !keys.has(this.#expandedKey)) this.#expandedKey = null;
        if (this.#previews) {
            this.#previews.update(this.previewInput());
            if (refreshPreviews) this.#previews.refresh();
        }
        this.#render();
    }

    #render(): void {
        this.#view = this.#snapshot();
        this.options.onchange();
    }

    #snapshot(): PageEditorView {
        const pageErrors: Record<string, string> = {};
        const sectionErrors = new Map<string, Record<string, string>>();
        for (const [field, text] of Object.entries(this.#errors)) {
            const match = /^sections\.(\d+)\.(.+)$/.exec(field);
            const key = match ? this.#errorKeys[Number(match[1])] : undefined;
            if (match && key !== undefined) sectionErrors.set(key, { ...sectionErrors.get(key), [match[2]]: text });
            else pageErrors[field] = text;
        }
        const sections = this.#history.present.map((item): EditorSection => ({
            ...item,
            id: this.#ids.get(item.key) ?? null,
            label: SECTION_LABELS[item.type],
            content: hasContent(item.type) ? (this.#content.get(item.key) ?? '') : '',
            misplaced: !this.#allowed(item.type),
            errors: sectionErrors.get(item.key) ?? {},
        }));
        const exists = (key: string | null) => (sections.some((section) => section.key === key) ? key : null);
        const selectedKey = exists(this.#selectedKey);
        return {
            id: this.#id,
            fields: this.#fields,
            sections,
            selectedKey,
            selected: sections.find((section) => section.key === selectedKey) ?? null,
            expandedKey: exists(this.#expandedKey),
            allowedTypes: SECTION_TYPES.filter((type) => this.#allowed(type)),
            full: sections.length >= MAX_SECTIONS,
            imageUrl: this.#previewUrl ?? (this.#removeImage ? null : this.#storedImageUrl),
            canUndo: this.#history.past.length > 0,
            canRedo: this.#history.future.length > 0,
            dirty: this.#serialize() !== this.#baseline,
            saving: this.#saving,
            message: this.#message,
            errors: pageErrors,
            previews: this.#previews?.view ?? IDLE_PREVIEW,
        };
    }
}
