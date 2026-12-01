import fs from 'node:fs';
import path from 'node:path';
import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';

import { AI_LAB_HEADING, AI_LAB_QUOTE, DEMO_POSTS } from './demo-data';
import { postAction } from './actions';
import { ADMIN, CIT } from './auth-state';
import { visitorPage } from './support';

const canvas = (page: Page) => page.frameLocator('iframe[title="Visual canvas"]');
const add = (page: Page, label: string) => page.getByRole('button', { name: `Add ${label}`, exact: true });

/** Waits until the canvas iframe has rendered its document. */
async function editorReady(page: Page) {
    await expect(page.getByRole('toolbar', { name: 'Editor toolbar' })).toBeVisible();
    await expect(canvas(page).locator('#sic-root')).toBeAttached();
}

/** Pointer-drags a palette element onto the lower part of the canvas (drop at the end of the document). */
async function dragFromPalette(page: Page, label: string) {
    const source = await add(page, label).boundingBox();
    const frame = await page.locator('iframe[title="Visual canvas"]').boundingBox();
    expect(source && frame).toBeTruthy();
    await page.mouse.move(source!.x + source!.width / 2, source!.y + source!.height / 2);
    await page.mouse.down();
    await page.mouse.move(source!.x + source!.width / 2 + 24, source!.y + source!.height / 2 + 8, { steps: 4 });
    await page.mouse.move(frame!.x + frame!.width / 2, frame!.y + frame!.height - 24, { steps: 12 });
    await page.mouse.up();
}

