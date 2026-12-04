import { expect, test, captureScreenshot, login, setViewport } from './support';

const widths = [320, 375, 390, 430, 768, 1024, 1440] as const;

test('Permissions page remains within the viewport at supported widths', async ({ page }, testInfo) => {
    await login(page, 'admin');
    const measurements: Array<{ width: number; document: number; body: number }> = [];

    for (const width of widths) {
        await setViewport(page, width, 1024);
        await page.goto('/app/permissions');
        await expect(page.getByRole('heading', { level: 1, name: 'Permissions' })).toBeVisible();
        await page.waitForLoadState('networkidle');

        const geometry = await page.evaluate(() => ({
            viewport: window.innerWidth,
            document: document.documentElement.scrollWidth,
            body: document.body.scrollWidth,
            overflowers: Array.from(document.querySelectorAll<HTMLElement>('body *'))
                .map((element) => ({ element, rect: element.getBoundingClientRect() }))
                .filter(({ element, rect }) => rect.width > 0 && (rect.right > window.innerWidth + 1 || element.scrollWidth > element.clientWidth + 2))
                .map(({ element, rect }) => ({ tag: element.tagName, className: String(element.className).slice(0, 100), right: Math.round(rect.right), width: Math.round(rect.width), scroll: element.scrollWidth, client: element.clientWidth }))
                .slice(0, 10),
        }));
        console.log(`Permissions viewport: ${JSON.stringify(geometry)}`);
        await captureScreenshot(page, testInfo, `permissions-overflow-${width}`);
        measurements.push({ width, document: geometry.document, body: geometry.body });
    }

    for (const measurement of measurements) {
        expect(measurement.document, `document width at ${measurement.width}px`).toBeLessThanOrEqual(measurement.width);
        expect(measurement.body, `body width at ${measurement.width}px`).toBeLessThanOrEqual(measurement.width);
    }
});
