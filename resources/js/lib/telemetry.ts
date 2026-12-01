/**
 * Public-site telemetry, the pure part (`scripts/telemetry.ts` wires it to the page). A visitor is a random ID in
 * localStorage (`sic_vid`), never a cookie and never linked to a person; a session (`sic_sid`) ends after 30
 * minutes without a page view or engagement. Signed-in staff (the `sic_staff` hint), browsers sending Global
 * Privacy Control or Do Not Track, private routes and browsers without working storage are not tracked.
 * The body shapes are the collection endpoint's contract (`POST /api/telemetry`); the server checks them again.
 * Nothing here touches DOM globals: time, storage and IDs are passed in.
 */
import { isPublicPage } from './public-page';
import { hasStaffHint } from './staff-hint';

export const TELEMETRY_ENDPOINT = '/api/telemetry';
export const VISITOR_KEY = 'sic_vid';
export const SESSION_KEY = 'sic_sid';
export const SESSION_TIMEOUT_MS = 30 * 60 * 1000;
export const MAX_PATH_LENGTH = 512;
export const MAX_ENGAGED_MS = 86_400_000;

export type StorageLike = Pick<Storage, 'getItem' | 'setItem' | 'removeItem'>;
export type Screen = 'mobile' | 'tablet' | 'desktop';

interface VisitorRecord {
    id: string;
    created: number;
}
interface SessionRecord {
    id: string;
    started: number;
    last: number;
}

/** Who is viewing: the IDs a view and its engage events carry. */
export interface Identity {
    visitorId: string;
    sessionId: string;
    /** The visitor's ID existed before this session started. */
    returning: boolean;
}

export interface ViewPayload {
    type: 'view';
    viewId: string;
    visitorId: string;
    sessionId: string;
    path: string;
    referrer: string | null;
    returning: boolean;
    screen: Screen;
}

export interface EngagePayload {
    type: 'engage';
    viewId: string;
    visitorId: string;
    sessionId: string;
    path: string;
    engagedMs: number;
}

const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/;

