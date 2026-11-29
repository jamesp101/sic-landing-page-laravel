import { expect, test, type Locator, type Page } from '@playwright/test';

import { ADMIN, CIT } from './auth-state';
import { DEMO_DEPARTMENTS } from './demo-data';
import { SEAL, clickUntilVisible, homePageEditUrl, openPageSlides, visitorPage } from './support';

const sectionRows = (page: Page) => page.locator('[data-section-key]');
const addSection = (page: Page, label: string) => page.getByRole('button', { name: label, exact: true }).click();

/** A section row's drag handle, found by the section's label whatever its position. */
const handle = (page: Page, label: string) =>
    page.getByRole('button', { name: new RegExp(`^Reorder section \\d+ \\(${label}\\)`) });
/** The rows of the page editor's section list (the `<li>`s of its dnd zone). */
const sectionItems = (page: Page) => page.locator('section[aria-labelledby="sections-heading"] ol > li');
const moved = (page: Page, position: number) =>
    page.getByRole('status').filter({ hasText: new RegExp(`^Section moved to position ${position}\\.$`) });
const canvas = (page: Page) => page.frameLocator('iframe[title="Visual canvas"]');

/** Pointer-drags a row by its handle until the dragged row's centre sits over the centre of `target`. */
async function dragRow(page: Page, label: string, target: Locator) {
    // A section preview arriving mid-drag would move the rows: measure once every preview has settled.
    await expect(page.getByText('Updating…')).toHaveCount(0);
    const grip = await handle(page, label).boundingBox();
    const row = await sectionItems(page)
        .filter({ has: handle(page, label) })
        .boundingBox();
    const to = await target.boundingBox();
    expect(grip && row && to).toBeTruthy();
    const x = grip!.x + grip!.width / 2;
    const y = grip!.y + grip!.height / 2;
    // svelte-dnd-action places the dragged clone by its centre: move the pointer by the distance between the centres.
    const dy = to!.y + to!.height / 2 - (row!.y + row!.height / 2);
    await page.mouse.move(x, y);
    await page.mouse.down();
    await page.mouse.move(x + 4, y + 8, { steps: 5 });
    await page.mouse.move(x + 4, y + dy, { steps: 25 });
    await page.mouse.move(x + 4, y + dy + 4, { steps: 5 });
    await page.mouse.up();
}

