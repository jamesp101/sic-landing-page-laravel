/**
 * Live section previews for the page editor: sends the Page's sections (no Rich content) to `pages.preview` a short
 * while after the last change, and keeps the HTML the server printed for each section key. Plain TypeScript (no
 * runes, no DOM): the page editor session owns one and puts its `view` in its own.
 *
 * Rules: an input structurally equal to the last one sent is not sent again (only `refresh()` re-sends it); only the
 * answer to the latest request counts; a failed request keeps the last good HTML. `update` and `refresh` change
 * `view` without calling `onchange` (the caller reads `view` right after); `onchange` reports the changes that come
 * later (a debounced send starting, an answer arriving).
 */
import type { SectionSettings, SectionType } from './page-sections';
import type { PortResult } from './slide-designer-session';

/** How long the previews wait after the last change before asking the server. */
export const PREVIEW_DEBOUNCE_MS = 400;

/** What `pages.preview` takes: the Page as edited, every section in display order, without Rich content. */
export interface PagePreviewInput {
    /** null for a Page not saved yet. */
    id: number | null;
    title: string;
    /** null = Main site. */
    departmentId: number | null;
    sections: { key: string; type: SectionType; enabled: boolean; settings: SectionSettings }[];
}

/** What `pages.preview` answers: the Page heading and the HTML of each previewed section (by key). */
export interface PagePreviewResult {
    heading: string;
    /** True when no section prints the Page's h1, so the page prints a hidden one with `heading`. */
    needsHeading: boolean;
    /** Enabled non-Rich sections only; `html` is `''` when the section prints nothing. */
    sections: { key: string; html: string }[];
}

export interface PreviewPort {
    preview(input: PagePreviewInput): Promise<PortResult<PagePreviewResult>>;
}

/** Runs `run` after `ms` milliseconds; the returned function cancels it. */
export type Scheduler = (run: () => void, ms: number) => () => void;

export interface PreviewView {
    /** `loading` while a send waits or runs; `failed` when the latest answer was a refusal. */
    status: 'idle' | 'loading' | 'ready' | 'failed';
    heading: string;
    needsHeading: boolean;
    /** HTML by section key, from the last good answer. A key with no entry prints nothing. */
    html: Readonly<Record<string, string>>;
    /** Message of the last failure (`''` when the latest answer was good). */
    message: string;
}

export const IDLE_PREVIEW: PreviewView = Object.freeze({
    status: 'idle',
    heading: '',
    needsHeading: false,
    html: Object.freeze({}),
    message: '',
});

export interface PagePreviewsOptions {
    port: PreviewPort;
    /** Called after every later change of `view` (not from `update` or `refresh`). */
    onchange: () => void;
    schedule?: Scheduler;
    delay?: number;
}

const timeout: Scheduler = (run, ms) => {
    const id = setTimeout(run, ms);
    return () => clearTimeout(id);
};

export class PagePreviews {
    #latest: PagePreviewInput | null = null;
    #latestJson = '';
    /** The input of the last request sent, as JSON; null until the first send. */
    #sentJson: string | null = null;
    #cancel: (() => void) | null = null;
    /** Number of the latest request: an answer to any other is stale. */
    #seq = 0;
    #inFlight = false;
    #result: PagePreviewResult | null = null;
    #html: Record<string, string> = {};
    #failed = false;
    #message = '';
    #disposed = false;
    #view: PreviewView = IDLE_PREVIEW;

    constructor(private readonly options: PagePreviewsOptions) {}

    get view(): PreviewView {
        return this.#view;
    }

    /** Takes the latest input. The first one is sent on the next tick; later ones after the debounce delay. */
    update(input: PagePreviewInput): void {
        if (this.#disposed) return;
        const json = JSON.stringify(input);
        this.#latest = input;
        this.#latestJson = json;
        const waiting = this.#cancel !== null;
        this.#cancel?.();
        this.#cancel = null;
        if (json === this.#sentJson) {
            // Back to what was sent: its answer (arrived or coming) is current.
            if (waiting) this.#rebuild();
            return;
        }
        const schedule = this.options.schedule ?? timeout;
        const delay = this.#sentJson === null ? 0 : (this.options.delay ?? PREVIEW_DEBOUNCE_MS);
        this.#cancel = schedule(() => {
            this.#cancel = null;
            this.#send();
            this.options.onchange();
        }, delay);
        this.#rebuild();
    }

    /** Sends the latest input now, even when it equals the last one sent (data the input does not show changed). */
    refresh(): void {
        if (this.#disposed || this.#latest === null) return;
        this.#cancel?.();
        this.#cancel = null;
        this.#send();
    }

    /** Stops any waiting send and ignores answers still to come. */
    dispose(): void {
        this.#disposed = true;
        this.#cancel?.();
        this.#cancel = null;
    }

    #send(): void {
        const input = this.#latest;
        if (input === null) return;
        const seq = ++this.#seq;
        this.#sentJson = this.#latestJson;
        this.#inFlight = true;
        this.#rebuild();
        this.options.port.preview(input).then(
            (result) => this.#answer(seq, result),
            () => this.#answer(seq, { ok: false, message: 'The preview could not be loaded.', fields: {} }),
        );
    }

    #answer(seq: number, result: PortResult<PagePreviewResult>): void {
        if (this.#disposed || seq !== this.#seq) return;
        this.#inFlight = false;
        if (result.ok) {
            this.#result = result.data;
            this.#html = Object.fromEntries(result.data.sections.map((section) => [section.key, section.html]));
            this.#failed = false;
            this.#message = '';
        } else {
            this.#failed = true;
            this.#message = result.message;
        }
        this.#rebuild();
        this.options.onchange();
    }

    #rebuild(): void {
        this.#view = {
            status: this.#status(),
            heading: this.#result?.heading ?? '',
            needsHeading: this.#result?.needsHeading ?? false,
            html: this.#html,
            message: this.#message,
        };
    }

    #status(): PreviewView['status'] {
        if (this.#inFlight || this.#cancel !== null) return 'loading';
        if (this.#failed) return 'failed';
        return this.#result ? 'ready' : 'idle';
    }
}
