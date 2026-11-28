import fs from 'node:fs';
import path from 'node:path';
import { expect, type Browser, type Locator, type Page } from '@playwright/test';

/** Unique per run so retries and other specs never collide with the rows a spec creates. */
export const RUN = Date.now().toString(36);

/** A small real image every uploader accepts. */
export const SEAL = path.resolve('public/sic-seal.png');
export const SEAL_BYTES = fs.readFileSync(SEAL);

/** A signed-out visitor's page with JavaScript disabled: what the server-rendered HTML alone shows. Close it with `page.context().close()`. */
export async function visitorPage(browser: Browser): Promise<Page> {
    const context = await browser.newContext({ javaScriptEnabled: false });
    return context.newPage();
}

/** Resolves once the island of `component` (a path like `admin/posts/PostForm`) has mounted (`data-island-ready`). */
export const islandHydrated = (page: Page, component: string) =>
    page.waitForFunction((name) => !!document.querySelector(`[data-island$="${name}"][data-island-ready]`), component);

/**
 * The directives of a Cache-Control header, sorted: PHP orders them alphabetically and adds `private` to a bare
 * `no-store`, so specs compare the set of directives, not the header string.
 */
export const cacheDirectives = (header: string | undefined) =>
    (header ?? '')
        .split(',')
        .map((directive) => directive.trim())
        .filter((directive) => directive && directive !== 'private')
        .sort();

/** Clicks `trigger` until `expected` shows: the click is ignored while its island is still mounting. */
export const clickUntilVisible = (trigger: Locator, expected: Locator) =>
    expect(async () => {
        await trigger.click({ timeout: 2000 });
        await expect(expected).toBeVisible({ timeout: 2000 });
    }).toPass({ timeout: 15_000 });

/** The Home Page's edit URL, found on the Pages list by its "Home page" role pill. */
export async function homePageEditUrl(page: Page): Promise<string> {
    // Search narrows the list (other specs add pages in parallel); the role pill picks the Home Page among the
    // Department pages whose slug is also `home`.
    await page.goto('/admin/pages?q=home');
    const href = await page
        .locator('tr', { hasText: 'Home page' })
        .first()
        .locator('a[href$="/edit"]')
        .first()
        .getAttribute('href');
    expect(href, 'the Home Page edit link').toMatch(/^\/admin\/pages\/\d+\/edit$/);
    return href!;
}

/** Opens a Page's editor and expands its first carousel row, so its Slide designer (heading "Slides") shows. */
export async function openPageSlides(page: Page, editUrl: string) {
    await page.goto(editUrl);
    const toggle = page.locator('[data-section-expand]').first();
    const heading = page.getByRole('heading', { level: 3, name: 'Slides' });
    // Like clickUntilVisible, but a retry never clicks an expanded row: that would collapse it again.
    await expect(async () => {
        if ((await toggle.getAttribute('aria-expanded', { timeout: 2000 })) !== 'true')
            await toggle.click({ timeout: 2000 });
        await expect(heading).toBeVisible({ timeout: 2000 });
    }).toPass({ timeout: 15_000 });
}
