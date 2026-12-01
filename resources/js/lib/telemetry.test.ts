import { describe, expect, it } from 'vitest';
import {
    beginView,
    engagedTimer,
    engagePayload,
    MAX_ENGAGED_MS,
    randomId,
    referrerHost,
    screenClass,
    SESSION_KEY,
    SESSION_TIMEOUT_MS,
    shouldTrack,
    touchSession,
    viewPayload,
    VISITOR_KEY,
    workingStorage,
    type StorageLike,
    type TrackingEnvironment,
} from './telemetry';

const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/;

function memoryStorage(initial: Record<string, string> = {}): StorageLike & { data: Map<string, string> } {
    const data = new Map(Object.entries(initial));
    return {
        data,
        getItem: (key) => data.get(key) ?? null,
        setItem: (key, value) => void data.set(key, String(value)),
        removeItem: (key) => void data.delete(key),
    };
}

const throwingStorage: StorageLike = {
    getItem: () => {
        throw new Error('SecurityError');
    },
    setItem: () => {
        throw new Error('QuotaExceededError');
    },
    removeItem: () => {
        throw new Error('SecurityError');
    },
};

/** Sequential IDs that look like UUIDs, so tests can tell which one was issued. */
function ids() {
    let n = 0;
    return () => `00000000-0000-4000-8000-${String(++n).padStart(12, '0')}`;
}

const ID_1 = '00000000-0000-4000-8000-000000000001';
const ID_2 = '00000000-0000-4000-8000-000000000002';
const ID_3 = '00000000-0000-4000-8000-000000000003';
const T0 = 1_700_000_000_000;

const stored = (storage: { data: Map<string, string> }, key: string) => JSON.parse(storage.data.get(key)!);

describe('beginView', () => {
    it('creates the visitor and session records for a new visitor, not returning', () => {
        const storage = memoryStorage();
        expect(beginView(storage, T0, ids())).toEqual({ visitorId: ID_1, sessionId: ID_2, returning: false });
        expect(stored(storage, VISITOR_KEY)).toEqual({ id: ID_1, created: T0 });
        expect(stored(storage, SESSION_KEY)).toEqual({ id: ID_2, started: T0, last: T0 });
    });

    it('continues the session within 30 minutes and refreshes its last time; a first-session visitor stays new', () => {
        const storage = memoryStorage();
        const newId = ids();
        beginView(storage, T0, newId);
        const later = T0 + SESSION_TIMEOUT_MS;
        expect(beginView(storage, later, newId)).toEqual({ visitorId: ID_1, sessionId: ID_2, returning: false });
        expect(stored(storage, SESSION_KEY)).toEqual({ id: ID_2, started: T0, last: later });
    });

    it('starts a new session after more than 30 minutes idle, and the visitor is then returning', () => {
        const storage = memoryStorage();
        const newId = ids();
        beginView(storage, T0, newId);
        const later = T0 + SESSION_TIMEOUT_MS + 1;
        expect(beginView(storage, later, newId)).toEqual({ visitorId: ID_1, sessionId: ID_3, returning: true });
        expect(stored(storage, SESSION_KEY)).toEqual({ id: ID_3, started: later, last: later });
        expect(stored(storage, VISITOR_KEY)).toEqual({ id: ID_1, created: T0 });
    });

    it('a returning visitor stays returning for the rest of the session', () => {
        const storage = memoryStorage({ [VISITOR_KEY]: JSON.stringify({ id: ID_1, created: T0 - 86_400_000 }) });
        const newId = ids();
        expect(beginView(storage, T0, newId)).toEqual({ visitorId: ID_1, sessionId: ID_1, returning: true });
        expect(beginView(storage, T0 + 60_000, newId)?.returning).toBe(true);
    });

    it('replaces malformed records instead of trusting them', () => {
        const storage = memoryStorage({
            [VISITOR_KEY]: '{not json',
            [SESSION_KEY]: JSON.stringify({ id: 'not-a-uuid', started: T0, last: T0 }),
        });
        expect(beginView(storage, T0, ids())).toEqual({ visitorId: ID_1, sessionId: ID_2, returning: false });
    });

    it('returns null when storage throws', () => {
        expect(beginView(throwingStorage, T0, ids())).toBeNull();
    });
});

describe('touchSession', () => {
    it('refreshes last for the same session only', () => {
        const storage = memoryStorage({ [SESSION_KEY]: JSON.stringify({ id: ID_2, started: T0, last: T0 }) });
        touchSession(storage, ID_3, T0 + 1000);
        expect(stored(storage, SESSION_KEY).last).toBe(T0);
        touchSession(storage, ID_2, T0 + 1000);
        expect(stored(storage, SESSION_KEY)).toEqual({ id: ID_2, started: T0, last: T0 + 1000 });
    });

    it('never throws when storage does', () => {
        expect(() => touchSession(throwingStorage, ID_2, T0)).not.toThrow();
    });
});

describe('workingStorage', () => {
    it('returns storage that can be written, and leaves no probe behind', () => {
        const storage = memoryStorage();
        expect(workingStorage(() => storage)).toBe(storage);
        expect(storage.data.size).toBe(0);
    });

    it('returns null when storage is missing, throws on access or throws on write', () => {
        expect(workingStorage(() => null)).toBeNull();
        expect(
            workingStorage(() => {
                throw new Error('SecurityError');
            }),
        ).toBeNull();
        expect(workingStorage(() => throwingStorage)).toBeNull();
    });
});

