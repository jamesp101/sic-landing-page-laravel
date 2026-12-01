import { describe, expect, it } from 'vitest';
import { fileNameOf, formatUploadDate, mediaLabel, parseMediaPage } from './media-library';

const item = {
    url: '/storage/posts/inline/abc.webp',
    key: 'posts/inline/abc.webp',
    thumbUrl: '/storage/posts/inline/abc.w640.webp',
    width: 800,
    height: 600,
    uploadedAt: '2026-12-01T08:30:00Z',
};

describe('parseMediaPage', () => {
    it('reads items and the next cursor', () => {
        expect(parseMediaPage({ items: [item], next: 'abc' })).toEqual({ items: [item], next: 'abc' });
    });

    it('falls back to the original as thumbnail and to null sizes', () => {
        const { thumbUrl: _thumb, ...rest } = item;
        const page = parseMediaPage({ items: [{ ...rest, width: null, height: 0 }], next: null });
        expect(page?.items[0]).toMatchObject({ thumbUrl: item.url, width: null, height: null });
        expect(page?.next).toBeNull();
    });

    it('drops malformed items and rejects a wrong shape', () => {
        expect(parseMediaPage({ items: [{ url: 1 }, null, item] })?.items).toEqual([item]);
        expect(parseMediaPage({ items: 'x' })).toBeNull();
        expect(parseMediaPage(null)).toBeNull();
    });
});

describe('labels', () => {
    it('names the file and the upload date', () => {
        expect(fileNameOf('posts/inline/abc.webp')).toBe('abc.webp');
        expect(formatUploadDate('2026-12-01T23:30:00Z')).toBe('1 Dec 2026');
        expect(mediaLabel(item)).toBe('abc.webp, uploaded 1 Dec 2026');
        expect(mediaLabel({ ...item, uploadedAt: 'nope' })).toBe('abc.webp');
    });
});
