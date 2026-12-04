import { expect, test, captureScreenshot, login, setViewport } from './support';

test('permission export feedback appears at the top right and dismisses automatically', async ({ page }, testInfo) => {
    await login(page, 'admin');
    await setViewport(page, 1440, 900);
    await page.goto('/app/permissions');
    await expect(page.getByRole('heading', { name: 'Permissions', exact: true })).toBeVisible();
    const permissionFixture = await page.evaluate(async () => {
        await fetch('/sanctum/csrf-cookie', { credentials: 'include' });
        const token = decodeURIComponent(document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=') ?? '');
        const catalogResponse = await fetch('/api/v1/roles-permissions/permissions?per_page=100', {
            credentials: 'same-origin', headers: { Accept: 'application/json' },
        });
        const catalog = await catalogResponse.json();
        if (catalogResponse.ok && catalog.data?.some((permission: { name: string }) => permission.name === 'view-users')) {
            return { status: 200, total: catalog.meta?.total ?? catalog.data.length };
        }
        const response = await fetch('/api/v1/roles-permissions/permissions', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token },
            body: JSON.stringify({ name: 'view-users' }),
        });
        const updatedCatalog = await fetch('/api/v1/roles-permissions/permissions?per_page=100', {
            credentials: 'same-origin', headers: { Accept: 'application/json' },
        });
        const updated = await updatedCatalog.json();
        return { status: response.status, total: updated.meta?.total ?? updated.data?.length ?? 0 };
    });
    expect([200, 201], 'reuse the existing registered permission or materialize it once').toContain(permissionFixture.status);
    await page.getByRole('button', { name: 'Refresh permissions' }).click();
    await expect(page.getByRole('row').filter({ hasText: 'view-users' })).toBeVisible();

    const download = page.waitForEvent('download');
    await page.getByRole('button', { name: 'Export All' }).click();
    const toast = page.locator('.mc-permissions-page__toast-region .mc-toast');
    const expectedMessage = `${permissionFixture.total} permission${permissionFixture.total === 1 ? '' : 's'} exported.`;
    await expect(toast).toContainText(expectedMessage);
    const bounds = await toast.boundingBox();
    expect(bounds).not.toBeNull();
    expect(bounds!.x).toBeGreaterThan(page.viewportSize()!.width / 2);
    expect(bounds!.x + bounds!.width).toBeCloseTo(page.viewportSize()!.width - 16, 0);
    expect(bounds!.y).toBeGreaterThan(66);
    await captureScreenshot(page, testInfo, 'permissions-export-toast-top-right');
    await download;
    await expect(toast).toBeHidden({ timeout: 6000 });
});
