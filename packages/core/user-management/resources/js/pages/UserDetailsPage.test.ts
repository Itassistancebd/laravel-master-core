import { flushPromises, mount } from '@vue/test-utils';
import { createMemoryHistory, createRouter } from 'vue-router';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import UserDetailsPage from './UserDetailsPage.vue';

const api = vi.hoisted(() => ({
    getCapabilities: vi.fn(),
    getUser: vi.fn(),
    resendVerification: vi.fn(),
    sendPasswordReset: vi.fn(),
    trashUser: vi.fn(),
    updateUserStatus: vi.fn(),
    userApiErrorMessage: vi.fn(() => 'Request failed.'),
}));
const rolesApi = vi.hoisted(() => ({ getUserRoles: vi.fn() }));

vi.mock('../api', () => api);
vi.mock('@itassistance-bd/roles-permissions', () => rolesApi);

const user = {
    id: 7,
    name: 'Ada Lovelace',
    email: 'ada@example.test',
    email_verified_at: '2026-01-02T00:00:00Z',
    is_active: true,
    created_at: '2026-01-01T00:00:00Z',
    deleted_at: null,
};

async function mountPage() {
    const router = createRouter({
        history: createMemoryHistory(),
        routes: [{ path: '/app/users/:user', component: UserDetailsPage }],
    });
    await router.push('/app/users/7');
    await router.isReady();
    const wrapper = mount(UserDetailsPage, { global: { plugins: [router] } });
    await flushPromises();
    return wrapper;
}

describe('UserDetailsPage', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        api.getCapabilities.mockResolvedValue({
            view: true, create: true, update: true, status: true, delete: true, restore: true,
            force_delete: true, password_reset: true, verification: true, manage: false,
            manage_roles: true, export: true, import: true,
        });
        api.getUser.mockResolvedValue(user);
        rolesApi.getUserRoles.mockResolvedValue({
            user: { id: user.id, name: user.name, email: user.email },
            role_ids: [2],
            roles: [{ id: 2, name: 'Operations Manager', role_key: 'operations-manager' }],
            effective_permissions: [],
        });
    });

    it('shows the identity, real assigned roles, and permission-gated actions', async () => {
        const wrapper = await mountPage();

        expect(wrapper.find('[aria-label="User identity"]').text()).toContain('Ada Lovelace');
        expect(wrapper.find('.mc-users-page__role-list').text()).toContain('Operations Manager');
        expect(wrapper.get('a[href="/app/users/7/edit"]').text()).toBe('Edit user');
        expect(wrapper.get('a[href="/app/users/7/roles"]').text()).toBe('Manage roles');
        expect(wrapper.get('[aria-label="Breadcrumb"]').text()).toContain('User details');
    });

    it('does not request or expose role data when role management is not authorized', async () => {
        api.getCapabilities.mockResolvedValue({
            view: true, create: false, update: false, status: false, delete: false, restore: false,
            force_delete: false, password_reset: false, verification: false, manage: false,
            manage_roles: false, export: false, import: false,
        });
        const wrapper = await mountPage();

        expect(rolesApi.getUserRoles).not.toHaveBeenCalled();
        expect(wrapper.find('.mc-users-page__role-list').exists()).toBe(false);
        expect(wrapper.find('a[href="/app/users/7/roles"]').exists()).toBe(false);
    });
});
