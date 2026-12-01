/**
 * The debounced request queue behind the editors' server previews (`PagePreviews` for sections, `BlockPreviews` for
 * the data Blocks of a Page document): it sends the latest input a short while after the last change and keeps the
 * last good answer. Plain TypeScript (no runes, no DOM).
 *
 * Rules: the first input is sent on the next tick, later ones after the debounce delay; an input structurally equal
 * to the last one sent is not sent again (only `refresh()` re-sends it); only the answer to the latest request
 * counts; a failed request keeps the last good answer. `update`, `refresh` and `clear` change `view` without calling
 * `onchange` (the caller reads `view` right after); `onchange` reports the changes that come later (a debounced send
 * starting, an answer arriving). `view` is a new object exactly when something in it changed.
 */
import type { PortResult } from './slide-designer-session';

/** How long the previews wait after the last change before asking the server. */
export const PREVIEW_DEBOUNCE_MS = 400;

/** Runs `run` after `ms` milliseconds; the returned function cancels it. */
export type Scheduler = (run: () => void, ms: number) => () => void;

export interface QueueView<R> {
    /** `loading` while a send waits or runs; `failed` when the latest answer was a refusal. */
    status: 'idle' | 'loading' | 'ready' | 'failed';
    /** The last good answer; null before the first one. */
    result: R | null;
    /** Message of the last failure (`''` when the latest answer was good). */
    message: string;
}

/** The view before any input (and after `clear`). */
export const IDLE_QUEUE_VIEW: QueueView<never> = Object.freeze({ status: 'idle', result: null, message: '' });

export interface PreviewQueueOptions<I, R> {
    send: (input: I) => Promise<PortResult<R>>;
    /** Called after every later change of `view` (not from `update`, `refresh` or `clear`). */
    onchange: () => void;
    schedule?: Scheduler;
    delay?: number;
}

const timeout: Scheduler = (run, ms) => {
    const id = setTimeout(run, ms);
    return () => clearTimeout(id);
};

export class PreviewQueue<I, R> {
    #latest: I | null = null;
    #latestJson = '';
    /** The input of the last request sent, as JSON; null until the first send. */
    #sentJson: string | null = null;
    #cancel: (() => void) | null = null;
    /** Number of the latest request: an answer to any other is stale. */
    #seq = 0;
    #inFlight = false;
    #result: R | null = null;
    #failed = false;
    #message = '';
    #disposed = false;
    #view: QueueView<R> = IDLE_QUEUE_VIEW;

    constructor(private readonly options: PreviewQueueOptions<I, R>) {}

    get view(): QueueView<R> {
        return this.#view;
    }

    /** Takes the latest input. The first one is sent on the next tick; later ones after the debounce delay. */
    update(input: I): void {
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

    /**
     * Forgets the input and every answer: a waiting send is dropped and answers still to come are ignored. The next
     * `update` is sent at once, as the first one was. Used when there is nothing to preview.
     */
    clear(): void {
        if (this.#disposed) return;
        this.#cancel?.();
        this.#cancel = null;
        this.#seq++;
        this.#latest = null;
        this.#latestJson = '';
        this.#sentJson = null;
        this.#inFlight = false;
        this.#result = null;
        this.#failed = false;
        this.#message = '';
        this.#view = IDLE_QUEUE_VIEW;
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
        this.options.send(input).then(
            (result) => this.#answer(seq, result),
            () => this.#answer(seq, { ok: false, message: 'The preview could not be loaded.', fields: {} }),
        );
    }

    #answer(seq: number, result: PortResult<R>): void {
        if (this.#disposed || seq !== this.#seq) return;
        this.#inFlight = false;
        if (result.ok) {
            this.#result = result.data;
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
        this.#view = { status: this.#status(), result: this.#result, message: this.#message };
    }

    #status(): QueueView<R>['status'] {
        if (this.#inFlight || this.#cancel !== null) return 'loading';
        if (this.#failed) return 'failed';
        return this.#result ? 'ready' : 'idle';
    }
}
