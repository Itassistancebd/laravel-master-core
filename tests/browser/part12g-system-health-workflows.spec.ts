import { captureScreenshot, expect, login, logout, setViewport, test } from './support';

type ApiResult = { status: number; body: any };

async function getHealth(page: import('@playwright/test').Page): Promise<ApiResult> {
    return page.evaluate(async () => {
        const response = await fetch('/api/v1/system-health', {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
        });
        return { status: response.status, body: await response.json().catch(() => null) };
    });
}

async function getAuditEventCount(page: import('@playwright/test').Page): Promise<number> {
    const result = await page.evaluate(async () => {
        const response = await fetch('/api/v1/audit-logs?per_page=10&page=1', {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
        });
        return { status: response.status, body: await response.json().catch(() => null) };
    });
    expect(result.status).toBe(200);
    return result.body.meta.total;
}

test('Part 12G verifies isolated authenticated System Health and responsive states', async ({ page }, testInfo) => {
    test.setTimeout(120_000);

    await page.goto('/login');
    const anonymous = await getHealth(page);
    expect(anonymous.status).toBe(401);

    await login(page, 'admin');
    const eventCountBefore = await getAuditEventCount(page);
    const initial = await getHealth(page);
    expect(initial.status).toBe(200);
    expect(initial.body).toMatchObject({
        success: true,
        data: {
            overall_status: 'healthy',
            checks: [
                { key: 'application_request', status: 'healthy', outcome: 'successful' },
                { key: 'primary_database', status: 'healthy', outcome: 'successful' },
            ],
        },
    });
    const serialized = JSON.stringify(initial.body);
    for (const sensitiveMarker of ['database.connections', 'password=', 'secret-host', 'install_path']) {
        expect(serialized).not.toContain(sensitiveMarker);
    }

    const viewportWidths = [1440, 1024, 768, 390];
    for (const viewport of viewportWidths) {
        await setViewport(page, viewport, viewport < 500 ? 844 : 900);
        const healthResponse = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/v1/system-health');
        await page.goto('/app/system-health');
        expect((await healthResponse).status()).toBe(200);
        await expect(page.getByRole('heading', { level: 1, name: 'System Health & Readiness' })).toBeVisible();
        await expect(page.getByText('Overall: Healthy (healthy)')).toBeVisible();
        await expect(page.getByRole('heading', { level: 4, name: 'Primary database' })).toBeVisible();
        const dimensions = await page.evaluate(() => ({ viewport: window.innerWidth, document: document.documentElement.scrollWidth }));
        expect(dimensions.document, `document overflow at ${viewport}px`).toBeLessThanOrEqual(dimensions.viewport);
        await captureScreenshot(page, testInfo, `part12g-system-health-${viewport}`);
    }

    const refresh = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/v1/system-health');
    await page.getByRole('button', { name: 'Refresh checks' }).click();
    expect((await refresh).status()).toBe(200);
    const repeated = await getHealth(page);
    expect(repeated.body.data.checks).toEqual(initial.body.data.checks);
    const eventCountAfter = await getAuditEventCount(page);
    expect(eventCountAfter).toBe(eventCountBefore);

    await logout(page);
    await login(page, 'viewer');
    const viewerResponse = await getHealth(page);
    expect(viewerResponse.status).toBe(403);
    await page.goto('/app/system-health');
    await expect(page).toHaveURL(/\/app\/access-denied$/);

    const verification = {
        anonymousStatus: anonymous.status,
        adminStatus: initial.status,
        overallStatus: initial.body.data.overall_status,
        checks: initial.body.data.checks.map((check: { key: string; status: string; outcome: string }) => ({ key: check.key, status: check.status, outcome: check.outcome })),
        viewportWidths,
        auditEventCountBeforeHealthReads: eventCountBefore,
        auditEventCountAfterHealthReads: eventCountAfter,
        refreshStatus: repeated.status,
        viewerStatus: viewerResponse.status,
        viewerRoute: '/app/access-denied',
    };
    console.log(`SYSTEM_HEALTH_QA ${JSON.stringify(verification)}`);
    await testInfo.attach('system-health-verification.json', {
        body: Buffer.from(JSON.stringify(verification, null, 2)),
        contentType: 'application/json',
    });
});
