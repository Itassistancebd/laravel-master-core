import { expect, testWithoutDatabaseReset as test } from './support';
import type { APIResponse, Page, Request, Response, TestInfo } from '@playwright/test';
import { writeFile } from 'node:fs/promises';

type SafeNetworkEvent = {
    method: string;
    path: string;
    status?: number;
    elapsedMs?: number;
    contentType?: string;
    locationPath?: string;
    redirectedFrom?: string;
    failure?: string;
};

function safePath(value: string): string {
    return new URL(value).pathname;
}

function safeCookieName(name: string): boolean {
    return name === 'XSRF-TOKEN' || name.startsWith('mc-qa-');
}

function responseSummary(response: APIResponse) {
    const headers = response.headers();
    const location = headers.location;
    return {
        status: response.status(),
        contentType: headers['content-type'] ?? '[none]',
        locationPath: location ? safePath(location.startsWith('http') ? location : new URL(location, process.env.E2E_BASE_URL).toString()) : '[none]',
        setCookieNames: response.headersArray()
            .filter((header) => header.name.toLowerCase() === 'set-cookie')
            .map((header) => header.value.split(';', 1)[0].split('=', 1)[0])
            .filter(safeCookieName),
    };
}

async function csrfHeader(page: Page): Promise<{ token: string; status: number; setCookieNames: string[] }> {
    const response = await page.request.get('/sanctum/csrf-cookie', { maxRedirects: 0 });
    const cookies = await page.context().cookies();
    const xsrf = cookies.find((cookie) => cookie.name === 'XSRF-TOKEN');
    if (!xsrf) throw new Error('CSRF cookie was not present after the isolated CSRF endpoint returned.');
    return {
        token: decodeURIComponent(xsrf.value),
        status: response.status(),
        setCookieNames: response.headersArray()
            .filter((header) => header.name.toLowerCase() === 'set-cookie')
            .map((header) => header.value.split(';', 1)[0].split('=', 1)[0])
            .filter(safeCookieName),
    };
}

async function directViewerLogin(page: Page) {
    const csrf = await csrfHeader(page);
    const baseUrl = process.env.E2E_BASE_URL!;
    const statefulHeaders = {
        Accept: 'application/json',
        Origin: new URL(baseUrl).origin,
        Referer: new URL('/login', baseUrl).toString(),
    };
    const login = await page.request.post('/login', {
        data: {
            email: process.env.PLAYWRIGHT_VIEWER_EMAIL,
            password: process.env.PLAYWRIGHT_VIEWER_PASSWORD,
            remember: false,
        },
        headers: { ...statefulHeaders, 'X-XSRF-TOKEN': csrf.token },
        maxRedirects: 0,
    });
    const userFirst = await page.request.get('/api/v1/auth/user', { headers: statefulHeaders });
    const userSecond = await page.request.get('/api/v1/auth/user', { headers: statefulHeaders });
    const cookieNamesAfterLogin = (await page.context().cookies()).map((cookie) => cookie.name).filter(safeCookieName).sort();
    return {
        csrf: { status: csrf.status, setCookieNames: csrf.setCookieNames },
        login: responseSummary(login),
        authUserStatuses: [userFirst.status(), userSecond.status()],
        cookieNamesAfterLogin,
    };
}

function captureBrowserNetwork(page: Page): { events: SafeNetworkEvent[]; pending: Map<Request, number> } {
    const events: SafeNetworkEvent[] = [];
    const pending = new Map<Request, number>();
    page.on('request', (request) => {
        const url = new URL(request.url());
        if (url.origin !== new URL(process.env.E2E_BASE_URL!).origin) return;
        pending.set(request, Date.now());
        const redirectedFrom = request.redirectedFrom();
        events.push({
            method: request.method(),
            path: url.pathname,
            ...(redirectedFrom ? { redirectedFrom: safePath(redirectedFrom.url()) } : {}),
        });
    });
    page.on('response', (response: Response) => {
        const request = response.request();
        const startedAt = pending.get(request);
        pending.delete(request);
        const url = new URL(response.url());
        if (url.origin !== new URL(process.env.E2E_BASE_URL!).origin) return;
        const entry = [...events].reverse().find((item) => item.method === request.method() && item.path === url.pathname && item.status === undefined);
        if (entry) {
            const headers = response.headers();
            const location = headers.location;
            entry.status = response.status();
            entry.elapsedMs = startedAt === undefined ? undefined : Date.now() - startedAt;
            entry.contentType = headers['content-type'] ?? '[none]';
            entry.locationPath = location
                ? safePath(location.startsWith('http') ? location : new URL(location, process.env.E2E_BASE_URL).toString())
                : '[none]';
        }
    });
    page.on('requestfailed', (request) => {
        pending.delete(request);
        const url = new URL(request.url());
        if (url.origin !== new URL(process.env.E2E_BASE_URL!).origin) return;
        const entry = [...events].reverse().find((item) => item.method === request.method() && item.path === url.pathname && item.status === undefined);
        if (entry) entry.failure = request.failure()?.errorText ?? 'request failed';
    });
    return { events, pending };
}

