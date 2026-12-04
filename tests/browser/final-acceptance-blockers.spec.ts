import { expect, login, logout, testWithoutDatabaseReset as test } from './support';
import type { Request, Response, TestInfo } from '@playwright/test';

type SafeEvent = { method: string; path: string; status?: number; elapsedMs?: number; failure?: string };

function watchRequests(page: import('@playwright/test').Page): { events: SafeEvent[]; started: Map<Request, number> } {
    const events: SafeEvent[] = [];
    const started = new Map<Request, number>();
    page.on('request', (request) => {
        const url = new URL(request.url());
        if (url.origin !== new URL(process.env.E2E_BASE_URL!).origin) return;
        started.set(request, Date.now());
        const headers = request.headers();
        events.push({
            method: request.method(),
            path: url.pathname,
            ...(url.pathname === '/logout' ? {
                csrfHeaderPresent: Object.hasOwn(headers, 'x-csrf-token'),
                xsrfHeaderPresent: Object.hasOwn(headers, 'x-xsrf-token'),
                cookieHeaderPresent: Object.hasOwn(headers, 'cookie'),
            } : {}),
        });
    });
    page.on('response', (response: Response) => {
        const request = response.request();
        const url = new URL(response.url());
        const event = [...events].reverse().find((item) => item.method === request.method() && item.path === url.pathname && item.status === undefined);
        if (!event) return;
        event.status = response.status();
        event.elapsedMs = Date.now() - (started.get(request) ?? Date.now());
    });
    page.on('requestfailed', (request) => {
        const url = new URL(request.url());
        const event = [...events].reverse().find((item) => item.method === request.method() && item.path === url.pathname && item.status === undefined);
        if (event) event.failure = request.failure()?.errorText ?? 'request failed';
    });
    return { events, started };
}

async function attachNetwork(testInfo: TestInfo, events: SafeEvent[], name: string): Promise<void> {
    await testInfo.attach(name, { body: JSON.stringify(events, null, 2), contentType: 'application/json' });
}

test('direct HTTP login and logout invalidate the isolated session @final-acceptance-blockers', async ({ page }, testInfo) => {
    const baseUrl = process.env.E2E_BASE_URL!;
    const origin = new URL(baseUrl).origin;
    const csrf = await page.request.get('/sanctum/csrf-cookie');
    const xsrf = (await page.context().cookies()).find((cookie) => cookie.name === 'XSRF-TOKEN');
    expect(csrf.status()).toBe(204);
    expect(xsrf).toBeTruthy();
    const headers = {
        Accept: 'application/json',
        Origin: origin,
        Referer: new URL('/login', baseUrl).toString(),
        'X-XSRF-TOKEN': decodeURIComponent(xsrf!.value),
    };
    const loginResponse = await page.request.post('/login', {
        headers,
        data: {
            email: process.env.PLAYWRIGHT_VIEWER_EMAIL,
            password: process.env.PLAYWRIGHT_VIEWER_PASSWORD,
            remember: false,
        },
        maxRedirects: 0,
    });
    const authenticatedResponse = await page.request.get('/api/v1/auth/user', { headers });
    const refreshedXsrf = (await page.context().cookies()).find((cookie) => cookie.name === 'XSRF-TOKEN');
    expect(refreshedXsrf).toBeTruthy();
    const logoutResponse = await page.request.post('/logout', {
        headers: { ...headers, 'X-XSRF-TOKEN': decodeURIComponent(refreshedXsrf!.value), Referer: new URL('/app', baseUrl).toString() },
        maxRedirects: 0,
    });
    const afterLogout = await page.request.get('/api/v1/auth/user', { headers });
    const evidence = {
        csrf: { method: 'GET', path: '/sanctum/csrf-cookie', status: csrf.status() },
        login: { method: 'POST', path: '/login', status: loginResponse.status(), contentType: loginResponse.headers()['content-type'] ?? '[none]', location: loginResponse.headers().location ?? '[none]' },
        authenticatedBeforeLogout: { method: 'GET', path: '/api/v1/auth/user', status: authenticatedResponse.status() },
        xsrfCookieRotatedOnLogin: refreshedXsrf!.value !== xsrf!.value,
        logout: { method: 'POST', path: '/logout', status: logoutResponse.status(), contentType: logoutResponse.headers()['content-type'] ?? '[none]', location: logoutResponse.headers().location ?? '[none]' },
        authenticatedAfterLogout: { method: 'GET', path: '/api/v1/auth/user', status: afterLogout.status() },
    };
    await testInfo.attach('direct-session-lifecycle.json', { body: JSON.stringify(evidence, null, 2), contentType: 'application/json' });
    expect(loginResponse.status()).toBe(200);
    expect(authenticatedResponse.status()).toBe(200);
    expect(evidence.xsrfCookieRotatedOnLogin).toBe(true);
    expect(logoutResponse.status()).toBe(204);
    expect(afterLogout.status()).toBe(401);
});

test('Admin UI login and logout produce observed HTTP results @final-acceptance-blockers', async ({ page }, testInfo) => {
    const network = watchRequests(page);
    try {
        await login(page, 'admin');
        await expect(page.getByRole('button', { name: /Playwright QA Admin/ })).toBeVisible();
        const logoutEvidence = await logout(page);
        await testInfo.attach('admin-ui-logout-safe-evidence.json', { body: JSON.stringify(logoutEvidence, null, 2), contentType: 'application/json' });
        expect(logoutEvidence.status).toBe(204);
        expect(logoutEvidence.authenticatedAfter).toBe(401);
        expect(logoutEvidence.csrfHeaderPresent).toBe(false);
        expect(logoutEvidence.xsrfHeaderPresent).toBe(true);
    } finally {
        await attachNetwork(testInfo, network.events, 'admin-ui-session-network.json');
    }
    expect(network.events).toEqual(expect.arrayContaining([
        expect.objectContaining({ method: 'POST', path: '/login', status: 200 }),
        expect.objectContaining({ method: 'GET', path: '/api/v1/auth/user', status: 200 }),
        expect.objectContaining({ method: 'POST', path: '/logout', status: 204 }),
        expect.objectContaining({ method: 'GET', path: '/api/v1/auth/user', status: 401 }),
    ]));
});

test('Viewer UI login and logout produce observed HTTP results @final-acceptance-blockers', async ({ page }, testInfo) => {
    const network = watchRequests(page);
    try {
        await login(page, 'viewer');
        await expect(page.getByRole('button', { name: /Playwright QA Viewer/ })).toBeVisible();
        const logoutEvidence = await logout(page);
        await testInfo.attach('viewer-ui-logout-safe-evidence.json', { body: JSON.stringify(logoutEvidence), contentType: 'application/json' });
        expect(logoutEvidence.status).toBe(204);
        expect(logoutEvidence.authenticatedAfter).toBe(401);
        expect(logoutEvidence.csrfHeaderPresent).toBe(false);
        expect(logoutEvidence.xsrfHeaderPresent).toBe(true);
    } finally {
        await attachNetwork(testInfo, network.events, 'viewer-ui-session-network.json');
    }
    expect(network.events).toEqual(expect.arrayContaining([
        expect.objectContaining({ method: 'POST', path: '/login', status: 200 }),
        expect.objectContaining({ method: 'GET', path: '/api/v1/auth/user', status: 200 }),
        expect.objectContaining({ method: 'POST', path: '/logout', status: 204 }),
        expect.objectContaining({ method: 'GET', path: '/api/v1/auth/user', status: 401 }),
    ]));
});
