import { readFile } from 'node:fs/promises';
import { expect, login, logout, test } from './support';
import type { Page } from '@playwright/test';

type ApiResult = { status: number; body: any };

async function apiRequest(page: Page, path: string, method = 'GET'): Promise<ApiResult> {
    return page.evaluate(async ({ requestPath, requestMethod }) => {
        const csrfCookie = document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=') ?? '';
        const headers: Record<string, string> = { Accept: 'application/json' };
        if (csrfCookie) headers['X-XSRF-TOKEN'] = decodeURIComponent(csrfCookie);
        const response = await fetch(requestPath, { method: requestMethod, credentials: 'same-origin', headers });
        return { status: response.status, body: await response.json().catch(() => null) };
    }, { requestPath: path, requestMethod: method });
}

test('Part 12F authenticated Module Manager inventory is read-only and persistent', async ({ page }) => {
    await page.goto('/login');
    expect((await apiRequest(page, '/api/v1/modules')).status).toBe(401);
    expect((await apiRequest(page, '/api/v1/modules/core-auth')).status).toBe(401);

    await login(page, 'admin');
    const before = await apiRequest(page, '/api/v1/modules?per_page=100&page=1&sort_by=key&sort_direction=asc');
    expect(before.status).toBe(200);
    expect(before.body).toMatchObject({ success: true, meta: { current_page: 1, per_page: 100, total: 10 } });
    expect(before.body.data.map((module: { key: string }) => module.key)).toEqual([
        'core-audit-logs', 'core-auth', 'core-crud-engine', 'core-foundation', 'core-module-manager',
        'core-notifications', 'core-roles-permissions', 'core-settings', 'core-system-health', 'core-user-management',
    ]);
    expect(before.body.data.every((module: { key: string; name: string; composer_package: string; installation: unknown; dependencies: unknown; readiness_status: string }) =>
        Boolean(module.key && module.name && module.composer_package && module.installation && module.dependencies && module.readiness_status),
    )).toBe(true);
    expect(JSON.stringify(before.body)).not.toContain('install_path');
    expect(JSON.stringify(before.body)).not.toContain('provider"');

    const detail = await apiRequest(page, '/api/v1/modules/core-audit-logs');
    expect(detail.status).toBe(200);
    expect(detail.body.data).toMatchObject({ key: 'core-audit-logs', name: 'Audit Logs', composer_package: 'example/laravel-master-core-audit-logs' });
    expect((await apiRequest(page, '/api/v1/modules/not-in-catalog')).status).toBe(404);
    expect((await apiRequest(page, '/api/v1/modules/bad_module')).status).toBe(404);
    expect((await apiRequest(page, '/api/v1/modules?per_page=15')).status).toBe(422);
    expect((await apiRequest(page, '/api/v1/modules?readiness=healthy')).status).toBe(422);
    expect((await apiRequest(page, '/api/v1/modules?sort_by=provider')).status).toBe(422);
    expect((await apiRequest(page, '/api/v1/modules', 'POST')).status).toBe(405);
    expect((await apiRequest(page, '/api/v1/modules/core-auth', 'PUT')).status).toBe(405);
    expect((await apiRequest(page, '/api/v1/modules/core-auth', 'DELETE')).status).toBe(405);

    let moduleRequestMode: 'delay' | 'normal' | 'error' = 'delay';
    await page.route('**/api/v1/modules?*', async (route) => {
        const url = new URL(route.request().url());
        if (url.searchParams.get('per_page') === '10' && moduleRequestMode === 'delay') {
            moduleRequestMode = 'normal';
            await new Promise((resolve) => setTimeout(resolve, 700));
        } else if (url.searchParams.get('per_page') === '10' && moduleRequestMode === 'error') {
            moduleRequestMode = 'normal';
            await route.fulfill({ status: 503, contentType: 'application/json', body: JSON.stringify({ message: 'QA simulated module catalog failure.' }) });
            return;
        }
        await route.continue();
    });

    await page.goto('/app/modules');
    await expect(page.getByRole('status')).toContainText('Loading Core modules');
    await expect(page.getByRole('heading', { level: 1, name: 'Core Modules' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Registered Core Modules' })).toBeVisible();
    await expect(page.getByRole('region', { name: 'Core module metrics' }).locator('article')).toHaveCount(4);
    await expect(page.getByRole('region', { name: 'Data table' }).getByText('Audit Logs')).toBeVisible();

    const search = page.getByRole('textbox', { name: 'Search Core modules' });
    await search.fill('Audit Logs');
    await page.getByRole('button', { name: 'Search', exact: true }).click();
    await expect(page.getByText(/Showing 1.1 of 1/)).toBeVisible();
    const auditRow = page.getByRole('row').filter({ hasText: 'Audit Logs' });
    await auditRow.getByRole('button', { name: 'View' }).click();
    const moduleDetail = page.locator('.mc-modules-page__detail');
    await expect(moduleDetail.getByRole('heading', { name: 'Audit Logs' })).toBeVisible();
    await expect(moduleDetail).toContainText('core-audit-logs');
    await expect(moduleDetail).toContainText('example/laravel-master-core-audit-logs');
    await expect(moduleDetail.getByRole('heading', { name: 'Declared dependencies' })).toBeVisible();
    await page.getByRole('button', { name: 'Close' }).click();

    await search.fill('module-key-with-no-match');
    await page.getByRole('button', { name: 'Search', exact: true }).click();
    await expect(page.getByText('No Core modules match this search.')).toBeVisible();
    await search.fill('');
    await page.locator('#module-readiness').selectOption('runtime_not_verified');
    await page.getByRole('button', { name: 'Search', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Data table' })).toContainText('Runtime not verified');

    const pageSizeResponse = page.waitForResponse((response) => {
        const url = new URL(response.url());
        return url.pathname === '/api/v1/modules' && url.searchParams.get('per_page') === '25';
    });
    await page.getByLabel('Rows per page').selectOption('25');
    const pageSizeResult = await pageSizeResponse;
    expect(pageSizeResult.status()).toBe(200);

    const downloadPromise = page.waitForEvent('download');
    await page.getByRole('button', { name: 'Export current page' }).click();
    const download = await downloadPromise;
    expect(download.suggestedFilename()).toBe('master-core-modules-current-page.csv');
    const downloadPath = await download.path();
    expect(downloadPath).toBeTruthy();
    const csv = await readFile(downloadPath!, 'utf8');
    expect(csv).toContain('"Module","Identifier","Composer package"');
    expect(csv).toContain('"Audit Logs","core-audit-logs"');

    const after = await apiRequest(page, '/api/v1/modules?per_page=100&page=1&sort_by=key&sort_direction=asc');
    expect(after.status).toBe(200);
    expect(after.body.data).toEqual(before.body.data);

    moduleRequestMode = 'error';
    await page.goto('/app/modules');
    await expect(page.getByRole('alert')).toContainText('QA simulated module catalog failure.');

    await logout(page);
    await login(page, 'viewer');
    expect((await apiRequest(page, '/api/v1/modules')).status).toBe(403);
    expect((await apiRequest(page, '/api/v1/modules/core-auth')).status).toBe(403);
    await page.goto('/app/modules');
    await expect(page.getByRole('heading', { name: 'Access unavailable' })).toBeVisible();

    console.log(JSON.stringify({
        moduleManager: {
            list: { status: before.status, total: before.body.meta.total },
            detail: { status: detail.status, key: detail.body.data.key },
            invalidKey: 404,
            invalidFilters: [422, 422, 422],
            unsupportedLifecycleMethods: [405, 405, 405],
            pageSize: { status: pageSizeResult.status(), value: 25 },
            csvExport: { filename: download.suggestedFilename(), includesAuditLogs: csv.includes('"Audit Logs","core-audit-logs"') },
            readOnlySnapshotUnchanged: JSON.stringify(before.body.data) === JSON.stringify(after.body.data),
            viewer: { list: 403, detail: 403, navigation: 'Access unavailable' },
        },
    }));
});