async function attachEvidence(testInfo: TestInfo, name: string, data: unknown) {
    await testInfo.attach(name, { body: JSON.stringify(data, null, 2), contentType: 'application/json' });
}

test('direct viewer login response and session persistence @auth-inventory-diagnostics', async ({ page }, testInfo) => {
    const result = await directViewerLogin(page);
    await attachEvidence(testInfo, 'direct-login-safe-evidence.json', result);
    expect(result.csrf.status).toBe(204);
    expect(result.login.status).toBe(200);
    expect(result.login.contentType).toContain('application/json');
    expect(result.authUserStatuses).toEqual([200, 200]);
    expect(result.cookieNamesAfterLogin).toContain('XSRF-TOKEN');
});

test('authenticated installed inventory API returns bounded isolated data @auth-inventory-diagnostics', async ({ page }, testInfo) => {
    const login = await directViewerLogin(page);
    expect(login.authUserStatuses).toEqual([200, 200]);

    const startedAt = Date.now();
    const response = await page.request.get('/api/v1/plugins/installed', {
        headers: {
            Accept: 'application/json',
            Origin: new URL(process.env.E2E_BASE_URL!).origin,
            Referer: new URL('/app/plugins', process.env.E2E_BASE_URL).toString(),
        },
    });
    const elapsedMs = Date.now() - startedAt;
    const body = await response.json();
    const items = body?.data?.plugins;
    const result = {
        authUserStatuses: login.authUserStatuses,
        inventory: { ...responseSummary(response), elapsedMs, payloadBytes: JSON.stringify(body).length, itemCount: Array.isArray(items) ? items.length : null },
        database: { connection: 'sqlite', inventoryFileState: 'not created by fixture preparation; endpoint returns an actual empty inventory' },
    };
    await attachEvidence(testInfo, 'installed-inventory-api-safe-evidence.json', result);
    expect(response.status()).toBe(200);
    expect(Array.isArray(items)).toBe(true);
    expect(items).toEqual([]);
    expect(elapsedMs).toBeLessThan(10_000);
});

test('viewer browser login completes repeatedly with response and session evidence @auth-inventory-diagnostics', async ({ browser }, testInfo) => {
    const context = await browser.newContext({ baseURL: process.env.E2E_BASE_URL });
    const page = await context.newPage();
    const network = captureBrowserNetwork(page);
    try {
        await page.goto('/login', { waitUntil: 'domcontentloaded' });
        await expect(page.getByRole('heading', { name: 'Welcome Back' })).toBeVisible();
        await page.getByLabel('Email address').fill(process.env.PLAYWRIGHT_VIEWER_EMAIL!);
        await page.getByRole('textbox', { name: 'Password' }).fill(process.env.PLAYWRIGHT_VIEWER_PASSWORD!);
        const submit = page.getByRole('button', { name: 'Sign in' });
        await expect(submit).toBeEnabled();
        // One captured PHP login query took 23.7s. This response-specific bound
        // accommodates that measured outlier without raising the 60s test limit.
        const loginResponse = page.waitForResponse((response) => new URL(response.url()).pathname === '/login' && response.request().method() === 'POST', { timeout: 35_000 });
        const authenticatedResponse = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/v1/auth/user' && response.status() === 200, { timeout: 35_000 });
        await submit.click();
        const [loginResult, authResult] = await Promise.all([loginResponse, authenticatedResponse]);
        await expect(page).toHaveURL(/\/app(?:\/|$)/);
        await expect(page.getByRole('button', { name: /Playwright QA Viewer/ })).toBeVisible();
        await expect.poll(() => [...network.pending.keys()].filter((request) => {
            const path = new URL(request.url()).pathname;
            return path === '/login' || path === '/api/v1/auth/user';
        }).length, { timeout: 15_000 }).toBe(0);
        const evidence = {
            events: network.events,
            authenticatedUrl: new URL(authResult.url()).pathname,
            pendingAfterAuthentication: [...network.pending.keys()].map((request) => safePath(request.url())),
            loginStatus: loginResult.status(),
            authenticatedUserStatus: authResult.status(),
        };
        await attachEvidence(testInfo, 'viewer-browser-login-safe-evidence.json', evidence);
        expect(loginResult.status()).toBe(200);
        expect(authResult.status()).toBe(200);
    } finally {
        await context.close();
    }
});

