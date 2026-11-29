import { describe, expect, it } from 'vitest';
import {
    PREVIEW_DEBOUNCE_MS,
    PagePreviews,
    type PagePreviewInput,
    type PagePreviewResult,
    type Scheduler,
} from './page-preview';
import type { PortResult } from './slide-designer-session';

/** A scheduler that runs nothing until `flush`; `delays()` lists the waits of the jobs still pending. */
function fakeScheduler() {
    const jobs: { run: () => void; ms: number; cancelled: boolean }[] = [];
    const schedule: Scheduler = (run, ms) => {
        const job = { run, ms, cancelled: false };
        jobs.push(job);
        return () => (job.cancelled = true);
    };
    const pending = () => jobs.filter((job) => !job.cancelled);
    return {
        schedule,
        delays: () => pending().map((job) => job.ms),
        flush: () => {
            const due = pending();
            jobs.length = 0;
            for (const job of due) job.run();
        },
    };
}

/** A port whose answers the test releases one by one. */
function heldPort() {
    const sent: PagePreviewInput[] = [];
    const answers: ((result: PortResult<PagePreviewResult>) => void)[] = [];
    return {
        sent,
        port: {
            preview(input: PagePreviewInput) {
                sent.push(input);
                return new Promise<PortResult<PagePreviewResult>>((resolve) => answers.push(resolve));
            },
        },
        answer: (index: number, result: PortResult<PagePreviewResult>) => answers[index](result),
    };
}

const settle = () => new Promise((resolve) => setTimeout(resolve, 0));

const input = (title: string): PagePreviewInput => ({
    id: null,
    title: 'Page',
    departmentId: null,
    sections: [
        {
            key: 'k1',
            type: 'banner',
            enabled: true,
            settings: { eyebrow: null, title, lead: null, departmentIntro: false },
        },
    ],
});

const answer = (html: string): PortResult<PagePreviewResult> => ({
    ok: true,
    data: { heading: 'Page', needsHeading: false, sections: [{ key: 'k1', html }] },
});

function setup() {
    const scheduler = fakeScheduler();
    const port = heldPort();
    let changes = 0;
    const previews = new PagePreviews({ port: port.port, schedule: scheduler.schedule, onchange: () => changes++ });
    return { previews, scheduler, ...port, changes: () => changes };
}

describe('PagePreviews', () => {
    it('sends the first input on the next tick, then coalesces changes into one debounced send', async () => {
        const { previews, scheduler, sent, answer: reply } = setup();
        previews.update(input('A'));
        expect(scheduler.delays()).toEqual([0]);
        expect(previews.view.status).toBe('loading');
        scheduler.flush();
        reply(0, answer('<h1>A</h1>'));
        await settle();
        expect(previews.view).toMatchObject({ status: 'ready', html: { k1: '<h1>A</h1>' }, heading: 'Page' });

        previews.update(input('B'));
        previews.update(input('BC'));
        previews.update(input('BCD'));
        expect(scheduler.delays()).toEqual([PREVIEW_DEBOUNCE_MS]);
        scheduler.flush();
        expect(sent.map((one) => one.sections[0].settings)).toMatchObject([{ title: 'A' }, { title: 'BCD' }]);
    });

    it('sends nothing for an input equal to the last one sent', async () => {
        const { previews, scheduler, sent, answer: reply } = setup();
        previews.update(input('A'));
        scheduler.flush();
        reply(0, answer('<h1>A</h1>'));
        await settle();
        const view = previews.view;

        previews.update(input('A'));
        expect(scheduler.delays()).toEqual([]);
        expect(previews.view).toBe(view);
        // A change taken back before the debounce ends sends nothing either.
        previews.update(input('B'));
        previews.update(input('A'));
        expect(scheduler.delays()).toEqual([]);
        expect(previews.view.status).toBe('ready');
        expect(sent).toHaveLength(1);
    });

    it('discards the answer to a request that a later one replaced', async () => {
        const { previews, scheduler, answer: reply, changes } = setup();
        previews.update(input('A'));
        scheduler.flush();
        previews.update(input('B'));
        scheduler.flush();
        reply(1, answer('<h1>B</h1>'));
        await settle();
        const seen = changes();
        reply(0, answer('<h1>A</h1>'));
        await settle();
        expect(previews.view).toMatchObject({ status: 'ready', html: { k1: '<h1>B</h1>' } });
        expect(changes()).toBe(seen);
    });

    it('keeps the last good HTML when a request fails', async () => {
        const { previews, scheduler, answer: reply } = setup();
        previews.update(input('A'));
        scheduler.flush();
        reply(0, answer('<h1>A</h1>'));
        await settle();
        previews.update(input('B'));
        scheduler.flush();
        reply(1, { ok: false, message: 'Some fields need your attention.', fields: {} });
        await settle();
        expect(previews.view).toMatchObject({
            status: 'failed',
            message: 'Some fields need your attention.',
            html: { k1: '<h1>A</h1>' },
        });
    });

    it('`refresh` sends the latest input again at once, even when it was sent before', async () => {
        const { previews, scheduler, sent, answer: reply } = setup();
        previews.refresh();
        expect(sent).toHaveLength(0);
        previews.update(input('A'));
        scheduler.flush();
        reply(0, answer('<h1>A</h1>'));
        await settle();

        previews.refresh();
        expect(sent).toHaveLength(2);
        expect(sent[1]).toEqual(input('A'));
        expect(previews.view.status).toBe('loading');
        // A waiting send is replaced by the refresh, not added to it.
        previews.update(input('B'));
        previews.refresh();
        expect(scheduler.delays()).toEqual([]);
        expect(sent).toHaveLength(3);
    });

    it('ignores answers after `dispose` and sends nothing more', async () => {
        const { previews, scheduler, sent, answer: reply, changes } = setup();
        previews.update(input('A'));
        scheduler.flush();
        previews.dispose();
        reply(0, answer('<h1>A</h1>'));
        await settle();
        previews.update(input('B'));
        previews.refresh();
        expect(scheduler.delays()).toEqual([]);
        expect(sent).toHaveLength(1);
        expect(changes()).toBe(1);
    });
});
