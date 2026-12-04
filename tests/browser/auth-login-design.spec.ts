import { expect, test, captureScreenshot, setViewport } from './support';

const viewports = [
    { name: 'desktop', width: 1440, height: 1000 },
    { name: 'tablet', width: 1024, height: 900 },
    { name: 'mobile', width: 390, height: 844 },
    { name: 'small-mobile', width: 320, height: 780 },
] as const;

test('Login page follows the approved split layout, remains responsive, and keeps Fortify behavior', async ({ page }, testInfo) => {
    await page.goto('/login');
    await expect(page.getByRole('heading', { level: 1, name: 'A Powerful Core for Your Applications' })).toBeVisible();
    await expect(page.getByRole('heading', { level: 2, name: 'Welcome Back' })).toBeVisible();
    await expect(page.getByText('Secure & Reliable')).toBeVisible();
    await expect(page.getByText('Modular & Extensible')).toBeVisible();
    await expect(page.getByLabel('Email Address')).toBeVisible();
    await expect(page.locator('.auth-login__password')).toBeVisible();

    for (const viewport of viewports) {
        await setViewport(page, viewport.width, viewport.height);
        const dimensions = await page.evaluate(() => ({
            viewport: document.documentElement.clientWidth,
            document: document.documentElement.scrollWidth,
        }));
        expect(dimensions.document, viewport.name + ' should not overflow horizontally').toBeLessThanOrEqual(dimensions.viewport);
        await captureScreenshot(page, testInfo, 'auth-login-' + viewport.name);
    }

    await page.getByRole('button', { name: 'Sign In' }).click();
    await expect(page.getByLabel('Email Address')).toHaveJSProperty('validity.valid', false);

    await page.getByLabel('Email Address').fill('invalid@example.test');
    await page.locator('.auth-login__password').fill('not-a-real-password');
    await page.getByRole('button', { name: 'Show password' }).click();
    await expect(page.locator('.auth-login__password')).toHaveAttribute('type', 'text');
    await page.getByRole('button', { name: 'Hide password' }).click();
    await expect(page.locator('.auth-login__password')).toHaveAttribute('type', 'password');

    await page.getByRole('link', { name: 'Forgot your password?' }).click();
    await expect(page).toHaveURL(/\/forgot-password$/);
    await expect(page.getByRole('heading', { name: 'Reset your password' })).toBeVisible();
    await page.goto('/login');

    await page.getByLabel('Email Address').fill('invalid@example.test');
    await page.locator('.auth-login__password').fill('not-a-real-password');
    await page.getByRole('button', { name: 'Sign In' }).click();
    await expect(page.locator('.mc-field__error')).toContainText('credentials');

    const email = process.env.PLAYWRIGHT_ADMIN_EMAIL;
    const password = process.env.PLAYWRIGHT_ADMIN_PASSWORD;
    expect(email).toBeTruthy();
    expect(password).toBeTruthy();
    let rememberSubmitted = false;
    page.on('request', (request) => {
        if (new URL(request.url()).pathname === '/login' && request.method() === 'POST') {
            rememberSubmitted = JSON.parse(request.postData() ?? '{}').remember === true;
        }
    });
    await page.getByLabel('Email Address').fill(email!);
    await page.locator('.auth-login__password').fill(password!);
    await page.getByLabel('Remember me').check();
    await page.getByRole('button', { name: 'Sign In' }).click();
    await expect(page).toHaveURL(/\/app(?:\/|$)/);
    expect(rememberSubmitted).toBe(true);
});
