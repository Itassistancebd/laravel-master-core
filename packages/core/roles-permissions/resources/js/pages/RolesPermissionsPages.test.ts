import { flushPromises, mount } from '@vue/test-utils';
import { defineComponent, h } from 'vue';
import { createMemoryHistory, createRouter } from 'vue-router';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import RolesPage from './RolesPage.vue';
import PermissionsPage from './PermissionsPage.vue';

const api = vi.hoisted(() => ({
    dashboardGet: vi.fn(),
    getCurrentPermissions: vi.fn(),
    listRoles: vi.fn(),
    listPermissions: vi.fn(),
    availablePermissions: vi.fn(),
    rolesPermissionsErrorMessage: vi.fn((error: unknown) => error instanceof Error ? error.message : 'Request failed.'),
    rolesPermissionsValidationErrors: vi.fn(() => ({})),
    createRole: vi.fn(),
    updateRole: vi.fn(),
    getRole: vi.fn(),
    syncRolePermissions: vi.fn(),
    deleteRole: vi.fn(),
    bulkDeleteRoles: vi.fn(),
    materializePermission: vi.fn(),
    updatePermission: vi.fn(),
}));

vi.mock('../api', () => api);
vi.mock('axios', () => ({ default: { get: api.dashboardGet } }));

const role = { id: 1, name: 'Support', role_key: 'support', guard_name: 'web', is_system: false, permissions_count: 1, members_count: 2, created_at: null };
const permission = { id: 1, name: 'view-users', group_name: 'Users', description: 'View users', guard_name: 'web', is_system: true, is_registered: true, roles_count: 1 };
const rolePermission = { id: 2, name: 'edit-roles', group_name: 'Roles', description: 'Edit role assignments', guard_name: 'web', is_system: true, is_registered: true, roles_count: 0 };
const pageMeta = { current_page: 1, per_page: 25, total: 1, last_page: 1 };

const DataTableStub = defineComponent({
    props: ['rows', 'error'],
    setup(props, { slots }) {
        return () => h('div', [
            props.error ? h('p', { role: 'alert' }, String(props.error)) : null,
            ...(props.rows as Array<{ id: number; name: string }>).map((row) => h('div', { key: row.id, class: 'test-row' }, [
                h('span', row.name),
                ...(slots.actions?.({ row }) ?? []),
            ])),
        ]);
    },
});

async function mountPage(component: typeof RolesPage | typeof PermissionsPage, attachTo?: HTMLElement, path?: string) {
    const placeholder = { template: '<div />' };
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component }] });
    router.addRoute({ path: '/app', component: placeholder });
    router.addRoute({ path: '/app/roles', component: placeholder });
    router.addRoute({ path: '/app/roles/create', component: placeholder });
    router.addRoute({ path: '/app/roles/:roleId/edit', component: placeholder });
    router.addRoute({ path: '/app/roles/:roleId', component: placeholder });
    router.addRoute({ path: '/app/permissions', component: placeholder });
    await router.push(path ?? (component === RolesPage ? '/app/roles' : '/app/permissions'));
    await router.isReady();
    const wrapper = mount(component, { attachTo, global: { plugins: [router], stubs: { CoreDataTable: DataTableStub } } });
    await flushPromises();

    return wrapper;
}

