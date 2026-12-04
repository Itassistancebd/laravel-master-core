import { captureScreenshot, expect, login, setViewport, test } from './support';

test('role create, edit, and details forms use the full available page width', async ({ page }, testInfo) => {
    test.setTimeout(180_000);
    const roleName = `Full Width QA ${Date.now()}`;
    await login(page, 'admin');

    const permissionFixture = await page.evaluate(async () => {
        await fetch('/sanctum/csrf-cookie', { credentials: 'include' });
        const token = decodeURIComponent(document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=') ?? '');
        const statuses: number[] = [];
        let catalogResponse = await fetch('/api/v1/roles-permissions/permissions?per_page=100', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        let catalog = await catalogResponse.json();
        for (const name of ['view-users', 'view-roles']) {
            if (catalogResponse.ok && catalog.data?.some((permission: { name: string }) => permission.name === name)) {
                statuses.push(200);
                continue;
            }
            const response = await fetch('/api/v1/roles-permissions/permissions', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token },
                body: JSON.stringify({ name }),
            });
            statuses.push(response.status);
            catalogResponse = await fetch('/api/v1/roles-permissions/permissions?per_page=100', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
            catalog = await catalogResponse.json();
        }

        const groups = [...new Set((catalog.data ?? []).map((permission: { group_name: string }) => permission.group_name))];
        return { statuses, groupCount: groups.length };
    });
    for (const status of permissionFixture.statuses) {
        expect([200, 201], 'reuse an existing permission or create a valid registered fixture').toContain(status);
    }
    expect(permissionFixture.groupCount, 'the role form has catalog permission groups to display').toBeGreaterThan(0);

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

    const roleId = created.body.data.id as number;
    const screens = [
        { name: 'create', path: '/app/roles/create', heading: 'Create Role' },
        { name: 'edit', path: `/app/roles/${roleId}/edit`, heading: 'Edit Role' },
        { name: 'details', path: `/app/roles/${roleId}`, heading: 'Role Details' },
    ] as const;

    for (const width of [1440, 1024, 390]) {
        await setViewport(page, width, 900);
        for (const screen of screens) {
            await page.goto(screen.path);
            await expect(page.getByRole('heading', { level: 1, name: screen.heading, exact: true })).toBeVisible();
            await expect(page.locator('.mc-roles-page__permission-group')).toHaveCount(permissionFixture.groupCount);
            if (screen.name === 'create') {
                await expect(page.getByRole('button', { name: 'Create Role' })).toBeEnabled();
            } else {
                await expect(page.locator('#role-name')).toHaveValue(roleName);
            }
            const workspace = await page.locator('.mc-roles-page__workspace--form').boundingBox();
            const panel = await page.locator('.mc-roles-page__create-panel').boundingBox();
            const roleNameCard = await page.locator('.mc-roles-page__form-section--role-name').boundingBox();
            const permissionsCard = await page.locator('.mc-roles-page__permissions-section').boundingBox();
            const documentWidth = await page.evaluate(() => document.documentElement.scrollWidth);
            expect(workspace).not.toBeNull();
            expect(panel).not.toBeNull();
            expect(roleNameCard).not.toBeNull();
            expect(permissionsCard).not.toBeNull();
            const layout = { workspace: workspace!.width, panel: panel!.width, viewport: width, document: documentWidth };
            expect(Math.abs(layout.workspace - layout.panel), `${screen.name} form fills its page at ${width}px`).toBeLessThanOrEqual(2);
            expect(layout.document, `${screen.name} page has no horizontal document overflow at ${width}px`).toBeLessThanOrEqual(layout.viewport);
            if (width > 900) {
                expect(roleNameCard!.x + roleNameCard!.width, `${screen.name} role name card sits on the left at ${width}px`).toBeLessThanOrEqual(permissionsCard!.x + 1);
            } else {
                expect(permissionsCard!.y, `${screen.name} cards stack on narrow screens at ${width}px`).toBeGreaterThanOrEqual(roleNameCard!.y + roleNameCard!.height - 1);
            }

            if (width === 1440) await captureScreenshot(page, testInfo, `role-${screen.name}-full-width-desktop`);
            if (width === 390 && screen.name === 'details') await captureScreenshot(page, testInfo, 'role-details-full-width-mobile');
        }
    }
});