test('Plugin Management installed inventory page exits loading state @auth-inventory-diagnostics', async ({ page }, testInfo) => {
    const network = captureBrowserNetwork(page);
    await page.goto('/login', { waitUntil: 'domcontentloaded' });
    await expect(page.getByRole('heading', { name: 'Welcome Back' })).toBeVisible();
    await page.getByLabel('Email address').fill(process.env.PLAYWRIGHT_VIEWER_EMAIL!);
    await page.getByRole('textbox', { name: 'Password' }).fill(process.env.PLAYWRIGHT_VIEWER_PASSWORD!);
    const loginResponse = page.waitForResponse((response) => new URL(response.url()).pathname === '/login' && response.request().method() === 'POST');
    await page.getByRole('button', { name: 'Sign in' }).click();
    expect((await loginResponse).status()).toBe(200);
    await expect(page).toHaveURL(/\/app(?:\/|$)/);
    await expect(page.getByRole('button', { name: /Playwright QA Viewer/ })).toBeVisible();
    // The shell only reveals this link after its persisted permission response.
    await expect(page.getByRole('link', { name: 'Plugin Management' })).toBeVisible();

    const permissionsResponse = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/v1/roles-permissions/permissions/me', { timeout: 35_000 });
    const inventoryResponse = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/v1/plugins/installed', { timeout: 35_000 });
    // Use the real SPA link after the shell has loaded its permission grant;
    // this avoids a full document reload and isolates route-guard navigation.
    await page.getByRole('link', { name: 'Plugin Management' }).click();
    const permissionsResult = await permissionsResponse;
    const response = await inventoryResponse;
    const body = await response.json();
    await expect(page.getByRole('heading', { level: 2, name: 'Installed packages' })).toBeVisible();
    await expect(page.getByText('No packages are installed.', { exact: true })).toBeVisible();
    await expect(page.getByText(/Loading plugin information/)).toHaveCount(0);
    await expect.poll(() => [...network.pending.keys()].filter((request) => new URL(request.url()).pathname === '/api/v1/plugins/installed').length, { timeout: 15_000 }).toBe(0);

    const evidence = {
        inventory: {
            method: response.request().method(),
            path: safePath(response.url()),
            status: response.status(),
            elapsedMs: [...network.events].reverse().find((item) => item.path === '/api/v1/plugins/installed' && item.status !== undefined)?.elapsedMs,
            itemCount: Array.isArray(body?.data?.plugins) ? body.data.plugins.length : null,
        },
        permissions: { status: permissionsResult.status(), path: safePath(permissionsResult.url()), body: (await permissionsResult.json())?.data?.permissions },
        finalUrl: new URL(page.url()).pathname,
        pendingRequests: [...network.pending.keys()].map((request) => safePath(request.url())),
        visibleEmptyState: true,
        loadingStateCleared: true,
    };
    await attachEvidence(testInfo, 'installed-inventory-ui-safe-evidence.json', evidence);
    expect(response.status()).toBe(200);
    expect(evidence.inventory.itemCount).toBe(0);
    expect(evidence.pendingRequests).not.toContain('/api/v1/plugins/installed');
});
