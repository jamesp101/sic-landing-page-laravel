/**
 * The page editor's editing session: the Page's fields, its image, its Rich content document as the Block editor
 * reports it, the dirty state and the save. Plain TypeScript (no runes, no DOM): the component subscribes with
 * `onchange`, renders `view` and keeps focus, toasts and navigation.
 *
 * There is no undo here. The Page's own fields (title, slug, …) and its image are plain form fields, and the
 * document's history belongs to the Block editor's own session (`components/admin/editor/session.ts`), the one
 * snapshot engine on the screen.
 *
 * Invariants: the save always sends `content`; the Page is dirty exactly when its fields, image choice or content differ
 * from what was last saved; a new Page's slug follows its title until the slug is typed.
 */
import type { ObjectUrls, PortResult } from './slide-designer-session';
import { slugify } from './slug';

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

/** A stored Page as the session starts from it. */
export interface InitialPage extends PageFields {
    id: number;
    imageUrl: string | null;
    /** The Page's Rich content document as stored (`''` when none). */
    content: string;
}

export interface PageSave extends PageFields {
    /** null creates the Page. */
    id: number | null;
    image: File | null;
    removeImage: boolean;
    /** Always sent: a block document, legacy Markdown or `''` (stored as null). */
    content: string;
}

/** What a save answers: the Page's id, its stored slug and its image. */
export interface PageSaved {
    id: number;
    slug: string;
    imageUrl: string | null;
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
    objectUrls: ObjectUrls;
    /** Called after every change of `view`. */
    onchange: () => void;
}

export interface PageEditorView {
    /** null until the Page has been saved once. */
    id: number | null;
    fields: PageFields;
    /** The document as the Block editor last reported it. */
    content: string;
    /** The chosen image's preview, else the stored image, else null. */
    imageUrl: string | null;
    dirty: boolean;
    saving: boolean;
    /** Message of the last refused save (`''` when there is none). */
    message: string;
    /** Field messages of the last refused save (`title`, `slug`, `image`, `content`, …). */
    errors: Record<string, string>;
}

export type SaveResult =
    { status: 'saved'; id: number; created: boolean } | { status: 'failed'; message: string } | { status: 'busy' };

export class PageEditorSession {
    #id: number | null;
    #fields: PageFields;
    /** False while the slug still follows the title (a new Page whose slug was not typed). */
    #slugEdited: boolean;
    #content: string;
    #storedImageUrl: string | null;
    #file: File | null = null;
    #previewUrl: string | null = null;
    #removeImage = false;
    #saving = false;
    #message = '';
    #errors: Record<string, string> = {};
    #baseline: string;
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
        this.#content = page?.content ?? '';
        this.#storedImageUrl = page?.imageUrl ?? null;
        this.#baseline = this.#serialize();
        this.#view = this.#snapshot();
    }

    get view(): PageEditorView {
        return this.#view;
    }

    /** Releases the object URL of an unsaved image choice. */
    dispose(): void {
        if (this.#previewUrl) this.options.objectUrls.revoke(this.#previewUrl);
    }

    /** Edits one of the Page's fields. A new Page's slug follows its title until the slug is typed. */
    setField<K extends keyof PageFields>(name: K, value: PageFields[K]): void {
        this.#fields = { ...this.#fields, [name]: value };
        if (name === 'slug') this.#slugEdited = true;
        if (name === 'title' && !this.#slugEdited) this.#fields.slug = slugify(this.#fields.title);
        this.#render();
    }

    /** Chooses a replacement image (null takes the choice back). */
    chooseImage(file: File | null): void {
        if (this.#previewUrl) this.options.objectUrls.revoke(this.#previewUrl);
        this.#file = file;
        this.#previewUrl = file ? this.options.objectUrls.create(file) : null;
        if (file) this.#removeImage = false;
        this.#render();
    }

    /** Removes the Page's image, stored or chosen. */
    removeImage(): void {
        if (this.#previewUrl) this.options.objectUrls.revoke(this.#previewUrl);
        this.#file = null;
        this.#previewUrl = null;
        this.#removeImage = this.#storedImageUrl !== null;
        this.#render();
    }

    /** Stores the document as the Block editor reports it. Not an undo step (there is none here). */
    setContent(content: string): void {
        if (content === this.#content) return;
        this.#content = content;
        this.#render();
    }

    /** Saves the Page and its document. A refusal keeps every edit and puts its messages in `view`. */
    async save(): Promise<SaveResult> {
        if (this.#saving) return { status: 'busy' };
        const sent = this.#serialize();
        const sentFile = this.#file;
        const sentRemove = this.#removeImage;
        const sentSlug = this.#fields.slug;
        const created = this.#id === null;
        this.#saving = true;
        this.#message = '';
        this.#errors = {};
        this.#render();

        const result = await this.options.port.save({
            ...this.#fields,
            id: this.#id,
            image: this.#file,
            removeImage: this.#removeImage,
            content: this.#content,
        });

        this.#saving = false;
        if (!result.ok) {
            this.#message = result.message;
            this.#errors = result.fields;
            this.#render();
            return { status: 'failed', message: result.message };
        }

        this.#id = result.data.id;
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
        const saved = JSON.parse(sent) as { fields: PageFields; image: boolean; removeImage: boolean; content: string };
        this.#baseline = JSON.stringify({
            ...saved,
            fields: { ...saved.fields, slug: result.data.slug },
            image: false,
            removeImage: false,
        });
        this.#render();
        return { status: 'saved', id: result.data.id, created };
    }

    /** Everything a save would send, as one string: the dirty check compares it with the last saved one. */
    #serialize(): string {
        return JSON.stringify({
            fields: this.#fields,
            image: this.#file !== null,
            removeImage: this.#removeImage,
            content: this.#content,
        });
    }

    #render(): void {
        this.#view = this.#snapshot();
        this.options.onchange();
    }

    #snapshot(): PageEditorView {
        return {
            id: this.#id,
            fields: this.#fields,
            content: this.#content,
            imageUrl: this.#previewUrl ?? (this.#removeImage ? null : this.#storedImageUrl),
            dirty: this.#serialize() !== this.#baseline,
            saving: this.#saving,
            message: this.#message,
            errors: this.#errors,
        };
    }
}
