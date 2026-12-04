import { dialog, expect, navigateToUsers, test } from './support';

test('Phase 4C search naming and import modal focus management work end to end', async ({ page }) => {
    await navigateToUsers(page);

    const searchTrigger = page.getByRole('button', { name: 'Search pages' });
    await searchTrigger.click();
    const searchDialog = page.getByRole('dialog', { name: 'Search admin pages' });
    const searchInput = searchDialog.getByRole('searchbox', { name: 'Search admin pages' });
    await expect(searchInput).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(searchDialog).toBeHidden();
    await expect(searchTrigger).toBeFocused();

    const opener = page.getByRole('button', { name: 'Import Users' });
    await opener.click();
    const importDialog = dialog(page, 'Import users');
    await expect(importDialog).toBeFocused();
    await expect(page.locator('#master-core-auth')).toHaveJSProperty('inert', true);

    const first = importDialog.getByRole('button', { name: 'Close import dialog' });
    const last = importDialog.getByRole('button', { name: 'Close', exact: true });
    await first.focus();
    await page.keyboard.press('Shift+Tab');
    await expect(last).toBeFocused();
    await page.keyboard.press('Tab');
    await expect(first).toBeFocused();

    await page.keyboard.press('Escape');
    await expect(importDialog).toBeHidden();
    await expect(opener).toBeFocused();
    await expect(page.locator('#master-core-auth')).toHaveJSProperty('inert', false);
});
