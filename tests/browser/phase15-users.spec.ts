import { expect, test, captureScreenshot, dataTable, dialog, login, logout, navigateToDashboard, navigateToUsers, navigateAuthenticated, setViewport, verifyDashboard, verifyTableHasRows } from './support';

const viewports = [
    { name: 'narrow-mobile', width: 320, height: 740 },
    { name: 'small-mobile', width: 375, height: 812 },
    { name: 'large-mobile', width: 425, height: 844 },
    { name: 'desktop', width: 1440, height: 900 },
    { name: 'tablet', width: 768, height: 1024 },
    { name: 'mobile', width: 390, height: 844 },
    { name: 'wide-tablet', width: 820, height: 1080 },
    { name: 'compact-desktop', width: 1024, height: 900 },
] as const;

test('dashboard and user import journey work at all responsive viewports @responsive', async ({ page }, testInfo) => {
    test.setTimeout(300_000);
    const notificationApiFailures: number[] = [];
    page.on('response', (response) => {
        if (new URL(response.url()).pathname === '/api/v1/notifications' && response.status() >= 400) {
            notificationApiFailures.push(response.status());
        }
    });

    for (const viewport of viewports) {
        await setViewport(page, viewport.width, viewport.height);
        await navigateToDashboard(page);
        await verifyDashboard(page);
        await page.goto('/app/users');
        await expect(page.getByRole('heading', { name: 'Users', exact: true })).toBeVisible();
        await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
        await verifyTableHasRows(page);
        await expect(page.getByRole('button', { name: 'Export Users' })).toBeEnabled();
        await expect(page.getByRole('button', { name: 'Import Users' })).toBeEnabled();
        await captureScreenshot(page, testInfo, `users-list-${viewport.name}`);

        await page.getByRole('button', { name: 'Import Users' }).click();
        const importDialog = dialog(page, 'Import users');
        await expect(importDialog).toBeVisible();
        await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
        await captureScreenshot(page, testInfo, `users-import-dialog-${viewport.name}`);

        const templateDownload = page.waitForEvent('download');
        await importDialog.getByRole('button', { name: 'Download CSV template' }).click();
        const template = await templateDownload;
        expect(template.suggestedFilename()).toBe('users-import-template.csv');
        expect((await downloadBytes(template)).toString('utf8')).toBe('\uFEFF"name","email"\r\n');

        const suffix = `${viewport.name}-${Date.now()}`;
        const validEmail = `phase15-import-${suffix}@example.test`;
        const duplicateEmail = `phase15-duplicate-${suffix}@example.test`;
        const existingEmail = process.env.PLAYWRIGHT_ADMIN_EMAIL!;
        const csv = [
            'name,email',
            `বাংলা QA ${viewport.name},${validEmail}`,
            `Duplicate first,${duplicateEmail}`,
            `Duplicate second,${duplicateEmail}`,
            `Existing QA,${existingEmail}`,
            'Invalid email,not-an-email',
            `,missing-name-${suffix}@example.test`,
        ].join('\r\n');
        await importDialog.getByLabel('CSV file').setInputFiles({ name: 'phase15-users.csv', mimeType: 'text/csv', buffer: Buffer.from(`\uFEFF${csv}`, 'utf8') });
        await importDialog.getByRole('button', { name: 'Preview and validate' }).click();
        await expect(importDialog.getByRole('heading', { name: 'Validation preview' })).toBeVisible();
        await expect(importDialog.getByText(/6 rows/)).toBeVisible();
        await expect(importDialog.getByText(validEmail)).toBeVisible();
        await expect(importDialog.getByText(/duplicate/i).first()).toBeVisible();
        await expect(importDialog.getByText(/invalid email/i).first()).toBeVisible();
        await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
        await captureScreenshot(page, testInfo, `users-import-preview-${viewport.name}`);

        const confirm = importDialog.getByRole('button', { name: /Confirm import of 2 valid users/ });
        await expect(confirm).toBeEnabled();
        await confirm.click();
        await expect(importDialog.getByRole('heading', { name: 'Import results' })).toBeVisible();
        await expect(importDialog.getByText(/2 imported/)).toBeVisible();
        await expect(importDialog.getByText(/2 skipped/).last()).toBeVisible();
        await expect(importDialog.getByText(/2 failed/).last()).toBeVisible();
        await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
        await importDialog.evaluate((element) => { element.scrollTop = element.scrollHeight; });
        await captureScreenshot(page, testInfo, `users-import-results-${viewport.name}`);

        const errorReportDownload = page.waitForEvent('download');
        await importDialog.getByRole('button', { name: 'Download error CSV' }).click();
        const errorReport = await errorReportDownload;
        expect(errorReport.suggestedFilename()).toBe('users-import-errors.csv');
        expect((await downloadBytes(errorReport)).toString('utf8')).toContain('CSV row');

        const importedPayload = await page.evaluate(async (email) => {
            const response = await fetch(`/api/v1/users?search=${encodeURIComponent(email)}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
            return { status: response.status, body: await response.json() };
        }, validEmail);
        expect(importedPayload.status).toBe(200);
        expect(importedPayload.body.data[0].email).toBe(validEmail);
        expect(importedPayload.body.data[0].is_active).toBe(false);
        expect(importedPayload.body.data[0]).not.toHaveProperty('password');

        await importDialog.getByRole('button', { name: 'Done' }).click();
        await expect(importDialog).toBeHidden();
        await logout(page);
    }

    expect(notificationApiFailures).toEqual([]);
});

test('server export returns every filtered page and protects formula-like data', async ({ page }, testInfo) => {
    test.setTimeout(300_000);
    for (const viewport of viewports) {
        await setViewport(page, viewport.width, viewport.height);
        await navigateAuthenticated(page, '/app/users');
        await page.getByLabel('Search users').fill('Phase15 Export QA');
        await page.getByRole('combobox', { name: 'Account status' }).selectOption('active');
        await page.getByRole('combobox', { name: 'Email verification' }).selectOption('verified');
        await expect(dataTable(page).getByText(/Showing 1.*25 of 36/)).toBeVisible();
        await expect(dataTable(page).getByText('Phase15 Export QA 01')).toBeVisible();
        await captureScreenshot(page, testInfo, `users-export-filtered-before-download-${viewport.name}`);

        const downloadEvent = page.waitForEvent('download');
        await page.getByRole('button', { name: 'Export Users' }).click();
        const download = await downloadEvent;
        expect(download.suggestedFilename()).toBe('users.csv');
        const csv = (await downloadBytes(download)).toString('utf8');
        expect(csv.startsWith('\uFEFF')).toBeTruthy();
        const lines = csv.trimEnd().split(/\r?\n/);
        expect(lines).toHaveLength(37);
        expect(lines[0]).toMatch(/(^|,)name(,|$)/);
        expect(lines[0]).toMatch(/(^|,)email(,|$)/);
        expect(lines[0].toLowerCase()).not.toContain('password');
        expect(lines[0].toLowerCase()).not.toContain('token');
        expect(csv).toContain("'=1+1 Phase15 Export QA 01");
        expect(csv).not.toContain('phase15-export-inactive@example.test');
        expect(csv).not.toContain('phase15-export-unverified@example.test');
        await expect(page.getByRole('status').filter({ hasText: 'CSV downloaded' })).toBeVisible();
        await captureScreenshot(page, testInfo, `users-export-filtered-downloaded-${viewport.name}`);

        await dataTable(page).getByRole('button', { name: 'Next page' }).click();
        await expect(dataTable(page).getByText(/Showing 26.*36 of 36/)).toBeVisible();
        await logout(page);
    }
});

test('ordinary authenticated user is denied import and export without grants', async ({ page }) => {
    await login(page, 'viewer');
    await page.goto('/app/users');
    await expect(page.getByRole('heading', { name: 'Users', exact: true })).toBeVisible();
    // Users without view access do not receive the protected list panel or its actions.
    await expect(page.locator('.mc-users-page__panel')).toHaveCount(0);
    const capabilities = await page.evaluate(async () => {
        const response = await fetch('/api/v1/users/capabilities', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        return { status: response.status, data: (await response.json()).data };
    });
    expect(capabilities.status).toBe(200);
    expect(capabilities.data).toMatchObject({ view: false, export: false, import: false });
    const statuses = await page.evaluate(async () => {
        const [exportResponse, templateResponse] = await Promise.all([
            fetch('/api/v1/users/export.csv', { credentials: 'same-origin', headers: { Accept: 'application/json' } }),
            fetch('/api/v1/users/import-template.csv', { credentials: 'same-origin', headers: { Accept: 'application/json' } }),
        ]);
        return [exportResponse.status, templateResponse.status];
    });
    expect(statuses).toEqual([403, 403]);
});

test('trash delete confirmation stays contained at mobile, tablet and desktop widths', async ({ page }, testInfo) => {
    test.setTimeout(180_000);
    const capabilities = { view: true, create: true, update: true, status: true, delete: true, restore: true, force_delete: true, password_reset: true, verification: true, manage: false, manage_roles: true, export: true, import: true };
    const trashedUser = { id: 9001, name: 'Trash dialog QA', email: 'trash-dialog@example.test', email_verified_at: null, is_active: true, created_at: '2026-11-20T12:00:00Z', deleted_at: '2026-11-21T12:00:00Z' };
    await page.route('**/api/v1/users/capabilities', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ success: true, data: capabilities }) }));
    await page.route('**/api/v1/users/trash**', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ success: true, data: [trashedUser], meta: { current_page: 1, per_page: 25, total: 1, last_page: 1, from: 1, to: 1 } }) }));

    for (const width of [320, 768, 1440]) {
        await setViewport(page, width, 900);
        await navigateAuthenticated(page, '/app/users/trash');
        await expect(page.getByRole('heading', { name: 'Trash' })).toBeVisible();
        await page.getByRole('button', { name: 'Delete permanently' }).first().click();
        const deleteDialog = page.getByRole('dialog', { name: 'Permanently delete this user?' });
        await expect(deleteDialog).toBeVisible();
        const dialogSurface = page.locator('.mc-force-delete-dialog');
        await expect.poll(() => dialogSurface.evaluate((element) => {
            const style = getComputedStyle(element);
            return style.backgroundColor === 'rgb(255, 255, 255)' && Number.parseFloat(style.borderRadius) >= 12;
        })).toBe(true);
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
        const emailField = deleteDialog.getByRole('textbox', { name: 'Confirm email address' });
        const cancelButton = deleteDialog.getByRole('button', { name: 'Cancel' });
        await expect(emailField).toBeFocused();
        await expect(page.locator('.mc-admin')).toHaveJSProperty('inert', true);
        await emailField.press('Shift+Tab');
        await expect(cancelButton).toBeFocused();
        await cancelButton.press('Tab');
        await expect(emailField).toBeFocused();
        await captureScreenshot(page, testInfo, `users-trash-delete-dialog-${width}`);
        await page.keyboard.press('Escape');
        await expect(deleteDialog).toBeHidden();
        await expect(page.getByRole('button', { name: 'Delete permanently' })).toBeFocused();
        await expect(page.locator('.mc-admin')).toHaveJSProperty('inert', false);
        await logout(page);
    }
});

test('Users index matches the Roles structure across desktop, tablet, and mobile @responsive', async ({ page }, testInfo) => {
    test.setTimeout(180_000);
    const viewports = [
        { name: 'desktop', width: 1440, height: 900 },
        { name: 'tablet', width: 1024, height: 900 },
        { name: 'mobile', width: 390, height: 844 },
    ] as const;

    await login(page);
    for (const viewport of viewports) {
        await setViewport(page, viewport.width, viewport.height);
        const usersResponse = page.waitForResponse((response) => new URL(response.url()).pathname.startsWith('/api/v1/users') && response.request().method() === 'GET' && response.ok());
        await page.goto('/app/users');
        await usersResponse;
        await expect(page.getByRole('heading', { name: 'Users', exact: true })).toBeVisible();
        await expect(page.getByRole('heading', { name: 'Existing Users', exact: true })).toBeVisible();
        await expect(page.locator('.mc-users-page__metric')).toHaveCount(4);
        await expect(page.locator('.mc-users-page__panel')).toHaveCount(1);
        await expect(page.getByRole('navigation', { name: 'User management navigation' })).toHaveCount(0);
        await expect(page.locator('.mc-admin__nav-parent.is-active')).toBeVisible();
        await expect(page.locator('.mc-admin__nav-child.is-active')).toHaveCSS('background-color', 'rgb(37, 99, 235)');
        await expect(page.locator('.mc-admin__nav-child.is-active')).toHaveCSS('color', 'rgb(255, 255, 255)');
        await expect(page.locator('.mc-users-page__filters').getByLabel('Search users')).toBeVisible();
        await expect(page.locator('.mc-users-page__filters').getByLabel('Account status')).toBeVisible();
        await expect(page.locator('.mc-users-page__filters').getByLabel('Email verification')).toBeVisible();
        await expect(page.getByRole('button', { name: 'Refresh users' })).toBeVisible();
        await expect(page.getByRole('link', { name: 'Trash', exact: true })).toBeVisible();
        await expect(page.getByRole('link', { name: 'New User', exact: true })).toBeVisible();
        const pageActions = page.locator('.mc-users-page__actions > *');
        await expect(pageActions).toHaveCount(4);
        for (const action of await pageActions.all()) {
            await expect(action).toHaveCSS('background-color', 'rgb(255, 255, 255)');
            await expect(action).toHaveCSS('min-height', '44px');
        }
        await expect(page.locator('[aria-label="User summary"]')).toHaveAttribute('aria-busy', 'false');
        await expect(dataTable(page).getByText(/Loading records/)).toHaveCount(0);
        const unverifiedResponse = await page.evaluate(async () => {
            const response = await fetch('/api/v1/users?email_verified=unverified&per_page=10', {
                credentials: 'same-origin', headers: { Accept: 'application/json' },
            });
            const body = await response.json();
            return { status: response.status, total: body.meta?.total };
        });
        expect(unverifiedResponse.status).toBe(200);
        await expect(page.locator('.mc-users-page__metric').filter({ hasText: 'Unverified Users' }).locator('strong')).toHaveText(String(unverifiedResponse.total));
        await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
        await captureScreenshot(page, testInfo, `users-list-aligned-${viewport.name}`);
    }

    await page.getByRole('link', { name: 'New User', exact: true }).click();
    await expect(page).toHaveURL(/\/app\/users\/create$/);
    await expect(page.getByRole('heading', { name: 'Create user', exact: true })).toBeVisible();
    await page.getByRole('link', { name: 'Back to users' }).click();
    await expect(page).toHaveURL(/\/app\/users$/);

    await page.getByLabel('Search users').fill('Playwright QA Admin');
    await expect(page.getByRole('link', { name: 'View Playwright QA Admin' })).toBeVisible();
    await page.getByRole('link', { name: 'View Playwright QA Admin' }).click();
    await expect(page).toHaveURL(/\/app\/users\/\d+$/);
    await expect(page.getByRole('heading', { name: 'User details' })).toBeVisible();
    await page.getByRole('link', { name: 'Edit user' }).click();
    await expect(page).toHaveURL(/\/app\/users\/\d+\/edit$/);
    await expect(page.getByRole('heading', { name: 'Edit user', exact: true })).toBeVisible();
});

test('Users list, create, view, and edit pages keep their dedicated responsive workflows', async ({ page }, testInfo) => {
    test.setTimeout(180_000);
    const viewports = [
        { name: 'desktop', width: 1440, height: 900 },
        { name: 'tablet', width: 1024, height: 900 },
        { name: 'mobile', width: 390, height: 844 },
    ] as const;
    const suffix = `${Date.now()}-${Math.random().toString(16).slice(2, 8)}`;
    const email = `phase15-design-${suffix}@example.test`;
    const name = `Design QA ${suffix}`;

    await login(page);
    for (const viewport of viewports) {
        await setViewport(page, viewport.width, viewport.height);
        const usersResponse = page.waitForResponse((response) => new URL(response.url()).pathname.startsWith('/api/v1/users') && response.request().method() === 'GET' && response.ok());
        await page.goto('/app/users');
        await usersResponse;
        await expect(page.getByRole('heading', { name: 'Users', exact: true })).toBeVisible();
        await expect(page.locator('.mc-admin__nav-parent.is-active')).toBeVisible();
        await expect(dataTable(page).getByText(/Loading records/)).toHaveCount(0);
        await expect(page.locator('[aria-label="User summary"]')).toHaveAttribute('aria-busy', 'false');
        await expect(page.locator('.mc-users-page__metric')).toHaveCount(4);
        await expect(page.locator('.mc-users-page__panel')).toHaveCount(1);
        await expect(page.getByRole('heading', { name: 'Existing Users', exact: true })).toBeVisible();
        await expect(page.getByRole('navigation', { name: 'User management navigation' })).toHaveCount(0);
        const fontCheck = await page.evaluate(async () => {
            await document.fonts.ready;
            return { family: getComputedStyle(document.body).fontFamily, loaded: document.fonts.check('16px Inter') };
        });
        expect(fontCheck.family).toContain('Inter');
        expect(fontCheck.loaded).toBe(true);
        await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
        await captureScreenshot(page, testInfo, `users-list-design-${viewport.name}`);
    }

    await page.getByRole('link', { name: 'New User' }).click();
    await expect(page).toHaveURL(/\/app\/users\/create$/);
    await expect(page.getByRole('heading', { name: 'Create user', exact: true })).toBeVisible();
    await expect(page.getByRole('navigation', { name: 'User management navigation' })).toHaveCount(0);
    await expect(page.locator('.mc-users-page__heading-icon')).toBeVisible();
    await expect(page.locator('.mc-users-page__form-panel-heading')).toBeVisible();
    await expect.poll(async () => (await page.locator('.mc-users-page__role-options label').count()) + (await page.getByText('No assignable roles are available.', { exact: true }).count()) + (await page.locator('.mc-users-page__error').count())).toBeGreaterThan(0);
    for (const viewport of viewports) {
        await setViewport(page, viewport.width, viewport.height);
        const columns = await page.locator('.mc-users-page__form').evaluate((element) => getComputedStyle(element).gridTemplateColumns.trim().split(/\s+/).length);
        expect(columns, `Create User form columns at ${viewport.width}px`).toBe(viewport.width > 900 ? 2 : 1);
        await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
        await captureScreenshot(page, testInfo, `users-create-design-${viewport.name}`);
    }
    await page.getByLabel('Name').fill('');
    await page.getByLabel('Email address').fill('');
    await expect.poll(() => page.getByLabel('Name').evaluate((field: HTMLInputElement) => field.checkValidity())).toBe(false);
    await page.getByRole('link', { name: 'Cancel' }).click();
    await expect(page).toHaveURL(/\/app\/users$/);

    await page.getByRole('link', { name: 'New User' }).click();
    await page.getByLabel('Name').fill(name);
    await page.getByLabel('Email address').fill(email);
    await page.getByRole('button', { name: 'Create user' }).click();
    await expect(page).toHaveURL(/\/app\/users\/[^/]+$/);
    await expect(page.getByRole('heading', { name: 'User details' })).toBeVisible();
    await expect(page.locator('.mc-users-page__identity')).toContainText(name);
    await expect.poll(async () => (await page.locator('.mc-users-page__role-list').count()) + (await page.getByText('No roles assigned.', { exact: true }).count()) + (await page.getByText('Role information could not be loaded.', { exact: true }).count())).toBeGreaterThan(0);

    await page.getByRole('link', { name: 'Back to users' }).click();
    await page.getByLabel('Search users').fill(name);
    await expect(page.getByRole('link', { name: `View ${name}` })).toBeVisible();
    await page.getByRole('link', { name: `View ${name}` }).click();
    await expect(page).toHaveURL(/\/app\/users\/[^/]+$/);
    await expect(page.locator('.mc-users-page__identity')).toContainText(name);
    await expect.poll(async () => (await page.locator('.mc-users-page__role-list').count()) + (await page.getByText('No roles assigned.', { exact: true }).count()) + (await page.getByText('Role information could not be loaded.', { exact: true }).count())).toBeGreaterThan(0);
    for (const viewport of viewports) {
        await setViewport(page, viewport.width, viewport.height);
        await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
        await captureScreenshot(page, testInfo, `users-view-design-${viewport.name}`);
    }

    await page.getByRole('link', { name: 'Edit user' }).click();
    await expect(page).toHaveURL(/\/app\/users\/[^/]+\/edit$/);
    await expect(page.getByRole('heading', { name: 'Edit user', exact: true })).toBeVisible();
    await expect(page.getByLabel('Name')).toHaveValue(name);
    await page.getByLabel('Name').fill(`${name} Updated`);
    for (const viewport of viewports) {
        await setViewport(page, viewport.width, viewport.height);
        await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
        await captureScreenshot(page, testInfo, `users-edit-design-${viewport.name}`);
    }
    await page.getByRole('button', { name: 'Save changes' }).click();
    await expect(page.getByRole('heading', { name: 'User details' })).toBeVisible();
    await expect(page.locator('.mc-users-page__identity')).toContainText(`${name} Updated`);
});

async function downloadBytes(download: import('@playwright/test').Download): Promise<Buffer> {
    const stream = await download.createReadStream();
    if (!stream) throw new Error('Browser download did not provide a readable stream.');
    const chunks: Buffer[] = [];
    for await (const chunk of stream) chunks.push(Buffer.from(chunk));
    return Buffer.concat(chunks);
}
