import { captureScreenshot, expect, login, setViewport, test } from './support';

test('authorized role trash action can be restored on desktop and mobile', async ({ page }, testInfo) => {
    test.setTimeout(120_000);
    const roleName = `Trash QA ${Date.now()}`;
    await login(page, 'admin');

    const created = await page.evaluate(async (name) => {
        await fetch('/sanctum/csrf-cookie', { credentials: 'include' });
        const token = decodeURIComponent(document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=') ?? '');
        const response = await fetch('/api/v1/roles-permissions/roles', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token },
            body: JSON.stringify({ name }),
        });
        return { status: response.status, body: await response.json() };
    }, roleName);
    expect(created.status).toBe(201);

    const trashed = await page.evaluate(async (id) => {
        const token = decodeURIComponent(document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=') ?? '');
        const response = await fetch(`/api/v1/roles-permissions/roles/${id}`, {
            method: 'DELETE',
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-XSRF-TOKEN': token },
        });
        return response.status;
    }, created.body.data.id);
    expect(trashed).toBe(200);

    await setViewport(page, 1440, 900);
    await page.goto('/app/roles');
    await expect(page.getByRole('link', { name: 'Trash' })).toBeVisible();
    await captureScreenshot(page, testInfo, 'roles-list-trash-button-desktop');
    await page.getByRole('link', { name: 'Trash' }).click();
    await expect(page.getByRole('heading', { name: 'Role Trash' })).toBeVisible();
    await expect(page.getByRole('row').filter({ hasText: roleName })).toBeVisible();
    await captureScreenshot(page, testInfo, 'roles-trash-desktop');

    await setViewport(page, 390, 844);
    await page.reload();
    await expect(page.getByRole('row').filter({ hasText: roleName })).toBeVisible();
    const dimensions = await page.evaluate(() => ({ viewport: window.innerWidth, document: document.documentElement.scrollWidth }));
    expect(dimensions.document).toBeLessThanOrEqual(dimensions.viewport);
    await captureScreenshot(page, testInfo, 'roles-trash-mobile');

    await page.getByRole('button', { name: `Restore ${roleName}` }).click();
    await expect(page.getByText(`${roleName} restored.`)).toBeVisible();
    await expect(page.getByRole('row').filter({ hasText: roleName })).toHaveCount(0);

    await page.goto('/app/roles');
    await page.getByRole('textbox', { name: 'Search roles by name' }).fill(roleName);
    await page.getByRole('textbox', { name: 'Search roles by name' }).press('Enter');
    await expect(page.getByRole('row').filter({ hasText: roleName })).toBeVisible();
});
