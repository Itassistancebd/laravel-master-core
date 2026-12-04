import { expect, login, logout, test } from './support';

async function apiRequest(page: import('@playwright/test').Page, path: string, method = 'GET', payload?: unknown) {
    return page.evaluate(async ({ path, method, payload }) => {
        if (method !== 'GET') await fetch('/sanctum/csrf-cookie', { credentials: 'include' });
        const token = decodeURIComponent(document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=') ?? '');
        const response = await fetch(path, {
            method,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                ...(payload === undefined ? {} : { 'Content-Type': 'application/json' }),
                ...(method === 'GET' ? {} : { 'X-XSRF-TOKEN': token }),
            },
            ...(payload === undefined ? {} : { body: JSON.stringify(payload) }),
        });
        let body: Record<string, any> = {};
        try { body = await response.json(); } catch { /* Some denial responses may not carry JSON. */ }
        return { status: response.status, body, url: new URL(response.url).pathname };
    }, { path, method, payload });
}

async function apiCsvRequest(page: import('@playwright/test').Page, path: string, fields: Record<string, string>) {
    return page.evaluate(async ({ path, fields }) => {
        await fetch('/sanctum/csrf-cookie', { credentials: 'include' });
        const token = decodeURIComponent(document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=') ?? '');
        const form = new FormData();
        form.append('file', new Blob(['name,email\r\nDisposable QA,disposable@example.test\r\n'], { type: 'text/csv' }), 'users.csv');
        for (const [key, value] of Object.entries(fields)) form.append(key, value);
        const response = await fetch(path, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-XSRF-TOKEN': token },
            body: form,
        });
        let body: Record<string, any> = {};
        try { body = await response.json(); } catch { /* Some denial responses may not carry JSON. */ }
        return { status: response.status, body, url: new URL(response.url).pathname };
    }, { path, fields });
}

