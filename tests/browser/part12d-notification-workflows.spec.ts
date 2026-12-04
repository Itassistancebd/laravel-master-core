import { expect, login, logout, test } from './support';

type ApiResult = { status: number; body: any };

async function apiRequest(page: import('@playwright/test').Page, path: string, method = 'GET', body?: unknown): Promise<ApiResult> {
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

test('Part 12D live authenticated notification workflows use isolated QA accounts', async ({ page }) => {
    await page.goto('/login');

    const anonymousList = await apiRequest(page, '/api/v1/notifications');
    const anonymousUnread = await apiRequest(page, '/api/v1/notifications/unread-count');
    const anonymousRead = await apiRequest(page, '/api/v1/notifications/01JBA7N8XK6Q8Q6W7BY8GFD63M/read', 'PATCH');
    const anonymousReadAll = await apiRequest(page, '/api/v1/notifications/read-all', 'POST');
    expect([anonymousList.status, anonymousUnread.status, anonymousRead.status, anonymousReadAll.status]).toEqual([401, 401, 401, 401]);

    await login(page, 'admin');
    const viewerEmail = process.env.PLAYWRIGHT_VIEWER_EMAIL;
    expect(viewerEmail).toBeTruthy();
    const viewerLookup = await apiRequest(page, `/api/v1/users?search=${encodeURIComponent(viewerEmail!)}&per_page=10`);
    expect(viewerLookup.status).toBe(200);
    const viewer = viewerLookup.body.data.find((user: { email: string }) => user.email === viewerEmail);
    expect(viewer).toBeTruthy();

    // Empty role synchronization preserves the disposable viewer's existing empty role set,
    // while exercising the application's registered event that creates inbox notices.
    for (let index = 0; index < 12; index += 1) {
        const generated = await apiRequest(page, `/api/v1/roles-permissions/users/${viewer.id}/roles`, 'PUT', { role_ids: [] });
        expect(generated.status).toBe(200);
        expect(generated.body.data.role_ids).toEqual([]);
    }

    await logout(page);
    await login(page, 'viewer');

    const viewerList = await apiRequest(page, '/api/v1/notifications?status=all&per_page=25&page=1');
    expect(viewerList.status).toBe(200);
    expect(viewerList.body.meta).toMatchObject({ current_page: 1, per_page: 25, total: 12, last_page: 1 });
    expect(viewerList.body.data).toHaveLength(12);
    expect(viewerList.body.data[0]).toMatchObject({
        event_key: 'account.roles.changed',
        title: 'Account access updated',
        message: 'Your account access was updated.',
        read_at: null,
    });
    const viewerUnread = await apiRequest(page, '/api/v1/notifications/unread-count');
    expect(viewerUnread.status).toBe(200);
    expect(viewerUnread.body.data.unread_count).toBe(12);

    // The endpoint must not reveal whether an arbitrary notification identifier belongs to another user.
    const foreignMutation = await apiRequest(page, '/api/v1/notifications/01JBA7N8XK6Q8Q6W7BY8GFD63M/read', 'PATCH');
    expect(foreignMutation.status).toBe(404);
    const invalidPageSize = await apiRequest(page, '/api/v1/notifications?per_page=200');
    expect(invalidPageSize.status).toBe(422);
    expect(invalidPageSize.body.errors.per_page).toBeTruthy();
    const invalidReadAllBody = await apiRequest(page, '/api/v1/notifications/read-all', 'POST', { recipient_id: 123 });
    expect(invalidReadAllBody.status).toBe(422);
    expect(invalidReadAllBody.body.errors.request).toBeTruthy();

    const responses: Array<{ path: string; status: number; body: any }> = [];
    page.on('response', (response) => {
        const url = new URL(response.url());
        if (url.pathname.startsWith('/api/v1/notifications')) {
            void response.json().then((body) => responses.push({ path: url.pathname + url.search, status: response.status(), body })).catch(() => undefined);
        }
    });

    await page.goto('/app/notifications');
    await expect(page.getByRole('heading', { level: 1, name: 'Notification Center' })).toBeVisible();
    await expect(page.getByText('Account access updated').first()).toBeVisible();
    await expect(page.getByText('account.roles.changed').first()).toBeVisible();
    await expect(page.locator('.mc-notifications-page__status--unread')).toHaveCount(12);
    await expect(page.locator('.mc-notifications-page__metric').filter({ hasText: 'Unread' }).locator('strong')).toHaveText('12');

    await page.getByLabel('Rows per page').selectOption('10');
    await expect(page.getByText(/Showing 1.10 of 12/)).toBeVisible();
    await page.getByRole('button', { name: 'Next page' }).click();
    await expect(page.getByText(/Showing 11.12 of 12/)).toBeVisible();
    await page.getByRole('button', { name: 'Previous page' }).click();
    await expect(page.getByText(/Showing 1.10 of 12/)).toBeVisible();

    const singleReadResponse = page.waitForResponse((response) => {
        const url = new URL(response.url());
        return response.request().method() === 'PATCH' && /\/api\/v1\/notifications\/.+\/read$/.test(url.pathname);
    });
    await page.getByRole('button', { name: 'Mark notification read' }).first().click();
    const singleRead = await singleReadResponse;
    expect(singleRead.status()).toBe(200);
    const singleReadBody = await singleRead.json();
    expect(singleReadBody.data.read_at).toBeTruthy();
    await expect(page.locator('.mc-notifications-page__metric').filter({ hasText: 'Unread' }).locator('strong')).toHaveText('11');
    await page.reload();
    await expect(page.getByText('Account access updated').first()).toBeVisible();
    await expect(page.locator('.mc-notifications-page__status--read')).toHaveCount(1);
    await expect(page.locator('.mc-notifications-page__status--unread')).toHaveCount(11);

    const allReadResponse = page.waitForResponse((response) =>
        response.request().method() === 'POST' && new URL(response.url()).pathname === '/api/v1/notifications/read-all',
    );
    await page.getByRole('button', { name: 'Mark all as read' }).click();
    const allRead = await allReadResponse;
    expect(allRead.status()).toBe(200);
    const allReadBody = await allRead.json();
    expect(allReadBody).toMatchObject({ success: true, data: { updated: 11, remaining: 0 } });
    await expect(page.locator('.mc-notifications-page__metric').filter({ hasText: 'Unread' }).locator('strong')).toHaveText('0');
    await page.reload();
    // Reload restores the component's default page size (25), so all 12 read rows are visible.
    await expect(page.locator('.mc-notifications-page__status--read')).toHaveCount(12);
    const persistedReadRows = await page.locator('.mc-notifications-page__status--read').count();
    await expect(page.locator('.mc-notifications-page__metric').filter({ hasText: 'Unread' }).locator('strong')).toHaveText('0');

    await page.locator('.mc-notifications-page__filters').getByLabel('Status').selectOption('unread');
    await expect(page.getByRole('heading', { name: 'No notifications' })).toBeVisible();
    const finalList = await apiRequest(page, '/api/v1/notifications?status=all&per_page=10&page=2');
    expect(finalList.status).toBe(200);
    expect(finalList.body.meta).toMatchObject({ current_page: 2, per_page: 10, total: 12, last_page: 2 });
    const finalUnread = await apiRequest(page, '/api/v1/notifications/unread-count');
    expect(finalUnread.body.data.unread_count).toBe(0);

    expect(responses.some((item) => item.path === '/api/v1/notifications/read-all' && item.status === 200)).toBe(true);
    expect(responses.some((item) => item.path.includes('per_page=10') && item.status === 200)).toBe(true);
    console.log(JSON.stringify({
        liveApi: {
            anonymous: { list: anonymousList.status, unreadCount: anonymousUnread.status, markOne: anonymousRead.status, markAll: anonymousReadAll.status },
            viewerList: { status: viewerList.status, total: viewerList.body.meta.total, unread: viewerUnread.body.data.unread_count },
            foreignMutation: foreignMutation.status,
            invalidPerPage: invalidPageSize.status,
            invalidActionBody: invalidReadAllBody.status,
            markOne: { endpoint: new URL(singleRead.url()).pathname, status: singleRead.status(), readAtPersisted: Boolean(singleReadBody.data.read_at) },
            markAll: { endpoint: new URL(allRead.url()).pathname, status: allRead.status(), ...allReadBody.data },
            persistedAfterReload: { readRows: persistedReadRows, unreadCount: finalUnread.body.data.unread_count },
            pageTwo: finalList.body.meta,
        },
    }));
});