test.describe('visual block editor (superadmin)', () => {
    test.use({ storageState: ADMIN });

    test('builds a post from blocks, publishes it and renders it server-side', async ({ page, browser }) => {
        const title = `E2E blocks ${Date.now()}`;
        const headline = `Headline ${Date.now()}`;

        await page.goto('/admin/posts/create');
        await editorReady(page);
        await page.getByLabel('Post title').fill(title);

        // Empty state offers starter templates built from real blocks.
        await expect(page.getByRole('heading', { name: 'Start with a template' })).toBeVisible();
        await expect(page.getByRole('button', { name: /^Two-column cards/ })).toBeVisible();
        await expect(page.getByRole('button', { name: /^FAQ/ })).toBeVisible();

        // Click-to-insert: heading, then a row (inserted after the heading) with a card inside, duplicated.
        await add(page, 'Heading').click();
        await page.getByLabel('Heading text').fill(headline);
        await expect(canvas(page).getByRole('heading', { level: 2, name: headline })).toBeVisible();

        await add(page, 'Row / Flex').click();
        await add(page, 'Card').click();
        await page.getByLabel('Card title').fill('First card');
        await page.getByRole('button', { name: 'Duplicate', exact: true }).click();
        await page.getByLabel('Card title').fill('Second card');
        await expect(canvas(page).locator('[data-block-type="card"]')).toHaveCount(2);

        // Drag & drop from the palette onto the canvas.
        await dragFromPalette(page, 'Table');
        await expect(canvas(page).locator('[data-block-type="table"]')).toHaveCount(1);
        await page.getByLabel('Row 1, column 1').fill('Step');
        await page.getByLabel('Row 1, column 2').fill('Details');
        await page.getByLabel('Row 2, column 1').fill('One');
        await page.getByLabel('Row 2, column 2').fill('Bring your documents');
        await page.getByLabel('Table caption').fill('Enrolment steps');

        // Button via palette (inserted after the selected table).
        await add(page, 'Button').click();
        await page.getByLabel('Button label').fill('Read the guide');
        await page.getByLabel('Button link').fill('/posts');

        // A second block type check: unsafe links are flagged by the inspector.
        await page.getByLabel('Button link').fill('javascript:alert(1)');
        await expect(
            page
                .getByRole('alert')
                .filter({ hasText: /valid link|not allowed|https/i })
                .first(),
        ).toBeVisible();
        await page.getByLabel('Button link').fill('/posts');

        // Canvas selection and keyboard reorder: move the button above the table. (A click on a text of the block that
        // is already selected starts typing, so select the table first.)
        await canvas(page).locator('[data-block-type="table"]').click();
        await expect(page.getByLabel('Table caption')).toHaveValue('Enrolment steps');
        await canvas(page).locator('[data-block-type="button"] a').click();
        await expect(page.getByLabel('Button label')).toHaveValue('Read the guide');
        await page.keyboard.press('Alt+ArrowUp');
        const order = await canvas(page)
            .locator('[data-block-id]')
            .evaluateAll((els) =>
                els
                    .map((el) => el.getAttribute('data-block-type'))
                    .filter((type) => type === 'button' || type === 'table'),
            );
        expect(order).toEqual(['button', 'table']);

        // Undo / redo with the keyboard.
        await page.keyboard.press('Control+z');
        await expect(canvas(page).locator('[data-block-type="button"]')).toHaveCount(1);
        const afterUndo = await canvas(page)
            .locator('[data-block-id]')
            .evaluateAll((els) =>
                els
                    .map((el) => el.getAttribute('data-block-type'))
                    .filter((type) => type === 'button' || type === 'table'),
            );
        expect(afterUndo).toEqual(['table', 'button']);
        await page.keyboard.press('Control+Shift+z');

        // The editor itself has no serious accessibility violations.
        const axe = await new AxeBuilder({ page })
            .include('[data-block-editor]')
            .withTags(['wcag2a', 'wcag2aa'])
            .analyze();
        const serious = axe.violations.filter((v) => v.impact === 'serious' || v.impact === 'critical');
        expect(serious.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`)).toEqual([]);

        await page.getByRole('button', { name: 'Publish post' }).click();
        await expect(page).toHaveURL(/\/admin\/posts$/);

        // Excerpt on the public list is plain text, never JSON.
        await page.goto(`/posts?search=${encodeURIComponent(title)}`);
        const link = page.getByRole('link', { name: title }).first();
        await expect(link).toBeVisible();
        const main = await page.locator('main').innerText();
        expect(main).toContain(headline);
        expect(main).not.toMatch(/sic-blocks|"blocks"|\{"type"/);
        const href = await link.getAttribute('href');
        expect(href).toMatch(/^\/posts\//);

        // Public page: rendered on the server (JavaScript disabled), semantic HTML, one h1.
        const visitor = await visitorPage(browser);
        await visitor.goto(href!);
        await expect(visitor.locator('h1')).toHaveCount(1);
        await expect(visitor.getByRole('heading', { level: 2, name: headline })).toBeVisible();
        await expect(visitor.locator('[data-sic-blocks] article')).toHaveCount(2);
        await expect(visitor.getByRole('heading', { level: 3, name: 'First card' })).toBeVisible();
        await expect(visitor.getByRole('heading', { level: 3, name: 'Second card' })).toBeVisible();
        await expect(visitor.locator('[data-sic-blocks] table caption')).toHaveText('Enrolment steps');
        await expect(visitor.locator('[data-sic-blocks] table thead th[scope="col"]')).toHaveText(['Step', 'Details']);
        await expect(visitor.locator('[data-sic-blocks] table tbody td').last()).toHaveText('Bring your documents');
        const button = visitor.getByRole('link', { name: 'Read the guide' });
        await expect(button).toHaveAttribute('href', '/posts');
        // Button was moved above the table, then undo/redo restored the moved order.
        const buttonBeforeTable = await visitor.evaluate(() => {
            const a = document.querySelector('[data-sic-blocks] a[href="/posts"]');
            const t = document.querySelector('[data-sic-blocks] table');
            return Boolean(a && t && a.compareDocumentPosition(t) & Node.DOCUMENT_POSITION_FOLLOWING);
        });
        expect(buttonBeforeTable).toBe(true);
        expect(await visitor.content()).not.toContain('sic-blocks"');
        await visitor.context().close();
    });

    test('builds a post with a 3-image album and opens its lightbox on the public page', async ({ page, browser }) => {
        const title = `E2E album ${Date.now()}`;
        const seal = fs.readFileSync(path.resolve('public/sic-seal.png'));

        await page.goto('/admin/posts/create');
        await editorReady(page);
        await page.getByLabel('Post title').fill(title);
        await add(page, 'Album').click();
        await page
            .getByLabel('Choose image files')
            .setInputFiles([1, 2, 3].map((n) => ({ name: `seal-${n}.png`, mimeType: 'image/png', buffer: seal })));
        await expect(page.getByLabel('Image 3 alt text')).toBeVisible({ timeout: 30_000 });
        for (const n of [1, 2, 3]) await page.getByLabel(`Image ${n} alt text`).fill(`School seal ${n}`);
        await page.getByLabel('Image 2 caption (optional)').fill('Second seal');
        await expect(canvas(page).locator('[data-block-type="album"] img')).toHaveCount(3);

        await page.getByRole('button', { name: 'Publish post' }).click();
        await expect(page).toHaveURL(/\/admin\/posts$/);

        await page.goto(`/posts?search=${encodeURIComponent(title)}`);
        const href = await page.getByRole('link', { name: title }).first().getAttribute('href');
        expect(href).toMatch(/^\/posts\//);

        // Without JavaScript the thumbnails are plain links to the full images.
        const noScript = await visitorPage(browser);
        await noScript.goto(href!);
        const noScriptLinks = noScript.locator('[data-album] a[data-album-item]');
        await expect(noScriptLinks).toHaveCount(3);
        expect(await noScriptLinks.first().getAttribute('href')).toMatch(/^\/storage\/posts\/inline\/[0-9a-f]+\.webp$/);
        await noScript.context().close();

        const context = await browser.newContext();
        const visitor = await context.newPage();
        await visitor.goto(href!);
        const links = visitor.locator('[data-album] a[data-album-item]');
        await expect(links).toHaveCount(3);
        const first = links.first();
        await first.click();

        const lightbox = visitor.getByRole('dialog', { name: 'Image viewer' });
        await expect(lightbox).toBeVisible();
        await expect(lightbox.getByText('1 of 3')).toBeVisible();
        await expect(lightbox.getByRole('img', { name: 'School seal 1' })).toBeVisible();
        // Focus is inside the dialog while it is open.
        expect(await visitor.evaluate(() => document.activeElement?.closest('dialog') !== null)).toBe(true);

        await visitor.keyboard.press('ArrowRight');
        await expect(lightbox.getByText('2 of 3')).toBeVisible();
        await expect(lightbox.getByRole('img', { name: 'School seal 2' })).toBeVisible();
        await expect(lightbox.getByText('Second seal')).toBeVisible();

        await visitor.keyboard.press('Escape');
        await expect(lightbox).toBeHidden();
        await expect(first).toBeFocused();
        await context.close();
    });

    test('keyboard: arrows select, Enter focuses text, Delete removes, palette Enter inserts', async ({ page }) => {
        await page.goto('/admin/posts/create');
        await editorReady(page);

        await add(page, 'Heading').focus();
        await page.keyboard.press('Enter');
        await expect(canvas(page).locator('[data-block-type="heading"]')).toHaveCount(1);
        await add(page, 'Text').focus();
        await page.keyboard.press('Enter');
        await expect(canvas(page).locator('[data-block-type="paragraph"]')).toHaveCount(1);

        await canvas(page).locator('[data-block-type="heading"]').click();
        await page.keyboard.press('ArrowDown');
        await expect(page.getByRole('heading', { name: 'Text properties' })).toBeVisible();
        await page.keyboard.press('Delete');
        await expect(canvas(page).locator('[data-block-type="paragraph"]')).toHaveCount(0);
        await page.keyboard.press('Control+z');
        await expect(canvas(page).locator('[data-block-type="paragraph"]')).toHaveCount(1);
    });

    test('types straight into the canvas: click a text, Tab to the next one, Escape cancels', async ({ page }) => {
        await page.goto('/admin/posts/create');
        await editorReady(page);

        // A new card is selected, so one click on its title starts typing there.
        await add(page, 'Card').click();
        const card = canvas(page).locator('[data-block-type="card"]');
        const title = card.locator('[data-edit="title"]');
        await title.click();
        await expect(title).toHaveAttribute('contenteditable', 'plaintext-only');
        await page.keyboard.press('ControlOrMeta+a');
        await page.keyboard.type('Typed title');

        // Tab saves the title and continues in the card text (rich: Ctrl+Enter saves).
        await page.keyboard.press('Tab');
        const body = card.locator('[data-edit="body"]').first();
        await expect(body).toHaveAttribute('contenteditable', 'true');
        await page.keyboard.press('ControlOrMeta+a');
        await page.keyboard.type('Typed text');
        await page.keyboard.press('ControlOrMeta+Enter');

        await expect(page.getByLabel('Card title')).toHaveValue('Typed title');
        await expect(page.getByRole('textbox', { name: 'Card text', exact: true })).toHaveValue('Typed text');
        await expect(card.locator('[contenteditable]')).toHaveCount(0);

        // Escape throws the typing away.
        await card.locator('[data-edit="title"]').click();
        await page.keyboard.type(' extra');
        await page.keyboard.press('Escape');
        await expect(card.locator('[data-edit="title"]')).toHaveText('Typed title');
        await expect(page.getByLabel('Card title')).toHaveValue('Typed title');

        // Items of lists are typeable too, each written back to its own item.
        await add(page, 'List').click();
        const second = canvas(page).locator('[data-block-type="list"] [data-edit="items.1"]');
        await second.click();
        await page.keyboard.press('ControlOrMeta+a');
        await page.keyboard.type('Changed item');
        await page.keyboard.press('ControlOrMeta+Enter');
        await expect(canvas(page).locator('[data-block-type="list"] li')).toHaveText(['First item', 'Changed item']);
    });

    test('lists: Enter and pasted lines make new items, Backspace at the start joins them', async ({ page }) => {
        await page.goto('/admin/posts/create');
        await editorReady(page);
        await add(page, 'List').click();
        const list = canvas(page).locator('[data-block-type="list"]');
        const item = (index: number) => list.locator(`[data-edit="items.${index}"]`);
        const typing = (index: number) => expect(item(index)).toHaveAttribute('contenteditable', 'true');
        /** A paste of `text` into the element being typed in (the canvas reads `clipboardData`). */
        const paste = (index: number, text: string) =>
            item(index).evaluate((el, value) => {
                const data = new DataTransfer();
                data.setData('text/plain', value);
                el.dispatchEvent(new ClipboardEvent('paste', { clipboardData: data, bubbles: true, cancelable: true }));
            }, text);

        // Enter at the end of an item starts a new, empty item below it.
        await item(0).click();
        await typing(0);
        await page.keyboard.press('End');
        await page.keyboard.press('Enter');
        await typing(1);
        await page.keyboard.type('Inserted');

        // Enter in the middle splits the item; pasted lines become items, without their bullets.
        await page.keyboard.press('ArrowLeft');
        await page.keyboard.press('ArrowLeft');
        await page.keyboard.press('Enter');
        await typing(2);
        await expect(list.locator('li')).toHaveText(['First item', 'Insert', 'ed', 'Second item']);
        await page.keyboard.press('End');
        await page.keyboard.press('Enter');
        await typing(3);
        await paste(3, '- Pasted one\n- Pasted two\n');
        await typing(4);
        await expect(list.locator('li')).toHaveText([
            'First item',
            'Insert',
            'ed',
            'Pasted one',
            'Pasted two',
            'Second item',
        ]);

        // Backspace at the start of an item joins it to the one above.
        await page.keyboard.press('Home');
        await page.keyboard.press('Backspace');
        await typing(3);
        await page.keyboard.press('ControlOrMeta+Enter');
        await expect(list.locator('li')).toHaveText([
            'First item',
            'Insert',
            'ed',
            'Pasted onePasted two',
            'Second item',
        ]);

        // The inspector's item fields work the same way.
        const field = (n: number) => page.getByRole('textbox', { name: `Item ${n}`, exact: true });
        await field(1).click();
        await page.keyboard.press('End');
        await page.keyboard.press('Enter');
        await expect(field(2)).toBeFocused();
        await expect(field(2)).toHaveValue('');
        await field(2).evaluate((el) => {
            const data = new DataTransfer();
            data.setData('text/plain', '1. Alpha\n2. Beta');
            el.dispatchEvent(new ClipboardEvent('paste', { clipboardData: data, bubbles: true, cancelable: true }));
        });
        await expect(field(3)).toBeFocused();
        await expect(list.locator('li')).toHaveText([
            'First item',
            'Alpha',
            'Beta',
            'Insert',
            'ed',
            'Pasted onePasted two',
            'Second item',
        ]);
        await page.keyboard.press('Home');
        await page.keyboard.press('Backspace');
        await expect(field(2)).toBeFocused();
        await expect(field(2)).toHaveValue('AlphaBeta');
    });

    test('the Keyboard shortcuts button and the ? key open the shortcuts dialog', async ({ page }) => {
        await page.goto('/admin/posts/create');
        await editorReady(page);

        await page.getByRole('button', { name: 'Keyboard shortcuts' }).click();
        const dialog = page.getByRole('dialog', { name: 'Keyboard shortcuts' });
        await expect(dialog.getByRole('heading', { name: 'Keyboard shortcuts' })).toBeVisible();
        await expect(dialog.getByText('Duplicate the selected element')).toBeVisible();
        await page.keyboard.press('Escape');
        await expect(dialog).toBeHidden();

        await add(page, 'Heading').focus();
        await page.keyboard.press('Shift+?');
        await expect(dialog).toBeVisible();
    });

    test('opens an existing Markdown post as a legacy block and keeps it rendering unchanged', async ({ page }) => {
        const slug = 'cit-unveils-new-ai-research-laboratory';
        await page.goto(`/posts/${slug}`);
        await expect(page.getByRole('heading', { level: 2, name: AI_LAB_HEADING })).toBeVisible();
        await expect(page.locator('blockquote')).toContainText(AI_LAB_QUOTE);
        await expect(page.locator('h1')).toHaveCount(1);

        await page.goto(`/admin/posts?q=${DEMO_POSTS.aiLab.title}`);
        await page.getByRole('link', { name: `Edit post ${DEMO_POSTS.aiLab.title}` }).click();
        await editorReady(page);
        await expect(page.getByText(/contains.*Markdown \(legacy\).*blocks/)).toBeVisible();
        await canvas(page).locator('[data-block-type="markdown"]').click();
        await expect.poll(() => page.getByLabel('Markdown source').inputValue()).toContain(`# ${AI_LAB_HEADING}`);

        // Converting keeps the content, as editable blocks.
        await page.getByRole('button', { name: 'Convert to blocks' }).first().click();
        await expect(canvas(page).getByRole('heading', { level: 2, name: AI_LAB_HEADING })).toBeVisible();
        await expect(canvas(page).locator('blockquote')).toBeVisible();
        await expect(canvas(page).locator('[data-block-type="markdown"]')).toHaveCount(0);
        // Leave without saving: the seeded post stays Markdown for the other tests.
    });

    test('a Page document built from blocks renders on its page', async ({ page, browser }) => {
        const stamp = Date.now();
        const headline = `Section ${stamp}`;
        await page.goto('/admin/pages/create');
        await page.getByLabel('Page title').fill(`E2E blocks page ${stamp}`);
        await page.getByLabel('Status', { exact: true }).selectOption('published');
        // The Page's one Block editor mounts on load.
        await editorReady(page);
        await page.getByRole('button', { name: /Hero intro/ }).click();
        await canvas(page).locator('[data-block-type="heading"]').click();
        await page.getByLabel('Heading text').fill(headline);
        await page.getByRole('button', { name: 'Create page' }).click();
        await expect(page).toHaveURL(/\/admin\/pages\/\d+\/edit$/);

        const visitor = await visitorPage(browser);
        await visitor.goto(`/e2e-blocks-page-${stamp}`);
        await expect(visitor.getByRole('heading', { level: 2, name: headline })).toBeVisible();
        await expect(visitor.locator('h1')).toHaveCount(1);
        expect(await visitor.content()).not.toContain('sic-blocks"');
        await visitor.context().close();

        // The edit screen shows the Page's saved blocks on its canvas with no click, not a Markdown block.
        await editorReady(page);
        await expect(canvas(page).getByRole('heading', { name: headline })).toBeVisible();
        await expect(canvas(page).locator('[data-block-type="markdown"]')).toHaveCount(0);
    });

    test('the editor spans the whole admin content area on a wide screen', async ({ page }) => {
        await page.setViewportSize({ width: 1920, height: 1000 });
        // The Post editor's full-width layout; the Page editor's one Block editor sits in its form (pages.spec.ts).
        for (const route of ['/admin/posts/create']) {
            await page.goto(route);
            await editorReady(page);
            const { editor, available } = await page
                .getByRole('toolbar', { name: 'Editor toolbar' })
                .evaluate((bar) => {
                    const main = document.querySelector('main')!;
                    // The editor screen's container (`Ui::EDITOR_SCREEN`).
                    const container = bar.closest('.p-4')!;
                    const style = getComputedStyle(container);
                    return {
                        editor: bar.parentElement!.getBoundingClientRect().width,
                        available:
                            main.getBoundingClientRect().width -
                            parseFloat(style.paddingLeft) -
                            parseFloat(style.paddingRight),
                    };
                });
            expect(Math.abs(editor - available), `${route}: editor ${editor}px of ${available}px`).toBeLessThan(2);
        }
    });

    test('the canvas previews content at the width of the public page', async ({ page, browser }) => {
        const frameOf = (el: Element) => {
            const style = getComputedStyle(el);
            return { maxWidth: style.maxWidth, gutter: style.paddingLeft };
        };
        const visitor = await visitorPage(browser);
        await visitor.goto('/posts');
        await visitor.locator('main a[href^="/posts/"]').first().click();
        const postBody = await visitor.locator('main article > div').first().evaluate(frameOf);
        await visitor.goto('/');
        const section = await visitor.locator('main section[data-content-section] > div').first().evaluate(frameOf);
        await visitor.context().close();

        await page.goto('/admin/posts/create');
        await editorReady(page);
        expect(await canvas(page).locator('#sic-root').evaluate(frameOf)).toEqual(postBody);
        // A Page's canvas frames a run of flow Blocks as the public page frames it.
        await page.goto('/admin/pages/create');
        await editorReady(page);
        await add(page, 'Text').click();
        const flow = canvas(page).locator('#sic-root section[data-content-section] > div').first();
        expect(await flow.evaluate(frameOf)).toEqual(section);
    });

    test('rejects an invalid block document on the server', async ({ page }) => {
        await page.goto('/admin/posts/create');
        await editorReady(page);
        const result = await postAction(page, 'posts.create', {
            multipart: {
                title: 'Bad doc',
                type: 'article',
                isFeatured: 'false',
                content: JSON.stringify({
                    type: 'sic-blocks',
                    version: 1,
                    blocks: [{ id: 'b1', type: 'image', props: { src: '/storage/x.png', alt: '' } }],
                }),
            },
        });
        expect(result.status).toBe(400);
        expect(result.text).toMatch(/alt text/i);
    });
});

test.describe('links, anchors, line breaks and earlier uploads (superadmin)', () => {
    test.use({ storageState: ADMIN });

    test('a Link jumps to an anchored heading that holds a line break', async ({ page, browser }) => {
        const title = `E2E link ${Date.now()}`;
        await page.goto('/admin/posts/create');
        await editorReady(page);
        await page.getByLabel('Post title').fill(title);

        await add(page, 'Heading').click();
        await page.getByLabel('Anchor ID').fill('admissions');
        // Shift+Enter on the canvas puts a line break in the heading; Enter saves it.
        const heading = canvas(page).locator('[data-block-type="heading"]');
        await heading.dblclick();
        await page.keyboard.press('ControlOrMeta+a');
        await page.keyboard.type('First line');
        await page.keyboard.press('Shift+Enter');
        await page.keyboard.type('Second line');
        await page.keyboard.press('Enter');
        await expect(page.getByLabel('Heading text')).toHaveValue('First line\nSecond line');

        await add(page, 'Link').click();
        await page.getByLabel('Link text').fill('Jump to admissions');
        await page.getByLabel('Link address').fill('#admissions');
        await page.getByRole('button', { name: 'Publish post' }).click();
        await expect(page).toHaveURL(/\/admin\/posts$/);

        await page.goto(`/posts?search=${encodeURIComponent(title)}`);
        const href = await page.getByRole('link', { name: title }).first().getAttribute('href');
        const visitor = await visitorPage(browser);
        await visitor.goto(href!);
        const target = visitor.locator('[data-sic-blocks] h2#admissions');
        await expect(target).toHaveCount(1);
        expect(await target.innerHTML()).toBe('First line<br>Second line');
        await expect(visitor.getByRole('link', { name: 'Jump to admissions' })).toHaveAttribute('href', '#admissions');
        await visitor.context().close();
    });

    test('an image is resized, cropped and resized again by its canvas handle', async ({ page, browser }) => {
        const title = `E2E image size ${Date.now()}`;
        const seal = fs.readFileSync(path.resolve('public/sic-seal.png'));
        await page.goto('/admin/posts/create');
        await editorReady(page);
        await page.getByLabel('Post title').fill(title);
        await add(page, 'Image').click();
        await page
            .getByLabel('Choose image file')
            .setInputFiles({ name: 'sized-seal.png', mimeType: 'image/png', buffer: seal });
        const figure = canvas(page).locator('[data-block-type="image"]');
        await expect(figure.locator('img')).toHaveAttribute('src', /\/posts\/inline\//, { timeout: 30_000 });
        await page.getByRole('textbox', { name: 'Alt text' }).fill('College seal');

        // The Inspector: width, shape and fit.
        await page.getByLabel('Width', { exact: true }).fill('50');
        await page.getByLabel('Shape').selectOption('16:9');
        await expect(figure).toHaveAttribute('style', /width:\s*50%/);
        await expect(figure.locator('img')).toHaveAttribute('style', /aspect-ratio:\s*16\/9/);

        // The canvas handle: dragging it to the right widens the image, and the Width field follows.
        const handle = canvas(page).locator('.sic-resize');
        await expect(handle).toBeVisible();
        const box = (await handle.boundingBox())!;
        await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
        await page.mouse.down();
        await page.mouse.move(box.x + 120, box.y + box.height / 2, { steps: 6 });
        await page.mouse.up();
        const width = Number(await page.getByLabel('Width', { exact: true }).inputValue());
        expect(width).toBeGreaterThan(50);
        expect(width).toBeLessThanOrEqual(100);

        await page.getByRole('button', { name: 'Publish post' }).click();
        await expect(page).toHaveURL(/\/admin\/posts$/);
        await page.goto(`/posts?search=${encodeURIComponent(title)}`);
        const href = await page.getByRole('link', { name: title }).first().getAttribute('href');
        const visitor = await visitorPage(browser);
        await visitor.goto(href!);
        const published = visitor.locator('[data-sic-blocks] figure').first();
        await expect(published).toHaveAttribute('style', new RegExp(`width:\\s*${width}%`));
        await expect(published.locator('img')).toHaveAttribute('style', /aspect-ratio:\s*16\/9/);
        await visitor.context().close();
    });

    test('an image uploaded once is chosen again from the uploads in another post', async ({ page }) => {
        const seal = fs.readFileSync(path.resolve('public/sic-seal.png'));
        await page.goto('/admin/posts/create');
        await editorReady(page);
        await page.getByLabel('Post title').fill(`E2E upload ${Date.now()}`);
        await add(page, 'Image').click();
        await page
            .getByLabel('Choose image file')
            .setInputFiles({ name: 'reused-seal.png', mimeType: 'image/png', buffer: seal });
        const uploaded = canvas(page).locator('[data-block-type="image"] img');
        await expect(uploaded).toHaveAttribute('src', /\/posts\/inline\//, { timeout: 30_000 });
        const src = (await uploaded.getAttribute('src'))!;
        await page.getByRole('textbox', { name: 'Alt text' }).fill('College seal');
        await page.getByRole('button', { name: 'Publish post' }).click();
        await expect(page).toHaveURL(/\/admin\/posts$/);

        await page.goto('/admin/posts/create');
        await editorReady(page);
        await add(page, 'Image').click();
        await page.getByRole('button', { name: 'Choose from uploads' }).click();
        const dialog = page.getByRole('dialog', { name: 'Choose from uploads' });
        const file = src.slice(src.lastIndexOf('/') + 1);
        await dialog.getByRole('button', { name: new RegExp(`^${file.replace('.', '\\.')}`) }).click();
        await expect(dialog).toBeHidden();
        await expect(canvas(page).locator('[data-block-type="image"] img')).toHaveAttribute('src', src);
    });
});

test.describe('copy and paste between editors (superadmin)', () => {
    test.use({ storageState: ADMIN });

    test('an element copied in one editor pastes into another, and Ctrl+X / Ctrl+V move it', async ({ context }) => {
        await context.grantPermissions(['clipboard-read', 'clipboard-write']);
        const headline = `Copied heading ${Date.now()}`;

        const first = await context.newPage();
        await first.goto('/admin/posts/create');
        await editorReady(first);
        await add(first, 'Heading').click();
        await first.getByLabel('Heading text').fill(headline);
        await expect(canvas(first).getByRole('heading', { name: headline })).toBeVisible();
        await first
            .getByRole('toolbar', { name: 'Editor toolbar' })
            .getByRole('button', { name: 'Copy', exact: true })
            .click();

        // Another editor of the same browser: the toolbar Paste reads the clipboard (or the copy kept by the editor).
        const second = await context.newPage();
        await second.goto('/admin/posts/create');
        await editorReady(second);
        await second
            .getByRole('toolbar', { name: 'Editor toolbar' })
            .getByRole('button', { name: 'Paste', exact: true })
            .click();
        await expect(canvas(second).getByRole('heading', { name: headline })).toBeVisible();
        await expect(second.getByLabel('Heading text')).toHaveValue(headline);

        // Keyboard: the pasted heading is selected; Ctrl+X takes it out and Ctrl+V puts it back.
        await second
            .getByRole('toolbar', { name: 'Editor toolbar' })
            .getByRole('button', { name: 'Desktop width' })
            .focus();
        await second.keyboard.press('ControlOrMeta+x');
        await expect(canvas(second).getByRole('heading', { name: headline })).toHaveCount(0);
        await second.keyboard.press('ControlOrMeta+v');
        await expect(canvas(second).getByRole('heading', { name: headline })).toBeVisible();
    });
});

test.describe('visual block editor (department user)', () => {
    test.use({ storageState: CIT });

    test('creates a post for their department with the block editor', async ({ page }) => {
        const title = `CIT blocks ${Date.now()}`;
        await page.goto('/admin/posts/create');
        await editorReady(page);
        await page.getByLabel('Post title').fill(title);
        await add(page, 'Text').click();
        await page.getByLabel('Text', { exact: true }).fill('Written by a department editor.');
        await page.getByRole('button', { name: 'Publish post' }).click();
        await expect(page).toHaveURL(/\/admin\/posts$/);
        await expect(page.locator('main')).toContainText(title);
    });
});

test.describe('unsaved changes guard (superadmin)', () => {
    test.use({ storageState: ADMIN });

    test('editing a post, then clicking a sidebar link, asks before leaving', async ({ page }) => {
        await page.goto('/admin/posts/create');
        await editorReady(page);

        // Untouched form: leaving is free.
        await page.getByRole('link', { name: 'Departments', exact: true }).first().click();
        await expect(page).toHaveURL(/\/admin\/departments/);

        await page.goto('/admin/posts/create');
        await editorReady(page);
        await page.getByLabel('Post title').fill('Unsaved draft');
        await page.getByRole('link', { name: 'Departments', exact: true }).first().click();

        const dialog = page.getByRole('dialog', { name: 'Discard unsaved changes?' });
        await expect(dialog).toBeVisible();
        await expect(page).toHaveURL(/\/admin\/posts\/create/);
        await dialog.getByRole('button', { name: 'Keep editing' }).click();
        await expect(dialog).toBeHidden();
        await expect(page.getByLabel('Post title')).toHaveValue('Unsaved draft');

        await page.getByRole('link', { name: 'Departments', exact: true }).first().click();
        await page.getByRole('dialog').getByRole('button', { name: 'Discard' }).click();
        await expect(page).toHaveURL(/\/admin\/departments/);
    });

    /** Opens the first Post's edit page from the list (a client-side navigation) and changes its title. */
    async function editFirstPost(page: Page) {
        await page.goto('/admin/posts');
        await page.locator('a[href^="/admin/posts/"][href$="/edit"]').first().click();
        await expect(page).toHaveURL(/\/admin\/posts\/\d+\/edit$/);
        await editorReady(page);
        await page.getByLabel('Post title').fill('Unsaved edit');
        return page.url();
    }

    test('Back from a changed post asks once; Keep editing leaves the URL on the edit page', async ({ page }) => {
        const editUrl = await editFirstPost(page);
        const asked: string[] = [];
        page.on('dialog', (dialog) => {
            asked.push(dialog.type());
            void dialog.dismiss();
        });
        await page.evaluate(() => history.back());
        await expect.poll(() => asked).toEqual(['beforeunload']);
        // The browser went back before it asked; the guard puts the history entry back.
        await expect.poll(() => page.url()).toBe(editUrl);
        await expect(page.getByLabel('Post title')).toHaveValue('Unsaved edit');

        // Still guarded afterwards: Back asks again, and leaving goes to the list.
        page.removeAllListeners('dialog');
        page.once('dialog', (dialog) => void dialog.accept());
        await page.evaluate(() => history.back());
        await expect(page).toHaveURL(/\/admin\/posts$/);
    });

    test('Discard on a link to a public page does not make the browser ask a second time', async ({ page }) => {
        await editFirstPost(page);
        // The public site is a full page load, which is where `beforeunload` would ask again.
        let asked = 0;
        page.on('dialog', (dialog) => {
            asked++;
            void dialog.dismiss();
        });
        await page.getByRole('link', { name: 'View site' }).first().click();
        await page.getByRole('dialog').getByRole('button', { name: 'Discard' }).click();
        await expect(page).toHaveURL(/\/$/);
        expect(asked).toBe(0);
    });
});