test('Part 12A User Management: delete guard, viewer denials, and remaining validation', async ({ page }) => {
    test.setTimeout(180_000);
    await login(page, 'admin');

    const suffix = `${Date.now()}-${Math.random().toString(16).slice(2, 7)}`;
    const email = `part12a-user-${suffix}@example.test`;
    const created = await apiRequest(page, '/api/v1/users', 'POST', { name: `Part 12A QA ${suffix}`, email });
    expect(created.status).toBe(201);
    const userId = String(created.body.data.id);

    const missingCreateFields = await apiRequest(page, '/api/v1/users', 'POST', {});
    expect(missingCreateFields.status).toBe(422);
    expect(missingCreateFields.body.errors).toMatchObject({ name: expect.any(Array), email: expect.any(Array) });
    const invalidCreateEmail = await apiRequest(page, '/api/v1/users', 'POST', { name: 'Invalid Email QA', email: 'not-an-email' });
    expect(invalidCreateEmail.status).toBe(422);
    expect(invalidCreateEmail.body.errors.email).toBeTruthy();
    const missingEditName = await apiRequest(page, `/api/v1/users/${userId}`, 'PUT', { name: '' });
    expect(missingEditName.status).toBe(422);
    expect(missingEditName.body.errors.name).toBeTruthy();
    const invalidEditEmail = await apiRequest(page, `/api/v1/users/${userId}`, 'PUT', { email: 'not-an-email' });
    expect(invalidEditEmail.status).toBe(422);
    expect(invalidEditEmail.body.errors.email).toBeTruthy();
    const duplicateEditEmail = await apiRequest(page, `/api/v1/users/${userId}`, 'PUT', { email: process.env.PLAYWRIGHT_VIEWER_EMAIL! });
    expect(duplicateEditEmail.status).toBe(422);
    expect(duplicateEditEmail.body.errors.email).toBeTruthy();

    await page.goto(`/app/users/${userId}/edit`);
    await expect(page.getByLabel('Name')).toHaveValue(`Part 12A QA ${suffix}`);
    await page.locator('form').evaluate((form: HTMLFormElement) => { form.noValidate = true; });
    await page.getByLabel('Name').fill('');
    await page.getByLabel('Email address').fill('not-an-email');
    const invalidEditResponse = page.waitForResponse((response) => new URL(response.url()).pathname === `/api/v1/users/${userId}` && response.request().method() === 'PUT');
    await page.getByRole('button', { name: 'Save changes' }).click();
    expect((await invalidEditResponse).status()).toBe(422);
    await expect(page.getByRole('alert').filter({ hasText: /required/i }).first()).toBeVisible();

    await page.goto('/app/users/create');
    const nameInput = page.getByLabel('Name');
    const emailInput = page.getByLabel('Email address');
    await expect(nameInput).toHaveAttribute('required', '');
    await expect(emailInput).toHaveAttribute('required', '');
    await nameInput.fill('Browser native validation QA');
    await emailInput.fill('invalid-email');
    expect(await emailInput.evaluate((input: HTMLInputElement) => input.validity.typeMismatch)).toBe(true);
    await page.getByRole('button', { name: 'Create user' }).click();
    await expect(page).toHaveURL('/app/users/create');

    await page.goto(`/app/users/${userId}`);
    await expect(page.locator('.mc-users-page__identity')).toContainText(`Part 12A QA ${suffix}`);
    await page.getByRole('button', { name: 'Move to trash' }).click();
    const dialog = page.getByRole('dialog', { name: 'Confirm account action' });
    const deleteResponsePromise = page.waitForResponse((response) => new URL(response.url()).pathname === `/api/v1/users/${userId}` && response.request().method() === 'DELETE');
    await dialog.getByRole('button', { name: 'Move to trash' }).click();
    const deleteResponse = await deleteResponsePromise;
    expect(deleteResponse.status()).toBe(403);
    const deleteBody = await deleteResponse.json();
    expect(deleteBody.message).toMatch(/safety policy denied/i);
    await expect(page.getByRole('alert')).toContainText(/safety policy denied/i);

    const stillPresent = await apiRequest(page, `/api/v1/users/${userId}`);
    expect(stillPresent.status).toBe(200);
    expect(stillPresent.body.data.email).toBe(email);
    const normalList = await apiRequest(page, `/api/v1/users?search=${encodeURIComponent(email)}`);
    expect(normalList.status).toBe(200);
    expect(normalList.body.data.some((user: { id: number }) => String(user.id) === userId)).toBe(true);

    await logout(page);
    await login(page, 'viewer');
    const deniedCreate = await apiRequest(page, '/api/v1/users', 'POST', { name: 'Viewer create denied', email: `viewer-denied-${suffix}@example.test` });
    const deniedDelete = await apiRequest(page, `/api/v1/users/${userId}`, 'DELETE');
    const deniedExport = await apiRequest(page, '/api/v1/users/export.csv');
    const deniedTemplate = await apiRequest(page, '/api/v1/users/import-template.csv');
    const deniedPreview = await apiCsvRequest(page, '/api/v1/users/import/preview', {});
    const deniedImport = await apiCsvRequest(page, '/api/v1/users/import', { preview_token: 'viewer-cannot-import' });
    expect([deniedCreate.status, deniedDelete.status, deniedExport.status, deniedTemplate.status, deniedPreview.status, deniedImport.status])
        .toEqual([403, 403, 403, 403, 403, 403]);
    await page.goto('/app/users');
    await expect(page.locator('.mc-users-page__panel')).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Create user' })).toHaveCount(0);
});