test.describe('page editor (superadmin)', () => {
    test.use({ storageState: ADMIN });

    test('builds a page from sections, publishes it, reorders it and unpublishes it', async ({ page, browser }) => {
        const stamp = Date.now();
        const title = `E2E page ${stamp}`;
        const slug = `e2e-page-${stamp}`;
        const lead = `Lead ${stamp}`;

        await page.goto('/admin/pages/create');
        await page.getByLabel('Page title').fill(title);
        await expect(page.getByLabel('Page slug (URL path)')).toHaveValue(slug);
        await page.getByLabel('Status', { exact: true }).selectOption('published');
        // An Org chart belongs on a Department page: it is not offered for the Main site.
        await expect(page.getByRole('button', { name: 'Org chart', exact: true })).toHaveCount(0);

        await addSection(page, 'Banner');
        // The selected row shows its settings inline, under its header.
        await page
            .locator('li', { has: sectionRows(page).first() })
            .getByLabel('Introduction')
            .fill(lead);
        await addSection(page, 'Departments cards');
        await expect(sectionRows(page)).toHaveCount(2);
        await page.getByRole('button', { name: 'Create page' }).click();
        await expect(page).toHaveURL(/\/admin\/pages\/\d+\/edit$/);
        await expect(page.getByLabel('Page title')).toHaveValue(title);

        const visitor = await visitorPage(browser);
        await visitor.goto(`/${slug}`);
        await expect(visitor.getByRole('heading', { level: 1, name: title })).toBeVisible();
        await expect(visitor.locator('h1')).toHaveCount(1);
        const order = async () => {
            const text = await visitor.locator('main').innerText();
            return text.indexOf(lead) < text.indexOf('Our departments');
        };
        expect(await order()).toBe(true);

        // Move the cards above the banner, undo it, move again and save: the public page follows.
        await page.getByRole('button', { name: 'Move section 2 up' }).click();
        await expect(sectionRows(page).first()).toContainText('Departments cards');
        await page.getByRole('button', { name: 'Undo', exact: true }).click();
        await expect(sectionRows(page).first()).toContainText('Banner');
        await page.getByRole('button', { name: 'Redo', exact: true }).click();
        await page.getByRole('button', { name: 'Save page' }).click();
        await expect(page.getByText('Page saved.')).toBeVisible();
        await expect(page).toHaveURL(/\/admin\/pages\/\d+\/edit$/);
        await visitor.reload();
        expect(await order()).toBe(false);

        // A hidden section leaves the public page; the rest stays.
        await page.getByRole('checkbox', { name: 'Show on the page (section 1)' }).uncheck();
        await page.getByRole('button', { name: 'Save page' }).click();
        await expect(page.getByText('Page saved.').first()).toBeVisible();
        await visitor.reload();
        await expect(visitor.getByRole('heading', { name: 'Our departments' })).toHaveCount(0);
        await expect(visitor.getByText(lead)).toBeVisible();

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

    test('a Rich content section dragged by its handle moves in one undo step and keeps its blocks', async ({
        page,
    }) => {
        const stamp = Date.now();
        const headline = `Dragged ${stamp}`;
        // Tall enough that every row, the Block editor included, is on screen for the pointer drag.
        await page.setViewportSize({ width: 1600, height: 2400 });
        await page.goto('/admin/pages/create');
        await page.getByLabel('Page title').fill(`E2E dragged ${stamp}`);
        await addSection(page, 'Rich content');
        await expect(canvas(page).locator('#sic-root')).toBeAttached();
        await page.getByRole('button', { name: 'Add Heading', exact: true }).click();
        await page.getByLabel('Heading text').fill(headline);
        await expect(canvas(page).getByRole('heading', { name: headline })).toBeVisible();
        await addSection(page, 'Banner');
        await addSection(page, 'Departments cards');
        await expect(sectionRows(page)).toContainText(['Rich content', 'Banner', 'Departments cards']);

        // The Rich content row (Block editor iframe included) is dragged by its own handle to the end, across two positions.
        await dragRow(page, 'Rich content', sectionItems(page).last());
        await expect(sectionRows(page)).toContainText(['Banner', 'Departments cards', 'Rich content']);
        await expect(moved(page, 3)).toHaveCount(1);
        await expect(sectionRows(page).last()).toBeFocused();
        // The dropped row still holds exactly one Block editor, and it still shows the heading.
        await expect(page.locator('[data-block-editor]')).toHaveCount(1);
        await expect(sectionItems(page).last().locator('[data-block-editor]')).toHaveCount(1);
        await expect(canvas(page).getByRole('heading', { name: headline })).toHaveCount(1);

        // The whole drag is one step of the page's history.
        await page.getByRole('button', { name: 'Undo', exact: true }).first().click();
        await expect(sectionRows(page)).toContainText(['Rich content', 'Banner', 'Departments cards']);
        await page.getByRole('button', { name: 'Redo', exact: true }).first().click();
        await expect(sectionRows(page)).toContainText(['Banner', 'Departments cards', 'Rich content']);
        await expect(canvas(page).getByRole('heading', { name: headline })).toHaveCount(1);

        // The Page saves the dropped order and the blocks once.
        await page.getByRole('button', { name: 'Create page' }).click();
        await expect(page).toHaveURL(/\/admin\/pages\/\d+\/edit$/);
        await page.getByRole('button', { name: 'Save page' }).click();
        await expect(page.getByText('Page saved.')).toBeVisible();
        await page.reload();
        await expect(sectionRows(page)).toContainText(['Banner', 'Departments cards', 'Rich content']);
        await expect(page.locator('[data-block-editor]')).toHaveCount(1);
        await expect(canvas(page).locator('#sic-root')).toBeAttached();
        await expect(canvas(page).getByRole('heading', { name: headline })).toHaveCount(1);
    });

    test('the handle moves its section with the arrow, Home and End keys and keeps focus', async ({ page }) => {
        await page.goto('/admin/pages/create');
        await addSection(page, 'Banner');
        await addSection(page, 'Departments cards');
        await addSection(page, 'Downloads list');
        await expect(sectionRows(page)).toContainText(['Banner', 'Departments cards', 'Downloads']);

        const banner = handle(page, 'Banner');
        await banner.focus();
        await page.keyboard.press('ArrowDown');
        await expect(sectionRows(page)).toContainText(['Departments cards', 'Banner', 'Downloads']);
        await expect(moved(page, 2)).toHaveCount(1);
        await expect(banner).toBeFocused();
        await page.keyboard.press('End');
        await expect(sectionRows(page)).toContainText(['Departments cards', 'Downloads', 'Banner']);
        await expect(banner).toBeFocused();
        // Past the end nothing moves.
        await page.keyboard.press('ArrowDown');
        await expect(sectionRows(page)).toContainText(['Departments cards', 'Downloads', 'Banner']);
        await page.keyboard.press('ArrowUp');
        await expect(sectionRows(page)).toContainText(['Departments cards', 'Banner', 'Downloads']);
        await page.keyboard.press('Home');
        await expect(sectionRows(page)).toContainText(['Banner', 'Departments cards', 'Downloads']);
        await expect(moved(page, 1)).toHaveCount(1);
        await expect(banner).toBeFocused();

        // Ctrl/Cmd+Z on the focused handle is the page's Undo: it takes back the last move.
        await page.keyboard.press('ControlOrMeta+z');
        await expect(sectionRows(page)).toContainText(['Departments cards', 'Banner', 'Downloads']);
    });

    test('every row previews its public markup, and the preview follows moves and undo', async ({ page }) => {
        /** The body of the section row at `position` (0-based), found by the row's key so it follows its section. */
        const panel = async (position: number) => {
            const key = await sectionRows(page).nth(position).getAttribute('data-section-key');
            return page.locator(`#section-panel-${key}`);
        };
        const first = `Preview first ${Date.now()}`;
        const second = `Preview second ${Date.now()}`;

        await page.goto('/admin/pages/create');
        await page.getByLabel('Page title').fill(`E2E preview ${Date.now()}`);
        await addSection(page, 'Banner');
        const firstPanel = await panel(0);
        await firstPanel.getByLabel('Title', { exact: true }).fill(first);
        await expect(firstPanel.locator('[data-section-preview] h1')).toHaveText(first);

        await addSection(page, 'Banner');
        const secondPanel = await panel(1);
        await secondPanel.getByLabel('Title', { exact: true }).fill(second);
        await expect(secondPanel.locator('[data-section-preview] h2')).toHaveText(second);
        // The first Banner is no longer selected: its settings are gone, its preview stays.
        await expect(firstPanel.getByLabel('Title', { exact: true })).toHaveCount(0);
        await expect(firstPanel.locator('[data-section-preview] h1')).toHaveText(first);

        // Moving the second Banner first makes it the page heading; the other Banner becomes an h2.
        await page.getByRole('button', { name: 'Move section 2 up' }).click();
        await expect(sectionRows(page).first()).toContainText(second);
        await expect(secondPanel.locator('[data-section-preview] h1')).toHaveText(second);
        await expect(firstPanel.locator('[data-section-preview] h2')).toHaveText(first);
        await expect(firstPanel.locator('[data-section-preview] h1')).toHaveCount(0);

        // Ctrl/Cmd+Z takes the move back, and the previews follow.
        await page.keyboard.press('ControlOrMeta+z');
        await expect(sectionRows(page).first()).toContainText(first);
        await expect(firstPanel.locator('[data-section-preview] h1')).toHaveText(first);
        await expect(secondPanel.locator('[data-section-preview] h2')).toHaveText(second);
    });

    test('a click on the handle does not leave the row draggable', async ({ page }) => {
        await page.goto('/admin/pages/create');
        await addSection(page, 'Banner');
        await addSection(page, 'Departments cards');
        await expect(sectionRows(page)).toContainText(['Banner', 'Departments cards']);

        // A press and release with no movement is not a drag.
        await handle(page, 'Banner').click();
        await expect(sectionRows(page)).toContainText(['Banner', 'Departments cards']);

        // A pointer drag that starts on the row's select button moves nothing.
        const from = await sectionRows(page).first().boundingBox();
        const to = await sectionItems(page).nth(1).boundingBox();
        expect(from && to).toBeTruthy();
        await page.mouse.move(from!.x + from!.width / 2, from!.y + from!.height / 2);
        await page.mouse.down();
        await page.mouse.move(from!.x + from!.width / 2, from!.y + from!.height / 2 + 8, { steps: 4 });
        await page.mouse.move(to!.x + to!.width / 2, to!.y + to!.height - 4, { steps: 16 });
        await page.mouse.up();
        await expect(sectionRows(page)).toContainText(['Banner', 'Departments cards']);
        await expect(moved(page, 2)).toHaveCount(0);
    });
});

test.describe('page editor (department user)', () => {
    test.use({ storageState: CIT });

    test('a department user builds pages for their own department only', async ({ page }) => {
        await page.goto('/admin/pages/create');

        await expect(page.getByLabel('Department', { exact: true })).toBeDisabled();
        await expect(page.getByLabel('Department', { exact: true }).locator('option')).toHaveCount(1);
        await expect(page.getByRole('button', { name: 'Org chart', exact: true })).toBeVisible();
    });
});

// The slide test writes a Slide on a Department page and keeps it off the main page: the standalone designer of
// carousel.spec.ts, open at the same time in another worker, then never meets it on the Main site.
test.describe('page editor and its slides (superadmin)', () => {
    test.use({ storageState: ADMIN });

    test('the home page carousel row opens the slide designer under the page h1', async ({ page }) => {
        await openPageSlides(page, await homePageEditUrl(page));
        await expect(page.locator('h1')).toHaveCount(1);
        await expect(page.getByRole('heading', { level: 3, name: 'Slides' })).toHaveCount(1);
        await expect(page.locator('[data-carousel-panel]')).toContainText('Slides shown on the Main site');
    });

    test('a department page carousel row edits its slides, each saved on its own', async ({ page, browser }) => {
        // Its own stamp, not RUN: carousel.spec.ts counts the slides whose text holds RUN.
        const headline = `E2E page slide ${Date.now()}`;
        const edited = `${headline} edited`;
        const cba = DEMO_DEPARTMENTS.cba;
        const carouselAction = (action: string) =>
            page.waitForResponse((r) => r.url().includes(`/_actions/carousels.${action}`) && r.ok());
        const pageSaves: string[] = [];
        page.on('request', (request) => {
            if (request.url().includes('/_actions/pages.save')) pageSaves.push(request.url());
        });

        // The Department's page is titled with its name and carries the "Department page" role pill.
        await page.goto(`/admin/pages?q=${encodeURIComponent(cba.name)}`);
        const editUrl = await page
            .locator('tr', { hasText: 'Department page' })
            .filter({ hasText: cba.name })
            .first()
            .locator('a[href$="/edit"]')
            .first()
            .getAttribute('href');
        expect(editUrl, `${cba.name} page`).toMatch(/^\/admin\/pages\/\d+\/edit$/);
        await openPageSlides(page, editUrl!);
        // The page may also hold Block editors (their palettes have "Add Text" too): look inside the panel.
        const designer = page.locator('[data-carousel-panel]');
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
        await expect(designer.locator(`[data-slide-id][aria-label*="${headline}"]`)).toHaveCount(1);

        // Editing a Layer and saving the Slide sends carousels.update.
        await designer.getByRole('button', { name: `Text: ${headline}` }).click();
        await page.locator('#layer-text').fill(edited);
        const updated = carouselAction('update');
        await designer.getByRole('button', { name: 'Save slide' }).click();
        await updated;
        await expect(designer.getByRole('button', { name: 'Saved' })).toBeVisible();

        // The Page itself stayed clean: nothing went through pages.save, and Undo (page history) has nothing to undo.
        expect(pageSaves).toEqual([]);
        await expect(page.getByRole('button', { name: 'Undo', exact: true }).first()).toBeDisabled();

        // The public Department page shows the saved Slide (a6); the home page does not.
        const visitor = await visitorPage(browser);
        await visitor.goto(`/departments/${cba.slug}`);
        await expect(visitor.locator('section[aria-roledescription="carousel"]')).toContainText(edited);
        await visitor.goto('/');
        await expect(visitor.getByText(edited)).toHaveCount(0);
        await visitor.context().close();

        // Collapsing the row with an unsaved Layer edit asks first; Cancel keeps the designer and the edit.
        await page.locator('#layer-text').fill(`${edited} unsaved`);
        const toggle = page.locator('[data-section-expand]').first();
        await toggle.click();
        const leave = page.getByRole('dialog').filter({ hasText: 'Discard unsaved slide changes?' });
        await expect(leave).toBeVisible();
        await leave.getByRole('button', { name: 'Cancel' }).click();
        await expect(leave).toBeHidden();
        await expect(page.locator('#layer-text')).toHaveValue(`${edited} unsaved`);
        await expect(toggle).toHaveAttribute('aria-expanded', 'true');

        // Discard collapses the row; with nothing unsaved left, expanding and collapsing again never asks.
        await toggle.click();
        await leave.getByRole('button', { name: 'Discard' }).click();
        await expect(page.getByRole('heading', { level: 3, name: 'Slides' })).toHaveCount(0);
        await toggle.click();
        await expect(page.getByRole('heading', { level: 3, name: 'Slides' })).toBeVisible();
        await toggle.click();
        await expect(page.getByRole('heading', { level: 3, name: 'Slides' })).toHaveCount(0);
        await expect(page.getByRole('dialog')).toHaveCount(0);
        // The run's database is thrown away afterwards; the Slide stays on the Department page.
    });

    test('a new page asks to be created before its slides are edited', async ({ page }) => {
        await page.goto('/admin/pages/create');
        await addSection(page, 'Carousel');
        await page.locator('[data-section-expand]').first().click();
        await expect(page.getByText('Create the page first. Its slides can then be edited here.')).toBeVisible();
        await expect(page.getByRole('heading', { level: 3, name: 'Slides' })).toHaveCount(0);
        // Leave without saving.
    });
});

// The Home Page's carousel row hosts the Slide designer. This test never stores a Slide: every `carousels.*` request
// is aborted (the Ctrl+S check only needs it sent), and the drafts are discarded on the way out.
test.describe('page editor and the embedded slide designer (superadmin)', () => {
    test.use({ storageState: ADMIN });

    test('the page editor and the embedded slide designer share keys and one leave prompt', async ({ page }) => {
        const carouselRequests: string[] = [];
        await page.route('**/_actions/carousels.*', (route) => {
            carouselRequests.push(route.request().url());
            return route.abort();
        });
        const unloadPrompts: string[] = [];
        page.on('dialog', (dialog) => {
            unloadPrompts.push(dialog.type());
            void dialog.accept();
        });

        const editUrl = await homePageEditUrl(page);
        await openPageSlides(page, editUrl);
        const designer = page.locator('[data-slide-designer]');
        const canvasLayers = designer.locator('[data-designer-area]').first().locator('[data-layer-id]');
        const pageUndo = page.getByRole('button', { name: 'Undo', exact: true }).first();
        const title = page.getByLabel('Page title');
        const original = await title.inputValue();
        const edited = `${original} E2E keys`;
        // Page fields are outside the page history, so the page change here is a section's "Show on the page".
        const shown = page.getByRole('checkbox', { name: /^Show on the page/ }).last();
        await expect(shown).toBeChecked();

        // A new, unsaved Slide with an image, so the Layer counts below never depend on which Slide opens first.
        const newDraft = async () => {
            await clickUntilVisible(
                designer.getByRole('button', { name: 'Add slide' }).first(),
                designer.getByRole('button', { name: 'Create slide' }),
            );
            await page.locator('#slide-image').setInputFiles(SEAL);
            await page.getByRole('button', { name: 'Apply Crop' }).click();
        };

        // Ctrl+S can send the draft, and the designer has unsaved changes.
        await newDraft();

        // A page section is hidden: a page undo step.
        await shown.uncheck();
        await expect(pageUndo).toBeEnabled();

        // Ctrl+Z inside the designer undoes the Layer only: the section stays hidden and the page can still undo.
        const addText = designer.getByRole('button', { name: 'Add text', exact: true });
        await addText.click();
        await expect(canvasLayers).toHaveCount(1);
        await page.keyboard.press('Control+z');
        await expect(canvasLayers).toHaveCount(0);
        await expect(shown).not.toBeChecked();
        await expect(pageUndo).toBeEnabled();

        // Ctrl+Z outside the designer undoes the page only: the section shows again, the Layer and its undo stay.
        await addText.click();
        await expect(canvasLayers).toHaveCount(1);
        await page.locator('#sections-heading').focus();
        await page.keyboard.press('Control+z');
        await expect(shown).toBeChecked();
        await expect(canvasLayers).toHaveCount(1);
        await expect(designer.getByRole('button', { name: 'Undo', exact: true })).toBeEnabled();

        // Ctrl+S in the Title is not the designer's; Ctrl+S inside it sends the Slide (aborted here, so nothing is stored).
        await title.focus();
        await page.keyboard.press('Control+s');
        await canvasLayers.first().click();
        const sent = page.waitForRequest((request) => request.url().includes('/_actions/carousels.'));
        await page.keyboard.press('Control+s');
        await sent;
        await expect.poll(() => carouselRequests.length).toBe(1);

        // Delete and ArrowDown on a page section row leave the selected Layer alone.
        await canvasLayers.first().click();
        const layerY = page.locator('#layer-y');
        const y = await layerY.inputValue();
        await page.locator('[data-section-key]').first().focus();
        await page.keyboard.press('ArrowDown');
        await page.keyboard.press('Delete');
        await expect(canvasLayers).toHaveCount(1);
        await expect(layerY).toHaveValue(y);

        // A click on blank designer space focuses its root (r3): the arrows and Delete reach the Layer again.
        await designer.getByRole('heading', { level: 3, name: 'Slides' }).click();
        await expect(designer).toBeFocused();
        await page.keyboard.press('ArrowDown');
        await expect(layerY).not.toHaveValue(y);
        await page.keyboard.press('Delete');
        await expect(canvasLayers).toHaveCount(0);

        // Only the Slide is unsaved: the role button waits, and leaving asks with the slides text.
        await expect(page.getByRole('button', { name: /as the home page/ })).toBeDisabled();
        const cancel = page.getByRole('link', { name: 'Cancel', exact: true });
        const leave = page.getByRole('dialog').filter({ hasText: 'Discard unsaved changes?' });
        await cancel.click();
        await expect(leave).toHaveCount(1);
        await expect(leave).toContainText('Some slides have changes that have not been saved.');
        await leave.getByRole('button', { name: 'Keep editing' }).click();
        await expect(leave).toHaveCount(0);

        // Both unsaved: one dialog with the "both" text; Discard leaves with no beforeunload prompt.
        await title.fill(edited);
        await cancel.click();
        await expect(leave).toHaveCount(1);
        await expect(leave).toContainText('This page and some slides have changes that have not been saved.');
        await leave.getByRole('button', { name: 'Discard' }).click();
        await expect(page).toHaveURL(/\/admin\/pages$/);
        expect(unloadPrompts).toEqual([]);

        // A reload with only a Slide unsaved raises exactly one beforeunload prompt (the page owns the one guard).
        await openPageSlides(page, editUrl);
        await newDraft();
        await designer.getByRole('button', { name: 'Add text', exact: true }).click();
        await expect(canvasLayers).toHaveCount(1);
        await page.reload();
        await expect(page.getByLabel('Page title')).toHaveValue(original);
        expect(unloadPrompts).toEqual(['beforeunload']);

        // After a collapse that discards the Slide, nothing is left to guard: Cancel leaves without asking.
        await openPageSlides(page, editUrl);
        await newDraft();
        await designer.getByRole('button', { name: 'Add text', exact: true }).click();
        await expect(canvasLayers).toHaveCount(1);
        await page.locator('[data-section-expand]').first().click();
        const discardSlides = page.getByRole('dialog').filter({ hasText: 'Discard unsaved slide changes?' });
        await discardSlides.getByRole('button', { name: 'Discard' }).click();
        await expect(page.getByRole('heading', { level: 3, name: 'Slides' })).toHaveCount(0);
        await cancel.click();
        await expect(page).toHaveURL(/\/admin\/pages$/);
        expect(unloadPrompts).toEqual(['beforeunload']);
        expect(carouselRequests).toHaveLength(1);
    });
});
