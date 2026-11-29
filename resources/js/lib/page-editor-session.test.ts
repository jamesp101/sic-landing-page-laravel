import { describe, expect, it } from 'vitest';
import {
    MAX_SECTIONS,
    PageEditorSession,
    expandable,
    type InitialPage,
    type PagePort,
    type PageSave,
    type PageSaved,
} from './page-editor-session';
import type { PagePreviewInput, Scheduler } from './page-preview';
import type { ObjectUrls, PortResult } from './slide-designer-session';

const ok = <T>(data: T): PortResult<T> => ({ ok: true, data });
const refused = (message: string, fields: Record<string, string> = {}): PortResult<never> => ({
    ok: false,
    message,
    fields,
});

function page(extra: Partial<InitialPage> = {}): InitialPage {
    return {
        id: 5,
        title: 'About',
        slug: 'about',
        status: 'published',
        departmentId: null,
        seoTitle: '',
        seoDescription: '',
        imageUrl: null,
        sections: [
            { id: 11, type: 'banner', enabled: true, settings: { title: 'About us' }, content: '' },
            { id: 12, type: 'rich', enabled: true, settings: null, content: 'Founded in 1949.' },
            { id: 13, type: 'posts', enabled: false, settings: { limit: 3 }, content: '' },
        ],
        ...extra,
    };
}

function setup(initial: InitialPage | null = page(), save?: PagePort['save'], departmentId: number | null = null) {
    let now = 0;
    let n = 0;
    let changes = 0;
    const sent: PageSave[] = [];
    const urls = { created: [] as string[], revoked: [] as string[] };
    const objectUrls: ObjectUrls = {
        create: () => {
            const url = `blob:${urls.created.length}`;
            urls.created.push(url);
            return url;
        },
        revoke: (url) => urls.revoked.push(url),
    };
    const answer: PagePort['save'] =
        save ??
        ((input) =>
            Promise.resolve(
                ok<PageSaved>({
                    id: input.id ?? 99,
                    slug: input.slug,
                    imageUrl: input.image ? '/storage/pages/new.webp' : null,
                    sections: input.sections.map((section, index) => section.id ?? 100 + index),
                }),
            ));
    const session = new PageEditorSession({
        page: initial,
        departmentId,
        port: {
            save: (input) => {
                sent.push(input);
                return answer(input);
            },
        },
        objectUrls,
        onchange: () => changes++,
        clock: () => now,
        newKey: () => `k${++n}`,
    });
    return { session, sent, urls, advance: (ms: number) => (now += ms), changes: () => changes };
}

const types = (session: PageEditorSession) => session.view.sections.map((section) => section.type);
const keys = (session: PageEditorSession) => session.view.sections.map((section) => section.key);

