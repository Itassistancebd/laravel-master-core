import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const mocks = vi.hoisted(() => ({
    permissions: vi.fn(), configure: vi.fn(), list: vi.fn(), catalog: vi.fn(), submit: vi.fn(), transition: vi.fn(), apiError: vi.fn(),
}));
vi.mock('@itassistance-bd/roles-permissions', () => ({ getCurrentPermissions: mocks.permissions }));
vi.mock('./api', () => ({
    configurePluginManagementApi: mocks.configure,
    listPluginPublications: mocks.list,
    listPlugins: mocks.catalog,
    submitPluginPublication: mocks.submit,
    transitionPluginPublication: mocks.transition,
    pluginApiError: mocks.apiError,
}));

import PluginPublicationsPage from './PluginPublicationsPage.vue';

const record = {
    id: '01JBM9V8S9CY7M4W9Z3K5T7VAA', request_id: '9ef6ab90-08bd-4ae4-bb7a-546265558287', plugin_id: 'com.example.demo',
    package_identity: 'example/master-core-plugin-demo', package_version: '1.0.0', content_sha256: 'a'.repeat(64),
    manifest_sha256: 'b'.repeat(64), binding_sha256: 'c'.repeat(64), publisher_id: 'example', key_id: 'key-1',
    signature_status: 'valid', publisher_trust_status: 'unavailable', compatibility_status: 'compatible', dependency_status: 'satisfied',
    manifest: {}, dependencies: [], permissions: [], status: 'submitted' as const, row_version: 1,
    submitted_by: { type: 'user', id: '7' }, submitted_at: '2026-11-28T10:00:00Z', review_started_at: null,
    created_at: '2026-11-28T10:00:00Z', updated_at: '2026-11-28T10:00:00Z', decisions: [],
};

describe('PluginPublicationsPage', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        mocks.permissions.mockResolvedValue(['view-plugin-management', 'view-plugin-publications', 'view-plugin-publication-history', 'review-plugin-publications']);
        mocks.list.mockResolvedValue({ submissions: [record], meta: { current_page: 1, last_page: 1, per_page: 20, total: 1 } });
        mocks.catalog.mockResolvedValue({ plugins: [], invalid_packages: null, summary: {}, meta: {} });
        mocks.apiError.mockImplementation((error: unknown) => ({ status: 503, message: error instanceof Error ? error.message : 'Unavailable' }));
    });

    it('renders actual publication records and permission-aware review actions', async () => {
        const wrapper = mount(PluginPublicationsPage);
        await flushPromises();
        expect(mocks.configure).toHaveBeenCalledWith('/api/v1/plugins');
        expect(wrapper.text()).toContain('com.example.demo');
        await wrapper.find('.mc-publications__list button').trigger('click');
        expect(wrapper.text()).toContain('example/master-core-plugin-demo');
        expect(wrapper.findAll('button').some((button) => button.text() === 'Start review')).toBe(true);
    });

    it('keeps an empty response distinct from a denied request', async () => {
        mocks.list.mockResolvedValueOnce({ submissions: [], meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 } });
        const empty = mount(PluginPublicationsPage);
        await flushPromises();
        expect(empty.text()).toContain('No publication submissions match these filters.');

        mocks.list.mockRejectedValueOnce(new Error('denied'));
        mocks.apiError.mockReturnValueOnce({ status: 403, message: 'forbidden' });
        const denied = mount(PluginPublicationsPage);
        await flushPromises();
        expect(denied.text()).toContain('does not have permission to view publication history');
    });
});
