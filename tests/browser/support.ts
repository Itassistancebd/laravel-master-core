import { expect, test as base, type Page, type TestInfo } from '@playwright/test';
import { mkdir, writeFile } from 'node:fs/promises';
import { join } from 'node:path';

type Diagnostics = {
    consoleErrors: Array<{ message: string; source?: string }>;
    httpErrors: Array<{ status: number; path: string }>;
    requestFailures: Array<{ failure: string; path: string }>;
    pageErrors: string[];
};

export const test = base.extend<{ isolatedDatabase: void; browserDiagnostics: void }>({
    isolatedDatabase: [async ({}, use) => {
        const resetUrl = process.env.E2E_RESET_URL;
        const resetToken = process.env.E2E_RESET_TOKEN;
        if (!resetUrl || !resetToken) {
            throw new Error('The isolated Playwright database reset endpoint was not configured by the browser runner.');
        }
        const response = await fetch(resetUrl, { method: 'POST', headers: { 'x-e2e-reset-token': resetToken } });
        if (response.status !== 204) {
            throw new Error(`Isolated Playwright database reset failed with HTTP ${response.status}.`);
        }
        await use();
    }, { auto: true }],
    browserDiagnostics: [collectBrowserDiagnostics, { auto: true }],
});

// The E2E runner has already created a fresh database before it launches Playwright.
// This variant keeps the same diagnostic evidence without restarting its PHP server
// between these two acceptance scenarios.
export const testWithoutDatabaseReset = base.extend<{ browserDiagnostics: void }>({
    browserDiagnostics: [collectBrowserDiagnostics, { auto: true }],
});

export { expect };

async function collectBrowserDiagnostics({ page }: { page: Page }, use: () => Promise<void>, testInfo: TestInfo): Promise<void> {
    const diagnostics: Diagnostics = { consoleErrors: [], httpErrors: [], requestFailures: [], pageErrors: [] };
    page.on('console', (message) => {
        if (message.type() === 'error') {
            const source = safePath(message.location().url);
            diagnostics.consoleErrors.push({ message: redact(message.text()), ...(source ? { source } : {}) });
        }
    });
    page.on('response', (response) => {
        if (response.status() >= 400) diagnostics.httpErrors.push({ status: response.status(), path: safePath(response.url()) ?? '[local response]' });
    });
    page.on('requestfailed', (request) => diagnostics.requestFailures.push({
        failure: redact(request.failure()?.errorText ?? 'Request failed without a browser error message.'),
        path: safePath(request.url()) ?? '[local request]',
    }));
    page.on('pageerror', (error) => diagnostics.pageErrors.push(redact(error.message)));
    await use();
    const diagnosticsPath = testInfo.outputPath('browser-diagnostics.json');
    await writeFile(diagnosticsPath, JSON.stringify(diagnostics, null, 2), 'utf8');
    await testInfo.attach('browser-diagnostics.json', {
        path: diagnosticsPath,
        contentType: 'application/json',
    });
}

export async function login(page: Page, actor: 'admin' | 'viewer' | 'pluginAdmin' | 'unrelated' = 'admin', navigateToLogin = true): Promise<void> {
    const credentials = {
        admin: [process.env.PLAYWRIGHT_ADMIN_EMAIL, process.env.PLAYWRIGHT_ADMIN_PASSWORD],
        viewer: [process.env.PLAYWRIGHT_VIEWER_EMAIL, process.env.PLAYWRIGHT_VIEWER_PASSWORD],
        pluginAdmin: [process.env.PLAYWRIGHT_PLUGIN_ADMIN_EMAIL, process.env.PLAYWRIGHT_PLUGIN_ADMIN_PASSWORD],
        unrelated: [process.env.PLAYWRIGHT_UNRELATED_EMAIL, process.env.PLAYWRIGHT_UNRELATED_PASSWORD],
    } as const;
    const [email, password] = credentials[actor];
    if (!email || !password) throw new Error('Isolated Playwright credentials were not provided to the browser worker.');

    if (navigateToLogin) await page.goto('/login', { waitUntil: 'domcontentloaded' });
    await expect(page.getByRole('heading', { name: 'Welcome Back' })).toBeVisible();
    await page.getByLabel('Email address').fill(email);
    await page.getByRole('textbox', { name: 'Password' }).fill(password);
    const formValid = await page.locator('form').first().evaluate((form) => (form as HTMLFormElement).checkValidity());
    expect(formValid).toBe(true);
    const submit = page.getByRole('button', { name: 'Sign in' });
    await expect(submit).toBeEnabled();
    const loginResponse = page.waitForResponse((response) => {
        const url = new URL(response.url());
        return url.pathname === '/login' && response.request().method() === 'POST';
    }, { timeout: 35_000 });
    const authenticatedUserResponse = page.waitForResponse((response) => {
        const url = new URL(response.url());
        return url.pathname === '/api/v1/auth/user' && response.status() === 200;
    }, { timeout: 35_000 });
    await submit.click();
    const [loginResult, authenticatedUserResult] = await Promise.all([loginResponse, authenticatedUserResponse]);
    expect(loginResult.status()).toBe(200);
    expect(authenticatedUserResult.status()).toBe(200);
    await expect(page).toHaveURL(/\/app(?:\/|$)/);
}

