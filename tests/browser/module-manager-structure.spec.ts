import { captureScreenshot, expect, login, setViewport, test } from './support';

test('Core Modules follows the Roles page hierarchy at desktop, tablet, and mobile widths @responsive', async ({ page }, testInfo) => {
    test.setTimeout(120_000);
    await login(page, 'admin');

    for (const viewport of [
        { name: 'desktop', width: 1440, height: 1000 },
        { name: 'tablet', width: 1024, height: 900 },
        { name: 'mobile', width: 390, height: 844 },
    ]) {
        await setViewport(page, viewport.width, viewport.height);
        await page.goto('/app/modules');
        await expect(page.getByRole('heading', { level: 1, name: 'Core Modules' })).toBeVisible();
        await expect(page.getByRole('heading', { level: 2, name: 'Registered Core Modules' })).toBeVisible();
        const metrics = page.getByRole('region', { name: 'Core module metrics' });
        await expect(metrics.locator('article')).toHaveCount(4);
        await expect(metrics.locator('strong').first()).toHaveText(/^\d+$/);
        await expect(page.getByRole('search')).toBeVisible();
        await expect(page.getByRole('region', { name: 'Data table' })).toBeVisible();

        const dimensions = await page.evaluate(() => ({ viewport: window.innerWidth, document: document.documentElement.scrollWidth }));
        expect(dimensions.document, `document overflow at ${viewport.width}px`).toBeLessThanOrEqual(dimensions.viewport);
        await captureScreenshot(page, testInfo, `core-modules-${viewport.width}`);
    }

    await page.getByRole('button', { name: 'View', exact: true }).first().click();
    await expect(page.getByRole('heading', { name: 'Audit Logs' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Declared dependencies' })).toBeVisible();
    await page.getByRole('button', { name: 'Close' }).click();
    await expect(page.getByRole('heading', { level: 2, name: 'Registered Core Modules' })).toBeVisible();
});
