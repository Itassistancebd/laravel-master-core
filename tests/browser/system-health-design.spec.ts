import { captureScreenshot, expect, login, setViewport, test } from './support';

const checkedAt = '2026-11-22T04:00:00+00:00';
const healthyFixture = {
    success: true,
    data: {
        checked_at: checkedAt,
        overall_status: 'healthy',
        scope: 'Only the listed request and primary database checks are reported.',
        checks: [
            { key: 'application_request', name: 'Application request', status: 'healthy', outcome: 'successful', message: 'The authenticated diagnostic request was handled.' },
            { key: 'primary_database', name: 'Primary database', status: 'healthy', outcome: 'successful', message: 'The configured primary database answered the connectivity probe.' },
        ],
    },
};

test('System Health mirrors the Roles hierarchy and preserves actual result states @responsive', async ({ page }, testInfo) => {
    test.setTimeout(120_000);
    await login(page, 'admin');

    let fixture: typeof healthyFixture | Record<string, never> = healthyFixture;
    let responseStatus = 200;
    let holdNextResponse = true;
    let releaseHeldResponse: (() => void) | undefined;
    await page.route('**/api/v1/system-health', async (route) => {
        if (holdNextResponse) {
            holdNextResponse = false;
            await new Promise<void>((resolve) => { releaseHeldResponse = resolve; });
        }
        await route.fulfill({ status: responseStatus, contentType: 'application/json', body: JSON.stringify(fixture) });
    });

    for (const viewport of [
        { name: 'desktop', width: 1440, height: 1000 },
        { name: 'tablet', width: 1024, height: 900 },
        { name: 'mobile', width: 390, height: 844 },
    ]) {
        await setViewport(page, viewport.width, viewport.height);
        await page.goto('/app/system-health');
        await expect(page.getByRole('heading', { level: 1, name: 'System Health & Readiness' })).toBeVisible();
        const metrics = page.getByRole('region', { name: 'System health metrics' });
        await expect(metrics.locator('article')).toHaveCount(4);

        if (viewport.width === 1440) {
            await expect(page.getByRole('status').filter({ hasText: 'Running approved checks' })).toBeVisible();
            await expect(metrics.getByText('Unknown', { exact: true })).toBeVisible();
            releaseHeldResponse?.();
        }

        await expect(page.getByText('Overall: Healthy (healthy)')).toBeVisible();
        await expect(page.getByRole('heading', { level: 2, name: 'Health Check Results' })).toBeVisible();
        await expect(page.getByRole('heading', { level: 4, name: 'Primary database' })).toBeVisible();
        await expect(page.getByText('Checked at')).toBeVisible();
        const dimensions = await page.evaluate(() => ({ viewport: window.innerWidth, document: document.documentElement.scrollWidth }));
        expect(dimensions.document, `document overflow at ${viewport.width}px`).toBeLessThanOrEqual(dimensions.viewport);
        await captureScreenshot(page, testInfo, `system-health-${viewport.width}`);
    }

    fixture = {
        success: true,
        data: {
            checked_at: checkedAt,
            overall_status: 'not_configured',
            scope: 'Only the listed request and primary database checks are reported.',
            checks: [
                healthyFixture.data.checks[0],
                { key: 'primary_database', name: 'Primary database', status: 'not_configured', outcome: 'not_configured', message: 'A default database connection is not configured.' },
            ],
        },
    } as typeof healthyFixture;
    await page.getByRole('button', { name: 'Refresh checks' }).click();
    await expect(page.getByText('Overall: Warning (not_configured)')).toBeVisible();
    await expect(page.getByText('Warning · not configured')).toBeVisible();
    await expect(page.getByText('A default database connection is not configured.')).toBeVisible();

    fixture = {
        success: true,
        data: {
            checked_at: checkedAt,
            overall_status: 'unavailable',
            scope: 'Only the listed request and primary database checks are reported.',
            checks: [
                healthyFixture.data.checks[0],
                { key: 'primary_database', name: 'Primary database', status: 'unavailable', outcome: 'failed', message: 'The configured primary database did not answer the connectivity probe.' },
            ],
        },
    } as typeof healthyFixture;
    await page.getByRole('button', { name: 'Refresh checks' }).click();
    await expect(page.getByText('Overall: Failed (unavailable)')).toBeVisible();
    await expect(page.getByText('Failed · failed')).toBeVisible();
    await expect(page.getByText('The configured primary database did not answer the connectivity probe.')).toBeVisible();

    responseStatus = 503;
    await page.reload();
    await expect(page.getByRole('alert')).toContainText('could not be loaded');
    await expect(page.getByText('Overall System StatusUnknown')).toBeVisible();
});
