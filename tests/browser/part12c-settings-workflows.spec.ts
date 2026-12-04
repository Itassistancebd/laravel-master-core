import { expect, login, logout, test, type Page } from './support';

type ApiResult = { status: number; body: any };

async function request(page: Page, path: string, method = 'GET', payload?: unknown): Promise<ApiResult> {
    return page.evaluate(async ({ path, method, payload }) => {
        if (method !== 'GET') await fetch('/sanctum/csrf-cookie', { credentials: 'include' });
        const token = decodeURIComponent(document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=') ?? '');
        const response = await fetch(path, {
            method,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                ...(payload === undefined ? {} : { 'Content-Type': 'application/json' }),
                ...(method === 'GET' ? {} : { 'X-XSRF-TOKEN': token }),
            },
            ...(payload === undefined ? {} : { body: JSON.stringify(payload) }),
        });
        let body: any = null;
        try { body = await response.json(); } catch { /* Status is sufficient for non-JSON responses. */ }
        return { status: response.status, body };
    }, { path, method, payload });
}

async function choose(page: Page, label: string, searchText: string, optionName: RegExp | string): Promise<void> {
    const control = page.getByRole('combobox', { name: label, exact: true });
    await control.fill(searchText);
    await page.getByRole('option', { name: optionName }).click();
}

async function saveGroup(page: Page, group: string, verify: (body: any) => void): Promise<void> {
    const responsePromise = page.waitForResponse((response) =>
        response.url().includes(`/api/v1/settings/${group}`) && response.request().method() === 'PUT',
    );
    await page.getByRole('button', { name: 'Save changes' }).click();
    const response = await responsePromise;
    expect(response.status(), `${group} settings update status`).toBe(200);
    const body = await response.json();
    verify(body);
}

async function readGroup(page: Page, group: string): Promise<any> {
    const result = await request(page, `/api/v1/settings/${group}`);
    expect(result.status, `${group} settings read status`).toBe(200);
    return result.body.data;
}