describe('shouldTrack', () => {
    const env = (overrides: Partial<TrackingEnvironment> = {}): TrackingEnvironment => ({
        cookie: 'theme=dark',
        pathname: '/departments/cit',
        navigator: {},
        storage: () => memoryStorage(),
        ...overrides,
    });

    it('tracks an anonymous visitor on a public page', () => {
        expect(shouldTrack(env())).toBe(true);
        expect(shouldTrack(env({ pathname: '/' }))).toBe(true);
        expect(shouldTrack(env({ navigator: { globalPrivacyControl: false, doNotTrack: '0' } }))).toBe(true);
        expect(shouldTrack(env({ navigator: { doNotTrack: 'unspecified' } }))).toBe(true);
    });

    it('skips staff browsers carrying the sic_staff hint', () => {
        expect(shouldTrack(env({ cookie: 'theme=dark; sic_staff=1' }))).toBe(false);
    });

    it('skips Global Privacy Control and Do Not Track', () => {
        expect(shouldTrack(env({ navigator: { globalPrivacyControl: true } }))).toBe(false);
        expect(shouldTrack(env({ navigator: { doNotTrack: '1' } }))).toBe(false);
    });

    it('skips private routes, assets, feeds and over-long paths', () => {
        for (const pathname of ['/admin', '/admin/analytics', '/dashboard', '/settings/profile', '/login', '/api/x'])
            expect(shouldTrack(env({ pathname })), pathname).toBe(false);
        expect(shouldTrack(env({ pathname: '/sitemap.xml' }))).toBe(false);
        expect(shouldTrack(env({ pathname: '/build/app.js' }))).toBe(false);
        expect(shouldTrack(env({ pathname: '/' + 'a'.repeat(512) }))).toBe(false);
        expect(shouldTrack(env({ pathname: '/' + 'a'.repeat(511) }))).toBe(true);
    });

    it('skips browsers whose storage does not work', () => {
        expect(shouldTrack(env({ storage: () => throwingStorage }))).toBe(false);
        expect(
            shouldTrack(
                env({
                    storage: () => {
                        throw new Error('SecurityError');
                    },
                }),
            ),
        ).toBe(false);
    });
});

describe('screenClass', () => {
    it('splits at 768 and 1024', () => {
        expect(screenClass(320)).toBe('mobile');
        expect(screenClass(767)).toBe('mobile');
        expect(screenClass(768)).toBe('tablet');
        expect(screenClass(1023)).toBe('tablet');
        expect(screenClass(1024)).toBe('desktop');
        expect(screenClass(1920)).toBe('desktop');
    });
});

describe('referrerHost', () => {
    it('returns an external host, lowercased and without port, path or query', () => {
        expect(referrerHost('https://www.Google.com/search?q=sic', 'sic.edu.ph')).toBe('www.google.com');
        expect(referrerHost('http://example.org:8080/a', 'sic.edu.ph')).toBe('example.org');
    });

    it('returns null for this site, no referrer and invalid referrers', () => {
        expect(referrerHost('https://sic.edu.ph/posts', 'sic.edu.ph')).toBeNull();
        expect(referrerHost('http://localhost:8000/', 'localhost')).toBeNull();
        expect(referrerHost('', 'sic.edu.ph')).toBeNull();
        expect(referrerHost('not a url', 'sic.edu.ph')).toBeNull();
        expect(referrerHost('about:blank', 'sic.edu.ph')).toBeNull();
    });
});

describe('engagedTimer', () => {
    it('counts only visible time across hide/show cycles', () => {
        let t = 1000;
        const timer = engagedTimer(() => t, true);
        t += 500;
        expect(timer.total()).toBe(500);
        timer.hide();
        t += 10_000;
        expect(timer.total()).toBe(500);
        timer.hide();
        timer.show();
        t += 200;
        timer.show();
        t += 300;
        expect(timer.total()).toBe(1000);
        timer.hide();
        t += 5000;
        expect(timer.total()).toBe(1000);
    });

    it('starts at zero for a page loaded hidden', () => {
        let t = 0;
        const timer = engagedTimer(() => t, false);
        t += 4000;
        expect(timer.total()).toBe(0);
        timer.show();
        t += 250;
        expect(timer.total()).toBe(250);
    });
});

describe('payloads', () => {
    const identity = { visitorId: ID_1, sessionId: ID_2, returning: true };

    it('view carries exactly the contract fields', () => {
        const payload = viewPayload({
            viewId: ID_3,
            identity,
            path: '/departments/cit',
            referrer: 'www.google.com',
            screen: 'tablet',
        });
        expect(payload).toStrictEqual({
            type: 'view',
            viewId: ID_3,
            visitorId: ID_1,
            sessionId: ID_2,
            path: '/departments/cit',
            referrer: 'www.google.com',
            returning: true,
            screen: 'tablet',
        });
        expect(JSON.parse(JSON.stringify(viewPayload({ ...payload, identity, referrer: null }))).referrer).toBeNull();
    });

    it('engage carries exactly the contract fields, engagedMs a whole number within 0..86_400_000', () => {
        expect(engagePayload({ viewId: ID_3, identity, path: '/', engagedMs: 12_345.6 })).toStrictEqual({
            type: 'engage',
            viewId: ID_3,
            visitorId: ID_1,
            sessionId: ID_2,
            path: '/',
            engagedMs: 12_346,
        });
        expect(engagePayload({ viewId: ID_3, identity, path: '/', engagedMs: -5 }).engagedMs).toBe(0);
        expect(engagePayload({ viewId: ID_3, identity, path: '/', engagedMs: 1e12 }).engagedMs).toBe(MAX_ENGAGED_MS);
    });
});

describe('randomId', () => {
    it('uses crypto.randomUUID by default', () => {
        expect(randomId()).toMatch(UUID);
    });

    it('falls back to getRandomValues without randomUUID (plain HTTP)', () => {
        const id = randomId({ getRandomValues: crypto.getRandomValues.bind(crypto) });
        expect(id).toMatch(UUID);
        expect(id[14]).toBe('4');
    });
});
