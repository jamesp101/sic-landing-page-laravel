import { describe, expect, it } from 'vitest';
import { IDLE_QUEUE_VIEW, PREVIEW_DEBOUNCE_MS, PreviewQueue, type Scheduler } from './preview-queue';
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

type Input = { text: string };

function setup() {
    const scheduler = fakeScheduler();
    const sent: Input[] = [];
    const answers: ((result: PortResult<string>) => void)[] = [];
    let changes = 0;
    const queue = new PreviewQueue<Input, string>({
        send: (input) => {
            sent.push(input);
            return new Promise((resolve) => answers.push(resolve));
        },
        onchange: () => changes++,
        schedule: scheduler.schedule,
    });
    return {
        queue,
        scheduler,
        sent,
        reply: (index: number, result: PortResult<string>) => answers[index](result),
        changes: () => changes,
    };
}

const ok = (data: string): PortResult<string> => ({ ok: true, data });
const settle = () => new Promise((resolve) => setTimeout(resolve, 0));

describe('PreviewQueue', () => {
    it('starts idle, sends the first input on the next tick and debounces the later ones into one send', async () => {
        const { queue, scheduler, sent, reply } = setup();
        expect(queue.view).toBe(IDLE_QUEUE_VIEW);
        queue.update({ text: 'A' });
        expect(scheduler.delays()).toEqual([0]);
        expect(queue.view.status).toBe('loading');
        scheduler.flush();
        reply(0, ok('a'));
        await settle();
        expect(queue.view).toEqual({ status: 'ready', result: 'a', message: '' });

        queue.update({ text: 'B' });
        queue.update({ text: 'BC' });
        expect(scheduler.delays()).toEqual([PREVIEW_DEBOUNCE_MS]);
        scheduler.flush();
        expect(sent).toEqual([{ text: 'A' }, { text: 'BC' }]);
    });

    it('sends nothing for an input equal to the last one sent and keeps its view object', async () => {
        const { queue, scheduler, sent, reply } = setup();
        queue.update({ text: 'A' });
        scheduler.flush();
        reply(0, ok('a'));
        await settle();
        const view = queue.view;
        queue.update({ text: 'A' });
        expect(queue.view).toBe(view);
        queue.update({ text: 'B' });
        queue.update({ text: 'A' });
        expect(scheduler.delays()).toEqual([]);
        expect(queue.view.status).toBe('ready');
        expect(sent).toHaveLength(1);
    });

    it('takes only the answer to the latest request and keeps the last good one on a failure', async () => {
        const { queue, scheduler, reply, changes } = setup();
        queue.update({ text: 'A' });
        scheduler.flush();
        queue.update({ text: 'B' });
        scheduler.flush();
        reply(1, ok('b'));
        await settle();
        const seen = changes();
        reply(0, ok('a'));
        await settle();
        expect(queue.view.result).toBe('b');
        expect(changes()).toBe(seen);

        queue.update({ text: 'C' });
        scheduler.flush();
        reply(2, { ok: false, message: 'Refused.', fields: {} });
        await settle();
        expect(queue.view).toEqual({ status: 'failed', result: 'b', message: 'Refused.' });
    });

    it('reports a rejected request as a failure', async () => {
        const scheduler = fakeScheduler();
        const queue = new PreviewQueue<Input, string>({
            send: () => Promise.reject(new Error('offline')),
            onchange: () => {},
            schedule: scheduler.schedule,
        });
        queue.update({ text: 'A' });
        scheduler.flush();
        await settle();
        expect(queue.view).toEqual({ status: 'failed', result: null, message: 'The preview could not be loaded.' });
    });

    it('`refresh` re-sends the latest input at once, replacing a waiting send', async () => {
        const { queue, scheduler, sent, reply } = setup();
        queue.refresh();
        expect(sent).toHaveLength(0);
        queue.update({ text: 'A' });
        scheduler.flush();
        reply(0, ok('a'));
        await settle();
        queue.update({ text: 'B' });
        queue.refresh();
        expect(scheduler.delays()).toEqual([]);
        expect(sent).toEqual([{ text: 'A' }, { text: 'B' }]);
    });

    it('`clear` forgets the answers, ignores the one still coming and sends the next input at once', async () => {
        const { queue, scheduler, sent, reply, changes } = setup();
        queue.update({ text: 'A' });
        scheduler.flush();
        reply(0, ok('a'));
        await settle();
        queue.update({ text: 'B' });
        scheduler.flush();
        queue.clear();
        expect(queue.view).toBe(IDLE_QUEUE_VIEW);
        const seen = changes();
        reply(1, ok('b'));
        await settle();
        expect(queue.view).toBe(IDLE_QUEUE_VIEW);
        expect(changes()).toBe(seen);

        // The same input as the last one sent goes out again: nothing was kept.
        queue.update({ text: 'B' });
        expect(scheduler.delays()).toEqual([0]);
        scheduler.flush();
        expect(sent).toEqual([{ text: 'A' }, { text: 'B' }, { text: 'B' }]);
    });

    it('ignores answers after `dispose` and sends nothing more', async () => {
        const { queue, scheduler, sent, reply, changes } = setup();
        queue.update({ text: 'A' });
        scheduler.flush();
        queue.dispose();
        reply(0, ok('a'));
        await settle();
        queue.update({ text: 'B' });
        queue.refresh();
        expect(scheduler.delays()).toEqual([]);
        expect(sent).toHaveLength(1);
        expect(changes()).toBe(1);
    });
});