test('Part 12 User Management: create, read, edit, validation, and viewer edit denial', async ({ page }, testInfo) => {
    test.setTimeout(180_000);
    const suffix = `${Date.now()}-${Math.random().toString(16).slice(2, 7)}`;
    const email = `part12-user-${suffix}@example.test`;
    const name = `Part 12 QA ${suffix}`;

    await login(page, 'admin');
    await page.goto('/app/users/create');
    await page.getByLabel('Name').fill(name);
    await page.getByLabel('Email address').fill(email);
    const createResponse = page.waitForResponse((response) => new URL(response.url()).pathname.replace(/\/$/, '') === '/api/v1/users' && response.request().method() === 'POST');
    await page.getByRole('button', { name: 'Create user' }).click();
    const createdResponse = await createResponse;
    expect(createdResponse.status()).toBe(201);
    const created = await createdResponse.json();
    const userId = String(created.data.id);
    await expect(page).toHaveURL(new RegExp(`/app/users/${userId}$`));
    await expect(page.locator('.mc-users-page__identity')).toContainText(name);
    await page.reload();
    await expect(page.locator('.mc-users-page__identity')).toContainText(name);

    await page.getByRole('link', { name: 'Edit user' }).click();
    const nameInput = page.getByLabel('Name');
    await expect(nameInput).toHaveValue(name);
    await expect(page.getByLabel('Email address')).toHaveValue(email);
    await nameInput.fill(`${name} Updated`);
    await expect(nameInput).toHaveValue(`${name} Updated`);
    const updateResponse = page.waitForResponse((response) => new URL(response.url()).pathname === `/api/v1/users/${userId}` && response.request().method() === 'PUT');
    await page.getByRole('button', { name: 'Save changes' }).click();
    const updatedResponse = await updateResponse;
    expect(updatedResponse.status()).toBe(200);
    expect(updatedResponse.request().postDataJSON()).toMatchObject({ name: `${name} Updated`, email });
    expect((await updatedResponse.json()).data.name).toBe(`${name} Updated`);
    await expect(page.getByRole('heading', { name: 'User details' })).toBeVisible();
    await page.reload();
    await expect(page.locator('.mc-users-page__identity')).toContainText(`${name} Updated`);

    await page.goto('/app/users/create');
    await page.getByLabel('Name').fill('Duplicate address validation QA');
    await page.getByLabel('Email address').fill(email);
    const invalidResponse = page.waitForResponse((response) => new URL(response.url()).pathname.replace(/\/$/, '') === '/api/v1/users' && response.request().method() === 'POST');
    await page.getByRole('button', { name: 'Create user' }).click();
    const rejected = await invalidResponse;
    expect(rejected.status()).toBe(422);
    await expect(page.getByRole('alert').filter({ hasText: /already been taken|already exists/i }).first()).toBeVisible();

    await logout(page);
    await login(page, 'viewer');
    const viewerDenied = await apiRequest(page, `/api/v1/users/${userId}`, 'PUT', { name: 'Unauthorized Change' });
    expect(viewerDenied.status).toBe(403);

    await logout(page);
    await login(page, 'admin');
    const persisted = await apiRequest(page, `/api/v1/users/${userId}`);
    expect(persisted.status).toBe(200);
    expect(persisted.body.data.name).toBe(`${name} Updated`);
    await page.goto(`/app/users/${userId}`);
    await expect(page.locator('.mc-users-page__identity')).toContainText(`${name} Updated`);
    await page.screenshot({ path: testInfo.outputPath('part12-user-edit-persisted.png'), fullPage: true });
});

test('Part 12 Roles & Permissions: viewer cannot list roles or create a role', async ({ page }) => {
    await login(page, 'viewer');
    const listDenied = await apiRequest(page, '/api/v1/roles-permissions/roles');
    const createDenied = await apiRequest(page, '/api/v1/roles-permissions/roles', 'POST', { name: `Denied ${Date.now()}` });
    expect(listDenied.status).toBe(403);
    expect(createDenied.status).toBe(403);
});

