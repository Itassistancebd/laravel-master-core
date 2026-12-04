import { flushPromises, mount } from '@vue/test-utils';
import { createMemoryHistory, createRouter } from 'vue-router';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import UserFormPage from './UserFormPage.vue';

const api = vi.hoisted(() => ({
    createUser: vi.fn(),
    getCapabilities: vi.fn(),
    getUser: vi.fn(),
    updateUser: vi.fn(),
    userApiErrorMessage: vi.fn(() => 'Request failed.'),
    userApiValidationErrors: vi.fn(() => ({})),
}));
const rolesApi = vi.hoisted(() => ({ listRoles: vi.fn(), syncUserRoles: vi.fn() }));

vi.mock('../api', () => api);
vi.mock('@itassistance-bd/roles-permissions', () => rolesApi);

const user = {
    id: 7,
    name: 'Ada Lovelace',
    email: 'ada@example.test',
    email_verified_at: null,
    is_active: true,
    created_at: '2026-01-01T00:00:00Z',
    deleted_at: null,
};

function deferred<T>() {
    let resolve!: (value: T) => void;
    let reject!: (reason?: unknown) => void;
    const promise = new Promise<T>((resolvePromise, rejectPromise) => {
        resolve = resolvePromise;
        reject = rejectPromise;
    });
    return { promise, resolve, reject };
}

async function mountEditPage() {
    const router = createRouter({
        history: createMemoryHistory(),
        routes: [
            { path: '/app/users/:user/edit', component: UserFormPage },
            { path: '/app/users/:user', component: { template: '<div>User details</div>' } },
            { path: '/app/users', component: { template: '<div>Users</div>' } },
        ],
    });
    await router.push('/app/users/7/edit');
    await router.isReady();
    const wrapper = mount(UserFormPage, { global: { plugins: [router] } });
    return { wrapper, router };
}

describe('UserFormPage edit workflow', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        api.userApiErrorMessage.mockReturnValue('Request failed.');
        api.userApiValidationErrors.mockReturnValue({});
    });

    it('keeps fields disabled until the record loads, then submits and shows success after the updated response', async () => {
        const load = deferred<typeof user>();
        const save = deferred<typeof user>();
        api.getUser.mockReturnValue(load.promise);
        api.updateUser.mockReturnValue(save.promise);
        const { wrapper } = await mountEditPage();
        const name = wrapper.get('input[name="name"]');
        const email = wrapper.get('input[name="email"]');

        expect(name.element).toHaveProperty('disabled', true);
        expect(email.element).toHaveProperty('disabled', true);

        load.resolve(user);
        await flushPromises();
        expect((name.element as HTMLInputElement).value).toBe(user.name);
        expect(name.element).toHaveProperty('disabled', false);

        await name.setValue('Ada Byron');
        await email.setValue('ada.byron@example.test');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(api.updateUser).toHaveBeenCalledWith('7', { name: 'Ada Byron', email: 'ada.byron@example.test' });
        expect(wrapper.text()).not.toContain('User details updated.');

        save.resolve({ ...user, name: 'Ada Byron', email: 'ada.byron@example.test' });
        await flushPromises();

        expect(wrapper.text()).toContain('User details updated.');
    });

    it('does not show a success toast when the update request fails', async () => {
        api.getUser.mockResolvedValue(user);
        api.updateUser.mockRejectedValue(new Error('Update rejected.'));
        const { wrapper } = await mountEditPage();
        await flushPromises();

        await wrapper.get('input[name="name"]').setValue('Ada Byron');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(wrapper.text()).not.toContain('User details updated.');
        expect(wrapper.get('[role="alert"]').text()).toContain('Request failed.');
    });
});
