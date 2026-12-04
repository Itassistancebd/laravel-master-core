import { expect, test, captureScreenshot, login, setViewport } from './support';

const syntheticSessions = [
    { id: 'current-session-fixture', ip_address: '192.0.2.40', user_agent: 'QA Desktop Browser', current: true },
    { id: 'other-session-fixture', ip_address: '192.0.2.41', user_agent: 'QA Tablet Browser', current: false },
];

test('Account Security follows the Admin structure and preserves session controls at desktop, tablet, and mobile', async ({ page }, testInfo) => {
    test.setTimeout(180_000);
    const sessions = [...syntheticSessions];
    const sessionRequests: string[] = [];
    page.on('request', (request) => {
        if (request.url().includes('/api/v1/auth/sessions')) sessionRequests.push(`${request.method()} ${new URL(request.url()).pathname}`);
    });

    await login(page, 'admin');
    await page.route('**/api/v1/auth/sessions**', async (route) => {
        const request = route.request();
        if (request.method() === 'DELETE') {
            const id = new URL(request.url()).pathname.split('/').at(-1);
            const index = sessions.findIndex((session) => session.id === id);
            if (index >= 0) sessions.splice(index, 1);
            await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ message: 'Session revoked.' }) });
            return;
        }

        await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: sessions }) });
    });
    await page.route('**/api/v1/notifications/unread-count', (route) => route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({ data: { unread_count: 0 } }),
    }));

    for (const viewport of [
        { name: 'desktop', width: 1440, height: 960 },
        { name: 'tablet', width: 1024, height: 900 },
        { name: 'mobile', width: 390, height: 844 },
    ] as const) {
        await setViewport(page, viewport.width, viewport.height);
        await page.goto('/app/account-security');
        await expect(page.getByRole('heading', { level: 1, name: 'Account Security' })).toBeVisible();
        await expect(page.getByRole('navigation', { name: 'Breadcrumb' }).getByText('Account Security')).toBeVisible();
        await expect(page.getByRole('region', { name: 'Account security summary' }).locator('article')).toHaveCount(4);
        await expect(page.getByRole('heading', { name: 'Signed-in sessions' })).toBeVisible();
        await expect(page.locator('.mc-account-security__session').first().getByText('This device')).toBeVisible();
        await expect(page.getByText('QA Tablet Browser')).toBeVisible();
        await expect(page.getByRole('button', { name: 'Revoke session' })).toHaveCount(1);
        await expect(page.locator('.mc-account-security__session').first().getByRole('button')).toHaveCount(0);
        await expect(page.locator('html')).toHaveJSProperty('scrollWidth', viewport.width);
        await captureScreenshot(page, testInfo, `account-security-${viewport.name}`);
    }

    await page.getByRole('button', { name: 'Refresh sessions' }).focus();
    await page.keyboard.press('Enter');
    await expect.poll(() => sessionRequests.filter((request) => request.startsWith('GET')).length).toBeGreaterThanOrEqual(4);
    await page.getByRole('button', { name: 'Revoke session' }).click();
    await expect(page.getByText('QA Tablet Browser')).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Revoke session' })).toHaveCount(0);
    await expect.poll(() => sessionRequests.filter((request) => request.startsWith('DELETE')).length).toBe(1);
    await expect(page.getByRole('link', { name: 'Review verification' })).toHaveAttribute('href', '/email/verify');
    await expect(page.getByRole('link', { name: /Notification Center/ })).toHaveAttribute('href', '/app/notifications');
});