test('Part 12 Settings: invalid values show feedback; valid save persists; viewer is denied', async ({ page }, testInfo) => {
    await login(page, 'admin');
    await page.goto('/admin/settings');
    await expect(page.getByLabel('Application name')).toBeVisible();
    await page.getByLabel('Application name').fill('');
    const invalidResponse = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/v1/settings/general' && response.request().method() === 'PUT');
    await page.getByRole('button', { name: 'Save changes' }).click();
    expect((await invalidResponse).status()).toBe(422);
    await expect(page.locator('.mc-field__error').filter({ hasText: /required/i })).toBeVisible();
    await expect(page.getByText('Review the highlighted fields.', { exact: true })).toBeVisible();

    const value = `Part 12 Settings ${Date.now()}`;
    await page.getByLabel('Application name').fill(value);
    const saveResponse = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/v1/settings/general' && response.request().method() === 'PUT');
    await page.getByRole('button', { name: 'Save changes' }).click();
    expect((await saveResponse).status()).toBe(200);
    await expect(page.getByRole('status')).toContainText(/saved/i);
    await page.reload();
    await expect(page.getByLabel('Application name')).toHaveValue(value);
    await page.screenshot({ path: testInfo.outputPath('part12-settings-saved.png'), fullPage: true });

    await logout(page);
    await login(page, 'viewer');
    expect((await apiRequest(page, '/api/v1/settings/general', 'PUT', { settings: { application_name: 'Denied' } })).status).toBe(403);
});

test('Part 12 Notifications: live role-change notices support read state, paging, and persistence', async ({ page }, testInfo) => {
    test.setTimeout(180_000);
    await login(page, 'admin');
    const viewerEmail = process.env.PLAYWRIGHT_VIEWER_EMAIL!;
    const viewerLookup = await apiRequest(page, `/api/v1/users?search=${encodeURIComponent(viewerEmail)}`);
    expect(viewerLookup.status).toBe(200);
    const viewerId = String(viewerLookup.body.data[0].id);

    // Role assignments are the real event source for the application's closed notification catalog.
    for (let index = 0; index < 11; index++) {
        const roleResponse = await apiRequest(page, '/api/v1/roles-permissions/roles', 'POST', { name: `Part 12 Notice ${index} ${Date.now()}` });
        expect(roleResponse.status).toBe(201);
        const roleId = Number(roleResponse.body.data.id);
        const assignment = await apiRequest(page, `/api/v1/roles-permissions/users/${viewerId}/roles`, 'PUT', { role_ids: [roleId] });
        expect(assignment.status).toBe(200);
    }

    await logout(page);
    await login(page, 'viewer');
    await page.goto('/app/notifications');
    await expect(page.getByRole('heading', { name: 'Notification Center' })).toBeVisible();
    const initialList = await apiRequest(page, '/api/v1/notifications?status=all&per_page=10&page=1');
    expect(initialList.status).toBe(200);
    expect(initialList.body.meta.total).toBe(11);
    await expect(page.getByRole('row')).toHaveCount(12); // Header plus eleven notices on the default page size.

    const pageSize = page.getByLabel('Rows per page');
    await pageSize.selectOption('10');
    const secondPageRequest = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/v1/notifications' && new URL(response.url()).searchParams.get('page') === '2');
    await page.getByRole('button', { name: 'Next page' }).click();
    expect((await secondPageRequest).status()).toBe(200);
    await expect(page.getByRole('row')).toHaveCount(2);
    await page.getByRole('button', { name: 'First page' }).click();
    await pageSize.selectOption('25');
    await expect(page.getByRole('row')).toHaveCount(12); // Header plus eleven notices from this isolated test.

    const markOne = page.getByRole('button', { name: 'Mark notification read' }).first();
    const markedResponse = page.waitForResponse((response) => /\/api\/v1\/notifications\/[0-9A-HJKMNP-TV-Z]{26}\/read$/.test(new URL(response.url()).pathname) && response.request().method() === 'PATCH');
    await markOne.click();
    expect((await markedResponse).status()).toBe(200);
    await expect(page.getByRole('row').filter({ has: page.getByText('Read', { exact: true }) })).toHaveCount(1);

    const markAllResponse = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/v1/notifications/read-all' && response.request().method() === 'POST');
    await page.getByRole('button', { name: 'Mark all as read' }).click();
    expect((await markAllResponse).status()).toBe(200);
    await page.reload();
    const unread = await apiRequest(page, '/api/v1/notifications?status=unread&per_page=10&page=1');
    expect(unread.status).toBe(200);
    expect(unread.body.meta.total).toBe(0);
    await page.getByLabel('Status').selectOption('unread');
    await expect(page.getByText('No notifications', { exact: true })).toBeVisible();
    await page.screenshot({ path: testInfo.outputPath('part12-notifications-read.png'), fullPage: true });
});