test('authenticated Settings groups save, validate, persist and expose only public values', async ({ page }) => {
    test.setTimeout(240_000);
    const suffix = Date.now();
    const appName = `Part12C ${suffix}`;
    const description = `Isolated settings QA ${suffix}`;
    const email = `part12c-${suffix}@example.test`;
    const image = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/pWQAAAAASUVORK5CYII=', 'base64');

    await login(page, 'admin');
    await page.goto('/admin/settings');
    await expect(page.getByRole('heading', { name: 'Application Settings' })).toBeVisible();
    const groups = ['General', 'Application Branding', 'Localization', 'Date and Time Formats', 'Currency', 'Appearance', 'System'];
    await expect(page.getByRole('tab')).toHaveCount(groups.length);
    for (const group of groups) await expect(page.getByRole('tab', { name: group })).toBeVisible();

    // General
    await page.getByLabel('Application name').fill(appName);
    await page.getByLabel('Description').fill(description);
    await page.getByLabel('Support email').fill(email);
    await saveGroup(page, 'general', (body) => {
        expect(body.data.settings.application_name.value).toBe(appName);
        expect(body.data.settings.description.value).toBe(description);
        expect(body.data.settings.support_email.value).toBe(email);
    });
    await page.reload();
    await expect(page.getByLabel('Application name')).toHaveValue(appName);
    await expect(page.getByLabel('Description')).toHaveValue(description);
    await expect(page.getByLabel('Support email')).toHaveValue(email);
    const generalRead = await readGroup(page, 'general');
    expect(generalRead.settings.application_name.value).toBe(appName);
    expect(generalRead.settings.description.value).toBe(description);
    expect(generalRead.settings.support_email.value).toBe(email);

    // Branding upload writes only under the runner's temporary LARAVEL_STORAGE_PATH.
    await page.getByRole('tab', { name: 'Application Branding' }).click();
    for (const [label, type] of [['Logo', 'logo'], ['Favicon', 'favicon']] as const) {
        const responsePromise = page.waitForResponse((response) =>
            response.url().endsWith('/api/v1/settings/branding/assets') && response.request().method() === 'POST',
        );
        await page.getByLabel(label).setInputFiles({ name: `qa-${type}.png`, mimeType: 'image/png', buffer: image });
        const response = await responsePromise;
        expect(response.status(), `${type} upload status`).toBe(200);
        const body = await response.json();
        expect(body.data.settings[`${type}_path`].value).toMatch(/^master-core\/branding\//);
        await expect(page.locator('.mc-settings-page__file-value')).toHaveCount(type === 'logo' ? 1 : 2);
    }
    await page.reload();
    const brandingRead = await readGroup(page, 'branding');
    expect(brandingRead.settings.logo_path.value).toMatch(/^master-core\/branding\//);
    expect(brandingRead.settings.favicon_path.value).toMatch(/^master-core\/branding\//);

    // Localization
    await page.getByRole('tab', { name: 'Localization' }).click();
    await choose(page, 'Default locale', 'Bangla', 'Bangla');
    await choose(page, 'Fallback locale', 'English', 'English');
    const locales = page.getByRole('combobox', { name: 'Supported locales' });
    await locales.fill('Bangla');
    await page.getByRole('option', { name: 'Bangla' }).click();
    await choose(page, 'Application timezone', 'Asia/Dhaka', 'Asia/Dhaka');
    await saveGroup(page, 'localization', (body) => {
        expect(body.data.settings.locale.value).toBe('bn');
        expect(body.data.settings.fallback_locale.value).toBe('en');
        expect(body.data.settings.supported_locales.value).toEqual(expect.arrayContaining(['en', 'bn']));
        expect(body.data.settings.timezone.value).toBe('Asia/Dhaka');
    });
    await page.reload();
    await page.getByRole('tab', { name: 'Localization' }).click();
    await expect(page.getByLabel('Default locale')).toHaveValue('Bangla');
    await expect(page.getByLabel('Application timezone')).toHaveValue('Asia/Dhaka');
    const localizationRead = await readGroup(page, 'localization');
    expect(localizationRead.settings.locale.value).toBe('bn');
    expect(localizationRead.settings.supported_locales.value).toEqual(expect.arrayContaining(['en', 'bn']));
    expect(localizationRead.settings.timezone.value).toBe('Asia/Dhaka');

    // Date and time formats
    await page.getByRole('tab', { name: 'Date and Time Formats' }).click();
    await choose(page, 'Date format', '14/11/2026', '14/11/2026');
    await choose(page, 'Time format', '2:30 PM', '2:30 PM');
    await choose(page, 'Date and time format', '14 Nov 2026 2:30 PM', '14 Nov 2026 2:30 PM');
    await saveGroup(page, 'date_time', (body) => {
        expect(body.data.settings.date_format.value).toBe('d/m/Y');
        expect(body.data.settings.time_format.value).toBe('g:i A');
        expect(body.data.settings.date_time_format.value).toBe('d M Y g:i A');
    });
    await page.reload();
    await page.getByRole('tab', { name: 'Date and Time Formats' }).click();
    await expect(page.getByLabel('Date format')).toHaveValue('14/11/2026');
    const dateRead = await readGroup(page, 'date_time');
    expect(dateRead.settings.date_format.value).toBe('d/m/Y');
    expect(dateRead.settings.time_format.value).toBe('g:i A');

    // Currency
    await page.getByRole('tab', { name: 'Currency' }).click();
    await choose(page, 'Currency', 'Bangladeshi Taka', /Bangladeshi Taka/);
    await page.getByLabel('Currency symbol').fill('৳');
    await page.getByLabel('Decimal places').fill('3');
    await choose(page, 'Symbol position', 'After amount', 'After amount');
    await page.getByLabel('Decimal separator').fill(',');
    await page.getByLabel('Thousands separator').fill('.');
    await saveGroup(page, 'currency', (body) => {
        expect(body.data.settings.currency_code.value).toBe('BDT');
        expect(body.data.settings.decimal_places.value).toBe(3);
        expect(body.data.settings.symbol_position.value).toBe('after');
        expect(body.data.settings.decimal_separator.value).toBe(',');
        expect(body.data.settings.thousands_separator.value).toBe('.');
    });
    await page.reload();
    await page.getByRole('tab', { name: 'Currency' }).click();
    await expect(page.getByLabel('Decimal places')).toHaveValue('3');
    const currencyRead = await readGroup(page, 'currency');
    expect(currencyRead.settings.currency_code.value).toBe('BDT');
    expect(currencyRead.settings.currency_symbol.value).toBe('৳');

    // Appearance
    await page.getByRole('tab', { name: 'Appearance' }).click();
    await choose(page, 'Default theme', 'Dark', 'Dark');
    await page.getByLabel('Accent color').fill('#123abc');
    await saveGroup(page, 'appearance', (body) => {
        expect(body.data.settings.default_theme.value).toBe('dark');
        expect(body.data.settings.accent_color.value).toBe('#123abc');
    });
    await page.reload();
    await page.getByRole('tab', { name: 'Appearance' }).click();
    await expect(page.getByLabel('Accent color')).toHaveValue('#123abc');
    const appearanceRead = await readGroup(page, 'appearance');
    expect(appearanceRead.settings.default_theme.value).toBe('dark');

    // System (private setting group)
    await page.getByRole('tab', { name: 'System' }).click();
    await choose(page, 'Default page size', '50', '50');
    await saveGroup(page, 'system', (body) => expect(body.data.settings.default_page_size.value).toBe(50));
    await page.reload();
    await page.getByRole('tab', { name: 'System' }).click();
    await expect(page.getByLabel('Default page size')).toHaveValue('50');
    const systemRead = await readGroup(page, 'system');
    expect(systemRead.settings.default_page_size.value).toBe(50);

    // Required field rejected by the API and surfaced in the form.
    await page.getByRole('tab', { name: 'General' }).click();
    await page.getByLabel('Application name').fill('');
    const invalidUiResponsePromise = page.waitForResponse((response) =>
        response.url().endsWith('/api/v1/settings/general') && response.request().method() === 'PUT',
    );
    await page.getByRole('button', { name: 'Save changes' }).click();
    const invalidUiResponse = await invalidUiResponsePromise;
    expect(invalidUiResponse.status()).toBe(422);
    const invalidUiBody = await invalidUiResponse.json();
    expect(invalidUiBody.errors['settings.application_name']).toBeTruthy();
    await expect(page.locator('.mc-field__error').filter({ hasText: /required/i })).toBeVisible();
    await expect(page.getByText('Review the highlighted fields.')).toBeVisible();

    const invalidCases: Array<{ group: string; payload: unknown; key: string }> = [
        { group: 'general', payload: { settings: { application_name: 'x'.repeat(121) } }, key: 'settings.application_name' },
        { group: 'general', payload: { settings: { support_email: 'not-an-email' } }, key: 'settings.support_email' },
        { group: 'localization', payload: { settings: { timezone: 'Mars/Olympus' } }, key: 'settings.timezone' },
        { group: 'localization', payload: { settings: { supported_locales: [] } }, key: 'settings.supported_locales' },
        { group: 'date_time', payload: { settings: { date_format: 'unsupported-format' } }, key: 'settings.date_format' },
        { group: 'currency', payload: { settings: { decimal_places: 'many' } }, key: 'settings.decimal_places' },
        { group: 'currency', payload: { settings: { decimal_separator: '.', thousands_separator: '.' } }, key: 'settings.decimal_separator' },
        { group: 'appearance', payload: { settings: { default_theme: 'ultraviolet' } }, key: 'settings.default_theme' },
        { group: 'system', payload: { settings: { default_page_size: 37 } }, key: 'settings.default_page_size' },
        { group: 'general', payload: { settings: { application_name: appName, unsupported_field: 'x' } }, key: 'settings' },
        { group: 'general', payload: { settings: {} }, key: 'settings' },
    ];
    const validationEvidence: Array<{ group: string; status: number; key: string }> = [];
    for (const item of invalidCases) {
        const result = await request(page, `/api/v1/settings/${item.group}`, 'PUT', item.payload);
        expect(result.status, `${item.group} invalid input should return 422`).toBe(422);
        expect(result.body.errors[item.key], `${item.group} validation error key`).toBeTruthy();
        validationEvidence.push({ group: item.group, status: result.status, key: item.key });
    }
    expect(validationEvidence).toHaveLength(invalidCases.length);

    // Public endpoint must reflect public changes and omit the private System group.
    const publicSettings = await request(page, '/api/v1/settings/public');
    expect(publicSettings.status).toBe(200);
    expect(Object.keys(publicSettings.body.data)).toEqual(['general', 'branding', 'localization', 'date_time', 'currency', 'appearance']);
    expect(publicSettings.body.data.general.application_name).toBe(appName);
    expect(publicSettings.body.data.general.description).toBe(description);
    expect(publicSettings.body.data.localization.timezone).toBe('Asia/Dhaka');
    expect(publicSettings.body.data.currency.currency_code).toBe('BDT');
    expect(publicSettings.body.data.appearance.default_theme).toBe('dark');
    expect(publicSettings.body.data).not.toHaveProperty('system');
    expect(JSON.stringify(publicSettings.body.data).toLowerCase()).not.toMatch(/password|secret|token|credential/);

    await logout(page);
    await login(page, 'viewer');
    const viewerRead = await request(page, '/api/v1/settings');
    const viewerUpdate = await request(page, '/api/v1/settings/general', 'PUT', { settings: { application_name: 'Denied QA' } });
    expect(viewerRead.status).toBe(403);
    expect(viewerUpdate.status).toBe(403);
    const deniedPage = await page.goto('/admin/settings');
    expect(deniedPage?.status()).toBe(403);
    await expect(page.getByRole('button', { name: 'Save changes' })).toHaveCount(0);
});

test('public Settings endpoint is available anonymously and omits private groups', async ({ page }) => {
    await page.goto('/login');
    const result = await request(page, '/api/v1/settings/public');
    expect(result.status).toBe(200);
    expect(Object.keys(result.body.data)).toEqual(['general', 'branding', 'localization', 'date_time', 'currency', 'appearance']);
    expect(result.body.data).not.toHaveProperty('system');
    expect(JSON.stringify(result.body.data).toLowerCase()).not.toMatch(/password|secret|token|credential/);
});
