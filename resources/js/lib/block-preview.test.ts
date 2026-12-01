/**
 * The data Blocks' server previews with a probe type flagged `serverPreview`, added to the real registry objects in
 * the module mock (the probe never reaches the production registry or the parity fixtures).
 */
import { describe, expect, it, vi } from 'vitest';
import {
    BlockPreviews,
    IDLE_BLOCK_PREVIEW,
    blockPreviewInput,
    type BlockPreviewInput,
    type BlockPreviewResult,
    type PageScope,
} from './block-preview';
import type { Scheduler } from './preview-queue';
import type { PortResult } from './slide-designer-session';
import type { Block } from './blocks/types';

vi.mock('./blocks/registry', async (importOriginal) => {
    const registry = await importOriginal<typeof import('./blocks/registry')>();
    const { z } = await import('zod');
    const probe = {
        meta: { label: 'Data probe', group: 'Content', description: 'Test-only data Block.' },
        rootOnly: true,
        serverPreview: true,
        defaults: () => ({ heading: '' }),
        schema: z.object({ heading: z.string().max(300).default('') }),
        html: () => '<p>placeholder</p>',
        text: () => [],
    };
    Object.assign(registry.BLOCK_REGISTRY, { 'data-probe': probe });
    (registry.BLOCK_TYPES as string[]).push('data-probe');
    return { ...registry };
});

const data = (id: string, heading = ''): Block => ({ id, type: 'data-probe', props: { heading } }) as unknown as Block;
const paragraph = (id: string, text: string): Block => ({ id, type: 'paragraph', props: { text } }) as unknown as Block;
const scope = (over: Partial<PageScope> = {}): PageScope => ({ id: 7, title: 'About', departmentId: null, ...over });

function fakeScheduler() {
    const jobs: { run: () => void; ms: number; cancelled: boolean }[] = [];
    const schedule: Scheduler = (run, ms) => {
        const job = { run, ms, cancelled: false };
        jobs.push(job);
        return () => (job.cancelled = true);
    };
    return {
        schedule,
        delays: () => jobs.filter((job) => !job.cancelled).map((job) => job.ms),
        flush: () => {
            const due = jobs.filter((job) => !job.cancelled);
            jobs.length = 0;
            for (const job of due) job.run();
        },
    };
}

function setup() {
    const scheduler = fakeScheduler();
    const sent: BlockPreviewInput[] = [];
    const answers: ((result: PortResult<BlockPreviewResult>) => void)[] = [];
    const previews = new BlockPreviews({
        port: {
            preview(input) {
                sent.push(input);
                return new Promise((resolve) => answers.push(resolve));
            },
        },
        onchange: () => {},
        schedule: scheduler.schedule,
    });
    return { previews, scheduler, sent, reply: (i: number, r: PortResult<BlockPreviewResult>) => answers[i](r) };
}

const answer = (...ids: string[]): PortResult<BlockPreviewResult> => ({
    ok: true,
    data: {
        heading: 'About',
        needsHeading: false,
        blocks: ids.map((id) => ({ id, html: `<div data-block-id="${id}">${id}</div>`, frame: 'bleed' as const })),
    },
});
const settle = () => new Promise((resolve) => setTimeout(resolve, 0));
const sentIds = (input: BlockPreviewInput) =>
    (JSON.parse(input.content) as { blocks: { id: string }[] }).blocks.map((block) => block.id);

describe('blockPreviewInput', () => {
    it('sends only the top-level serverPreview Blocks, in document order, with the scope', () => {
        const input = blockPreviewInput([data('d1'), paragraph('p', 'Words'), data('d2')], scope({ departmentId: 3 }));
        expect(input).toMatchObject({ id: 7, title: 'About', departmentId: 3 });
        expect(sentIds(input!)).toEqual(['d1', 'd2']);
        expect(JSON.parse(input!.content)).toMatchObject({ type: 'sic-blocks', version: 1 });
    });

    it('is null without a data Block', () => {
        expect(blockPreviewInput([paragraph('p', 'Words')], scope())).toBeNull();
        expect(blockPreviewInput([], scope())).toBeNull();
    });
});

describe('BlockPreviews', () => {
    it('keys the answer by Block id', async () => {
        const { previews, scheduler, reply } = setup();
        expect(previews.view).toBe(IDLE_BLOCK_PREVIEW);
        previews.update([data('d1'), data('d2')], scope());
        scheduler.flush();
        reply(0, answer('d1', 'd2'));
        await settle();
        expect(previews.view).toMatchObject({ status: 'ready', heading: 'About', needsHeading: false });
        expect(previews.view.blocks).toEqual({
            d1: { html: '<div data-block-id="d1">d1</div>', frame: 'bleed' },
            d2: { html: '<div data-block-id="d2">d2</div>', frame: 'bleed' },
        });
    });

    it('sends nothing while only a plain Block changes', async () => {
        const { previews, scheduler, sent, reply } = setup();
        previews.update([paragraph('p', 'A'), data('d1')], scope());
        scheduler.flush();
        reply(0, answer('d1'));
        await settle();
        const view = previews.view;
        previews.update([paragraph('p', 'AB'), data('d1')], scope());
        previews.update([paragraph('p', 'ABC'), data('d1')], scope());
        expect(scheduler.delays()).toEqual([]);
        expect(sent).toHaveLength(1);
        expect(previews.view).toBe(view);
    });

    it('sends nothing and drops the entries when the document has no data Block', async () => {
        const { previews, scheduler, sent, reply } = setup();
        previews.update([paragraph('p', 'A')], scope());
        expect(scheduler.delays()).toEqual([]);
        previews.update([data('d1')], scope());
        scheduler.flush();
        reply(0, answer('d1'));
        await settle();
        previews.update([paragraph('p', 'A')], scope());
        expect(previews.view).toBe(IDLE_BLOCK_PREVIEW);
        expect(sent).toHaveLength(1);
    });

    it('re-sends at once when the Department changes, and after the debounce when the title changes', () => {
        const { previews, scheduler, sent } = setup();
        previews.update([data('d1')], scope());
        scheduler.flush();
        previews.update([data('d1')], scope({ departmentId: 4 }));
        expect(sent.map((input) => input.departmentId)).toEqual([null, 4]);
        expect(scheduler.delays()).toEqual([]);
        previews.update([data('d1')], scope({ departmentId: 4, title: 'New title' }));
        expect(sent).toHaveLength(2);
        scheduler.flush();
        expect(sent[2]).toMatchObject({ title: 'New title', departmentId: 4 });
    });

    it('keeps the last good entries when a request fails', async () => {
        const { previews, scheduler, reply } = setup();
        previews.update([data('d1')], scope());
        scheduler.flush();
        reply(0, answer('d1'));
        await settle();
        previews.update([data('d1', 'Changed')], scope());
        scheduler.flush();
        reply(1, { ok: false, message: 'Some fields need your attention.', fields: {} });
        await settle();
        expect(previews.view).toMatchObject({ status: 'failed', message: 'Some fields need your attention.' });
        expect(Object.keys(previews.view.blocks)).toEqual(['d1']);
    });
});