export type LogoutEvidence = { status: number; csrfHeaderPresent: boolean; xsrfHeaderPresent: boolean; authenticatedAfter: number };

export async function logout(page: Page): Promise<LogoutEvidence> {
    await page.getByRole('button', { name: /Playwright QA/ }).click();
    const logoutResponse = page.waitForResponse((response) => {
        const url = new URL(response.url());
        return url.pathname === '/logout' && response.request().method() === 'POST';
    }, { timeout: 35_000 });
    await page.getByRole('button', { name: 'Sign out' }).click();
    const response = await logoutResponse;
    const headers = await response.request().allHeaders();
    const status = response.status();
    if (status === 204) await expect(page).toHaveURL(/\/login(?:\?|$)/, { timeout: 35_000 });
    const protectedStatus = await page.evaluate(async () => {
        const response = await fetch('/api/v1/auth/user', { credentials: 'include', headers: { Accept: 'application/json' } });
        return response.status;
    });
    return {
        status,
        csrfHeaderPresent: Object.hasOwn(headers, 'x-csrf-token'),
        xsrfHeaderPresent: Object.hasOwn(headers, 'x-xsrf-token'),
        authenticatedAfter: protectedStatus,
    };
}

export async function navigateAuthenticated(page: Page, path: string, actor: 'admin' | 'viewer' = 'admin'): Promise<void> {
    await login(page, actor);
    await page.goto(path);
}

export async function navigateToDashboard(page: Page, actor: 'admin' | 'viewer' = 'admin'): Promise<void> {
    await navigateAuthenticated(page, '/app', actor);
}

export async function navigateToUsers(page: Page, actor: 'admin' | 'viewer' = 'admin'): Promise<void> {
    await navigateAuthenticated(page, '/app/users', actor);
}

export async function navigateToRoles(page: Page, actor: 'admin' | 'viewer' = 'admin'): Promise<void> {
    await navigateAuthenticated(page, '/app/roles', actor);
}

export async function navigateToPermissions(page: Page, actor: 'admin' | 'viewer' = 'admin'): Promise<void> {
    await navigateAuthenticated(page, '/app/permissions', actor);
}

export async function verifyDashboard(page: Page): Promise<void> {
    await expect(page).toHaveURL(/\/app(?:\/|$)/);
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
}

export async function verifyTableHasRows(page: Page): Promise<void> {
    await expect(dataTable(page).getByRole('row').nth(1)).toBeVisible();
}

export async function captureScreenshot(page: Page, testInfo: TestInfo, name: string): Promise<string> {
    const directory = process.env.E2E_ARTIFACT_DIR ?? join(testInfo.outputDir, 'screenshots');
    await mkdir(directory, { recursive: true });
    const path = join(directory, `${name}.png`);
    const bytes = await page.screenshot({ path, fullPage: false, animations: 'disabled' });
    await testInfo.attach(`${name}.png`, { body: bytes, contentType: 'image/png' });
    return path;
}

export async function fillFormField(page: Page, label: string, value: string): Promise<void> {
    await page.getByLabel(label, { exact: true }).fill(value);
}

export function dataTable(page: Page) {
    return page.getByRole('region', { name: 'Data table' });
}

export function dialog(page: Page, name: string) {
    return page.getByRole('dialog', { name });
}

export async function setViewport(page: Page, width: number, height: number): Promise<void> {
    await page.setViewportSize({ width, height });
}

function redact(value: string): string {
    for (const key of ['PLAYWRIGHT_ADMIN_PASSWORD', 'PLAYWRIGHT_VIEWER_PASSWORD', 'PLAYWRIGHT_ADMIN_EMAIL', 'PLAYWRIGHT_VIEWER_EMAIL']) {
        const secret = process.env[key];
        if (secret) value = value.replaceAll(secret, '[REDACTED]');
    }
    return value.replace(/https?:\/\/[^\s)]+/g, (url) => {
        try {
            const parsed = new URL(url);
            return `${parsed.origin}${parsed.pathname}`;
        } catch { return '[URL]'; }
    });
}

function safePath(value: string): string | undefined {
    if (!value) return undefined;
    try {
        const url = new URL(value);
        return `${url.pathname}${url.hash ? '#[fragment]' : ''}`;
    } catch { return undefined; }
}
