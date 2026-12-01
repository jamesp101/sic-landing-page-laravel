import { expect, test, type Page } from '@playwright/test';

import { ADMIN } from './auth-state';
import { islandHydrated } from './support';

// Only the Quick links change here: the contact fields stay as seeded, since parallel specs read them.
const LABEL = `E2E link ${Date.now()}`;

async function gotoFooterForm(page: Page) {
    await page.goto('/admin/footer');
    await islandHydrated(page, 'admin/footer/FooterForm');
}

async function saveFooter(page: Page) {
    await page.getByRole('button', { name: 'Save footer' }).click();
    await expect(page.getByText('Footer saved.')).toBeVisible();
}

test.describe('Footer screen', () => {
    test.use({ storageState: ADMIN });

    test('a superadmin adds a quick link that visitors see in the footer, then removes it', async ({
        page,
        browser,
    }) => {
        await gotoFooterForm(page);

        await page.getByRole('button', { name: 'Add quick link' }).click();
        const row = page.getByTestId('footer-quick-link').last();
        await row.getByLabel('Label').fill(LABEL);
        const target = row.getByRole('combobox');
        await target.fill('/downloads');
        await target.press('Escape');
        await saveFooter(page);

        const visitor = await (await browser.newContext()).newPage();
        await visitor.goto('/');
        await expect(visitor.locator('footer').getByRole('link', { name: LABEL })).toHaveAttribute(
            'href',
            '/downloads',
        );
        await visitor.context().close();

        await gotoFooterForm(page);
        // bind:value sets the input's property, not its attribute: find the row by its Remove button's label.
        const remove = page.getByRole('button', { name: `Remove ${LABEL}` });
        await expect(remove).toHaveCount(1);
        await remove.click();
        await expect(page.getByRole('button', { name: `Remove ${LABEL}` })).toHaveCount(0);
        await saveFooter(page);

        await page.reload();
        await islandHydrated(page, 'admin/footer/FooterForm');
        await expect(page.getByRole('button', { name: `Remove ${LABEL}` })).toHaveCount(0);
    });
});
