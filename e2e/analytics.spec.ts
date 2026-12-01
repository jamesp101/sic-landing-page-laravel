import { expect, test, type Page } from '@playwright/test';

import { ADMIN, CIT } from './auth-state';
import { DEMO_DEPARTMENTS } from './demo-data';
import { islandHydrated } from './support';

const ISLAND = 'admin/analytics/AnalyticsDashboard';
const CARDS = [
    'Page views',
    'Unique visitors',
    'Sessions',
    'Bounce rate',
    'Average session duration',
    'Returning visitors',
];

async function openAnalytics(page: Page, query = '') {
    await page.goto(`/admin/analytics${query}`);
    await islandHydrated(page, ISLAND);
}

test.describe('Analytics (superadmin)', () => {
    test.use({ storageState: ADMIN });

    test('shows the six metrics, the trend chart and its table, and switches the range', async ({ page }) => {
        await openAnalytics(page);
        const main = page.locator('main');

        for (const label of CARDS) {
            await expect(main.getByRole('heading', { level: 3, name: label, exact: true })).toBeVisible();
        }
        await expect(main.locator('[data-metric]')).toHaveCount(6);

        const trend = main.locator('[data-trend-chart]');
        await expect(trend.getByRole('img')).toBeVisible();
        await expect(trend.getByRole('img')).toHaveAttribute('aria-label', /Page views per day/);
        await expect(trend.locator('path.stroke-chart-1')).toHaveAttribute('d', /^M/);
        await trend.getByRole('tab', { name: 'Sessions' }).click();
        await expect(trend.getByRole('tab', { name: 'Sessions' })).toHaveAttribute('aria-selected', 'true');

        // Keyboard: the slider moves over the points and reports the focused one.
        const slider = trend.getByRole('slider');
        await slider.focus();
        await page.keyboard.press('End');
        await expect(slider).toHaveAttribute('aria-valuetext', /sessions$/);

        await trend.getByRole('button', { name: 'Show as table' }).click();
        await expect(trend.getByRole('button', { name: 'Show as table' })).toHaveAttribute('aria-pressed', 'true');
        await expect(trend.locator('[data-trend-table] tbody tr')).toHaveCount(30);

        await main.getByRole('group', { name: 'Date range' }).getByRole('button', { name: 'Last 7 days' }).click();
        await expect(page).toHaveURL(/[?&]range=7d/);
        await islandHydrated(page, ISLAND);
        await expect(
            main.getByRole('group', { name: 'Date range' }).getByRole('button', { name: 'Last 7 days' }),
        ).toHaveAttribute('aria-pressed', 'true');
        await trend.getByRole('button', { name: 'Show as table' }).click();
        await expect(trend.locator('[data-trend-table] tbody tr')).toHaveCount(7);
    });

    test('charts 12 months by month', async ({ page }) => {
        await openAnalytics(page, '?range=12m');
        const trend = page.locator('[data-trend-chart]');
        await expect(trend.getByRole('img')).toHaveAttribute('aria-label', /per month/);
        await trend.getByRole('button', { name: 'Show as table' }).click();
        const rows = await trend.locator('[data-trend-table] tbody tr').count();
        expect(rows).toBeGreaterThanOrEqual(12);
        expect(rows).toBeLessThanOrEqual(13);
    });
});

test.describe('Analytics (Department user)', () => {
    test.use({ storageState: CIT });

    test('sees the screen scoped to their Department', async ({ page }) => {
        await openAnalytics(page);
        await expect(page.locator('[data-analytics-period]')).toContainText(DEMO_DEPARTMENTS.cit.name);
        await expect(page.locator('[data-analytics-period]')).not.toContainText(DEMO_DEPARTMENTS.cba.name);
        // Either the metrics or the empty state, never another Department's pages.
        const topPages = page.locator('[data-top-pages] a');
        for (const href of await topPages.evaluateAll((links) => links.map((a) => a.getAttribute('href') ?? ''))) {
            expect(href).not.toContain(`/departments/${DEMO_DEPARTMENTS.cba.slug}`);
        }
    });
});
