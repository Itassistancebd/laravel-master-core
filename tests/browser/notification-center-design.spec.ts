import { captureScreenshot, expect, login, setViewport, test } from './support';

const notifications = Array.from({ length: 12 }, (_, index) => ({
    id: `01JBA7N8XK6Q8Q6W7BY8GFD6${String(index).padStart(2, '0')}`,
    event_key: 'account.roles.changed',
    title: index === 0 ? 'Account access updated' : `Account notice ${index + 1}`,
    message: index === 0 ? 'Your account access was updated.' : `Notification message ${index + 1}.`,
    read_at: index < 4 ? null : `2026-11-${String(14 - Math.floor(index / 2)).padStart(2, '0')}T10:00:00Z`,
    created_at: `2026-11-${String(15 - Math.floor(index / 2)).padStart(2, '0')}T10:00:00Z`,
}));

test('Notification Center follows the Roles hierarchy and supports inbox controls', async ({ page }, testInfo) => {
    const requests: URL[] = [];
    await page.route('**/api/v1/notifications**', async (route) => {
        const request = route.request();
        const url = new URL(request.url());
        const path = url.pathname;
        requests.push(url);

        if (path.endsWith('/unread-count')) {
            await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ success: true, data: { unread_count: notifications.filter((item) => item.read_at === null).length } }) });
            return;
        }
        if (path.endsWith('/read-all') && request.method() === 'POST') {
            const updated = notifications.filter((item) => item.read_at === null).length;
            notifications.forEach((item) => { item.read_at ??= '2026-11-22T04:10:00Z'; });
            await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ success: true, data: { updated, remaining: 0 } }) });
            return;
        }
        if (request.method() === 'PATCH') {
            const match = path.match(/\/([^/]+)\/(read|unread)$/);
            const item = match ? notifications.find((notice) => notice.id === match[1]) : undefined;
            if (!item || !match) {
                await route.fulfill({ status: 404, contentType: 'application/json', body: JSON.stringify({ message: 'Not found.' }) });
                return;
            }
            item.read_at = match[2] === 'read' ? '2026-11-22T04:11:00Z' : null;
            await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ success: true, data: item }) });
            return;
        }

        const status = url.searchParams.get('status') ?? 'all';
        const perPage = Number(url.searchParams.get('per_page') ?? 25);
        const requestedPage = Number(url.searchParams.get('page') ?? 1);
        const filtered = notifications.filter((item) => status === 'all' || (status === 'unread' ? item.read_at === null : item.read_at !== null));
        const lastPage = Math.max(1, Math.ceil(filtered.length / perPage));
        const currentPage = Math.min(requestedPage, lastPage);
        const start = (currentPage - 1) * perPage;
        const data = filtered.slice(start, start + perPage);
        await route.fulfill({
            status: 200,
            contentType: 'application/json',
            body: JSON.stringify({ success: true, data, meta: { current_page: currentPage, per_page: perPage, total: filtered.length, last_page: lastPage } }),
        });
    });

    await login(page);
    for (const viewport of [
        { name: 'desktop', width: 1440, height: 900 },
        { name: 'tablet', width: 768, height: 1024 },
        { name: 'mobile', width: 390, height: 844 },
    ]) {
        await setViewport(page, viewport.width, viewport.height);
        await page.goto('/app/notifications');
        await expect(page.getByRole('heading', { level: 1, name: 'Notification Center' })).toBeVisible();
        await expect(page.getByRole('heading', { level: 2, name: 'Your Notifications' })).toBeVisible();
        await expect(page.locator('.mc-notifications-page__metric')).toHaveCount(4);
        await expect(page.getByRole('button', { name: 'Mark all as read' })).toBeVisible();
        await expect(page.locator('.mc-notifications-page__table')).toBeVisible();
        await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
        await captureScreenshot(page, testInfo, `notification-center-${viewport.width}`);
    }

    const filters = page.locator('.mc-notifications-page__filters');
    await filters.getByLabel('Status').selectOption('unread');
    await expect(page.getByText('Showing 1–4 of 4', { exact: true })).toBeVisible();
    await expect.poll(() => requests.some((url) => url.searchParams.get('status') === 'unread')).toBe(true);
    await page.getByRole('button', { name: 'Mark notification read' }).first().click();
    await expect(page.getByRole('status')).toContainText('Notification marked read.');
    await page.getByRole('button', { name: 'Mark notification unread' }).first().click();
    await expect(page.getByRole('status')).toContainText('Notification marked unread.');

    await filters.getByLabel('Status').selectOption('all');
    await page.getByRole('button', { name: 'Mark all as read' }).click();
    await expect(page.getByRole('status')).toContainText('All notifications marked read.');
    await expect(page.locator('.mc-notifications-page__metric').filter({ hasText: 'Unread' }).locator('strong')).toHaveText('0');

    await filters.getByLabel('Status').selectOption('read');
    await expect(page.getByText('Showing 1–12 of 12', { exact: true })).toBeVisible();
    await page.getByLabel('Rows per page').selectOption('10');
    await expect(page.getByText('Showing 1–10 of 12', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Next page' }).click();
    await expect(page.getByText('Showing 11–12 of 12', { exact: true })).toBeVisible();
    await expect.poll(() => requests.some((url) => url.searchParams.get('page') === '2')).toBe(true);
});
