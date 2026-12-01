import { expect, test, type Page } from '@playwright/test';
import { ADMIN } from './auth-state';

// AI writing against the fake provider (`AI_FAKE=1` in e2e/env.ts): no request leaves the server. The settings are
// site-wide, so this spec is serial and switches AI writing off again at the end; no other spec depends on it.
test.describe.configure({ mode: 'serial' });
test.use({ storageState: ADMIN });

const canvas = (page: Page) => page.frameLocator('iframe[title="Visual canvas"]');

async function saveSettings(page: Page, enabled: boolean) {
    await page.goto('/admin/ai');
    await page.getByRole('combobox', { name: 'Provider' }).selectOption('openai');
    await page.getByLabel('API key').fill(`sk-e2e-${Date.now()}`);
    const toggle = page.getByLabel('Turn on AI writing');
    if ((await toggle.isChecked()) !== enabled) await toggle.click();
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.locator('[data-ai-status]')).toContainText(enabled ? 'AI writing is on' : 'AI writing is off');
}

async function openPostEditor(page: Page) {
    await page.goto('/admin/posts/create');
    await expect(page.getByRole('toolbar', { name: 'Editor toolbar' })).toBeVisible();
    await expect(canvas(page).locator('#sic-root')).toBeAttached();
}

test('AI writing is hidden until it is set up, then drafts content that one undo removes', async ({ page }) => {
    await saveSettings(page, false);
    await openPostEditor(page);
    await expect(page.locator('[data-ai-writing]')).toHaveCount(0);

    await saveSettings(page, true);
    // The saved key is never shown again: only its last four characters.
    await expect(page.getByLabel('API key')).toHaveValue('');
    await expect(page.getByText(/A key is saved \(••••/)).toBeVisible();
    await page.getByRole('button', { name: 'Test connection' }).click();
    await expect(page.locator('[data-ai-test]')).toContainText('Connected');

    await openPostEditor(page);
    await page.locator('[data-ai-writing]').click();
    const dialog = page.getByRole('dialog', { name: 'AI writing' });
    await dialog.getByLabel('Prompt').fill('Enrolment week');
    await dialog.getByRole('button', { name: 'Generate' }).click();
    await expect(dialog).toBeHidden();
    const heading = canvas(page).getByRole('heading', { name: 'AI draft: Enrolment week' });
    await expect(heading).toBeVisible();
    await expect(canvas(page).locator('[data-block-type="list"]')).toHaveCount(1);

    // Rewrite the selected paragraph in place.
    await canvas(page).locator('[data-block-type="paragraph"]').click();
    await page.locator('[data-ai-writing]').click();
    await dialog.getByLabel(/Rewrite the selected element/).check();
    await dialog.getByLabel('Prompt').fill('Make it shorter');
    await dialog.getByRole('button', { name: 'Generate' }).click();
    await expect(canvas(page).getByText('Rewritten: Make it shorter')).toBeVisible();
    await expect(canvas(page).locator('[data-block-type="paragraph"]')).toHaveCount(1);

    // One Ctrl+Z takes the rewrite back, a second the draft.
    await page.getByRole('toolbar', { name: 'Editor toolbar' }).getByRole('button', { name: 'Desktop width' }).focus();
    await page.keyboard.press('ControlOrMeta+z');
    await expect(canvas(page).getByText('Rewritten: Make it shorter')).toHaveCount(0);
    await page.keyboard.press('ControlOrMeta+z');
    await expect(heading).toHaveCount(0);
});

test.afterAll(async ({ browser }) => {
    const context = await browser.newContext({ storageState: ADMIN });
    const page = await context.newPage();
    await saveSettings(page, false);
    await context.close();
});