test('Part 12 Audit Logs: live filtering and details work; unauthorized access is denied; export is unsupported', async ({ page }) => {
    await login(page, 'admin');
    await page.goto('/app/audit-logs');
    await expect(page.getByRole('heading', { name: 'Audit Logs' })).toBeVisible();
    const listing = await apiRequest(page, '/api/v1/audit-logs?category=authentication&per_page=10');
    expect(listing.status).toBe(200);
    expect(listing.body.data.length).toBeGreaterThan(0);

    await page.getByLabel('Search events or IDs').fill('auth.login.succeeded');
    const filtered = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/v1/audit-logs' && new URL(response.url()).searchParams.get('search') === 'auth.login.succeeded');
    await page.getByRole('button', { name: 'Search', exact: true }).click();
    expect((await filtered).status()).toBe(200);
    const details = page.getByRole('button', { name: /View details for auth\.login\.succeeded/ }).first();
    await expect(details).toBeVisible();
    const detailRequest = page.waitForResponse((response) => /^\/api\/v1\/audit-logs\/[0-9A-HJKMNP-TV-Z]{26}$/.test(new URL(response.url()).pathname));
    await details.click();
    expect((await detailRequest).status()).toBe(200);
    await expect(page.getByRole('region', { name: 'Event details' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Event details', exact: true })).toBeVisible();

    expect((await apiRequest(page, '/api/v1/audit-logs/export')).status).toBe(404);
    await logout(page);
    await login(page, 'viewer');
    expect((await apiRequest(page, '/api/v1/audit-logs')).status).toBe(403);
});

test('Part 12 Module Manager: live catalog/details work; mutation operations are unsupported', async ({ page }) => {
    await login(page, 'admin');
    await page.goto('/app/modules');
    await expect(page.getByRole('heading', { level: 1, name: 'Core Modules', exact: true })).toBeVisible();
    const listing = await apiRequest(page, '/api/v1/modules?per_page=10&page=1');
    expect(listing.status).toBe(200);
    expect(listing.body.meta.total).toBe(10);
    await page.getByRole('button', { name: 'View', exact: true }).first().click();
    await expect(page.locator('.mc-modules-page__detail')).toBeVisible();
    const moduleKey = String(listing.body.data[0].key);
    expect((await apiRequest(page, `/api/v1/modules/${moduleKey}`)).status).toBe(200);
    // The path matches GET /modules/{module}; POST is unsupported and must be rejected by method.
    expect((await apiRequest(page, '/api/v1/modules/install', 'POST', { key: moduleKey })).status).toBe(405);

    await logout(page);
    await login(page, 'viewer');
    expect((await apiRequest(page, '/api/v1/modules')).status).toBe(403);
});

test('Part 12 System Health: live allowlisted checks report the isolated environment; viewer is denied', async ({ page }, testInfo) => {
    await login(page, 'admin');
    await page.goto('/app/system-health');
    await expect(page.getByRole('heading', { name: /System Health/ })).toBeVisible();
    const response = await apiRequest(page, '/api/v1/system-health');
    expect(response.status).toBe(200);
    expect(response.body.data.checks.map((check: { key: string }) => check.key)).toEqual(['application_request', 'primary_database']);
    expect(response.body.data.overall_status).toBe('healthy');
    expect(response.body.data.checks.every((check: { status: string }) => check.status === 'healthy')).toBe(true);
    await expect(page.getByText('Healthy', { exact: true }).first()).toBeVisible();
    await page.screenshot({ path: testInfo.outputPath('part12-system-health.png'), fullPage: true });

    await logout(page);
    await login(page, 'viewer');
    expect((await apiRequest(page, '/api/v1/system-health')).status).toBe(403);
});