describe('PageEditorSession', () => {
    it('starts from the stored Page: clean, nothing selected, settings normalised', () => {
        const { session } = setup();
        expect(types(session)).toEqual(['banner', 'rich', 'posts']);
        expect(session.view.sections.map((section) => section.id)).toEqual([11, 12, 13]);
        expect(session.view.sections[0].settings).toEqual({
            eyebrow: null,
            title: 'About us',
            lead: null,
            departmentIntro: false,
        });
        expect(session.view.sections[1].content).toBe('Founded in 1949.');
        expect(session.view).toMatchObject({
            id: 5,
            dirty: false,
            canUndo: false,
            selectedKey: null,
            expandedKey: null,
        });
    });

    it('starts a new Page as a draft in the given scope whose slug follows the title until it is typed', () => {
        const { session } = setup(null, undefined, 7);
        expect(session.view).toMatchObject({ id: null, dirty: false });
        expect(session.view.fields).toMatchObject({ status: 'draft', departmentId: 7, slug: '' });

        session.setField('title', 'Año Nuevo 2027!');
        expect(session.view.fields.slug).toBe('ano-nuevo-2027');
        session.setField('slug', 'new-year');
        session.setField('title', 'Something else');
        expect(session.view.fields.slug).toBe('new-year');
        expect(session.view.dirty).toBe(true);
    });

    it('keeps the slug of a stored Page when its title changes', () => {
        const { session } = setup();
        session.setField('title', 'About the college');
        expect(session.view.fields.slug).toBe('about');
    });

    it('adds a section with its default settings at the end or at an index, and selects it', () => {
        const { session } = setup();
        expect(session.add('downloads')).toEqual({ status: 'added', key: 'k4' });
        expect(session.add('departments', 0)).toEqual({ status: 'added', key: 'k5' });
        expect(types(session)).toEqual(['departments', 'banner', 'rich', 'posts', 'downloads']);
        expect(session.view.sections[4]).toMatchObject({
            id: null,
            enabled: true,
            settings: { limit: 6, heading: null },
        });
        expect(session.view.selectedKey).toBe('k5');
        expect(session.view.dirty).toBe(true);
    });

    it('refuses an Org chart on a Main site Page and offers it on a Department Page', () => {
        const main = setup().session;
        expect(main.view.allowedTypes).not.toContain('org-chart');
        expect(main.add('org-chart')).toEqual({ status: 'not-allowed' });

        const department = setup(page({ departmentId: 7 })).session;
        expect(department.view.allowedTypes).toContain('org-chart');
        expect(department.add('org-chart').status).toBe('added');
        department.setField('departmentId', null);
        const last = department.view.sections[department.view.sections.length - 1];
        expect(last).toMatchObject({ type: 'org-chart', misplaced: true });
    });

    it('refuses a section beyond the limit', () => {
        const { session } = setup(page({ sections: [] }));
        for (let index = 0; index < MAX_SECTIONS; index++) session.add('rich');
        expect(session.view.full).toBe(true);
        expect(session.add('rich')).toEqual({ status: 'full' });
        expect(session.view.sections).toHaveLength(MAX_SECTIONS);
    });

    it('moves, hides and removes sections, each as one undo step', () => {
        const { session } = setup();
        session.move('k3', 0);
        expect(types(session)).toEqual(['posts', 'banner', 'rich']);
        session.setEnabled('k1', false);
        session.remove('k2');
        expect(types(session)).toEqual(['posts', 'banner']);
        expect(session.view.sections[1].enabled).toBe(false);

        session.undo();
        expect(types(session)).toEqual(['posts', 'banner', 'rich']);
        session.undo();
        expect(session.view.sections[1].enabled).toBe(true);
        session.undo();
        expect(keys(session)).toEqual(['k1', 'k2', 'k3']);
        expect(session.view).toMatchObject({ canUndo: false, canRedo: true, dirty: false });
        session.redo();
        expect(types(session)).toEqual(['posts', 'banner', 'rich']);
    });

    it('ignores edits that change nothing', () => {
        const { session, changes } = setup();
        const before = changes();
        session.move('k1', 0);
        session.move('nope', 2);
        session.setEnabled('k1', true);
        session.remove('nope');
        session.setContent('k2', 'Founded in 1949.');
        expect(changes()).toBe(before);
        expect(session.view.canUndo).toBe(false);
    });

    it('merges settings edits with the same key into one undo step while they are close in time', () => {
        const { session, advance } = setup();
        session.patchSettings('k1', { title: 'A' }, 'title');
        advance(100);
        session.patchSettings('k1', { title: 'Ab' }, 'title');
        advance(2000);
        session.patchSettings('k1', { title: 'Abc' }, 'title');
        expect(session.view.sections[0].settings).toMatchObject({ title: 'Abc' });

        session.undo();
        expect(session.view.sections[0].settings).toMatchObject({ title: 'Ab' });
        session.undo();
        expect(session.view.sections[0].settings).toMatchObject({ title: 'About us' });
        expect(session.view.canUndo).toBe(false);
    });

    it('keeps settings as typed and is dirty only when the normalised value differs', () => {
        const { session } = setup();
        session.patchSettings('k1', { title: 'About us ' });
        expect(session.view.sections[0].settings).toMatchObject({ title: 'About us ' });
        expect(session.view.dirty).toBe(false);
        session.patchSettings('k1', { title: 'About them' });
        expect(session.view.dirty).toBe(true);
    });

    it('`expand` refuses a type that is not expandable', () => {
        const { session } = setup();
        expect(expandable('rich')).toBe(false);
        session.select('k3');
        for (const key of ['k1', 'k2', 'k3', 'nope']) session.expand(key);
        expect(session.view).toMatchObject({ expandedKey: null, selectedKey: 'k3', canUndo: false, dirty: false });
        session.expand(null);
        expect(session.view).toMatchObject({ expandedKey: null, selectedKey: 'k3' });
    });

    it('keeps the content of each Rich content section apart, outside the undo history', () => {
        const { session } = setup(
            page({
                sections: [
                    { id: 21, type: 'rich', enabled: true, settings: null, content: 'First.' },
                    { id: 22, type: 'rich', enabled: true, settings: null, content: 'Second.' },
                ],
            }),
        );
        const contents = () => session.view.sections.map((section) => section.content);
        session.setContent('k1', 'First, edited.');
        expect(contents()).toEqual(['First, edited.', 'Second.']);
        expect(session.view).toMatchObject({ canUndo: false, canRedo: false, dirty: true });
        session.setContent('k2', 'Second, edited.');
        expect(contents()).toEqual(['First, edited.', 'Second, edited.']);
        expect(session.view).toMatchObject({ canUndo: false, canRedo: false });
    });

    describe('a carousel section', () => {
        const carousels = () =>
            setup(
                page({
                    sections: [
                        { id: 31, type: 'carousel', enabled: true, settings: null, content: '' },
                        { id: 32, type: 'rich', enabled: true, settings: null, content: 'Text.' },
                        { id: 33, type: 'carousel', enabled: true, settings: null, content: '' },
                    ],
                }),
            );

        it('expands and selects one carousel row at a time, and collapses with null', () => {
            const { session } = carousels();
            expect(expandable('carousel')).toBe(true);
            session.expand('k1');
            expect(session.view).toMatchObject({ expandedKey: 'k1', selectedKey: 'k1' });
            session.expand('k3');
            expect(session.view).toMatchObject({ expandedKey: 'k3', selectedKey: 'k3' });
            // A Rich content row does not expand: the carousel row collapses, the selection stays.
            session.expand('k2');
            expect(session.view).toMatchObject({ expandedKey: null, selectedKey: 'k3' });
            session.expand('k1');
            session.expand(null);
            expect(session.view).toMatchObject({ expandedKey: null, selectedKey: 'k1' });
        });

        it('does not make expanding an undo step or the Page dirty', () => {
            const { session, changes } = carousels();
            const before = changes();
            session.expand('k1');
            session.expand('k3');
            session.expand(null);
            expect(changes()).toBe(before + 3);
            expect(session.view).toMatchObject({ canUndo: false, canRedo: false, dirty: false });
        });

        it('collapses when the expanded section is removed, and Undo brings it back collapsed', () => {
            const { session } = carousels();
            session.expand('k3');
            session.remove('k3');
            expect(keys(session)).toEqual(['k1', 'k2']);
            expect(session.view).toMatchObject({ expandedKey: null, selectedKey: null });
            session.undo();
            expect(keys(session)).toEqual(['k1', 'k2', 'k3']);
            expect(session.view.expandedKey).toBeNull();
        });

        it('keeps the expansion when another section is moved, added or removed', () => {
            const { session } = carousels();
            session.expand('k3');
            session.move('k3', 0);
            session.remove('k2');
            session.add('banner');
            expect(keys(session)).toEqual(['k3', 'k1', 'k4']);
            expect(session.view.expandedKey).toBe('k3');
        });
    });

    it('does not make Rich content an undo step and brings a removed section back with its content', () => {
        const { session } = setup();
        session.setContent('k2', 'Edited text.');
        expect(session.view).toMatchObject({ canUndo: false, dirty: true });
        session.move('k2', 0);
        session.remove('k2');
        session.undo();
        session.undo();
        expect(keys(session)).toEqual(['k1', 'k2', 'k3']);
        expect(session.view.sections[1].content).toBe('Edited text.');
    });

    it('drops a selection whose section disappears through undo', () => {
        const { session } = setup();
        session.add('departments');
        expect(session.view.selectedKey).toBe('k4');
        session.undo();
        expect(session.view).toMatchObject({ selectedKey: null, selected: null });
    });

    it('saves the Page with normalised settings, content only where a type carries it, and becomes clean', async () => {
        const { session, sent } = setup();
        session.setField('title', 'About the college');
        session.patchSettings('k1', { title: '  Who we are ', lead: '' });
        session.patchSettings('k3', { limit: 99 });
        session.add('downloads');

        expect(await session.save()).toEqual({ status: 'saved', id: 5, created: false });
        expect(sent[0]).toMatchObject({
            id: 5,
            title: 'About the college',
            slug: 'about',
            image: null,
            removeImage: false,
        });
        expect(sent[0].sections).toEqual([
            {
                id: 11,
                type: 'banner',
                enabled: true,
                settings: { eyebrow: null, title: 'Who we are', lead: null, departmentIntro: false },
                content: null,
            },
            { id: 12, type: 'rich', enabled: true, settings: {}, content: 'Founded in 1949.' },
            { id: 13, type: 'posts', enabled: false, settings: { limit: 12, heading: null }, content: null },
            { id: null, type: 'downloads', enabled: true, settings: { limit: 6, heading: null }, content: null },
        ]);
        expect(session.view).toMatchObject({ dirty: false, saving: false, message: '' });
        expect(session.view.sections.map((section) => section.id)).toEqual([11, 12, 13, 103]);
    });

    it('creates a new Page, takes the stored slug and sends the new ids on the next save', async () => {
        const { session, sent } = setup(null, (input) =>
            Promise.resolve(
                ok<PageSaved>({
                    id: 42,
                    slug: 'contact-1',
                    imageUrl: null,
                    sections: [7, 8].slice(0, input.sections.length),
                }),
            ),
        );
        session.setField('title', 'Contact');
        session.add('banner');

        expect(await session.save()).toEqual({ status: 'saved', id: 42, created: true });
        expect(session.view).toMatchObject({ id: 42, dirty: false });
        expect(session.view.fields.slug).toBe('contact-1');
        session.setField('title', 'Contact us');
        expect(session.view.fields.slug).toBe('contact-1');

        session.add('rich');
        await session.save();
        expect(sent[1]).toMatchObject({ id: 42 });
        expect(sent[1].sections.map((section) => section.id)).toEqual([7, null]);
    });

    it('creates a section again when undo brings it back after a save deleted it', async () => {
        const { session, sent } = setup();
        session.remove('k1');
        await session.save();
        session.undo();
        expect(session.view.sections[0]).toMatchObject({ key: 'k1', id: null });
        expect(session.view.dirty).toBe(true);
        await session.save();
        expect(sent[1].sections[0]).toMatchObject({ id: null, type: 'banner' });
    });

    it('keeps every edit after a refused save and files the messages by field and by section', async () => {
        const { session } = setup(page(), () =>
            Promise.resolve(
                refused('Failed to validate.', {
                    slug: 'Another page already uses this slug.',
                    'sections.1.settings.title': 'Too big: expected string to have <=160 characters',
                    'sections.9.type': 'Choose a section type.',
                }),
            ),
        );
        session.move('k1', 1);
        expect(await session.save()).toEqual({ status: 'failed', message: 'Failed to validate.' });

        expect(session.view).toMatchObject({ dirty: true, saving: false, message: 'Failed to validate.' });
        expect(session.view.errors).toEqual({
            slug: 'Another page already uses this slug.',
            'sections.9.type': 'Choose a section type.',
        });
        expect(session.view.sections[1]).toMatchObject({
            key: 'k1',
            errors: { 'settings.title': 'Too big: expected string to have <=160 characters' },
        });

        // The messages stay with their section when it moves, and go with the next save.
        session.move('k1', 0);
        expect(session.view.sections[0].errors).toEqual({
            'settings.title': 'Too big: expected string to have <=160 characters',
        });
    });

    it('answers busy to a second save while one is under way', async () => {
        let release: (result: PortResult<PageSaved>) => void = () => {};
        const { session } = setup(page(), () => new Promise((resolve) => (release = resolve)));
        const first = session.save();
        expect(session.view.saving).toBe(true);
        expect(await session.save()).toEqual({ status: 'busy' });
        release(ok({ id: 5, slug: 'about', imageUrl: null, sections: [11, 12, 13] }));
        expect(await first).toMatchObject({ status: 'saved' });
    });

    it('stays dirty for edits made while a save was under way', async () => {
        let release: (result: PortResult<PageSaved>) => void = () => {};
        const { session } = setup(page(), () => new Promise((resolve) => (release = resolve)));
        const saving = session.save();
        session.setField('title', 'Typed during the save');
        release(ok({ id: 5, slug: 'about', imageUrl: null, sections: [11, 12, 13] }));
        await saving;
        expect(session.view.dirty).toBe(true);
        expect(session.view.fields.title).toBe('Typed during the save');
    });

    it('keeps an image chosen while a save was under way, and sends it with the next save', async () => {
        let release: (result: PortResult<PageSaved>) => void = () => {};
        let held = true;
        const { session, sent } = setup(page(), (input) =>
            held
                ? new Promise((resolve) => (release = resolve))
                : Promise.resolve(
                      ok({ id: 5, slug: input.slug, imageUrl: '/storage/pages/b.webp', sections: [11, 12, 13] }),
                  ),
        );
        const first = new File(['a'], 'a.png');
        const second = new File(['b'], 'b.png');
        session.chooseImage(first);
        const saving = session.save();
        session.chooseImage(second);
        held = false;
        release(ok({ id: 5, slug: 'about', imageUrl: '/storage/pages/a.webp', sections: [11, 12, 13] }));
        await saving;

        expect(session.view).toMatchObject({ imageUrl: 'blob:1', dirty: true });
        await session.save();
        expect(sent.map((input) => input.image)).toEqual([first, second]);
        expect(session.view).toMatchObject({ imageUrl: '/storage/pages/b.webp', dirty: false });
    });

    it('previews a chosen image, sends it once and releases its preview', async () => {
        const { session, sent, urls } = setup(page({ imageUrl: '/storage/pages/old.webp' }));
        const file = new File(['x'], 'cover.png', { type: 'image/png' });
        session.chooseImage(file);
        expect(session.view).toMatchObject({ imageUrl: 'blob:0', dirty: true });

        await session.save();
        expect(sent[0].image).toBe(file);
        expect(urls.revoked).toEqual(['blob:0']);
        expect(session.view).toMatchObject({ imageUrl: '/storage/pages/new.webp', dirty: false });
        await session.save();
        expect(sent[1].image).toBeNull();
    });

    it('removes the stored image, or just takes back a chosen one', async () => {
        const { session, sent, urls } = setup(page({ imageUrl: '/storage/pages/old.webp' }));
        session.chooseImage(new File(['x'], 'cover.png'));
        session.chooseImage(null);
        expect(session.view).toMatchObject({ imageUrl: '/storage/pages/old.webp', dirty: false });
        expect(urls.revoked).toEqual(['blob:0']);

        session.removeImage();
        expect(session.view).toMatchObject({ imageUrl: null, dirty: true });
        await session.save();
        expect(sent[0]).toMatchObject({ image: null, removeImage: true });

        const fresh = setup(page({ imageUrl: null })).session;
        fresh.removeImage();
        expect(fresh.view.dirty).toBe(false);
    });

    it('releases the preview of an unsaved image choice when disposed', () => {
        const { session, urls } = setup();
        session.chooseImage(new File(['x'], 'cover.png'));
        session.dispose();
        expect(urls.revoked).toEqual(['blob:0']);
    });
});

