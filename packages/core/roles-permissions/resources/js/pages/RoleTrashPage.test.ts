import { flushPromises, mount } from '@vue/test-utils';
import { defineComponent, h } from 'vue';
import { createMemoryHistory, createRouter } from 'vue-router';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import RoleTrashPage from './RoleTrashPage.vue';

const api = vi.hoisted(() => ({
    getCurrentPermissions: vi.fn(),
    listTrashedRoles: vi.fn(),
    restoreRole: vi.fn(),
    rolesPermissionsErrorMessage: vi.fn((error: unknown) => error instanceof Error ? error.message : 'Request failed.'),
}));

vi.mock('../api', () => api);

const trashedRole = { id: 7, name: 'Support', role_key: 'support', guard_name: 'web', is_system: false, permissions_count: 0, members_count: 0, created_at: null, deleted_at: '2026-11-20T10:30:00.000Z' };
const meta = { current_page: 1, per_page: 25, total: 1, last_page: 1 };
const DataTableStub = defineComponent({
    props: ['rows'],
    setup(props, { slots }) {
        return () => h('div', (props.rows as typeof trashedRole[]).map((row) => h('div', { key: row.id }, [
            h('span', row.name),
            ...(slots.actions?.({ row }) ?? []),
        ])));
    },
});

async function mountPage() {
    const router = createRouter({
        history: createMemoryHistory(),
        routes: [
            { path: '/app/roles/trash', component: RoleTrashPage },
            { path: '/app/roles', component: { template: '<div>All roles</div>' } },
            { path: '/app', component: { template: '<div>Workspace</div>' } },
        ],
    });
    await router.push('/app/roles/trash');
    await router.isReady();
    const wrapper = mount(RoleTrashPage, { global: { plugins: [router], stubs: { CoreDataTable: DataTableStub } } });
    await flushPromises();
    return wrapper;
}

describe('Role trash page', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        api.getCurrentPermissions.mockResolvedValue(['delete-roles']);
        api.listTrashedRoles.mockResolvedValue({ roles: [trashedRole], meta });
        api.restoreRole.mockResolvedValue({ ...trashedRole, deleted_at: null });
    });

    it('lists trashed roles and restores a role using the permission-checked API', async () => {
        const wrapper = await mountPage();
        expect(wrapper.get('h1').text()).toBe('Role Trash');
        expect(wrapper.get('a.mc-role-trash__back').text()).toContain('All roles');
        expect(api.listTrashedRoles).toHaveBeenCalledWith({ search: '', page: 1, per_page: 25, sort_by: 'name', sort_direction: 'asc' });

        await wrapper.get('button[aria-label="Restore Support"]').trigger('click');
        await flushPromises();

        expect(api.restoreRole).toHaveBeenCalledWith(7);
        expect(wrapper.text()).toContain('Support restored.');
        expect(api.listTrashedRoles).toHaveBeenCalledTimes(2);
        wrapper.unmount();
    });

    it('does not show trash data controls when the current user lacks delete-roles', async () => {
        api.getCurrentPermissions.mockResolvedValue(['view-roles']);
        const wrapper = await mountPage();

        expect(wrapper.get('[role="alert"]').text()).toContain('do not have permission');
        expect(wrapper.find('form[role="search"]').exists()).toBe(false);
        expect(api.listTrashedRoles).not.toHaveBeenCalled();
        wrapper.unmount();
    });
});
