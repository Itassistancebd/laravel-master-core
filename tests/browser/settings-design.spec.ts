import { expect, test, captureScreenshot, login, setViewport } from './support';

const viewports = [
    { name: 'desktop', width: 1440, height: 1000 },
    { name: 'tablet', width: 1024, height: 900 },
    { name: 'mobile', width: 390, height: 844 },
] as const;

test('Application Settings follows the shared page structure at desktop, tablet, and mobile widths', async ({ page }, testInfo) => {
    await login(page, 'admin');
    await page.goto('/admin/settings');

    await expect(page.getByRole('heading', { level: 1, name: 'Application Settings' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Configuration' })).toBeVisible();
    await expect(page.getByRole('tablist', { name: 'Settings sections' }).getByRole('tab')).toHaveCount(7);
    await expect(page.locator('.mc-settings-page__metric')).toHaveCount(4);
    await expect(page.locator('.mc-settings-page__metric').nth(0)).toContainText('21');
    await expect(page.locator('.mc-settings-page__metric').nth(1)).toContainText('7');

    await page.getByRole('tab', { name: 'Localization' }).click();
    await expect(page.getByRole('tabpanel')).toContainText('Default locale');
    await setViewport(page, 1440, 720);
    const timezone = page.getByLabel('Application timezone');
    await timezone.focus();
    const firstTimezoneOption = page.getByRole('option', { name: 'Africa/Abidjan' });
    await expect(firstTimezoneOption).toBeVisible();
    await expect(firstTimezoneOption).toBeInViewport();
    await expect(page.getByRole('listbox')).toHaveClass(/mc-select-list--up/);
    await captureScreenshot(page, testInfo, 'settings-timezone-options-open');
    await firstTimezoneOption.click();
    await expect(timezone).toHaveValue('Africa/Abidjan');
    await page.getByRole('tab', { name: 'General' }).click();

    for (const viewport of viewports) {
        await setViewport(page, viewport.width, viewport.height);
        await expect(page.getByRole('heading', { level: 1, name: 'Application Settings' })).toBeVisible();
        if (viewport.name === 'desktop') {
            const controls = await Promise.all([
                page.getByLabel('Application name').boundingBox(),
                page.getByLabel('Description').boundingBox(),
                page.getByLabel('Support email').boundingBox(),
            ]);
            expect(controls.every(Boolean), 'General settings controls should all be visible').toBe(true);
            const boxes = controls.map((box) => box!);
            expect(Math.max(...boxes.map((box) => box.y)) - Math.min(...boxes.map((box) => box.y))).toBeLessThanOrEqual(1);
            expect(Math.max(...boxes.map((box) => box.height)) - Math.min(...boxes.map((box) => box.height))).toBeLessThanOrEqual(1);
        }
        const dimensions = await page.evaluate(() => ({
            viewport: document.documentElement.clientWidth,
            document: document.documentElement.scrollWidth,
        }));
        expect(dimensions.document, `${viewport.name} document should not overflow horizontally`).toBeLessThanOrEqual(dimensions.viewport);
        await captureScreenshot(page, testInfo, `settings-design-${viewport.name}`);
    }

    await page.getByLabel('Application name').fill('Playwright Brand');
    await page.getByRole('button', { name: 'Save changes' }).click();
    await expect(page.locator('.mc-admin__brand-copy strong')).toHaveText('Playwright Brand');
    await page.reload();
    await expect(page.locator('.mc-admin__brand-copy strong')).toHaveText('Playwright Brand');
});
