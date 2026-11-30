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

/**
 * The details tab of a Page or Post editor (`name` is "Page" or "Post"): opened, so its fields (slug, status,
 * Department, image…) can be read and filled. A selected Block switches the panel back to its settings.
 */
export async function openDetails(page: Page, name: 'Page' | 'Post'): Promise<Locator> {
    const tab = page.locator('[data-block-editor]').getByRole('tab', { name, exact: true });
    if ((await tab.getAttribute('aria-selected')) !== 'true') await tab.click();
    const panel = page.locator('[data-editor-details]');
    await expect(panel).toBeVisible();
    return panel;
}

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

/**
 * Opens a Page's editor, selects its Carousel Block in Layers and presses "Edit slides" in the Inspector, so the Slide
 * designer (heading "Slides") shows in the Page editor's slides dialog.
 */
export async function openBlockSlides(page: Page, editUrl: string) {
    await page.goto(editUrl);
    const editor = page.locator('[data-block-editor]');
    const layersTab = editor.getByRole('tab', { name: 'Layers' });
    const carouselLayer = editor.locator('[data-editor-layers]').getByRole('button', { name: 'Carousel', exact: true });
    const heading = page.getByRole('heading', { level: 3, name: 'Slides' });
    // A click is ignored while the island mounts; a retry never reopens a designer that already shows.
    await expect(async () => {
        if (!(await heading.isVisible())) {
            if ((await layersTab.getAttribute('aria-selected', { timeout: 2000 })) !== 'true')
                await layersTab.click({ timeout: 2000 });
            await carouselLayer.first().click({ timeout: 2000 });
            await editor.locator('[data-carousel-edit]').click({ timeout: 2000 });
        }
        await expect(heading).toBeVisible({ timeout: 2000 });
    }).toPass({ timeout: 15_000 });
}
