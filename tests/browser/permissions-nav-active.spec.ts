import { expect, test, captureScreenshot, login, setViewport } from './support';

test('Permissions navigation child uses the active route treatment', async ({ page }, testInfo) => {
    await login(page, 'admin');
    await setViewport(page, 1440, 900);
    await page.goto('/app/permissions');
    await expect(page.getByRole('heading', { name: 'Permissions', exact: true })).toBeVisible();

    const activeItem = page.locator('.mc-admin__nav-child[aria-current="page"]');
    await expect(activeItem).toHaveText('Permissions');
    const background = await activeItem.evaluate((element) => getComputedStyle(element).backgroundColor);
    expect(background).toBe('rgb(37, 99, 235)');
    await setViewport(page, 1650, 900);
    const controlTops = await page.locator('.mc-permissions-page__header-actions .mc-button, .mc-permissions-page__header-actions select').evaluateAll((elements) => elements.map((element) => Math.round(element.getBoundingClientRect().top)));
    expect(controlTops).toHaveLength(4);
    expect(Math.max(...controlTops) - Math.min(...controlTops)).toBeLessThanOrEqual(2);
    await captureScreenshot(page, testInfo, 'permissions-navigation-active');
});
