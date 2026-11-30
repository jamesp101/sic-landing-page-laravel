import { describe, expect, it } from 'vitest';
import {
    PageEditorSession,
    type InitialPage,
    type PagePort,
    type PageSave,
    type PageSaved,
} from './page-editor-session';
import type { ObjectUrls, PortResult } from './slide-designer-session';

const ok = <T>(data: T): PortResult<T> => ({ ok: true, data });
const refused = (message: string, fields: Record<string, string> = {}): PortResult<never> => ({
    ok: false,
    message,
    fields,
});

const DOCUMENT = '{"type":"sic-blocks","version":1,"blocks":[]}';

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
        content: DOCUMENT,
        ...extra,
    };
}

function setup(initial: InitialPage | null = page(), save?: PagePort['save'], departmentId: number | null = null) {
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
    });
    return { session, sent, urls, changes: () => changes };
}

describe('PageEditorSession', () => {
    it('starts from the stored Page, its content included, and is clean', () => {
        const { session } = setup();
        expect(session.view).toMatchObject({
            id: 5,
            content: DOCUMENT,
            dirty: false,
            saving: false,
            message: '',
            errors: {},
            imageUrl: null,
        });
        expect(session.view.fields).toEqual({
            title: 'About',
            slug: 'about',
            status: 'published',
            departmentId: null,
            seoTitle: '',
            seoDescription: '',
        });
    });

    it('starts a new Page as a draft in the given scope whose slug follows the title until it is typed', () => {
        const { session } = setup(null, undefined, 7);
        expect(session.view).toMatchObject({ id: null, content: '', dirty: false });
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
        expect(session.view.dirty).toBe(true);
    });

    it('makes the Page dirty when the content changes, and ignores the same value', () => {
        const { session, changes } = setup();
        const before = changes();
        session.setContent(DOCUMENT);
        expect(changes()).toBe(before);
        expect(session.view.dirty).toBe(false);

        session.setContent('Founded in 1949.');
        expect(session.view).toMatchObject({ content: 'Founded in 1949.', dirty: true });
        session.setContent(DOCUMENT);
        expect(session.view.dirty).toBe(false);
    });

    it('saves the fields and the content, never sections, and becomes clean', async () => {
        const { session, sent } = setup();
        session.setField('title', 'About the college');
        session.setContent('Founded in 1949.');

        expect(await session.save()).toEqual({ status: 'saved', id: 5, created: false });
        expect(sent[0]).toEqual({
            id: 5,
            title: 'About the college',
            slug: 'about',
            status: 'published',
            departmentId: null,
            seoTitle: '',
            seoDescription: '',
            image: null,
            removeImage: false,
            content: 'Founded in 1949.',
        });
        expect(sent[0]).not.toHaveProperty('sections');
        expect(session.view).toMatchObject({ dirty: false, saving: false, message: '' });
    });

    it('sends the untouched content as stored', async () => {
        const { session, sent } = setup();
        await session.save();
        expect(sent[0].content).toBe(DOCUMENT);
    });

    it('creates a new Page, takes the stored slug and sends the new id on the next save', async () => {
        const { session, sent } = setup(null, () =>
            Promise.resolve(ok<PageSaved>({ id: 42, slug: 'contact-1', imageUrl: null })),
        );
        session.setField('title', 'Contact');

        expect(await session.save()).toEqual({ status: 'saved', id: 42, created: true });
        expect(session.view).toMatchObject({ id: 42, dirty: false });
        expect(session.view.fields.slug).toBe('contact-1');
        session.setField('title', 'Contact us');
        expect(session.view.fields.slug).toBe('contact-1');

        await session.save();
        expect(sent[1]).toMatchObject({ id: 42 });
    });

    it('keeps every edit after a refused save and files the messages by field, content included', async () => {
        const { session } = setup(page(), () =>
            Promise.resolve(
                refused('Some fields need your attention.', {
                    slug: 'Another page already uses this slug.',
                    content: "Org chart 2: This element can only be used on a Department's Page.",
                }),
            ),
        );
        session.setContent('Edited.');
        expect(await session.save()).toEqual({ status: 'failed', message: 'Some fields need your attention.' });
        expect(session.view).toMatchObject({
            content: 'Edited.',
            dirty: true,
            saving: false,
            message: 'Some fields need your attention.',
        });
        expect(session.view.errors).toEqual({
            slug: 'Another page already uses this slug.',
            content: "Org chart 2: This element can only be used on a Department's Page.",
        });
    });

    it('clears the messages of a refused save when the next save starts', async () => {
        let answer: PortResult<PageSaved> = refused('Failed.', { content: 'Bad.' });
        const { session } = setup(page(), () => Promise.resolve(answer));
        await session.save();
        answer = ok({ id: 5, slug: 'about', imageUrl: null });
        await session.save();
        expect(session.view).toMatchObject({ message: '', errors: {} });
    });

    it('answers busy to a second save while one is under way', async () => {
        let release: (result: PortResult<PageSaved>) => void = () => {};
        const { session } = setup(page(), () => new Promise((resolve) => (release = resolve)));
        const first = session.save();
        expect(session.view.saving).toBe(true);
        expect(await session.save()).toEqual({ status: 'busy' });
        release(ok({ id: 5, slug: 'about', imageUrl: null }));
        expect(await first).toMatchObject({ status: 'saved' });
    });

    it('stays dirty for edits made while a save was under way', async () => {
        let release: (result: PortResult<PageSaved>) => void = () => {};
        const { session } = setup(page(), () => new Promise((resolve) => (release = resolve)));
        const saving = session.save();
        session.setField('title', 'Typed during the save');
        session.setContent('Typed during the save.');
        release(ok({ id: 5, slug: 'about', imageUrl: null }));
        await saving;
        expect(session.view.dirty).toBe(true);
        expect(session.view.fields.title).toBe('Typed during the save');
        expect(session.view.content).toBe('Typed during the save.');
    });

    it('keeps an image chosen while a save was under way, and sends it with the next save', async () => {
        let release: (result: PortResult<PageSaved>) => void = () => {};
        let held = true;
        const { session, sent } = setup(page(), (input) =>
            held
                ? new Promise((resolve) => (release = resolve))
                : Promise.resolve(ok({ id: 5, slug: input.slug, imageUrl: '/storage/pages/b.webp' })),
        );
        const first = new File(['a'], 'a.png');
        const second = new File(['b'], 'b.png');
        session.chooseImage(first);
        const saving = session.save();
        session.chooseImage(second);
        held = false;
        release(ok({ id: 5, slug: 'about', imageUrl: '/storage/pages/a.webp' }));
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
