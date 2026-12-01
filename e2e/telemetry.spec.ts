import { expect, test, type Page, type Request } from '@playwright/test';
import { ADMIN } from './auth-state';

// The public tracker (`resources/js/scripts/telemetry.ts`) against `POST /api/telemetry` (contract in the
// Analytics work): an anonymous visit sends a view and an engage; staff and GPC browsers send nothing.

const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/;
const isTelemetry = (request: Request, type: 'view' | 'engage') =>
    request.method() === 'POST' &&
    new URL(request.url()).pathname === '/api/telemetry' &&
    (request.postDataJSON() as { type?: string } | null)?.type === type;

/** Every telemetry request the page sends, from now on. */
function collect(page: Page): Request[] {
    const sent: Request[] = [];
    page.on('request', (request) => {
        if (new URL(request.url()).pathname === '/api/telemetry') sent.push(request);
    });
    return sent;
}

/**
 * Beacon bodies the page sent: Playwright reports a beacon as a `ping` request but cannot read its Blob body. Each
 * call is also counted in localStorage (synchronous, so it survives the page unloading), because Playwright does not
 * report the beacon an unloading page hands to the browser.
 */
type Beacons = { beacons: Record<string, unknown>[] };
const recordBeacons = (page: Page) =>
    page.addInitScript(() => {
        const w = window as unknown as Beacons;
        w.beacons = [];
        const original = navigator.sendBeacon.bind(navigator);
        navigator.sendBeacon = (url, data) => {
            const accepted = original(url, data);
            localStorage.setItem(
                'e2e-beacons',
                `${localStorage.getItem('e2e-beacons') ?? ''}|${location.pathname} ${accepted}`,
            );
            if (data instanceof Blob) void data.text().then((text) => w.beacons.push(JSON.parse(text)));
            return accepted;
        };
    });
const isBeacon = (request: Request) =>
    request.resourceType() === 'ping' && new URL(request.url()).pathname === '/api/telemetry';

test('an anonymous visit sends a view, answered 204, and leaving the page sends an engage', async ({ page }) => {
    await recordBeacons(page);
    const viewResponse = page.waitForResponse((response) => isTelemetry(response.request(), 'view'));
    await page.goto('/');
    const response = await viewResponse;
    expect(response.status()).toBe(204);
    expect(response.headers()['set-cookie']).toBeUndefined();

    const view = response.request().postDataJSON();
    expect(Object.keys(view).sort()).toEqual(
        ['path', 'referrer', 'returning', 'screen', 'sessionId', 'type', 'viewId', 'visitorId'].sort(),
    );
    expect(view).toMatchObject({ type: 'view', path: '/', referrer: null, returning: false, screen: 'desktop' });
    for (const key of ['viewId', 'visitorId', 'sessionId']) expect(view[key], key).toMatch(UUID);

    // Stay visible a moment so the engaged time is above zero, then hide the tab: the engage beacon goes out at once.
    await page.waitForTimeout(300);
    const hiddenBeacon = page.waitForRequest(isBeacon);
    await page.evaluate(() => {
        Object.defineProperty(document, 'visibilityState', { value: 'hidden', configurable: true });
        document.dispatchEvent(new Event('visibilitychange'));
    });
    expect((await (await hiddenBeacon).response())?.status()).toBe(204);
    await expect.poll(() => page.evaluate(() => (window as unknown as Beacons).beacons.length)).toBe(1);
    const [engage] = await page.evaluate(() => (window as unknown as Beacons).beacons);
    expect(Object.keys(engage).sort()).toEqual(
        ['engagedMs', 'path', 'sessionId', 'type', 'viewId', 'visitorId'].sort(),
    );
    expect(engage).toMatchObject({
        type: 'engage',
        viewId: view.viewId,
        visitorId: view.visitorId,
        sessionId: view.sessionId,
        path: '/',
    });
    expect(engage.engagedMs).toBeGreaterThan(0);

    // Shown again, then left: on `pagehide` the unloading page hands one more engage beacon to the browser, which
    // accepts it and delivers it after the page is gone.
    await page.evaluate(() => {
        Object.defineProperty(document, 'visibilityState', { value: 'visible', configurable: true });
        document.dispatchEvent(new Event('visibilitychange'));
    });
    await page.waitForTimeout(300);
    await page.goto('/posts');
    expect(await page.evaluate(() => localStorage.getItem('e2e-beacons'))).toBe('|/ true|/ true');
});

test.describe('signed-in staff', () => {
    test.use({ storageState: ADMIN });

    test('send nothing on public pages', async ({ page }) => {
        const sent = collect(page);
        // The first private response sets the `sic_staff` hint for a browser that lacks it.
        await page.goto('/dashboard');
        await page.goto('/');
        await page.goto('/posts');
        await page.waitForTimeout(500);
        expect(sent.map((request) => request.url())).toEqual([]);
        expect(await page.evaluate(() => localStorage.getItem('sic_vid'))).toBeNull();
    });
});

test('a browser sending Global Privacy Control sends nothing', async ({ page }) => {
    await page.addInitScript(() => {
        Object.defineProperty(Navigator.prototype, 'globalPrivacyControl', { get: () => true, configurable: true });
    });
    const sent = collect(page);
    await page.goto('/');
    await page.goto('/posts');
    await page.waitForTimeout(500);
    expect(sent.map((request) => request.url())).toEqual([]);
    expect(await page.evaluate(() => localStorage.getItem('sic_vid'))).toBeNull();
});
