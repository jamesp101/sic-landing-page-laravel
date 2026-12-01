/**
 * Public-site telemetry, wired to the page (rules in `lib/telemetry.ts`). `site.ts` imports this only when
 * `shouldTrack` passes. Sends a `view` on load and on a bfcache restore (a new view), and an `engage` with the
 * page's visible time when it is hidden or left. Never throws and never blocks: every send is fire-and-forget.
 */
import {
    beginView,
    engagedTimer,
    engagePayload,
    randomId,
    referrerHost,
    screenClass,
    TELEMETRY_ENDPOINT,
    touchSession,
    viewPayload,
    workingStorage,
    type EngagePayload,
    type EngagedTimer,
    type Identity,
    type StorageLike,
    type ViewPayload,
} from '@/lib/telemetry';

/** `fetch` with `keepalive` survives the page unloading; no cookies are sent (the endpoint uses none). */
function post(body: string): void {
    void fetch(TELEMETRY_ENDPOINT, {
        method: 'POST',
        body,
        headers: { 'Content-Type': 'application/json' },
        keepalive: true,
        credentials: 'omit',
    }).catch(() => {});
}

/** Engage goes through `sendBeacon` (made for unload), falling back to `fetch` when it is missing or refuses. */
function send(payload: ViewPayload | EngagePayload): void {
    try {
        const body = JSON.stringify(payload);
        if (payload.type === 'engage' && typeof navigator.sendBeacon === 'function') {
            if (navigator.sendBeacon(TELEMETRY_ENDPOINT, new Blob([body], { type: 'application/json' }))) return;
        }
        post(body);
    } catch {
        // Telemetry never breaks the page.
    }
}

interface CurrentView {
    viewId: string;
    identity: Identity;
    path: string;
    timer: EngagedTimer;
    sentMs: number;
}

function start(storage: StorageLike): void {
    let view: CurrentView | null = null;
    const visible = () => document.visibilityState === 'visible';

    const beginPageView = () => {
        const identity = beginView(storage, Date.now());
        if (!identity) {
            view = null;
            return;
        }
        view = {
            viewId: randomId(),
            identity,
            path: location.pathname,
            timer: engagedTimer(() => performance.now(), visible()),
            sentMs: 0,
        };
        send(
            viewPayload({
                viewId: view.viewId,
                identity,
                path: view.path,
                referrer: referrerHost(document.referrer, location.hostname),
                screen: screenClass(window.innerWidth),
            }),
        );
    };

    /** Reports the visible time so far, once per increase (visibilitychange and pagehide often fire together). */
    const engage = () => {
        if (!view) return;
        view.timer.hide();
        const engagedMs = Math.round(view.timer.total());
        if (engagedMs <= view.sentMs) return;
        view.sentMs = engagedMs;
        touchSession(storage, view.identity.sessionId, Date.now());
        send(engagePayload({ viewId: view.viewId, identity: view.identity, path: view.path, engagedMs }));
    };

    document.addEventListener('visibilitychange', () => {
        try {
            if (visible()) view?.timer.show();
            else engage();
        } catch {
            // ignore
        }
    });
    window.addEventListener('pagehide', () => {
        try {
            engage();
        } catch {
            // ignore
        }
    });
    // Back/forward cache: the page comes back without reloading; that is a new view with a fresh viewId.
    window.addEventListener('pageshow', (event) => {
        try {
            if (event.persisted) beginPageView();
        } catch {
            // ignore
        }
    });

    beginPageView();
}

try {
    const storage = workingStorage(() => window.localStorage);
    if (storage) {
        // A prerendered page has not been seen yet: count it once it is shown.
        const doc = document as Document & { prerendering?: boolean };
        if (doc.prerendering) document.addEventListener('prerenderingchange', () => start(storage), { once: true });
        else start(storage);
    }
} catch {
    // Telemetry never breaks the page.
}