describe('PageEditorSession previews', () => {
    /** A session with a preview port that answers at once and a scheduler that runs only on `flush`. */
    function withPreviews(initial: InitialPage | null = page()) {
        let n = 0;
        const previewed: PagePreviewInput[] = [];
        const jobs: (() => void)[] = [];
        const cancelled = new Set<() => void>();
        const schedule: Scheduler = (run) => {
            jobs.push(run);
            return () => cancelled.add(run);
        };
        const session = new PageEditorSession({
            page: initial,
            departmentId: null,
            port: {
                save: (input) =>
                    Promise.resolve(
                        ok<PageSaved>({
                            id: input.id ?? 99,
                            slug: input.slug,
                            imageUrl: null,
                            sections: input.sections.map((section, index) => section.id ?? 100 + index),
                        }),
                    ),
            },
            preview: {
                port: {
                    preview: (input) => {
                        previewed.push(input);
                        return Promise.resolve(
                            ok({
                                heading: input.title,
                                needsHeading: false,
                                sections: input.sections.map((section) => ({
                                    key: section.key,
                                    html: `<p>${section.type}</p>`,
                                })),
                            }),
                        );
                    },
                },
                schedule,
            },
            objectUrls: { create: () => 'blob:0', revoke: () => {} },
            onchange: () => {},
            newKey: () => `k${++n}`,
        });
        const flush = async () => {
            for (const run of jobs.splice(0)) if (!cancelled.has(run)) run();
            await new Promise((resolve) => setTimeout(resolve, 0));
        };
        return { session, previewed, flush };
    }

    it('builds the preview input from the Page as edited: every section in order, settings normalised, no content', () => {
        const { session } = withPreviews();
        session.patchSettings('k1', { title: '  Who we are ' });
        expect(session.previewInput()).toEqual({
            id: 5,
            title: 'About',
            departmentId: null,
            sections: [
                {
                    key: 'k1',
                    type: 'banner',
                    enabled: true,
                    settings: { eyebrow: null, title: 'Who we are', lead: null, departmentIntro: false },
                },
                { key: 'k2', type: 'rich', enabled: true, settings: {} },
                { key: 'k3', type: 'posts', enabled: false, settings: { limit: 3, heading: null } },
            ],
        });
    });

    it('previews the stored Page on open and puts the HTML in the view', async () => {
        const { session, previewed, flush } = withPreviews();
        expect(session.view.previews.status).toBe('loading');
        await flush();
        expect(previewed).toHaveLength(1);
        expect(session.view.previews).toMatchObject({
            status: 'ready',
            heading: 'About',
            html: { k1: '<p>banner</p>', k3: '<p>posts</p>' },
        });
    });

    it('stays idle without a preview port', () => {
        const { session } = setup();
        expect(session.view.previews).toMatchObject({ status: 'idle', html: {} });
    });

    it('sends no request when only Rich content changes', async () => {
        const { session, previewed, flush } = withPreviews();
        await flush();
        session.setContent('k2', 'Founded in 1950.');
        await flush();
        expect(previewed).toHaveLength(1);
        session.patchSettings('k1', { title: 'New title' });
        await flush();
        expect(previewed).toHaveLength(2);
    });

    it('previews again once after a successful save, with the new id', async () => {
        const { session, previewed, flush } = withPreviews(null);
        session.add('banner');
        await flush();
        expect(previewed).toHaveLength(1);
        await session.save();
        expect(previewed).toHaveLength(2);
        expect(previewed[1].id).toBe(99);
        await flush();
        expect(previewed).toHaveLength(2);
    });

    it('previews again once when an expanded carousel collapses', async () => {
        const { session, previewed, flush } = withPreviews(
            page({ sections: [{ id: 31, type: 'carousel', enabled: true, settings: null, content: '' }] }),
        );
        await flush();
        session.expand('k1');
        await flush();
        expect(previewed).toHaveLength(1);
        session.expand(null);
        expect(previewed).toHaveLength(2);
        await flush();
        session.expand(null);
        expect(previewed).toHaveLength(2);
    });

    it('sends nothing more once disposed', async () => {
        const { session, previewed, flush } = withPreviews();
        session.dispose();
        await flush();
        expect(previewed).toHaveLength(0);
    });
});
