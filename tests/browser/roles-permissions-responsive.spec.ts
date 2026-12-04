import { expect, test, captureScreenshot, login, setViewport } from './support';

const widths = [320, 375, 390, 425, 768, 820, 1024, 1440] as const;
const screens = [
    { name: 'users', path: '/app/users', heading: 'Users' },
    { name: 'roles', path: '/app/roles', heading: 'Roles & Permissions' },
    { name: 'permissions', path: '/app/permissions', heading: 'Permissions' },
    { name: 'user-roles', path: '/app/users/2/roles', heading: 'User roles' },
    { name: 'access-denied', path: '/app/access-denied', heading: 'Access unavailable' },
] as const;

test('Roles & Permissions screens remain usable across supported widths @responsive', async ({ page }, testInfo) => {
    test.setTimeout(300_000);
    const pageErrors: string[] = [];
    page.on('pageerror', (error) => pageErrors.push(error.message));
    await login(page, 'admin');
    const permissionSeedStatus = await page.evaluate(async () => {
        await fetch('/sanctum/csrf-cookie', { credentials: 'include' });
        const token = decodeURIComponent(document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=') ?? '');
        const catalogResponse = await fetch('/api/v1/roles-permissions/permissions?per_page=100', {
            credentials: 'same-origin', headers: { Accept: 'application/json' },
        });
        const catalog = await catalogResponse.json();
        if (catalogResponse.ok && catalog.data?.some((permission: { name: string }) => permission.name === 'view-users')) {
            return 200;
        }
        const response = await fetch('/api/v1/roles-permissions/permissions', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token },
            body: JSON.stringify({ name: 'view-users' }),
        });
        return response.status;
    });
    expect([200, 201], 'reuse or seed the code-registered permission in the isolated browser database').toContain(permissionSeedStatus);

    for (const width of widths) {
        await setViewport(page, width, 900);
        for (const screen of screens) {
            await page.goto(screen.path);
            await expect(page.getByRole('heading', { name: screen.heading, exact: true })).toBeVisible();
            await page.waitForLoadState('networkidle');

            const layout = await page.evaluate(() => ({
                viewport: window.innerWidth,
                document: document.documentElement.scrollWidth,
                body: document.body.scrollWidth,
                main: document.querySelector('main')?.getBoundingClientRect().width ?? 0,
            }));
            const overflowItems = layout.document > layout.viewport ? await page.locator('body *').evaluateAll((elements) => elements
                .map((element) => ({ tag: element.tagName, className: (element as HTMLElement).className, right: Math.round(element.getBoundingClientRect().right), width: Math.round(element.getBoundingClientRect().width) }))
                .filter((element) => element.right > window.innerWidth + 1 && element.width > 0)
                .sort((first, second) => second.right - first.right)
                .slice(0, 8)) : [];
            expect(layout.document, `${screen.name} at ${width}px has no document overflow; elements: ${JSON.stringify(overflowItems)}`).toBeLessThanOrEqual(layout.viewport);
            expect(layout.body, `${screen.name} at ${width}px has no body overflow`).toBeLessThanOrEqual(layout.viewport);
            expect(layout.main, `${screen.name} at ${width}px has visible main content`).toBeGreaterThan(0);

            if (screen.name === 'roles') await expect(page.getByRole('textbox', { name: 'Search roles' })).toBeVisible();
            if (screen.name === 'permissions') {
                await expect(page.getByRole('heading', { name: 'Existing Permissions' })).toBeVisible();
                await expect(page.locator('.mc-permissions-page__metric')).toHaveCount(4);
                await expect(page.getByRole('textbox', { name: 'Search permissions' })).toBeVisible();
                await expect(page.getByRole('button', { name: 'Refresh permissions' })).toBeVisible();
                await expect(page.getByRole('row').filter({ hasText: 'view-users' })).toHaveCount(1);
                if (width === 1440) {
                    const alignment = await page.evaluate(() => {
                        const title = document.querySelector('.mc-permissions-page__panel-title')!.getBoundingClientRect();
                        const actions = document.querySelector('.mc-permissions-page__header-actions')!.getBoundingClientRect();
                        return { titleCenter: title.top + title.height / 2, actionsCenter: actions.top + actions.height / 2 };
                    });
                    expect(Math.abs(alignment.titleCenter - alignment.actionsCenter)).toBeLessThan(8);
                }
            }
            if (screen.name === 'users' || screen.name === 'roles' || screen.name === 'permissions') {
                const topbarCrumb = page.locator('.mc-admin__crumb');
                await expect(topbarCrumb.locator('strong')).toHaveText(screen.heading);
                if (width > 360) await expect(topbarCrumb).toContainText('User Management');
            }
            if (screen.name === 'user-roles') await expect(page.getByRole('button', { name: 'Save assignments' })).toBeVisible();
            if (screen.name === 'access-denied') await expect(page.getByRole('link', { name: 'Return to dashboard' })).toBeVisible();

            await captureScreenshot(page, testInfo, `roles-permissions-${screen.name}-${width}`);
        }
    }

    expect(pageErrors, 'No uncaught browser errors on Roles & Permissions screens').toEqual([]);
});

test('role row actions remain visible and keyboard-accessible at supported widths', async ({ page }, testInfo) => {
    const roleName = 'Dropdown QA ' + Date.now();
    await login(page, 'admin');
    const createStatus = await page.evaluate(async (name) => {
        await fetch('/sanctum/csrf-cookie', { credentials: 'include' });
        const token = decodeURIComponent(document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=') ?? '');
        const response = await fetch('/api/v1/roles-permissions/roles', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token },
            body: JSON.stringify({ name }),
        });
        return response.status;
    }, roleName);
    expect(createStatus).toBe(201);

    for (const width of [1440, 1024, 390]) {
        await setViewport(page, width, 900);
        await page.goto('/app/roles');
        const search = page.getByRole('textbox', { name: 'Search roles by name' });
        await search.fill(roleName);
        await search.press('Enter');
        const row = page.getByRole('row').filter({ hasText: roleName });
        await expect(row).toHaveCount(1);
        const view = row.getByRole('link', { name: 'View ' + roleName });
        const edit = row.getByRole('link', { name: 'Edit ' + roleName });
        const trash = row.getByRole('button', { name: 'Move ' + roleName + ' to trash' });
        await view.scrollIntoViewIfNeeded();
        await expect(view).toBeVisible();
        await expect(edit).toBeVisible();
        await expect(trash).toBeVisible();
        expect(await view.getAttribute('href')).toMatch(/^\/app\/roles\/\d+$/);
        expect(await edit.getAttribute('href')).toMatch(/^\/app\/roles\/\d+\/edit$/);
        await view.focus();
        await expect(view).toBeFocused();
        await page.keyboard.press('Tab');
        await expect(edit).toBeFocused();
        await page.keyboard.press('Tab');
        await expect(trash).toBeFocused();
        await captureScreenshot(page, testInfo, 'roles-row-actions-' + width);
    }
});
