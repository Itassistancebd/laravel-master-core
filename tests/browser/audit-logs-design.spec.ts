import { captureScreenshot, expect, login, setViewport, test } from './support';

const records = [
    {
        id: '01J00000000000000000000000', event_name: 'auth.login.succeeded', category: 'authentication', outcome: 'succeeded', source: 'http',
        actor: { type: 'App\\Models\\User', id: '1' }, subject: { type: 'App\\Models\\User', id: '1' }, correlation_id: 'qa-correlation-001',
        request_method: 'POST', route_name: 'login', ip_address: '192.0.2.10', user_agent: 'Playwright QA Browser', before_values: null, after_values: null,
        metadata: { guard: 'web' }, occurred_at: '2026-11-22T03:55:00+00:00', created_at: '2026-11-22T03:55:00+00:00',
    },
    {
        id: '01J00000000000000000000001', event_name: 'auth.login.denied', category: 'authentication', outcome: 'denied', source: 'http',
        actor: null, subject: null, correlation_id: 'qa-correlation-002', request_method: 'POST', route_name: 'login', ip_address: null, user_agent: null,
        before_values: null, after_values: null, metadata: null, occurred_at: '2026-11-22T03:40:00+00:00', created_at: '2026-11-22T03:40:00+00:00',
    },
];

test('Audit Logs follows the Roles hierarchy and retains authorized read workflows @responsive', async ({ page }, testInfo) => {
    test.setTimeout(120_000);
    await login(page, 'admin');

    const requests: URL[] = [];
    await page.route('**/api/v1/audit-logs**', async (route) => {
        const url = new URL(route.request().url());
        if (route.request().method() === 'GET') requests.push(url);
        const id = url.pathname.split('/').filter(Boolean).at(-1);
        if (id && id !== 'audit-logs') {
            const record = records.find((item) => item.id === id);
            await route.fulfill({ status: record ? 200 : 404, contentType: 'application/json', body: JSON.stringify(record ? { success: true, data: record } : { message: 'Not found.' }) });
            return;
        }
        await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ success: true, data: records, meta: { current_page: 1, last_page: 1, per_page: 25, total: 2, from: 1, to: 2 } }) });
    });

    for (const viewport of [
        { width: 1440, height: 1000 },
        { width: 1024, height: 900 },
        { width: 390, height: 844 },
    ]) {
        await setViewport(page, viewport.width, viewport.height);
        await page.goto('/app/audit-logs');
        await expect(page.getByRole('heading', { level: 1, name: 'Audit Logs' })).toBeVisible();
        await expect(page.getByRole('heading', { level: 2, name: 'Audit Event History' })).toBeVisible();
        await expect(page.getByRole('region', { name: 'Audit event summary' }).locator('article')).toHaveCount(4);
        await expect(page.getByRole('region', { name: 'Data table' })).toBeVisible();
        await expect(page.getByRole('button', { name: 'Refresh audit logs' })).toBeVisible();
        await expect(page.getByRole('button', { name: /Export/i })).toHaveCount(0);
        await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
        await captureScreenshot(page, testInfo, `audit-logs-${viewport.width}`);
    }

    const filterForm = page.getByRole('form', { name: 'Filter audit events' });
    await filterForm.getByLabel('Search events or IDs').fill('auth.login');
    await filterForm.getByLabel('Outcome').selectOption('denied');
    await filterForm.getByRole('button', { name: 'Search' }).click();
    await expect.poll(() => requests.at(-1)?.searchParams.get('search')).toBe('auth.login');
    await expect.poll(() => requests.at(-1)?.searchParams.get('outcome')).toBe('denied');

    await page.getByRole('button', { name: /When/ }).click();
    await expect.poll(() => requests.at(-1)?.searchParams.get('direction')).toBe('asc');
    await page.getByRole('button', { name: 'Refresh audit logs' }).click();
    await expect.poll(() => requests.length).toBeGreaterThan(3);

    await page.getByRole('button', { name: 'View details for auth.login.succeeded' }).click();
    await expect(page.getByRole('heading', { name: 'Event details' })).toBeVisible();
    await expect(page.locator('.mc-audit-page__detail').getByText('192.0.2.10')).toBeVisible();
    await page.getByRole('button', { name: 'Close details' }).click();
    await expect(page.getByRole('heading', { name: 'Event details' })).toHaveCount(0);
});
