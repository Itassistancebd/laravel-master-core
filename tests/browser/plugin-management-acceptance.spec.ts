import { expect, login, logout, testWithoutDatabaseReset as test, captureScreenshot } from './support';
import type { Page } from '@playwright/test';

async function apiRequest(page: Page, path: string, method = 'GET', body?: unknown) {
    return page.evaluate(async ({ path, method, body }) => {
        if (method !== 'GET') await fetch('/sanctum/csrf-cookie', { credentials: 'include' });
        const token = decodeURIComponent(document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=') ?? '');
        const response = await fetch(path, {
            method,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                ...(body === undefined ? {} : { 'Content-Type': 'application/json' }),
                ...(method === 'GET' ? {} : { 'X-XSRF-TOKEN': token }),
            },
            ...(body === undefined ? {} : { body: JSON.stringify(body) }),
        });
        return { status: response.status, body: await response.json().catch(() => null) };
    }, { path, method, body });
}

test('Plugin catalog keeps the latest search result when an earlier response completes last @plugin-catalog-sequencing', async ({ page }) => {
    test.setTimeout(120_000);
    let signalStaleRequest!: () => void;
    let catalogPath = '';
    const staleRequestSeen = new Promise<void>((resolve) => { signalStaleRequest = resolve; });
    let staleResponseFinished = false;
    await page.route('**/api/v1/plugins?*', (route) => {
        const url = new URL(route.request().url());
        if (url.searchParams.get('search') === 'Browser QA Plugin Fixture') {
            catalogPath = url.pathname;
            signalStaleRequest();
            return new Promise<void>((resolve) => setTimeout(resolve, 12_000)).then(() => route.continue());
        }
        return route.continue();
    });

    await login(page, 'admin');
    await page.goto('/app/plugins');
    await expect(page.getByRole('heading', { level: 1, name: 'Plugin management' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Plugin catalog' })).toBeVisible();
    const staleResponse = page.waitForResponse((response) => {
        const url = new URL(response.url());
        return url.pathname === catalogPath && url.searchParams.get('search') === 'Browser QA Plugin Fixture';
    }, { timeout: 90_000 }).then((response) => {
        staleResponseFinished = true;
        return response;
    });
    const search = page.getByRole('searchbox', { name: 'Search plugins' });
    await search.fill('Browser QA Plugin Fixture');
    await staleRequestSeen;

    const latestRequest = page.waitForRequest((request) => {
        const url = new URL(request.url());
        return url.pathname === catalogPath && url.searchParams.get('search') === 'no-such-browser-fixture';
    });
    const latestResponse = page.waitForResponse((response) => {
        const url = new URL(response.url());
        return url.pathname === catalogPath && url.searchParams.get('search') === 'no-such-browser-fixture';
    }, { timeout: 90_000 });
    await search.fill('no-such-browser-fixture');
    const [latestRequestResult, latestResponseResult] = await Promise.all([latestRequest, latestResponse]);
    expect(latestResponseResult.request().url()).toBe(latestRequestResult.url());
    expect(latestResponseResult.status()).toBe(200);
    expect(staleResponseFinished).toBe(false);
    await expect(page.getByText('No packages match your search.')).toBeVisible();
    await expect(page.getByRole('link', { name: /Browser QA Plugin Fixture/ })).toHaveCount(0);

    expect((await staleResponse).status()).toBe(200);
    await expect(page.getByText('No packages match your search.')).toBeVisible();
    await expect(page.getByRole('link', { name: /Browser QA Plugin Fixture/ })).toHaveCount(0);
    await expect(page.getByText('0 packages found')).toBeVisible();
});

test('Plugin Management detail interactions remain usable without viewport overflow @plugin-management-responsive', async ({ page }, testInfo) => {
    test.setTimeout(120_000);
    await page.goto('/login', { waitUntil: 'domcontentloaded' });
    await login(page, 'admin', false);
    const permissions = await apiRequest(page, '/api/v1/roles-permissions/permissions/me');
    expect(permissions.status).toBe(200);
    expect(permissions.body.data.permissions).toContain('view-plugin-management');
    await expect(page.getByRole('link', { name: 'Plugin Management' })).toBeVisible({ timeout: 30_000 });
    const catalogResponse = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/v1/plugins' && response.status() === 200, { timeout: 45_000 });
    const inventoryResponse = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/v1/plugins/installed' && response.status() === 200, { timeout: 45_000 });
    await page.getByRole('link', { name: 'Plugin Management' }).click();
    await Promise.all([catalogResponse, inventoryResponse]);
    await expect(page.getByRole('heading', { level: 1, name: 'Plugin management' })).toBeVisible({ timeout: 45_000 });
    const detailResponse = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/v1/plugins/qa.example.browserfixture' && response.status() === 200);
    await page.getByRole('link', { name: /Browser QA Plugin Fixture/ }).click();
    await detailResponse;
    await expect(page.getByRole('heading', { level: 1, name: 'Browser QA Plugin Fixture' })).toBeVisible({ timeout: 45_000 });

    for (const viewport of [
        { name: 'desktop', width: 1440, height: 900 },
        { name: 'tablet', width: 768, height: 1024 },
        { name: 'mobile', width: 390, height: 844 },
    ]) {
        await page.setViewportSize({ width: viewport.width, height: viewport.height });

        const pageBounds = await page.locator('.mc-plugin-page').evaluate((element) => ({
            clientWidth: element.clientWidth,
            scrollWidth: element.scrollWidth,
        }));
        expect(pageBounds.scrollWidth, `${viewport.name} Plugin Management page should not cause horizontal overflow`).toBeLessThanOrEqual(pageBounds.clientWidth + 1);

        const sections = page.getByRole('navigation', { name: 'Plugin detail sections' });
        await expect(sections).toBeVisible();
        await sections.getByRole('button', { name: 'Configuration' }).click();
        await expect(page.getByRole('heading', { name: 'Configuration schema' })).toBeVisible();
        await expect(page.locator('.mc-plugin-config input[type="text"]').first()).toBeVisible();
        await sections.getByRole('button', { name: 'Diagnostics' }).click();
        await expect(page.getByRole('heading', { name: 'Package diagnostics' })).toBeVisible();
        await expect(page.getByText('The package has no verifiable signature.')).toBeVisible();
        await sections.getByRole('button', { name: 'History' }).click();
        await expect(page.getByRole('heading', { name: 'Plugin audit events' })).toBeVisible();
        await expect(page.getByRole('list', { name: 'Recorded Plugin audit events' })).toBeVisible();
        await captureScreenshot(page, testInfo, `plugin-management-${viewport.name}`);
    }
});

test('Plugin configuration and audit data remain scoped to the requested plugin @plugin-management-isolation', async ({ page }) => {
    await page.goto('/login', { waitUntil: 'domcontentloaded' });
    await login(page, 'admin', false);

    const primaryConfiguration = await apiRequest(page, '/api/v1/plugins/qa.example.browserfixture/configuration');
    expect(primaryConfiguration.status).toBe(200);
    expect(primaryConfiguration.body.data.plugin_id).toBe('qa.example.browserfixture');
    expect(primaryConfiguration.body.data.values).toMatchObject({ enabled: true, label: 'QA default' });
    expect(primaryConfiguration.body.data.sensitive_fields.token).toEqual({ redacted: true, configured: false });

    const separatePluginConfiguration = await apiRequest(page, '/api/v1/plugins/qa.example.emptyfixture/configuration');
    expect(separatePluginConfiguration.status).toBe(200);
    expect(separatePluginConfiguration.body.data).toMatchObject({
        plugin_id: 'qa.example.emptyfixture',
        available: false,
        values: {},
    });
    expect(JSON.stringify(separatePluginConfiguration.body)).not.toContain('QA default');
    expect(JSON.stringify(separatePluginConfiguration.body)).not.toContain('qa.example.browserfixture');

    const primaryTimeline = await apiRequest(page, '/api/v1/plugins/qa.example.browserfixture/audit-events');
    expect(primaryTimeline.status).toBe(200);
    expect(primaryTimeline.body.data.plugin_id).toBe('qa.example.browserfixture');
    expect(primaryTimeline.body.data.events.length).toBeGreaterThan(0);
    expect(primaryTimeline.body.data.events.every((event: { event_name: string }) => event.event_name.startsWith('plugin.'))).toBe(true);
    expect(JSON.stringify(primaryTimeline.body)).not.toContain('QA default');

    const substitutedIdentifier = await apiRequest(page, '/api/v1/plugins/qa.example.browserfixture-shadow/configuration');
    expect(substitutedIdentifier.status).toBe(404);
    expect(JSON.stringify(substitutedIdentifier.body)).not.toContain('QA default');
});

test('Plugin Management browser acceptance: authenticated catalog, search, status filter, details, diagnostics and recorded timeline @plugin-management @plugin-catalog', async ({ page }, testInfo) => {
    test.setTimeout(180_000);
    const timelineRequests: string[] = [];
    page.on('request', (request) => {
        const url = new URL(request.url());
        if (url.pathname.includes('/audit-events')) timelineRequests.push(url.pathname + url.search);
    });

    await page.goto('/login', { waitUntil: 'domcontentloaded' });
    expect((await apiRequest(page, '/api/v1/plugins')).status).toBe(401);
    await login(page, 'admin', false);
    const permissions = await apiRequest(page, '/api/v1/roles-permissions/permissions/me');
    await testInfo.attach('effective-permissions.json', { body: JSON.stringify(permissions.body.data.permissions, null, 2), contentType: 'application/json' });
    expect(permissions.body.data.permissions).toContain('view-plugin-management');

    const catalogResponse = page.waitForResponse((response) => {
        const url = new URL(response.url());
        return url.pathname === '/api/v1/plugins' && response.status() === 200;
    }, { timeout: 45_000 });
    const installedResponse = page.waitForResponse((response) => {
        const url = new URL(response.url());
        return url.pathname === '/api/v1/plugins/installed' && response.status() === 200;
    }, { timeout: 45_000 });
    await page.getByRole('link', { name: 'Plugin Management' }).click();
    await expect(page.getByRole('heading', { level: 1, name: 'Plugin management' })).toBeVisible({ timeout: 20_000 });
    const catalog = await (await catalogResponse).json();
    expect(catalog.data.plugins.map((plugin: { id: string }) => plugin.id)).toEqual([
        'qa.example.browserfixture',
        'qa.example.emptyfixture',
    ]);
    const browserFixture = catalog.data.plugins.find((plugin: { id: string }) => plugin.id === 'qa.example.browserfixture');
    expect(browserFixture).toMatchObject({
        signature: 'missing',
        publisher_trust: 'unknown',
        compatibility_status: 'compatible',
        dependency_status: 'satisfied',
        installation_status: 'not_installed',
        activation_status: 'disabled',
    });
    expect((await installedResponse).status()).toBe(200);
    await expect(page.getByRole('heading', { name: 'Plugin catalog' })).toBeVisible();
    await expect(page.getByRole('link', { name: /Browser QA Plugin Fixture/ })).toBeVisible();
    const fixtureRow = page.getByRole('row').filter({ hasText: 'Browser QA Plugin Fixture' });
    await expect(fixtureRow).toContainText('missing');
    await expect(fixtureRow).toContainText('unknown');
    await expect(fixtureRow).toContainText('compatible');
    await expect(fixtureRow).toContainText('satisfied');
    await expect(fixtureRow).toContainText('not installed');
    await captureScreenshot(page, testInfo, 'plugin-management-catalog');

    const searchedResponse = page.waitForResponse((response) => {
        const url = new URL(response.url());
        return url.pathname === '/api/v1/plugins' && url.searchParams.get('search') === 'Empty' && response.status() === 200;
    });
    await page.getByRole('searchbox', { name: 'Search plugins' }).fill('Empty');
    const searched = await (await searchedResponse).json();
    expect(searched.data.plugins.map((plugin: { id: string }) => plugin.id)).toEqual(['qa.example.emptyfixture']);
    await expect(page.getByRole('link', { name: /Browser QA Empty Timeline Fixture/ })).toBeVisible();
    await expect(page.getByRole('link', { name: /Browser QA Plugin Fixture/ })).toHaveCount(0);

    const filteredResponse = page.waitForResponse((response) => {
        const url = new URL(response.url());
        return url.pathname === '/api/v1/plugins' && url.searchParams.get('search') === 'Empty' && url.searchParams.get('status') === 'available' && response.status() === 200;
    });
    await page.getByLabel('Filter by status').selectOption('available');
    const filtered = await (await filteredResponse).json();
    expect(filtered.data.plugins.map((plugin: { id: string }) => plugin.id)).toEqual(['qa.example.emptyfixture']);
    await expect(page.getByText('1 package found')).toBeVisible();

    const restoredResponse = page.waitForResponse((response) => {
        const url = new URL(response.url());
        return url.pathname === '/api/v1/plugins' && !url.searchParams.get('search') && url.searchParams.get('status') === 'available' && response.status() === 200;
    });
    await page.getByRole('searchbox', { name: 'Search plugins' }).fill('');
    const restored = await (await restoredResponse).json();
    expect(restored.data.plugins.map((plugin: { id: string }) => plugin.id)).toEqual([
        'qa.example.browserfixture',
        'qa.example.emptyfixture',
    ]);
    await expect(page.getByRole('link', { name: /Browser QA Plugin Fixture/ })).toBeVisible();

    const noSearchResultsResponse = page.waitForResponse((response) => {
        const url = new URL(response.url());
        return url.pathname === '/api/v1/plugins' && url.searchParams.get('search') === 'no-such-browser-fixture' && response.status() === 200;
    });
    await page.getByRole('searchbox', { name: 'Search plugins' }).fill('no-such-browser-fixture');
    expect((await (await noSearchResultsResponse).json()).data.plugins).toEqual([]);
    await expect(page.getByText('No packages match your search.')).toBeVisible();

    const clearNoSearchResponse = page.waitForResponse((response) => {
        const url = new URL(response.url());
        return url.pathname === '/api/v1/plugins' && !url.searchParams.get('search') && url.searchParams.get('status') === 'available' && response.status() === 200;
    });
    await page.getByRole('searchbox', { name: 'Search plugins' }).fill('');
    await clearNoSearchResponse;
    const noFilterResultsResponse = page.waitForResponse((response) => {
        const url = new URL(response.url());
        return url.pathname === '/api/v1/plugins' && url.searchParams.get('status') === 'installed' && response.status() === 200;
    });
    await page.getByLabel('Filter by status').selectOption('installed');
    expect((await (await noFilterResultsResponse).json()).data.plugins).toEqual([]);
    await expect(page.getByText('No packages match this filter.')).toBeVisible();

    const resetFilterResponse = page.waitForResponse((response) => {
        const url = new URL(response.url());
        return url.pathname === '/api/v1/plugins' && !url.searchParams.get('search') && url.searchParams.get('status') === 'available' && response.status() === 200;
    });
    await page.getByLabel('Filter by status').selectOption('available');
    await resetFilterResponse;

    const detailResponse = page.waitForResponse((response) => {
        const url = new URL(response.url());
        return url.pathname === '/api/v1/plugins/qa.example.browserfixture' && response.status() === 200;
    });
    await page.getByRole('link', { name: /Browser QA Plugin Fixture/ }).click();
    expect((await detailResponse).status()).toBe(200);
    await expect(page.getByRole('heading', { level: 1, name: 'Browser QA Plugin Fixture' })).toBeVisible();
    await expect(page.getByText('Installation blocked', { exact: true })).toBeVisible();
    await expect(page.getByText('Activation disabled', { exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Install package' })).toHaveCount(0);

    const detailSections = page.getByRole('navigation', { name: 'Plugin detail sections' });
    await detailSections.getByRole('button', { name: 'Manifest' }).click();
    await expect(page.getByRole('heading', { name: 'Manifest metadata' })).toBeVisible();
    await expect(page.locator('.mc-plugin-panel pre')).toContainText('qa.example.browserfixture');

    await detailSections.getByRole('button', { name: 'Dependencies' }).click();
    await expect(page.getByRole('heading', { name: 'Dependencies' })).toBeVisible();
    await expect(page.getByText('Status: satisfied')).toBeVisible();

    await detailSections.getByRole('button', { name: 'Permissions' }).click();
    await expect(page.getByText('qa.example.browserfixture.view')).toBeVisible();

    await detailSections.getByRole('button', { name: 'Contributions' }).click();
    await expect(page.getByText('qa.example.browserfixture.home', { exact: true })).toBeVisible();
    await expect(page.getByText('Core displays declarations as data; plugin-supplied content and callbacks are never executed here.')).toBeVisible();

    await detailSections.getByRole('button', { name: 'Configuration' }).click();
    await expect(page.getByRole('heading', { name: 'Configuration schema' })).toBeVisible();
    const configRead = await apiRequest(page, '/api/v1/plugins/qa.example.browserfixture/configuration');
    expect(configRead.status).toBe(200);
    expect(configRead.body.data.values).toMatchObject({ enabled: true, label: 'QA default' });
    expect(configRead.body.data.sensitive_fields.token).toEqual({ redacted: true, configured: false });
    expect(JSON.stringify(configRead.body)).not.toContain('token value');
    const labelInput = page.locator('.mc-plugin-config input[type="text"]').first();
    await expect(labelInput).toHaveValue('QA default');
    await labelInput.fill('QA updated');
    const saveResponse = page.waitForResponse((response) =>
        new URL(response.url()).pathname === '/api/v1/plugins/qa.example.browserfixture/configuration' &&
        response.request().method() === 'PUT',
    );
    await page.getByRole('button', { name: 'Save configuration' }).click();
    const savedConfiguration = await saveResponse;
    expect(savedConfiguration.status()).toBe(200);
    expect((await savedConfiguration.json()).data.configuration.values.label).toBe('QA updated');
    await expect(page.getByRole('status')).toContainText('Configuration saved and audited.');
    const persistedConfiguration = await apiRequest(page, '/api/v1/plugins/qa.example.browserfixture/configuration');
    expect(persistedConfiguration.body.data.values.label).toBe('QA updated');
    const invalidConfiguration = await apiRequest(page, '/api/v1/plugins/qa.example.browserfixture/configuration', 'PUT', { data: { enabled: 'false' } });
    expect(invalidConfiguration.status).toBe(422);
    expect(invalidConfiguration.body.error.code).toBe('plugin_configuration_invalid');

    await detailSections.getByRole('button', { name: 'Diagnostics' }).click();
    await expect(page.getByRole('heading', { name: 'Package diagnostics' })).toBeVisible();
    await expect(page.getByText('The package has no verifiable signature.')).toBeVisible();
    await expect(page.getByText('The publisher trust status is unknown.')).toBeVisible();
    await captureScreenshot(page, testInfo, 'plugin-management-diagnostics');

    // The real Core API rejects this unsigned, unpublished package before installation.
    // This records a genuine rejected operation in the disposable database; no package is installed or activated.
    const blockedInstall = await apiRequest(page, '/api/v1/plugins/qa.example.browserfixture/install', 'POST', { version: '1.0.0' });
    expect(blockedInstall.status).toBe(409);
    expect(blockedInstall.body).toMatchObject({
        success: false,
        error: { code: 'plugin_installation_blocked' },
        data: { operation_status: 'rejected', plugin_id: 'qa.example.browserfixture', version: '1.0.0', activated: false },
    });

    let delayTimeline = true;
    await page.route('**/api/v1/plugins/qa.example.browserfixture/audit-events**', async (route) => {
        if (delayTimeline) {
            delayTimeline = false;
            await new Promise((resolve) => setTimeout(resolve, 600));
        }
        await route.continue();
    });
    const detailNav = page.getByRole('navigation', { name: 'Plugin detail sections' });
    await detailNav.getByRole('button', { name: 'History' }).click();
    await expect(page.getByText('Loading Plugin audit events…', { exact: true })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Plugin audit events' })).toBeVisible();
    await expect(page.getByRole('list', { name: 'Recorded Plugin audit events' })).toBeVisible();
    await expect(page.getByText('Plugin installation request rejected')).toBeVisible();
    await expect(page.getByText('Plugin installation requested').first()).toBeVisible();
    await expect(page.getByText('Page 1 of 2')).toBeVisible();
    await captureScreenshot(page, testInfo, 'plugin-management-audit-timeline');

    const nextPageButton = page.getByRole('button', { name: 'Next', exact: true });
    await expect(nextPageButton).toBeVisible();
    await expect(nextPageButton).toBeEnabled();
    await nextPageButton.scrollIntoViewIfNeeded();
    const pageTwoResponse = page.waitForResponse((response) => {
        const url = new URL(response.url());
        return url.pathname.endsWith('/audit-events') && url.searchParams.get('page') === '2';
    });
    await nextPageButton.click();
    expect((await pageTwoResponse).status()).toBe(200);
    await expect(page.getByText('Page 2 of 2')).toBeVisible();
    expect(timelineRequests.some((path) => path.includes('page=2'))).toBe(true);
});

test('Plugin catalog browser acceptance: empty store is available and accurately described @plugin-catalog-empty', async ({ page }, testInfo) => {
    await login(page, 'admin');
    const permissionResponse = await apiRequest(page, '/api/v1/roles-permissions/permissions/me');
    expect(permissionResponse.status).toBe(200);
    expect(permissionResponse.body.data.permissions).toContain('view-plugin-management');
    await expect(page.getByRole('link', { name: 'Plugin Management' })).toBeVisible({ timeout: 30_000 });
    const catalogResponse = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/v1/plugins' && response.status() === 200);
    const inventoryResponse = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/v1/plugins/installed' && response.status() === 200);
    await page.getByRole('link', { name: 'Plugin Management' }).click();
    await expect(page.getByRole('heading', { level: 1, name: 'Plugin management' })).toBeVisible();
    await expect(page.getByText('No plugins have been discovered yet.', { exact: true })).toBeVisible();
    const catalog = await (await catalogResponse).json();
    expect((await inventoryResponse).status()).toBe(200);
    expect(catalog.data.plugins).toEqual([]);
    expect(catalog.data.invalid_packages).toEqual([]);
    expect(catalog.data.summary).toMatchObject({ discovered: 0, invalid: 0, activation_status: 'disabled' });
    expect(catalog.meta.total).toBe(0);
    await expect(page.getByText('No packages match this filter.')).toHaveCount(0);
    await expect(page.getByText('No packages are installed.')).toBeVisible();
    await captureScreenshot(page, testInfo, 'plugin-catalog-genuine-empty');
});

test('Plugin catalog browser acceptance: invalid package is isolated from valid and blocked packages @plugin-catalog-classification', async ({ page }, testInfo) => {
    await login(page, 'admin');
    await expect(page.getByRole('link', { name: 'Plugin Management' })).toBeVisible({ timeout: 30_000 });
    const catalogResponse = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/v1/plugins' && response.status() === 200);
    await page.getByRole('link', { name: 'Plugin Management' }).click();
    await expect(page.getByRole('heading', { level: 1, name: 'Plugin management' })).toBeVisible();
    await expect(page.getByRole('link', { name: /Browser QA Plugin Fixture/ })).toBeVisible();
    await expect(page.getByRole('link', { name: /Browser QA Dependency Blocked Fixture/ })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Invalid packages' })).toBeVisible();
    const catalog = await (await catalogResponse).json();
    expect(catalog.data.plugins.map((plugin: { id: string }) => plugin.id)).toEqual([
        'qa.example.blocked-fixture',
        'qa.example.browserfixture',
        'qa.example.emptyfixture',
    ]);
    expect(catalog.data.invalid_packages).toEqual([
        {
            package: 'qa.example/master-core-plugin-invalid-json',
            version: '1.0.0',
            reason_code: 'manifest_json_invalid',
        },
        {
            package: 'qa.example/master-core-plugin-missing-manifest',
            version: '1.0.0',
            reason_code: 'manifest_missing',
        },
    ]);
    expect(catalog.data.summary).toMatchObject({ discovered: 3, invalid: 2, dependency_blocked: 1, activation_status: 'disabled' });
    expect(JSON.stringify(catalog.data)).not.toContain('master-core-playwright-');
    const blockedRow = page.getByRole('row').filter({ hasText: 'Browser QA Dependency Blocked Fixture' });
    await expect(blockedRow).toContainText('blocked');
    await expect(blockedRow).toContainText('dependency_missing');
    const invalidArea = page.locator('.mc-plugin-invalid');
    await expect(invalidArea).toContainText('manifest json invalid');
    await expect(invalidArea).not.toContainText('C:\\Users');
    await expect(page.getByText('Activation')).toBeVisible();
    await expect(page.getByText('Disabled', { exact: true })).toBeVisible();
    await captureScreenshot(page, testInfo, 'plugin-catalog-mixed-valid-invalid');
});

test('Plugin Management browser acceptance: viewer permission restriction @plugin-management', async ({ page }, testInfo) => {
    test.setTimeout(180_000);
    const timelineRequests: string[] = [];
    page.on('request', (request) => {
        const url = new URL(request.url());
        if (url.pathname.includes('/audit-events')) timelineRequests.push(url.pathname);
    });

    await login(page, 'viewer');
    const catalog = await apiRequest(page, '/api/v1/plugins');
    expect(catalog.status).toBe(200);
    expect((await apiRequest(page, '/api/v1/plugins/qa.example.browserfixture/install', 'POST', { version: '1.0.0' })).status).toBe(403);
    expect((await apiRequest(page, '/api/v1/plugins/qa.example.browserfixture/configuration', 'PUT', { data: { enabled: false } })).status).toBe(403);
    expect((await apiRequest(page, '/api/v1/plugins/qa.example.browserfixture/audit-events')).status).toBe(403);
    // Exclude the deliberate direct API authorization probe above from the
    // subsequent assertion about UI-generated requests.
    timelineRequests.length = 0;
    await expect(page.getByRole('link', { name: 'Plugin Management' })).toBeVisible();
    await page.getByRole('link', { name: 'Plugin Management' }).click();
    await expect(page.getByRole('link', { name: /Browser QA Empty Timeline Fixture/ })).toBeVisible({ timeout: 45_000 });
    await page.getByRole('link', { name: /Browser QA Empty Timeline Fixture/ }).click();
    await expect(page.getByText('Installation permission is required.')).toBeVisible();
    await page.getByRole('navigation', { name: 'Plugin detail sections' }).getByRole('button', { name: 'History' }).click();
    await expect(page.getByRole('alert')).toContainText('Viewing Plugin audit events requires the Audit Logs permission.');
    expect(timelineRequests).toEqual([]);

    await logout(page);
    expect((await apiRequest(page, '/api/v1/plugins')).status).toBe(401);
    await page.goto('/app/plugins', { waitUntil: 'domcontentloaded' });
    await expect(page).toHaveURL(/\/login(?:\?|$)/);
});

test('Plugin Management browser acceptance: admin empty, unavailable and error timeline states @plugin-management', async ({ page }, testInfo) => {
    test.setTimeout(180_000);
    await login(page, 'admin');
    await expect(page.getByRole('link', { name: 'Plugin Management' })).toBeVisible({ timeout: 30_000 });
    await page.getByRole('link', { name: 'Plugin Management' }).click();
    const emptyFixtureLink = page.getByRole('link', { name: /Browser QA Empty Timeline Fixture/ });
    await expect(emptyFixtureLink).toBeVisible({ timeout: 30_000 });
    await emptyFixtureLink.click();
    const detailNav = page.getByRole('navigation', { name: 'Plugin detail sections' });
    await detailNav.getByRole('button', { name: 'History' }).click();
    await expect(page.getByText('No Plugin audit events are recorded for this Plugin.')).toBeVisible();

    let failureMode: 'unavailable' | 'error' = 'unavailable';
    await page.route('**/api/v1/plugins/qa.example.emptyfixture/audit-events**', async (route) => {
        if (failureMode === 'unavailable') {
            await route.fulfill({
                status: 503,
                contentType: 'application/json',
                headers: { 'Cache-Control': 'no-store, private' },
                body: JSON.stringify({ success: false, error: { code: 'plugin_audit_timeline_unavailable' } }),
            });
            return;
        }
        await route.fulfill({ status: 500, contentType: 'application/json', body: JSON.stringify({ message: 'Injected browser QA transport failure.' }) });
    });

    await detailNav.getByRole('button', { name: 'History' }).click();
    await expect(page.getByRole('alert')).toContainText('Plugin audit event storage is unavailable.');
    await captureScreenshot(page, testInfo, 'plugin-management-audit-unavailable');

    failureMode = 'error';
    await detailNav.getByRole('button', { name: 'History' }).click();
    await expect(page.getByRole('alert')).toContainText('The plugin request could not be completed.');
    await captureScreenshot(page, testInfo, 'plugin-management-audit-error');

    // Close this focused acceptance flow by verifying the authenticated admin
    // can also sign out through the actual profile-menu UI.
    await logout(page);
});

test('Plugin Management standard Admin receives only explicitly assigned capabilities @plugin-permission-matrix', async ({ page }) => {
    test.setTimeout(150_000);
    await page.goto('/login', { waitUntil: 'domcontentloaded' });
    await login(page, 'pluginAdmin', false);

    const permissions = await apiRequest(page, '/api/v1/roles-permissions/permissions/me');
    expect(permissions.status).toBe(200);
    expect(permissions.body.data.permissions).toEqual(expect.arrayContaining([
        'view-plugin-management',
        'manage-plugin-configuration',
        'view-audit-logs',
    ]));
    expect(permissions.body.data.permissions).not.toContain('manage-plugin-installations');
    expect(permissions.body.data.permissions).not.toContain('view-plugin-runtime-audit');

    const catalog = await apiRequest(page, '/api/v1/plugins');
    expect(catalog.status).toBe(200);
    expect(catalog.body.data.plugins.map((plugin: { id: string }) => plugin.id)).toContain('qa.example.browserfixture');
    expect((await apiRequest(page, '/api/v1/plugins/qa.example.browserfixture')).status).toBe(200);
    const configuration = await apiRequest(page, '/api/v1/plugins/qa.example.browserfixture/configuration');
    expect(configuration.status).toBe(200);
    expect(configuration.body.data.values.label).toBe('QA default');

    const runtimeAudit = await apiRequest(page, '/api/v1/plugins/qa.example.browserfixture/runtime-audit-events');
    expect(runtimeAudit.status).toBe(403);
    expect((await apiRequest(page, '/api/v1/plugins/qa.example.browserfixture/install', 'POST', { version: '1.0.0' })).status).toBe(403);

    await expect(page.getByRole('link', { name: 'Plugin Management' })).toBeVisible({ timeout: 30_000 });
    const catalogResponse = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/v1/plugins' && response.status() === 200);
    await page.getByRole('link', { name: 'Plugin Management' }).click();
    await catalogResponse;
    await page.getByRole('link', { name: /Browser QA Plugin Fixture/ }).click();
    await expect(page.getByRole('heading', { level: 1, name: 'Browser QA Plugin Fixture' })).toBeVisible({ timeout: 45_000 });
    const sections = page.getByRole('navigation', { name: 'Plugin detail sections' });
    await sections.getByRole('button', { name: 'Diagnostics' }).click();
    await expect(page.getByRole('heading', { name: 'Package diagnostics' })).toBeVisible();
    await expect(page.getByText('The package has no verifiable signature.')).toBeVisible();
    await expect(page.getByText('Installation permission is required.')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Install package' })).toHaveCount(0);

    await sections.getByRole('button', { name: 'Configuration' }).click();
    const label = page.locator('.mc-plugin-config input[type="text"]').first();
    await expect(label).toHaveValue('QA default');
    await label.fill('Explicit manager update');
    const saveResponse = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/v1/plugins/qa.example.browserfixture/configuration' && response.request().method() === 'PUT');
    await page.getByRole('button', { name: 'Save configuration' }).click();
    const saved = await saveResponse;
    expect(saved.status()).toBe(200);
    expect((await saved.json()).data.configuration.values.label).toBe('Explicit manager update');

    await sections.getByRole('button', { name: 'History' }).click();
    await expect(page.getByRole('heading', { name: 'Plugin audit events' })).toBeVisible();
    await expect(page.getByRole('list', { name: 'Recorded Plugin audit events' })).toBeVisible();
    expect((await apiRequest(page, '/api/v1/plugins/qa.example.browserfixture/audit-events')).status).toBe(200);
});

test('Plugin Management rejects an authenticated actor with only unrelated permissions @plugin-permission-matrix', async ({ page }) => {
    test.setTimeout(120_000);
    await page.goto('/login', { waitUntil: 'domcontentloaded' });
    await login(page, 'unrelated', false);

    const permissions = await apiRequest(page, '/api/v1/roles-permissions/permissions/me');
    expect(permissions.status).toBe(200);
    expect(permissions.body.data.permissions).toContain('view-users');
    for (const forbidden of ['view-plugin-management', 'manage-plugin-configuration', 'view-audit-logs', 'view-plugin-runtime-audit']) {
        expect(permissions.body.data.permissions).not.toContain(forbidden);
    }

    expect((await apiRequest(page, '/api/v1/plugins')).status).toBe(403);
    expect((await apiRequest(page, '/api/v1/plugins/qa.example.browserfixture')).status).toBe(403);
    expect((await apiRequest(page, '/api/v1/plugins/qa.example.browserfixture/configuration')).status).toBe(403);
    expect((await apiRequest(page, '/api/v1/plugins/qa.example.browserfixture/configuration', 'PUT', { data: { label: 'forbidden' } })).status).toBe(403);
    expect((await apiRequest(page, '/api/v1/plugins/qa.example.browserfixture/audit-events')).status).toBe(403);
    expect((await apiRequest(page, '/api/v1/plugins/qa.example.browserfixture/runtime-audit-events')).status).toBe(403);
    expect((await apiRequest(page, '/api/v1/plugins/qa.example.browserfixture/install', 'POST', { version: '1.0.0' })).status).toBe(403);

    await expect(page.getByRole('link', { name: 'Plugin Management' })).toHaveCount(0);
    await page.goto('/app/plugins/qa.example.browserfixture');
    await expect(page.getByRole('heading', { name: 'Access unavailable' })).toBeVisible({ timeout: 45_000 });
    await expect(page.getByRole('heading', { name: 'Browser QA Plugin Fixture' })).toHaveCount(0);
});