describe('Roles & Permissions page capabilities', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        api.getCurrentPermissions.mockResolvedValue(['view-roles', 'view-permissions']);
        api.listRoles.mockResolvedValue({ roles: [role], meta: pageMeta });
        api.listPermissions.mockResolvedValue({ permissions: [permission], meta: pageMeta, groups: ['Users'] });
        api.availablePermissions.mockResolvedValue([]);
        api.dashboardGet.mockResolvedValue({ data: { data: { metrics: { users: 1, roles: 2, permissions: 1 } } } });
    });

    it('hides role mutation actions when the user has view access only', async () => {
        api.getCurrentPermissions.mockResolvedValue(['view-roles']);
        const wrapper = await mountPage(RolesPage);
        expect(wrapper.find('[aria-label="View Support"]').exists()).toBe(true);
        expect(wrapper.find('[aria-label="Edit Support"]').exists()).toBe(false);
        expect(wrapper.find('[aria-label="Move Support to trash"]').exists()).toBe(false);
        expect(wrapper.text()).not.toContain('Create Role');
        expect(api.listPermissions).not.toHaveBeenCalled();
        wrapper.unmount();
    });

    it('shows role actions only for the corresponding registered abilities', async () => {
        api.getCurrentPermissions.mockResolvedValue(['view-roles', 'view-permissions', 'create-roles', 'edit-roles', 'delete-roles']);
        const wrapper = await mountPage(RolesPage);

        expect(wrapper.text()).toContain('New Role');
        expect(wrapper.get('[aria-label="Edit Support"]').attributes('href')).toBe('/app/roles/1/edit');
        expect(wrapper.find('[aria-label="Move Support to trash"]').exists()).toBe(true);
        wrapper.unmount();
    });

    it('exposes role row actions as keyboard-accessible links and buttons', async () => {
        api.getCurrentPermissions.mockResolvedValue(['view-roles', 'view-permissions', 'edit-roles', 'delete-roles']);
        const wrapper = await mountPage(RolesPage);
        const view = wrapper.get('[aria-label="View Support"]');
        const edit = wrapper.get('[aria-label="Edit Support"]');
        const trash = wrapper.get('[aria-label="Move Support to trash"]');
        expect(view.element.tagName).toBe('A');
        expect(edit.element.tagName).toBe('A');
        expect(trash.element.tagName).toBe('BUTTON');
        expect(document.body.querySelector('[role="menu"]')).toBeNull();
        wrapper.unmount();
    });

    it('opens the role details route from the row View link', async () => {
        const wrapper = await mountPage(RolesPage);
        expect(wrapper.get('[aria-label="View Support"]').attributes('href')).toBe('/app/roles/1');
        expect(wrapper.find('[aria-haspopup="menu"]').exists()).toBe(false);
        wrapper.unmount();
    });

    it('opens Edit on its own route and submits a selected grant through the supported role API', async () => {
        api.getCurrentPermissions.mockResolvedValue(['view-roles', 'edit-roles', 'view-permissions']);
        api.listPermissions.mockResolvedValue({ permissions: [permission, rolePermission], meta: pageMeta, groups: ['Roles', 'Users'] });
        api.getRole.mockResolvedValue({ ...role, permission_ids: [] });
        api.updateRole.mockResolvedValue(role);
        api.syncRolePermissions.mockResolvedValue(undefined);
        const wrapper = await mountPage(RolesPage, undefined, `/app/roles/${role.id}/edit`);
        expect(wrapper.find('.mc-roles-page__roles-panel').exists()).toBe(false);
        expect(wrapper.get('h1').text()).toBe('Edit Role');
        expect(wrapper.findAll('.mc-roles-page__permission-group legend').map((legend) => legend.element.querySelector('span')?.textContent?.trim())).toEqual(['Roles', 'Users']);
        await wrapper.get('#role-permission-1').setValue(true);
        await wrapper.findAll('form')[0].trigger('submit');
        await flushPromises();

        expect(api.getRole).toHaveBeenCalledWith(role.id);
        expect(api.syncRolePermissions).toHaveBeenCalledWith(role.id, [permission.id]);
        expect(wrapper.text()).toContain('Role updated.');
        expect(wrapper.find('.mc-roles-page__workspace--list').exists()).toBe(true);
    });

    it('shows role permissions as accessible checkboxes grouped by permission category', async () => {
        api.getCurrentPermissions.mockResolvedValue(['view-roles', 'create-roles', 'edit-roles', 'view-permissions']);
        api.listPermissions.mockResolvedValue({ permissions: [permission, rolePermission], meta: pageMeta, groups: ['Users', 'Roles'] });
        const wrapper = await mountPage(RolesPage, undefined, '/app/roles/create');

        expect(wrapper.get('#role-name-section-title').text()).toBe('Role Name');
        expect(wrapper.get('#role-permissions-section-title').text()).toBe('Permissions');
        expect(wrapper.findAll('.mc-roles-page__permission-group legend').map((legend) => ({
            group: legend.element.querySelector('span')?.textContent?.trim(),
            selection: legend.element.querySelector('small')?.textContent?.trim(),
        }))).toEqual([
            { group: 'Roles', selection: '0 of 1 selected' },
            { group: 'Users', selection: '0 of 1 selected' },
        ]);
        expect(wrapper.get('#role-permission-1').attributes('aria-label')).toBe('view-users');
        expect(wrapper.get('#role-permission-2').attributes('aria-label')).toBe('edit-roles');

        await wrapper.get('#role-permission-2').setValue(true);
        expect(wrapper.text()).toContain('1 selected');
        expect(wrapper.text()).toContain('edit-roles');
        wrapper.unmount();
    });

    it('shows a system role as view-only even when the operator can edit ordinary roles', async () => {
        api.getCurrentPermissions.mockResolvedValue(['view-roles', 'edit-roles', 'view-permissions']);
        const systemRole = { ...role, name: 'Core Super Admin', role_key: 'core-super-admin', is_system: true };
        api.listRoles.mockResolvedValue({ roles: [systemRole], meta: pageMeta });
        api.getRole.mockResolvedValue({ ...systemRole, permission_ids: [permission.id] });
        const wrapper = await mountPage(RolesPage, undefined, `/app/roles/${systemRole.id}`);

        expect(wrapper.get('h1').text()).toBe('Role Details');
        expect(wrapper.text()).toContain('view-users');
        expect((wrapper.get('#role-permission-1').element as HTMLInputElement).disabled).toBe(true);
    });

    it('opens create on a dedicated route and keeps the roles table full width on the index', async () => {
        api.getCurrentPermissions.mockResolvedValue(['view-roles', 'create-roles']);
        const wrapper = await mountPage(RolesPage);

        expect(wrapper.find('.mc-roles-page__workspace--list').exists()).toBe(true);
        expect(wrapper.find('.mc-roles-page__create-panel').exists()).toBe(false);
        const newRole = wrapper.findAll('button').find((button) => button.text().includes('New Role'));
        expect(newRole).toBeDefined();
        await newRole!.trigger('click');
        await flushPromises();

        expect(wrapper.get('h1').text()).toBe('Create Role');
        const backLink = wrapper.get('.mc-roles-page__back-link');
        expect(backLink.text()).toContain('Back to Roles');
        expect(backLink.attributes('href')).toBe('/app/roles');
        expect(backLink.get('svg').attributes('aria-hidden')).toBe('true');
        expect(wrapper.find('.mc-roles-page__roles-panel').exists()).toBe(false);
        expect(wrapper.find('.mc-roles-page__create-panel').exists()).toBe(true);
        wrapper.unmount();
    });

    it('loads the role response envelope with an omitted blank search and preserves typed search', async () => {
        const wrapper = await mountPage(RolesPage);
        expect(wrapper.findAll('.test-row').map((row) => row.text())[0]).toContain('Support');
        expect(api.listRoles).toHaveBeenCalledWith(expect.objectContaining({ search: '' }));

        await wrapper.get('#role-search').setValue('Support');
        await wrapper.get('form[role="search"]').trigger('submit');
        await flushPromises();
        expect(api.listRoles).toHaveBeenLastCalledWith(expect.objectContaining({ search: 'Support' }));
    });

    it('renders a backend 403 response as an authorization error instead of exposing actions', async () => {
        api.getCurrentPermissions.mockResolvedValue(['view-roles']);
        api.listRoles.mockRejectedValue(new Error('Forbidden: view-roles was revoked.'));
        const wrapper = await mountPage(RolesPage);

        expect(wrapper.get('[role="alert"]').text()).toContain('Forbidden');
        expect(wrapper.text()).not.toContain('Create Role');
        expect(wrapper.text()).not.toContain('Edit');
    });

    it('hides permission catalog mutations without manage-permissions', async () => {
        api.getCurrentPermissions.mockResolvedValue(['view-permissions']);
        const wrapper = await mountPage(PermissionsPage);

        expect(wrapper.text()).toContain('view-users');
        expect(wrapper.text()).not.toContain('Add to permission catalog');
        expect(wrapper.text()).not.toContain('Edit details');
        expect(api.availablePermissions).not.toHaveBeenCalled();
        expect(wrapper.text()).not.toContain('No unmaterialized registered abilities remain.');
    });

    it('uses the Roles page hierarchy and calculates permission metrics from catalog records', async () => {
        api.getCurrentPermissions.mockResolvedValue(['view-permissions', 'manage-permissions']);
        api.listPermissions.mockResolvedValue({
            permissions: [permission, rolePermission],
            meta: { current_page: 1, per_page: 100, total: 2, last_page: 1 },
            groups: ['Roles', 'Users'],
        });
        api.availablePermissions.mockResolvedValue([
            { name: 'create-users', group_name: 'Users', description: 'Create users' },
        ]);
        const wrapper = await mountPage(PermissionsPage);

        expect(wrapper.get('[aria-label="Breadcrumb"]').text()).toContain('Workspace');
        expect(wrapper.get('h1').text()).toBe('Permissions');
        expect(wrapper.findAll('.mc-permissions-page__metric')).toHaveLength(4);
        expect(wrapper.findAll('.mc-permissions-page__panel')).toHaveLength(1);
        expect(wrapper.findAll('.mc-permissions-page__metric-value').map((value) => value.text())).toEqual(['2', '3', '1', '1']);
        expect(wrapper.find('[aria-label="Refresh permissions"]').exists()).toBe(true);
        expect(wrapper.text()).toContain('Add to permission catalog');
        wrapper.unmount();
    });

    it('shows the Roles-style permission export and registered-permission import actions', async () => {
        api.getCurrentPermissions.mockResolvedValue(['view-permissions', 'manage-permissions']);
        api.availablePermissions.mockResolvedValue([{ name: 'create-users', group_name: 'Users', description: 'Create users' }]);
        const wrapper = await mountPage(PermissionsPage);

        expect(wrapper.get('.mc-permissions-page__header-actions').text()).toContain('Export All');
        expect(wrapper.get('.mc-permissions-page__header-actions').text()).toContain('Import new');
        expect(wrapper.get('[aria-label="Choose a permissions CSV file"]').attributes('accept')).toContain('.csv');
        wrapper.unmount();
    });

    it('imports only code-registered, unmaterialized permission names from CSV', async () => {
        api.getCurrentPermissions.mockResolvedValue(['view-permissions', 'manage-permissions']);
        api.availablePermissions.mockResolvedValue([{ name: 'create-users', group_name: 'Users', description: 'Create users' }]);
        api.materializePermission.mockResolvedValue(permission);
        const wrapper = await mountPage(PermissionsPage);
        const fileInput = wrapper.get('[aria-label="Choose a permissions CSV file"]');
        Object.defineProperty(fileInput.element, 'files', { configurable: true, value: [{ text: async () => 'Name,Group\ncreate-users,Users' }] });

        await fileInput.trigger('change');
        await flushPromises();

        expect(api.materializePermission).toHaveBeenCalledTimes(1);
        expect(api.materializePermission).toHaveBeenCalledWith('create-users');
        expect(wrapper.get('.mc-toast').text()).toContain('1 registered permission imported.');
        wrapper.unmount();
    });

    it('rejects permission CSV names that are not in the registered code abilities', async () => {
        api.getCurrentPermissions.mockResolvedValue(['view-permissions', 'manage-permissions']);
        api.availablePermissions.mockResolvedValue([{ name: 'create-users', group_name: 'Users', description: 'Create users' }]);
        const wrapper = await mountPage(PermissionsPage);
        const fileInput = wrapper.get('[aria-label="Choose a permissions CSV file"]');
        Object.defineProperty(fileInput.element, 'files', { configurable: true, value: [{ text: async () => 'Permission\ncustom-admin' }] });

        await fileInput.trigger('change');
        await flushPromises();

        expect(api.materializePermission).not.toHaveBeenCalled();
        expect(wrapper.get('.mc-toast').text()).toContain('Only registered, unmaterialized abilities can be imported.');
        wrapper.unmount();
    });

    it('loads the permission data envelope and applies the selected group filter', async () => {
        const wrapper = await mountPage(PermissionsPage);
        expect(wrapper.findAll('.test-row').map((row) => row.text())).toEqual(['view-users']);
        expect(api.listPermissions).toHaveBeenCalledWith(expect.objectContaining({ search: '', group: undefined }));

        await wrapper.get('select').setValue('Users');
        await flushPromises();
        expect(api.listPermissions).toHaveBeenLastCalledWith(expect.objectContaining({ group: 'Users' }));
    });

    it('shows permission catalog actions to a manager and renders API 403 failures', async () => {
        api.getCurrentPermissions.mockResolvedValue(['view-permissions', 'manage-permissions']);
        const manager = await mountPage(PermissionsPage);
        expect(manager.text()).toContain('Add to permission catalog');
        expect(manager.text()).toContain('Edit details');
        manager.unmount();

        api.listPermissions.mockRejectedValue(new Error('Forbidden: permission catalog access was revoked.'));
        const wrapper = await mountPage(PermissionsPage);
        expect(wrapper.get('[role="alert"]').text()).toContain('Forbidden');
    });

    it('renders registered code abilities in the manager selector separately from database catalog rows', async () => {
        api.getCurrentPermissions.mockResolvedValue(['view-permissions', 'manage-permissions']);
        api.availablePermissions.mockResolvedValue([
            { name: 'edit-users', group_name: 'Users', description: 'Edit users' },
            { name: 'view-roles', group_name: 'Roles', description: 'View roles' },
        ]);
        const wrapper = await mountPage(PermissionsPage);

        const options = wrapper.findAll('select option').map((option) => option.text());
        expect(options).toContain('edit-users — Users');
        expect(options).toContain('view-roles — Roles');
        expect(wrapper.findAll('.test-row').map((row) => row.text())[0]).toContain('view-users');
        expect(api.materializePermission).not.toHaveBeenCalled();
    });

    it('materializes only the selected registered ability and reloads the database catalog after success', async () => {
        api.getCurrentPermissions.mockResolvedValue(['view-permissions', 'manage-permissions']);
        api.availablePermissions.mockResolvedValue([{ name: 'view-users', group_name: 'Users', description: 'View users' }]);
        api.listPermissions
            .mockResolvedValueOnce({ permissions: [], meta: pageMeta, groups: [] })
            .mockResolvedValueOnce({ permissions: [permission], meta: pageMeta, groups: ['Users'] });
        api.materializePermission.mockResolvedValue(permission);
        const wrapper = await mountPage(PermissionsPage);

        await wrapper.findAll('button').find((button) => button.text() === 'Add to permission catalog')!.trigger('click');
        await flushPromises();

        expect(api.materializePermission).toHaveBeenCalledWith('view-users');
        expect(api.materializePermission).toHaveBeenCalledTimes(1);
        expect(api.listPermissions).toHaveBeenCalledTimes(4);
        expect(wrapper.findAll('.test-row').map((row) => row.text())[0]).toContain('view-users');
    });
});
