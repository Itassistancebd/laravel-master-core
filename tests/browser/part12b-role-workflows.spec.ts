import { expect, login, logout, test } from './support';

type ApiResult = { status: number; body: any };

async function api(page: import('@playwright/test').Page, path: string, method = 'GET', payload?: unknown): Promise<ApiResult> {
    return page.evaluate(async ({ path, method, payload }) => {
        await fetch('/sanctum/csrf-cookie', { credentials: 'include' });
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
        try { body = await response.json(); } catch { /* Keep status evidence for non-JSON responses. */ }
        return { status: response.status, body };
    }, { path, method, payload });
}

test('authenticated role CRUD, permission assignment, validation, authorization and trash lifecycle', async ({ page }) => {
    test.setTimeout(180_000);
    const initialName = `Part12B Role ${Date.now()}`;
    const updatedName = `${initialName} Updated`;

    await login(page, 'admin');

    let catalog = await api(page, '/api/v1/roles-permissions/permissions?per_page=100');
    expect(catalog.status).toBe(200);
    let permission = catalog.body.data.find((item: { name: string }) => item.name === 'view-users');
    if (!permission) {
        // Fresh isolated databases have no materialized catalog rows; verify the code-owned ability first.
        const available = await api(page, '/api/v1/roles-permissions/permissions/available');
        expect(available.status).toBe(200);
        expect(available.body.data.some((item: { name: string }) => item.name === 'view-users')).toBe(true);
        const materialized = await api(page, '/api/v1/roles-permissions/permissions', 'POST', { name: 'view-users' });
        expect(materialized.status).toBe(201);
        catalog = await api(page, '/api/v1/roles-permissions/permissions?per_page=100');
        permission = catalog.body.data.find((item: { name: string }) => item.name === 'view-users');
    }
    expect(permission, 'reuse the existing view-users catalog record').toBeTruthy();

    const missingName = await api(page, '/api/v1/roles-permissions/roles', 'POST', {});
    expect(missingName.status).toBe(422);
    const created = await api(page, '/api/v1/roles-permissions/roles', 'POST', { name: initialName });
    expect(created.status).toBe(201);
    const roleId = created.body.data.id as number;
    expect(created.body.data.name).toBe(initialName);

    const duplicate = await api(page, '/api/v1/roles-permissions/roles', 'POST', { name: initialName });
    expect(duplicate.status).toBe(422);
    const details = await api(page, `/api/v1/roles-permissions/roles/${roleId}`);
    expect(details.status).toBe(200);
    expect(details.body.data.name).toBe(initialName);

    const renamed = await api(page, `/api/v1/roles-permissions/roles/${roleId}`, 'PUT', { name: updatedName });
    expect(renamed.status).toBe(200);
    expect(renamed.body.data.name).toBe(updatedName);

    const malformed = await api(page, `/api/v1/roles-permissions/roles/${roleId}/permissions`, 'PUT', {});
    expect(malformed.status).toBe(422);
    const invalidIds = await api(page, `/api/v1/roles-permissions/roles/${roleId}/permissions`, 'PUT', { permission_ids: [999999999] });
    expect(invalidIds.status).toBe(422);
    const assigned = await api(page, `/api/v1/roles-permissions/roles/${roleId}/permissions`, 'PUT', { permission_ids: [permission.id] });
    expect(assigned.status).toBe(200);
    expect(assigned.body.data.permission_ids).toContain(permission.id);

    await page.goto(`/app/roles/${roleId}/edit`);
    await expect(page.getByRole('heading', { name: 'Edit Role' })).toBeVisible();
    await expect(page.getByRole('textbox', { name: 'Name', exact: true })).toHaveValue(updatedName);
    await expect(page.getByRole('checkbox', { name: 'view-users', exact: true })).toBeChecked();
    await page.reload();
    await expect(page.getByRole('textbox', { name: 'Name', exact: true })).toHaveValue(updatedName);
    await expect(page.getByRole('checkbox', { name: 'view-users', exact: true })).toBeChecked();

    const readBack = await api(page, `/api/v1/roles-permissions/roles/${roleId}`);
    expect(readBack.status).toBe(200);
    expect(readBack.body.data.name).toBe(updatedName);
    expect(readBack.body.data.permission_ids).toContain(permission.id);

    const revoked = await api(page, `/api/v1/roles-permissions/roles/${roleId}/permissions`, 'PUT', { permission_ids: [] });
    expect(revoked.status).toBe(200);
    expect(revoked.body.data.permission_ids).toEqual([]);
    const afterRevoke = await api(page, `/api/v1/roles-permissions/roles/${roleId}`);
    expect(afterRevoke.body.data.permission_ids).toEqual([]);

    const deleted = await api(page, `/api/v1/roles-permissions/roles/${roleId}`, 'DELETE');
    expect(deleted.status).toBe(200);
    const activeList = await api(page, `/api/v1/roles-permissions/roles?search=${encodeURIComponent(updatedName)}`);
    expect(activeList.status).toBe(200);
    expect(activeList.body.data).toHaveLength(0);
    const trash = await api(page, `/api/v1/roles-permissions/roles/trash?search=${encodeURIComponent(updatedName)}`);
    expect(trash.status).toBe(200);
    expect(trash.body.data.some((item: { id: number }) => item.id === roleId)).toBe(true);
    const restored = await api(page, `/api/v1/roles-permissions/roles/${roleId}/restore`, 'POST');
    expect(restored.status).toBe(200);
    expect(restored.body.data.name).toBe(updatedName);
    const restoredList = await api(page, `/api/v1/roles-permissions/roles?search=${encodeURIComponent(updatedName)}`);
    expect(restoredList.body.data.some((item: { id: number }) => item.id === roleId)).toBe(true);

    await logout(page);
    await login(page, 'viewer');
    const viewerCreate = await api(page, '/api/v1/roles-permissions/roles', 'POST', { name: `Denied ${Date.now()}` });
    const viewerRead = await api(page, `/api/v1/roles-permissions/roles/${roleId}`);
    const viewerUpdate = await api(page, `/api/v1/roles-permissions/roles/${roleId}`, 'PUT', { name: `Denied ${Date.now()}` });
    const viewerAssignment = await api(page, `/api/v1/roles-permissions/roles/${roleId}/permissions`, 'PUT', { permission_ids: [] });
    const viewerDelete = await api(page, `/api/v1/roles-permissions/roles/${roleId}`, 'DELETE');
    expect([viewerCreate.status, viewerRead.status, viewerUpdate.status, viewerAssignment.status, viewerDelete.status]).toEqual([403, 403, 403, 403, 403]);

    await page.goto('/app/roles');
    await expect(page.getByRole('heading', { name: 'Access unavailable' })).toBeVisible();
});
