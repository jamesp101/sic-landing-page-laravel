import { expect, test, type Page } from '@playwright/test';

import { ADMIN, CIT } from './auth-state';
import { DEMO_DEPARTMENTS } from './demo-data';
import { SEAL, clickUntilVisible, homePageEditUrl, openBlockSlides, openDetails, visitorPage } from './support';

/** The Page editor's one Block editor ("Page content"). */
const blockEditor = (page: Page) => page.locator('[data-block-editor]');
/** Inserts a Block from the Block editor's palette by its label ("Banner", "Heading", …). */
const addBlock = (page: Page, label: string) =>
    blockEditor(page)
        .getByRole('button', { name: `Add ${label}`, exact: true })
        .click();
const canvas = (page: Page) => page.frameLocator('iframe[title="Visual canvas"]');

test.describe('page editor (superadmin)', () => {
    test.use({ storageState: ADMIN });

    test('builds a page as one Block document, publishes it and unpublishes it', async ({ page, browser }) => {
        const stamp = Date.now();
        const title = `E2E page ${stamp}`;
        const slug = `e2e-page-${stamp}`;
        const lead = `Lead ${stamp}`;

        await page.goto('/admin/pages/create');
        // One Block editor for the whole Page: no section list, no page-level Undo.
        await expect(blockEditor(page)).toHaveCount(1);
        await expect(page.getByRole('group', { name: 'Page content' })).toHaveAttribute('data-block-editor', '');
        await expect(page.locator('[data-legacy-sections], [data-slides-toggle]')).toHaveCount(0);
        await expect(page.getByRole('button', { name: 'Undo', exact: true })).toHaveCount(1);
        await expect(canvas(page).locator('#sic-root')).toBeAttached();

        await page.getByLabel('Page title').fill(title);
        await expect(page.getByLabel('Page slug (URL path)')).toHaveValue(slug);
        await page.getByLabel('Status', { exact: true }).selectOption('published');
        // An Org chart of a chosen Department or a custom one fits the Main site too: the palette offers it.
        await expect(blockEditor(page).getByRole('button', { name: 'Add Org chart', exact: true })).toBeVisible();
        // Without a data Block nothing can show the main heading.
        await expect(page.locator('[data-hidden-heading]')).toContainText('prints a hidden one');

        await addBlock(page, 'Banner');
        await blockEditor(page).getByLabel('Lead', { exact: true }).fill(lead);
        await addBlock(page, 'Department cards');
        // After the debounce the server prints the Banner on the canvas: an empty title is the Page title, in the h1.
        await expect(canvas(page).locator('[data-block-type="banner"] h1')).toHaveText(title);
        await expect(page.locator('[data-hidden-heading]')).toHaveCount(0);

        await page.getByRole('button', { name: 'Create page' }).click();
        await expect(page).toHaveURL(/\/admin\/pages\/\d+\/edit$/);
        await expect(page.getByLabel('Page title')).toHaveValue(title);
        await expect(canvas(page).locator('[data-block-type="banner"] h1')).toHaveText(title);

        const visitor = await visitorPage(browser);
        await visitor.goto(`/${slug}`);
        await expect(visitor.getByRole('heading', { level: 1, name: title })).toBeVisible();
        await expect(visitor.locator('h1')).toHaveCount(1);
        const text = await visitor.locator('main').innerText();
        expect(text.indexOf(lead)).toBeGreaterThanOrEqual(0);
        expect(text.indexOf(lead)).toBeLessThan(text.indexOf('Our departments'));

        // Changing the title re-prints the Banner's server HTML.
        await page.getByLabel('Page title').fill(`${title} renamed`);
        await expect(canvas(page).locator('[data-block-type="banner"] h1')).toHaveText(`${title} renamed`);
        await page.getByLabel('Page title').fill(title);

        // A draft is a 404 for visitors and still opens in the admin preview.
        await page.getByLabel('Status', { exact: true }).selectOption('draft');
        await page.getByRole('button', { name: 'Save page' }).click();
        await expect(page.getByText('Page saved.').first()).toBeVisible();
        expect((await visitor.goto(`/${slug}`))?.status()).toBe(404);
        await visitor.context().close();

        const preview = await page.goto(page.url().replace(/\/edit$/, '/preview'));
        expect(preview?.status()).toBe(200);
        await expect(page.getByRole('heading', { level: 1, name: title })).toBeVisible();
    });

    test('a reserved address is refused with a message on the slug', async ({ page }) => {
        await page.goto('/admin/pages/create');
        await page.getByLabel('Page title').fill(`E2E reserved ${Date.now()}`);
        await page.getByLabel('Page slug (URL path)').fill('downloads');
        await page.getByRole('button', { name: 'Create page' }).click();

        await expect(page.getByText('The site itself uses this address. Choose another slug.')).toBeVisible();
        await expect(page).toHaveURL(/\/admin\/pages\/create$/);
    });

    test('the pages list links to the editor', async ({ page }) => {
        await page.goto('/admin/pages');
        await expect(page.getByRole('heading', { level: 1, name: 'Pages' })).toBeVisible();
        await page.getByRole('link', { name: 'New page' }).first().click();
        await expect(page).toHaveURL(/\/admin\/pages\/create$/);
    });

    test('the save sends the document and no sections; Ctrl+Z undoes only Block edits', async ({ page }) => {
        const stamp = Date.now();
        const headline = `Saved heading ${stamp}`;
        const saves: string[] = [];
        page.on('request', (request) => {
            if (request.url().includes('/_actions/pages.save')) saves.push(request.postData() ?? '');
        });

        await page.goto('/admin/pages/create');
        await page.getByLabel('Page title').fill(`E2E document ${stamp}`);
        await expect(canvas(page).locator('#sic-root')).toBeAttached();
        await addBlock(page, 'Heading');
        await blockEditor(page).getByLabel('Heading text').fill(headline);
        await expect(canvas(page).getByRole('heading', { name: headline })).toBeVisible();

        // Ctrl+Z inside the Block editor takes back Block edits only: the title stays as typed.
        const blockUndo = blockEditor(page).getByRole('button', { name: 'Undo', exact: true });
        await blockEditor(page).getByRole('button', { name: 'Desktop width' }).focus();
        await page.keyboard.press('ControlOrMeta+z');
        await expect(canvas(page).getByRole('heading', { name: headline })).toHaveCount(0);
        await expect(page.getByLabel('Page title')).toHaveValue(`E2E document ${stamp}`);
        await blockEditor(page).getByRole('button', { name: 'Redo', exact: true }).click();
        await expect(canvas(page).getByRole('heading', { name: headline })).toBeVisible();
        await expect(blockUndo).toBeEnabled();

        await page.getByRole('button', { name: 'Create page' }).click();
        await expect(page).toHaveURL(/\/admin\/pages\/\d+\/edit$/);
        expect(saves).toHaveLength(1);
        expect(saves[0]).toContain('name="content"');
        expect(saves[0]).toContain(headline);
        expect(saves[0]).not.toContain('name="sections"');

        // The stored document opens clean: Cancel leaves without asking.
        await expect(canvas(page).getByRole('heading', { name: headline })).toBeVisible();
        await expect(blockUndo).toBeDisabled();
        await page.getByRole('link', { name: 'Cancel', exact: true }).click();
        await expect(page).toHaveURL(/\/admin\/pages$/);
    });

    test('"View page" shows the unsaved page inside the site layout and saves nothing', async ({ page }) => {
        const stamp = Date.now();
        const headline = `Unsaved heading ${stamp}`;
        const saves: string[] = [];
        page.on('request', (request) => {
            if (request.url().includes('/_actions/pages.save')) saves.push(request.url());
        });

        await page.goto('/admin/pages/create');
        await page.getByLabel('Page title').fill(`E2E view ${stamp}`);
        await addBlock(page, 'Heading');
        await blockEditor(page).getByLabel('Heading text').fill(headline);

        const viewButton = page.getByRole('button', { name: 'View page' });
        await viewButton.click();
        const view = page.locator('[data-page-view]');
        await expect(view).toBeVisible();
        const frame = page.frameLocator('iframe[name="page-live-view"]');
        // The real public layout: the site header and footer around the unsaved content.
        await expect(frame.getByRole('heading', { name: headline })).toBeVisible();
        await expect(frame.locator('[data-site-header]')).toBeVisible();
        await expect(frame.locator('footer')).toBeVisible();

        // Back to editing keeps every edit, gives focus back, and nothing was saved.
        await view.getByRole('button', { name: 'Back to editing' }).click();
        await expect(view).toHaveCount(0);
        await expect(viewButton).toBeFocused();
        await expect(page.getByLabel('Page title')).toHaveValue(`E2E view ${stamp}`);
        expect(saves).toEqual([]);
    });

    test('an Org chart moved to the Main site is listed as a problem and refused on save', async ({ page }) => {
        const cit = DEMO_DEPARTMENTS.cit;
        const department = page.getByLabel('Department', { exact: true });
        const problems = blockEditor(page).getByRole('button', { name: /^1 problem$/ });
        const offered = blockEditor(page).getByRole('button', { name: 'Add Org chart', exact: true });

        await page.goto('/admin/pages/create');
        await page.getByLabel('Page title').fill(`E2E org chart ${Date.now()}`);
        await department.selectOption({ label: cit.name });
        await expect(offered).toBeVisible();
        await offered.click();
        await expect(problems).toHaveCount(0);

        // The Main site cannot hold the chart of its own Department: the problem shows before any save. The palette
        // still offers the Block, for a chosen Department or a custom chart.
        await openDetails(page, 'Page');
        await department.selectOption({ label: 'Main site' });
        await expect(problems).toBeVisible();
        await expect(offered).toBeVisible();
        // Each problem selects its Block: the Org chart's Inspector replaces the Heading's.
        await addBlock(page, 'Heading');
        const orgChartHeading = blockEditor(page).getByLabel('Heading', { exact: true });
        await expect(orgChartHeading).toHaveCount(0);
        await problems.click();
        await blockEditor(page)
            .getByRole('button', { name: /This element can only be used on a Department's Page/ })
            .click();
        await expect(orgChartHeading).toBeVisible();

        // The server refuses it whatever the editor says, and every edit stays.
        await page.getByRole('button', { name: 'Create page' }).click();
        await expect(page.getByText(/can only be used on a Department's Page/).first()).toBeVisible();
        await expect(page).toHaveURL(/\/admin\/pages\/create$/);

        await openDetails(page, 'Page');
        await department.selectOption({ label: cit.name });
        await expect(problems).toHaveCount(0);
        await expect(offered).toBeVisible();
    });

    test('a Main site page shows a custom Org chart built in the Inspector', async ({ page }) => {
        const stamp = Date.now();
        const chair = `Chair ${stamp}`;
        const member = `Member ${stamp}`;

        await page.goto('/admin/pages/create');
        await page.getByLabel('Page title').fill(`E2E custom chart ${stamp}`);
        await addBlock(page, 'Org chart');
        await blockEditor(page)
            .getByRole('radio', { name: /^Custom chart/ })
            .check();

        await blockEditor(page).getByRole('button', { name: 'Add person' }).click();
        await blockEditor(page).getByLabel('Name').nth(0).fill(chair);
        await blockEditor(page).getByRole('button', { name: 'Add person' }).click();
        await blockEditor(page).getByLabel('Name').nth(1).fill(member);
        await blockEditor(page).getByLabel('Reports to').nth(1).selectOption({ label: chair });

        // The server prints the chart on the canvas: the member nested under the chair.
        const chart = canvas(page).locator('[data-block-type="org-chart"]');
        await expect(chart.getByText(chair)).toBeVisible();
        await expect(chart.getByText(member)).toBeVisible();
        await expect(chart.locator('.org-list .org-list').getByText(member)).toBeVisible();
        await expect(blockEditor(page).getByRole('button', { name: /problem/ })).toHaveCount(0);
    });
});

test.describe('page editor (department user)', () => {
    test.use({ storageState: CIT });

    test('a department user builds pages for their own department only', async ({ page }) => {
        await page.goto('/admin/pages/create');

        await expect(page.getByLabel('Department', { exact: true })).toBeDisabled();
        await expect(page.getByLabel('Department', { exact: true }).locator('option')).toHaveCount(1);
        // A Department's Page is offered the Org chart (of its own Department by default).
        await expect(blockEditor(page).getByRole('button', { name: 'Add Org chart', exact: true })).toBeVisible();
    });
});

// The seeded Pages hold a Carousel Block: its overlay hosts the Slide designer of the Page's scope.
test.describe('page editor and its slides (superadmin)', () => {
    test.use({ storageState: ADMIN });

    test('the home page Carousel Block opens the slide designer of the Main site', async ({ page }) => {
        await openBlockSlides(page, await homePageEditUrl(page));
        await expect(page.locator('h1')).toHaveCount(1);
        await expect(page.getByRole('heading', { level: 3, name: 'Slides' })).toHaveCount(1);
        await expect(page.locator('[data-slides-overlay] [data-carousel-panel]')).toContainText(
            'Slides shown on the Main site',
        );
    });
});

// The Home Page's Carousel Block hosts the Slide designer. This test never stores a Slide: every `carousels.*`
// request is aborted, and the drafts are discarded on the way out.
test.describe('page editor and the embedded slide designer (superadmin)', () => {
    test.use({ storageState: ADMIN });

    test('an unsaved slide in the Carousel Block overlay shares the page’s one leave guard', async ({ page }) => {
        await page.route('**/_actions/carousels.*', (route) => route.abort());
        const unloadPrompts: string[] = [];
        page.on('dialog', (dialog) => {
            unloadPrompts.push(dialog.type());
            void dialog.accept();
        });

        const editUrl = await homePageEditUrl(page);
        const overlay = page.locator('[data-slides-overlay]');
        const designer = overlay.locator('[data-slide-designer]');
        const canvasLayers = designer.locator('[data-designer-area]').first().locator('[data-layer-id]');
        const unsavedDraft = async () => {
            await clickUntilVisible(
                designer.getByRole('button', { name: 'Add slide' }).first(),
                designer.getByRole('button', { name: 'Create slide' }),
            );
            await page.locator('#slide-image').setInputFiles(SEAL);
            await page.getByRole('button', { name: 'Apply Crop' }).click();
            await designer.getByRole('button', { name: 'Add text', exact: true }).click();
            await expect(canvasLayers).toHaveCount(1);
        };

        // A reload with only a Slide unsaved raises exactly one beforeunload prompt (the page owns the one guard).
        await openBlockSlides(page, editUrl);
        const original = await page.getByLabel('Page title').inputValue();
        await unsavedDraft();
        await page.reload();
        await expect(page.getByLabel('Page title')).toHaveValue(original);
        expect(unloadPrompts).toEqual(['beforeunload']);

        // After closing the overlay discards the Slide, nothing is left to guard: Cancel leaves without asking.
        await openBlockSlides(page, editUrl);
        await unsavedDraft();
        await overlay.getByRole('button', { name: 'Close', exact: true }).click();
        await page
            .getByRole('dialog')
            .filter({ hasText: 'Discard unsaved slide changes?' })
            .getByRole('button', { name: 'Discard' })
            .click();
        await expect(overlay).toHaveCount(0);
        await page.getByRole('link', { name: 'Cancel', exact: true }).click();
        await expect(page).toHaveURL(/\/admin\/pages$/);
        expect(unloadPrompts).toEqual(['beforeunload']);
    });
});

// A Page that holds a Carousel Block edits its Slides in the Block's full-screen overlay. The Department page keeps its
// new Slide off the main page (as above); the keys test aborts every `carousels.*` request and stores nothing.
test.describe('the Carousel Block and its slide designer (superadmin)', () => {
    test.use({ storageState: ADMIN });

    /** Creates a Published Page holding a Carousel Block (in `department`, else the Main site); returns its edit URL. */
    async function createCarouselPage(page: Page, title: string, department?: string): Promise<string> {
        await page.goto('/admin/pages/create');
        await page.getByLabel('Page title').fill(title);
        await page.getByLabel('Status', { exact: true }).selectOption('published');
        if (department) await page.getByLabel('Department', { exact: true }).selectOption({ label: department });
        await addBlock(page, 'Carousel');
        await page.getByRole('button', { name: 'Create page' }).click();
        await expect(page).toHaveURL(/\/admin\/pages\/\d+\/edit$/);
        return new URL(page.url()).pathname;
    }

    test('a new page asks to be created before its slides are edited', async ({ page }) => {
        await page.goto('/admin/pages/create');
        await page.getByLabel('Page title').fill(`E2E carousel draft ${Date.now()}`);
        await addBlock(page, 'Carousel');

        const inspector = blockEditor(page).getByRole('group', { name: 'Inspector' });
        await expect(inspector.locator('[data-slides-create-first]')).toHaveText(
            'Create the page first. Its slides can then be edited here.',
        );
        await expect(inspector.locator('[data-carousel-edit]')).toHaveCount(0);
    });

    test('a department page edits its slides in the Carousel Block overlay, each saved on its own', async ({
        page,
        browser,
    }) => {
        const stamp = Date.now();
        const cba = DEMO_DEPARTMENTS.cba;
        const headline = `E2E block slide ${stamp}`;
        const edited = `${headline} edited`;
        const editUrl = await createCarouselPage(page, `E2E carousel page ${stamp}`, cba.name);
        const pageSaves: string[] = [];
        page.on('request', (request) => {
            if (request.url().includes('/_actions/pages.save')) pageSaves.push(request.url());
        });
        const carouselAction = (action: string) =>
            page.waitForResponse((r) => r.url().includes(`/_actions/carousels.${action}`) && r.ok());

        await openBlockSlides(page, editUrl);
        const overlay = page.locator('[data-slides-overlay]');
        await expect(overlay).toHaveAttribute('role', 'dialog');
        await expect(overlay.getByRole('heading', { level: 2, name: 'Carousel slides' })).toBeVisible();
        const designer = overlay.locator('[data-carousel-panel]');
        await expect(designer).toContainText(`Slides of ${cba.name}.`);

        // A new Slide from the Department page belongs to the Department; it is kept off the main page here.
        await clickUntilVisible(
            designer.getByRole('button', { name: 'Add slide' }).first(),
            designer.getByRole('button', { name: 'Create slide' }),
        );
        await page.locator('#slide-image').setInputFiles(SEAL);
        await page.getByRole('button', { name: 'Apply Crop' }).click();
        await designer.getByRole('checkbox', { name: /Display on the main page/ }).uncheck();
        await designer.getByRole('button', { name: 'Add text', exact: true }).click();
        await page.locator('#layer-text').fill(headline);
        const created = carouselAction('create');
        await designer.getByRole('button', { name: 'Create slide' }).click();
        await created;
        await expect(designer.getByRole('button', { name: 'Saved' })).toBeVisible();

        // Editing a Layer and saving the Slide sends carousels.update; the Page itself is never saved.
        await designer.getByRole('button', { name: `Text: ${headline}` }).click();
        await page.locator('#layer-text').fill(edited);
        const updated = carouselAction('update');
        await designer.getByRole('button', { name: 'Save slide' }).click();
        await updated;
        await expect(designer.getByRole('button', { name: 'Saved' })).toBeVisible();
        expect(pageSaves).toEqual([]);

        // The public Page shows the saved Slide, with the carousel's hidden h1 as the page's only h1.
        const visitor = await visitorPage(browser);
        await visitor.goto(`/departments/${cba.slug}/e2e-carousel-page-${stamp}`);
        await expect(visitor.locator('section[aria-roledescription="carousel"]')).toContainText(edited);
        await expect(visitor.locator('h1')).toHaveCount(1);
        await visitor.context().close();

        // Closing with an unsaved Layer edit asks first; Cancel keeps the designer and the edit.
        const close = overlay.getByRole('button', { name: 'Close', exact: true });
        const editButton = blockEditor(page).locator('[data-carousel-edit]');
        await page.locator('#layer-text').fill(`${edited} unsaved`);
        await close.click();
        const leave = page.getByRole('dialog').filter({ hasText: 'Discard unsaved slide changes?' });
        await expect(leave).toBeVisible();
        await leave.getByRole('button', { name: 'Cancel' }).click();
        await expect(leave).toBeHidden();
        await expect(page.locator('#layer-text')).toHaveValue(`${edited} unsaved`);

        // Discard closes the overlay and gives focus back to "Edit slides"; with nothing unsaved, closing never asks.
        await close.click();
        await leave.getByRole('button', { name: 'Discard' }).click();
        await expect(overlay).toHaveCount(0);
        await expect(editButton).toBeFocused();
        await editButton.click();
        await expect(overlay).toBeVisible();
        await close.click();
        await expect(overlay).toHaveCount(0);
        await expect(page.getByRole('dialog')).toHaveCount(0);
    });

    test('inside the overlay Ctrl+Z, Ctrl+S and Escape belong to the slide designer', async ({ page }) => {
        const carouselRequests: string[] = [];
        await page.route('**/_actions/carousels.*', (route) => {
            carouselRequests.push(route.request().url());
            return route.abort();
        });
        await createCarouselPage(page, `E2E carousel keys ${Date.now()}`);
        const pageSaves: string[] = [];
        page.on('request', (request) => {
            if (request.url().includes('/_actions/pages.save')) pageSaves.push(request.url());
        });
        const blockUndo = blockEditor(page).getByRole('button', { name: 'Undo', exact: true });

        // A Block is inserted: a Block editor undo step.
        await addBlock(page, 'Heading');
        await expect(blockUndo).toBeEnabled();

        await blockEditor(page).getByRole('tab', { name: 'Layers' }).click();
        await blockEditor(page)
            .locator('[data-editor-layers]')
            .getByRole('button', { name: 'Carousel', exact: true })
            .click();
        await blockEditor(page).locator('[data-carousel-edit]').click();
        const overlay = page.locator('[data-slides-overlay]');
        const designer = overlay.locator('[data-slide-designer]');
        await expect(designer.getByRole('heading', { level: 3, name: 'Slides' })).toBeVisible();
        const canvasLayers = designer.locator('[data-designer-area]').first().locator('[data-layer-id]');

        // A new, unsaved Slide with an image.
        await clickUntilVisible(
            designer.getByRole('button', { name: 'Add slide' }).first(),
            designer.getByRole('button', { name: 'Create slide' }),
        );
        await page.locator('#slide-image').setInputFiles(SEAL);
        await page.getByRole('button', { name: 'Apply Crop' }).click();

        // Ctrl+Z inside the designer undoes the Layer only: the Block editor can still undo its Heading.
        const addText = designer.getByRole('button', { name: 'Add text', exact: true });
        await addText.click();
        await expect(canvasLayers).toHaveCount(1);
        await page.keyboard.press('Control+z');
        await expect(canvasLayers).toHaveCount(0);
        await expect(blockUndo).toBeEnabled();

        // Ctrl+S inside the designer sends the Slide (aborted here), never the Page.
        await addText.click();
        await canvasLayers.first().click();
        const sent = page.waitForRequest((request) => request.url().includes('/_actions/carousels.'));
        await page.keyboard.press('Control+s');
        await sent;
        expect(pageSaves).toEqual([]);

        // Escape deselects the Layer; the Carousel Block stays selected, so the overlay stays open.
        await page.keyboard.press('Escape');
        await expect(overlay).toBeVisible();

        // Closing discards the draft; back in the Block editor, Ctrl+Z undoes the Heading.
        await overlay.getByRole('button', { name: 'Close', exact: true }).click();
        await page
            .getByRole('dialog')
            .filter({ hasText: 'Discard unsaved slide changes?' })
            .getByRole('button', { name: 'Discard' })
            .click();
        await expect(overlay).toHaveCount(0);
        await blockEditor(page).getByRole('button', { name: 'Desktop width' }).focus();
        await page.keyboard.press('Control+z');
        await expect(blockUndo).toBeDisabled();
        expect(carouselRequests).toHaveLength(1);
    });
});
