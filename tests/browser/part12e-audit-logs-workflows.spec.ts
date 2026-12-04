import { expect, login, logout, test } from './support';
import type { Page } from '@playwright/test';

type ApiResult = { status: number; body: any };

async function apiRequest(page: Page, path: string, method = 'GET', body?: unknown): Promise<ApiResult> {
    return page.evaluate(async ({ requestPath, requestMethod, requestBody }) => {
        const csrfCookie = document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=') ?? '';
        const headers: Record<string, string> = { Accept: 'application/json' };
        if (requestBody !== undefined) headers['Content-Type'] = 'application/json';
        if (csrfCookie) headers['X-XSRF-TOKEN'] = decodeURIComponent(csrfCookie);
        const response = await fetch(requestPath, {
            method: requestMethod,
            credentials: 'same-origin',
            headers,
            ...(requestBody === undefined ? {} : { body: JSON.stringify(requestBody) }),
        });
        return { status: response.status, body: await response.json().catch(() => null) };
    }, { requestPath: path, requestMethod: method, requestBody: body });
}

test('Part 12E live Audit Logs listing, filters, details and authorization', async ({ page }) => {
    await page.goto('/login');
    const anonymousList = await apiRequest(page, '/api/v1/audit-logs');
    const anonymousDetail = await apiRequest(page, '/api/v1/audit-logs/01JBA7N8XK6Q8Q6W7BY8GFD63M');
    expect([anonymousList.status, anonymousDetail.status]).toEqual([401, 401]);

    await login(page, 'admin');
    const adminEmail = process.env.PLAYWRIGHT_ADMIN_EMAIL;
    const viewerEmail = process.env.PLAYWRIGHT_VIEWER_EMAIL;
    expect(adminEmail).toBeTruthy();
    expect(viewerEmail).toBeTruthy();
    const adminLookup = await apiRequest(page, `/api/v1/users?search=${encodeURIComponent(adminEmail!)}&per_page=10`);
    const viewerLookup = await apiRequest(page, `/api/v1/users?search=${encodeURIComponent(viewerEmail!)}&per_page=10`);
    expect([adminLookup.status, viewerLookup.status]).toEqual([200, 200]);
    const admin = adminLookup.body.data.find((user: { email: string }) => user.email === adminEmail);
    const viewer = viewerLookup.body.data.find((user: { email: string }) => user.email === viewerEmail);
    expect(admin).toBeTruthy();
    expect(viewer).toBeTruthy();

    // Produce enough audit entries through the registered no-op role-sync action on the
    // isolated QA viewer. Their empty role set stays empty; no permission is granted.
    for (let index = 0; index < 12; index += 1) {
        const result = await apiRequest(page, `/api/v1/roles-permissions/users/${viewer.id}/roles`, 'PUT', { role_ids: [] });
        expect(result.status).toBe(200);
        expect(result.body.data.role_ids).toEqual([]);
    }

    const allRecords = await apiRequest(page, '/api/v1/audit-logs?per_page=100&page=1');
    expect(allRecords.status).toBe(200);
    const eventCountBeforeReadOnly = allRecords.body.meta.total as number;
    const generated = allRecords.body.data.filter((event: { event_name: string; actor?: { id: string }; subject?: { id: string } }) =>
        event.event_name === 'user.roles_synced'
            && event.actor?.id === String(admin.id)
            && event.subject?.id === String(viewer.id),
    );
    expect(generated).toHaveLength(12);
    const firstRecord = generated[0];
    expect(firstRecord).toMatchObject({
        event_name: 'user.roles_synced', category: 'roles_permissions', outcome: 'succeeded',
        actor: { id: String(admin.id) }, subject: { id: String(viewer.id) },
    });
    expect(firstRecord.occurred_at).toBeTruthy();

    const filterQuery = new URLSearchParams({
        category: 'roles_permissions', outcome: 'succeeded', event_name: 'user.roles_synced',
        actor_id: String(admin.id), subject_id: String(viewer.id), search: 'user.roles_synced',
        per_page: '10', page: '1',
    });
    const filtered = await apiRequest(page, `/api/v1/audit-logs?${filterQuery}`);
    expect(filtered.status).toBe(200);
    expect(filtered.body.meta).toMatchObject({ current_page: 1, last_page: 2, per_page: 10, total: 12 });
    expect(filtered.body.data).toHaveLength(10);
    expect(filtered.body.data.every((event: { actor?: { id: string }; subject?: { id: string }; event_name: string; outcome: string }) =>
        event.event_name === 'user.roles_synced'
            && event.outcome === 'succeeded'
            && event.actor?.id === String(admin.id)
            && event.subject?.id === String(viewer.id),
    )).toBe(true);

    const secondPage = await apiRequest(page, `/api/v1/audit-logs?${new URLSearchParams({ ...Object.fromEntries(filterQuery), page: '2' })}`);
    expect(secondPage.status).toBe(200);
    expect(secondPage.body.meta).toMatchObject({ current_page: 2, total: 12, from: 11, to: 12 });
    expect(secondPage.body.data).toHaveLength(2);

    const detail = await apiRequest(page, `/api/v1/audit-logs/${firstRecord.id}`);
    expect(detail.status).toBe(200);
    expect(detail.body.data).toMatchObject({
        id: firstRecord.id, event_name: 'user.roles_synced', category: 'roles_permissions',
        outcome: 'succeeded', actor: { id: String(admin.id) }, subject: { id: String(viewer.id) },
    });
    const detailJson = JSON.stringify(detail.body.data);
    expect(detailJson).not.toContain(adminEmail);
    expect(detailJson).not.toContain(viewerEmail);
    expect(detailJson).not.toMatch(/"(?:password|token|secret|authorization|cookie)"/i);

    // Read-only list/detail requests must not create, alter, or remove audit rows.
    const integrityCheck = await apiRequest(page, `/api/v1/audit-logs?${filterQuery}`);
    expect(integrityCheck.status).toBe(200);
    expect(integrityCheck.body.meta.total).toBe(filtered.body.meta.total);
    expect(integrityCheck.body.data.map((event: { id: string }) => event.id)).toEqual(filtered.body.data.map((event: { id: string }) => event.id));
    const eventCountAfterApiReadOnly = await apiRequest(page, '/api/v1/audit-logs?per_page=100');
    expect(eventCountAfterApiReadOnly.status).toBe(200);
    expect(eventCountAfterApiReadOnly.body.meta.total).toBe(eventCountBeforeReadOnly);

    const invalidRange = await apiRequest(page, `/api/v1/audit-logs?from=${new Date(Date.now() - 120 * 86400000).toISOString().slice(0, 10)}`);
    expect(invalidRange.status).toBe(422);
    const unsupportedExport = await apiRequest(page, '/api/v1/audit-logs/export');
    expect(unsupportedExport.status).toBe(404);

    await page.goto('/app/audit-logs');
    await expect(page.getByRole('heading', { level: 1, name: 'Audit Logs' })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Export audit logs' })).toHaveCount(0);
    await expect(page.getByText('user.roles_synced').first()).toBeVisible();
    await expect(page.getByText(String(admin.id), { exact: true }).first()).toBeVisible();
    await expect(page.getByText(String(viewer.id), { exact: true }).first()).toBeVisible();

    const uiFilters = page.getByRole('form', { name: 'Filter audit events' });
    await uiFilters.getByLabel('Category').selectOption('roles_permissions');
    await uiFilters.getByLabel('Outcome').selectOption('succeeded');
    await uiFilters.getByLabel('Search events or IDs').fill('user.roles_synced');
    await uiFilters.getByRole('button', { name: 'Search' }).click();
    await expect(page.getByText(/Showing 1.12 of 12/)).toBeVisible();

    await page.locator('.mc-audit-page__more-filters summary').click();
    await uiFilters.getByLabel('Event name').fill('user.roles_synced');
    await uiFilters.getByLabel('Actor ID').fill(String(admin.id));
    await uiFilters.getByLabel('Subject ID').fill(String(viewer.id));
    await uiFilters.getByRole('button', { name: 'Search' }).click();
    await expect(page.getByText(/Showing 1.12 of 12/)).toBeVisible();

    const selectedDate = new Date(firstRecord.occurred_at).toISOString().slice(0, 10);
    const dateResponsePromise = page.waitForResponse((response) => {
        const url = new URL(response.url());
        return url.pathname === '/api/v1/audit-logs'
            && url.searchParams.get('from') === selectedDate
            && url.searchParams.get('to') === selectedDate
            && url.searchParams.get('per_page') === '25';
    });
    await uiFilters.getByLabel('From').fill(selectedDate);
    await uiFilters.getByRole('textbox', { name: 'To', exact: true }).fill(selectedDate);
    await uiFilters.getByRole('button', { name: 'Search' }).click();
    const dateResponse = await dateResponsePromise;
    const dateBody = await dateResponse.json();
    console.log('Part 12E date filter response:', JSON.stringify({ status: dateResponse.status(), url: dateResponse.url(), meta: dateBody.meta }));

    const pageSizeResponsePromise = page.waitForResponse((response) => {
        const url = new URL(response.url());
        return url.pathname === '/api/v1/audit-logs'
            && url.searchParams.get('from') === selectedDate
            && url.searchParams.get('to') === selectedDate
            && url.searchParams.get('per_page') === '10';
    });
    await page.getByLabel('Rows per page').selectOption('10');
    const pageSizeResponse = await pageSizeResponsePromise;
    const pageSizeBody = await pageSizeResponse.json();
    console.log('Part 12E page-size response:', JSON.stringify({ status: pageSizeResponse.status(), url: pageSizeResponse.url(), meta: pageSizeBody.meta }));

    expect(dateBody.meta).toMatchObject({ per_page: 25, total: 12 });
    expect(pageSizeBody.meta).toMatchObject({ per_page: 10, total: 12 });
    await expect(page.getByText(/Showing 1.10 of 12/)).toBeVisible();
    await page.getByRole('button', { name: 'Next page' }).click();
    await expect(page.getByText(/Showing 11.12 of 12/)).toBeVisible();

    await page.getByRole('button', { name: /View details for user\.roles_synced/ }).first().click();
    await expect(page.getByRole('heading', { name: 'Event details' })).toBeVisible();
    const detailPanel = page.locator('.mc-audit-page__detail');
    await expect(detailPanel.locator('dd').nth(1)).toHaveText('roles permissions');
    await expect(detailPanel).toContainText(String(admin.id));
    await expect(detailPanel).toContainText(String(viewer.id));
    await expect(detailPanel).toContainText('user.roles_synced');
    await expect(detailPanel).not.toContainText(adminEmail!);
    await expect(detailPanel).not.toContainText(viewerEmail!);

    await page.getByRole('button', { name: 'Refresh audit logs' }).click();
    await expect(page.getByText(/Showing 11.12 of 12/)).toBeVisible();

    await uiFilters.getByLabel('Event name').fill('missing.audit.event');
    await uiFilters.getByRole('button', { name: 'Search' }).click();
    await expect(page.getByText('No audit events match these filters.')).toBeVisible();
    const eventCountAfterUiReadOnly = await apiRequest(page, '/api/v1/audit-logs?per_page=100');
    expect(eventCountAfterUiReadOnly.status).toBe(200);
    expect(eventCountAfterUiReadOnly.body.meta.total).toBe(eventCountBeforeReadOnly);

    await logout(page);
    await login(page, 'viewer');
    const deniedList = await apiRequest(page, '/api/v1/audit-logs');
    const deniedDetail = await apiRequest(page, `/api/v1/audit-logs/${firstRecord.id}`);
    expect([deniedList.status, deniedDetail.status]).toEqual([403, 403]);
    await page.goto('/app/audit-logs');
    await expect(page.getByRole('heading', { name: 'Access unavailable' })).toBeVisible();
    await expect(page.getByText('Your account does not have permission to open this page.', { exact: false })).toBeVisible();

    console.log(JSON.stringify({
        liveApi: {
            anonymous: { list: anonymousList.status, detail: anonymousDetail.status },
            listing: { status: allRecords.status, total: allRecords.body.meta.total, generatedEvents: generated.length, sample: { event: firstRecord.event_name, category: firstRecord.category, outcome: firstRecord.outcome, actor: firstRecord.actor, subject: firstRecord.subject, occurred_at: firstRecord.occurred_at } },
            filters: { status: filtered.status, total: filtered.body.meta.total, currentPage: filtered.body.meta.current_page, pageSize: filtered.body.meta.per_page },
            pageTwo: secondPage.body.meta,
            detail: { status: detail.status, sensitiveFieldsChecked: true },
            integrity: { totalBeforeReadOnly: eventCountBeforeReadOnly, afterApiReadOnly: eventCountAfterApiReadOnly.body.meta.total, afterUiReadOnly: eventCountAfterUiReadOnly.body.meta.total, filteredIdsUnchanged: true },
            invalidRange: invalidRange.status,
            export: unsupportedExport.status,
            viewer: { list: deniedList.status, detail: deniedDetail.status },
        },
    }));
});

test('Part 12E viewer audit access is denied by API and page navigation', async ({ page }) => {
    await login(page, 'viewer');

    const deniedList = await apiRequest(page, '/api/v1/audit-logs');
    const deniedDetail = await apiRequest(page, '/api/v1/audit-logs/01JBA7N8XK6Q8Q6W7BY8GFD63M');
    expect([deniedList.status, deniedDetail.status]).toEqual([403, 403]);

    await page.goto('/app/audit-logs');
    await expect(page.getByRole('heading', { name: 'Access unavailable' })).toBeVisible();
    await expect(page.getByText('Your account does not have permission to open this page.', { exact: false })).toBeVisible();
});
