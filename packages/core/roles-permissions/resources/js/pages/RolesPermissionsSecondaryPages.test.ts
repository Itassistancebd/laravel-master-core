import { flushPromises, mount } from '@vue/test-utils';
import { createMemoryHistory, createRouter } from 'vue-router';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import UserRolesPage from './UserRolesPage.vue';
import AccessDeniedPage from './AccessDeniedPage.vue';

const api = vi.hoisted(() => ({
    getUserRoles: vi.fn(),
    listRoles: vi.fn(),
    rolesPermissionsErrorMessage: vi.fn((error: unknown) => error instanceof Error ? error.message : 'Request failed.'),
    syncUserRoles: vi.fn(),
}));

vi.mock('../api', () => api);

const role = { id: 3, name: 'Support', role_key: 'support', guard_name: 'web', is_system: false, permissions_count: 2, members_count: 1, created_at: null };
const pageMeta = { current_page: 1, per_page: 100, total: 1, last_page: 1 };

async function mountRoute(path: string, component: typeof UserRolesPage | typeof AccessDeniedPage) {
    const router = createRouter({
        history: createMemoryHistory(),
        routes: [
            { path, component },
            { path: '/app/users/:user', component: { template: '<div>User details</div>' } },
            { path: '/app', component: { template: '<div>Dashboard</div>' } },
        ],
    });
    await router.push(path.replace(':user', '42'));
    await router.isReady();
    const wrapper = mount(component, { global: { plugins: [router] } });
    await flushPromises();

    return wrapper;
}

describe('Roles & Permissions secondary screens', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        api.getUserRoles.mockResolvedValue({ user: { id: 42, name: 'Morgan Lee', email: 'morgan@example.test' }, role_ids: [] });
        api.listRoles.mockResolvedValue({ roles: [role], meta: pageMeta });
        api.syncUserRoles.mockResolvedValue([role.id]);
    });

    it('shows assignment context and saves selected roles through the existing API', async () => {
        const wrapper = await mountRoute('/app/users/:user/roles', UserRolesPage);

        expect(wrapper.text()).toContain('Morgan Lee');
        expect(wrapper.text()).toContain('Role assignments');
        expect(api.getUserRoles).toHaveBeenCalledWith('42');
        expect(api.listRoles).toHaveBeenCalledWith({ per_page: 100 });

        await wrapper.get('input[type="checkbox"]').setValue(true);
        await wrapper.get('button').trigger('click');
        await flushPromises();

        expect(api.syncUserRoles).toHaveBeenCalledWith('42', [role.id]);
        expect(wrapper.text()).toContain('Role assignments saved.');
    });

    it('renders a recoverable load error instead of an empty assignment form', async () => {
        api.getUserRoles.mockRejectedValue(new Error('User could not be loaded.'));
        const wrapper = await mountRoute('/app/users/:user/roles', UserRolesPage);

        expect(wrapper.get('[role="alert"]').text()).toContain('User could not be loaded.');
        expect(wrapper.text()).not.toContain('Save assignments');
    });

    it('provides a dashboard return link on the access-denied screen', async () => {
        const wrapper = await mountRoute('/app/access-denied', AccessDeniedPage);

        expect(wrapper.get('h1').text()).toBe('Access unavailable');
        expect(wrapper.get('a[href="/app"]').text()).toBe('Return to dashboard');
    });
});
