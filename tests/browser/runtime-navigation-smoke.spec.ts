import { expect, login, testWithoutDatabaseReset as test } from './support';
import type { Page } from '@playwright/test';
import { writeFile } from 'node:fs/promises';

type NetworkEntry = { method: string; path: string; status?: number; elapsedMs?: number; failure?: string };

test('isolated headless login navigation and session smoke @runtime-smoke', async ({ page }, testInfo) => {
    const network: NetworkEntry[] = [];
    const started = new Map<string, number>();
    page.on('request', (request) => {
        const url = new URL(request.url());
        if (url.origin !== new URL(process.env.E2E_BASE_URL!).origin) return;
        started.set(request.url(), Date.now());
        network.push({ method: request.method(), path: url.pathname });
    });
    page.on('response', (response) => {
        const request = response.request();
        const url = new URL(response.url());
        if (url.origin !== new URL(process.env.E2E_BASE_URL!).origin) return;
        const entry = [...network].reverse().find((item) => item.method === request.method() && item.path === url.pathname && item.status === undefined);
        if (entry) {
            entry.status = response.status();
            entry.elapsedMs = Date.now() - (started.get(request.url()) ?? Date.now());
        }
    });
    page.on('requestfailed', (request) => {
        const url = new URL(request.url());
        if (url.origin !== new URL(process.env.E2E_BASE_URL!).origin) return;
        const entry = [...network].reverse().find((item) => item.method === request.method() && item.path === url.pathname && item.status === undefined);
        if (entry) entry.failure = request.failure()?.errorText ?? 'request failed';
    });

    try {
        await login(page, 'admin');
        await expect(page.getByRole('button', { name: /Playwright QA Admin/ })).toBeVisible();

        const logoutStatus = await page.evaluate(async () => {
            await fetch('/sanctum/csrf-cookie', { credentials: 'include' });
            const token = decodeURIComponent(document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=') ?? '');
            const response = await fetch('/logout', { method: 'POST', credentials: 'include', headers: { 'X-XSRF-TOKEN': token, Accept: 'application/json' } });
            return response.status;
        });
        expect(logoutStatus).toBe(204);
        const protectedStatus = await page.evaluate(async () => {
            const response = await fetch('/api/v1/auth/user', {
                credentials: 'include',
                headers: { Accept: 'application/json' },
            });
            return response.status;
        });
        expect(protectedStatus).toBe(401);
    } finally {
        const networkPath = testInfo.outputPath('runtime-smoke-network.json');
        await writeFile(networkPath, JSON.stringify(network, null, 2), 'utf8');
        await testInfo.attach('runtime-smoke-network.json', { path: networkPath, contentType: 'application/json' });
    }
});

test('isolated headless permission-viewer login response smoke @runtime-smoke', async ({ page }, testInfo) => {
    const network: NetworkEntry[] = [];
    const startTimes = new Map<string, number>();
    page.on('request', (request) => {
        const url = new URL(request.url());
        if (url.origin !== new URL(process.env.E2E_BASE_URL!).origin) return;
        startTimes.set(request.url(), Date.now());
        network.push({ method: request.method(), path: url.pathname });
    });
    page.on('response', (response) => {
        const request = response.request();
        const url = new URL(response.url());
        if (url.origin !== new URL(process.env.E2E_BASE_URL!).origin) return;
        const entry = [...network].reverse().find((item) => item.method === request.method() && item.path === url.pathname && item.status === undefined);
        if (entry) {
            entry.status = response.status();
            entry.elapsedMs = Date.now() - (startTimes.get(request.url()) ?? Date.now());
        }
    });
    page.on('requestfailed', (request) => {
        const url = new URL(request.url());
        if (url.origin !== new URL(process.env.E2E_BASE_URL!).origin) return;
        const entry = [...network].reverse().find((item) => item.method === request.method() && item.path === url.pathname && item.status === undefined);
        if (entry) entry.failure = request.failure()?.errorText ?? 'request failed';
    });

    try {
        await page.goto('/login', { waitUntil: 'domcontentloaded' });
        await expect(page.getByRole('heading', { name: 'Welcome Back' })).toBeVisible();
        await page.getByLabel('Email address').fill(process.env.PLAYWRIGHT_VIEWER_EMAIL!);
        await page.getByRole('textbox', { name: 'Password' }).fill(process.env.PLAYWRIGHT_VIEWER_PASSWORD!);
        const loginResponse = page.waitForResponse((response) => {
            const url = new URL(response.url());
            return url.pathname === '/login' && response.request().method() === 'POST';
        });
        const authenticatedResponse = page.waitForResponse((response) => {
            const url = new URL(response.url());
            return url.pathname === '/api/v1/auth/user' && response.status() === 200;
        });
        await page.getByRole('button', { name: 'Sign in' }).click();
        expect((await loginResponse).status()).toBe(200);
        expect((await authenticatedResponse).status()).toBe(200);
        await page.waitForURL(/\/app(?:\/|$)/, { waitUntil: 'domcontentloaded' });
    } finally {
        const networkPath = testInfo.outputPath('viewer-login-network.json');
        await writeFile(networkPath, JSON.stringify(network, null, 2), 'utf8');
        await testInfo.attach('viewer-login-network.json', { path: networkPath, contentType: 'application/json' });
    }
});
