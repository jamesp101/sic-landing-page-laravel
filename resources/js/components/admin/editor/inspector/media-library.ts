/** One earlier uploaded Rich content image, as `media.list` returns it. */
export interface MediaItem {
    url: string;
    key: string;
    /** The smallest stored variant, else the original. */
    thumbUrl: string;
    width: number | null;
    height: number | null;
    /** ISO 8601 UTC. */
    uploadedAt: string;
}

export interface MediaPage {
    items: MediaItem[];
    next: string | null;
}

const positiveInt = (value: unknown): number | null =>
    typeof value === 'number' && Number.isInteger(value) && value > 0 ? value : null;

/** Reads a `media.list` result, dropping malformed items; null when the shape is wrong. */
export function parseMediaPage(data: unknown): MediaPage | null {
    if (!data || typeof data !== 'object') return null;
    const { items, next } = data as Record<string, unknown>;
    if (!Array.isArray(items)) return null;
    const parsed: MediaItem[] = [];
    for (const raw of items) {
        if (!raw || typeof raw !== 'object') continue;
        const item = raw as Record<string, unknown>;
        if (typeof item.url !== 'string' || typeof item.key !== 'string' || typeof item.uploadedAt !== 'string')
            continue;
        parsed.push({
            url: item.url,
            key: item.key,
            thumbUrl: typeof item.thumbUrl === 'string' ? item.thumbUrl : item.url,
            width: positiveInt(item.width),
            height: positiveInt(item.height),
            uploadedAt: item.uploadedAt,
        });
    }
    return { items: parsed, next: typeof next === 'string' && next !== '' ? next : null };
}

/** `posts/inline/abc.webp` → `abc.webp`. */
export function fileNameOf(key: string): string {
    return key.slice(key.lastIndexOf('/') + 1);
}

/** The upload date as `1 Dec 2026` (UTC, so it does not depend on the viewer's time zone); '' when unreadable. */
export function formatUploadDate(iso: string): string {
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) return '';
    return new Intl.DateTimeFormat('en-GB', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(date);
}

/** Accessible name of a library item: its file name and upload date. */
export function mediaLabel(item: MediaItem): string {
    const date = formatUploadDate(item.uploadedAt);
    return date ? `${fileNameOf(item.key)}, uploaded ${date}` : fileNameOf(item.key);
}