/** A random v4 UUID; `crypto.randomUUID` needs a secure context, so plain HTTP falls back to `getRandomValues`. */
export function randomId(
    source: Pick<Crypto, 'getRandomValues'> & Partial<Pick<Crypto, 'randomUUID'>> = crypto,
): string {
    if (typeof source.randomUUID === 'function') return source.randomUUID();
    const bytes = source.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

/** The storage when it can be read and written (private modes and blocked storage throw), else null. */
export function workingStorage(get: () => StorageLike | null | undefined): StorageLike | null {
    try {
        const storage = get();
        if (!storage) return null;
        const probe = '__sic_probe';
        storage.setItem(probe, '1');
        storage.removeItem(probe);
        return storage;
    } catch {
        return null;
    }
}

export interface TrackingEnvironment {
    /** `document.cookie`. */
    cookie: string;
    /** `location.pathname`. */
    pathname: string;
    navigator: { globalPrivacyControl?: unknown; doNotTrack?: unknown };
    storage: () => StorageLike | null | undefined;
}

/** Whether this page view is tracked at all. */
export function shouldTrack(env: TrackingEnvironment): boolean {
    try {
        return (
            !hasStaffHint(env.cookie) &&
            env.navigator.globalPrivacyControl !== true &&
            env.navigator.doNotTrack !== '1' &&
            env.pathname.startsWith('/') &&
            env.pathname.length <= MAX_PATH_LENGTH &&
            isPublicPage(env.pathname) &&
            workingStorage(env.storage) !== null
        );
    } catch {
        return false;
    }
}

function read<T>(storage: StorageLike, key: string, valid: (value: Record<string, unknown>) => boolean): T | null {
    try {
        const value: unknown = JSON.parse(storage.getItem(key) ?? 'null');
        return value && typeof value === 'object' && valid(value as Record<string, unknown>) ? (value as T) : null;
    } catch {
        return null;
    }
}

const isId = (value: unknown) => typeof value === 'string' && UUID.test(value);
const isTime = (value: unknown) => typeof value === 'number' && Number.isFinite(value);

const readVisitor = (storage: StorageLike) =>
    read<VisitorRecord>(storage, VISITOR_KEY, (v) => isId(v.id) && isTime(v.created));
const readSession = (storage: StorageLike) =>
    read<SessionRecord>(storage, SESSION_KEY, (s) => isId(s.id) && isTime(s.started) && isTime(s.last));

/**
 * Records a page view in storage and returns its Identity: keeps or creates the visitor, continues the session
 * (refreshing `last`) or starts a new one when there is none or it was idle more than 30 minutes.
 * Null when storage fails, so the view is not tracked.
 */
export function beginView(storage: StorageLike, now: number, newId: () => string = randomId): Identity | null {
    try {
        const existing = readVisitor(storage);
        const visitor = existing ?? { id: newId(), created: now };
        if (!existing) storage.setItem(VISITOR_KEY, JSON.stringify(visitor));

        const current = readSession(storage);
        const continues = current !== null && now - current.last <= SESSION_TIMEOUT_MS;
        const session = continues ? { ...current, last: now } : { id: newId(), started: now, last: now };
        storage.setItem(SESSION_KEY, JSON.stringify(session));

        return {
            visitorId: visitor.id,
            sessionId: session.id,
            returning: existing !== null && visitor.created < session.started,
        };
    } catch {
        return null;
    }
}

/** An engage keeps its session alive: refreshes `last` when the stored session is still this one. */
export function touchSession(storage: StorageLike, sessionId: string, now: number): void {
    try {
        const session = readSession(storage);
        if (session?.id === sessionId && now > session.last)
            storage.setItem(SESSION_KEY, JSON.stringify({ ...session, last: now }));
    } catch {
        // Storage went away; the next view starts over.
    }
}

/** The screen class of a viewport width (CSS pixels). */
export function screenClass(width: number): Screen {
    if (width < 768) return 'mobile';
    return width < 1024 ? 'tablet' : 'desktop';
}

/** The referrer's host when it is another site (`document.referrer`, this site's `location.hostname`), else null. */
export function referrerHost(referrer: string, ownHost: string): string | null {
    if (!referrer) return null;
    try {
        const host = new URL(referrer).hostname.toLowerCase();
        return host && host !== ownHost.toLowerCase() ? host.slice(0, 255) : null;
    } catch {
        return null;
    }
}

export function viewPayload(input: {
    viewId: string;
    identity: Identity;
    path: string;
    referrer: string | null;
    screen: Screen;
}): ViewPayload {
    return {
        type: 'view',
        viewId: input.viewId,
        visitorId: input.identity.visitorId,
        sessionId: input.identity.sessionId,
        path: input.path,
        referrer: input.referrer,
        returning: input.identity.returning,
        screen: input.screen,
    };
}

export function engagePayload(input: {
    viewId: string;
    identity: Identity;
    path: string;
    engagedMs: number;
}): EngagePayload {
    return {
        type: 'engage',
        viewId: input.viewId,
        visitorId: input.identity.visitorId,
        sessionId: input.identity.sessionId,
        path: input.path,
        engagedMs: Math.min(MAX_ENGAGED_MS, Math.max(0, Math.round(input.engagedMs))),
    };
}

export interface EngagedTimer {
    /** The page became visible. */
    show(): void;
    /** The page became hidden. */
    hide(): void;
    /** Visible milliseconds so far, including the running stretch. */
    total(): number;
}

/** Counts the time a page is visible across hide/show cycles. */
export function engagedTimer(now: () => number, visible: boolean): EngagedTimer {
    let banked = 0;
    let since: number | null = visible ? now() : null;
    return {
        show() {
            since ??= now();
        },
        hide() {
            if (since === null) return;
            banked += Math.max(0, now() - since);
            since = null;
        },
        total() {
            return banked + (since === null ? 0 : Math.max(0, now() - since));
        },
    };
}
