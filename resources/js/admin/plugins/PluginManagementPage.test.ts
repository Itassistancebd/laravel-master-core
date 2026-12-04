import { flushPromises, mount } from '@vue/test-utils';
import { reactive } from 'vue';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const mocks = vi.hoisted(() => ({
    getCurrentPermissions: vi.fn(), configure: vi.fn(), listPlugins: vi.fn(), listInstalled: vi.fn(),
    getPlugin: vi.fn(), getConfiguration: vi.fn(), getContributions: vi.fn(), getAuditTimeline: vi.fn(), install: vi.fn(), save: vi.fn(),
    apiError: vi.fn(),
    route: { params: {} as Record<string, string> }, push: vi.fn(),
}));
vi.mock('@itassistance-bd/roles-permissions', () => ({ getCurrentPermissions: mocks.getCurrentPermissions }));
vi.mock('vue-router', () => ({
    RouterLink: { template: '<a :href="to"><slot /></a>', props: ['to'] },
    useRoute: () => reactive(mocks.route),
    useRouter: () => ({ push: mocks.push }),
}));
vi.mock('./api', () => ({
    configurePluginManagementApi: mocks.configure, listPlugins: mocks.listPlugins,
    listInstalledPlugins: mocks.listInstalled, getPlugin: mocks.getPlugin,
    getPluginConfiguration: mocks.getConfiguration, getPluginContributions: mocks.getContributions,
    getPluginAuditEvents: mocks.getAuditTimeline,
    requestPluginInstallation: mocks.install, savePluginConfiguration: mocks.save,
    pluginApiError: mocks.apiError,
}));

import PluginManagementPage from './PluginManagementPage.vue';

const plugin = {
    id: 'com.example.crm', name: 'CRM', description: 'Customer records', version: '1.2.0', core_api: '^1.0',
    dependencies: { composer: {}, plugins: {} }, permissions: {}, contributions: [],
    dependency_status: 'satisfied', dependency_issues: [], compatibility_status: 'compatible',
    signature: 'valid', publisher_identified: 'yes', publisher_id: 'Example', key_id: 'key-1',
    publisher_trust: 'unknown', publication_status: 'not_approved', discovery_status: 'discovered',
    validation_status: 'validated', installation_eligible: false, installation_blockers: ['publisher_trust_unavailable'],
    installation_status: 'not_installed', configuration_available: false, contribution_status: 'none',
    diagnostics: { status: 'available', items: [{ code: 'publisher_trust_unknown', severity: 'blocked', subsystem: 'publisher', message: 'The publisher trust status is unknown.' }] },
    activation_eligibility: 'blocked_p04', activation_status: 'disabled',
    runtime_status: 'inactive', manifest: { schema_version: 1, id: 'com.example.crm', name: 'CRM', description: null,
        version: '1.2.0', core_api: '^1.0', dependencies: { composer: {}, plugins: {} }, permissions: {},
        configuration_schema: {}, contributions: [] },
};

function mountPage() {
    return mount(PluginManagementPage, { props: { apiBase: '/api/v1/plugins' } });
}

function preparePluginDetail(permissions = ['view-plugin-management', 'view-audit-logs']) {
    mocks.route.params = { pluginId: plugin.id };
    mocks.getCurrentPermissions.mockResolvedValue(permissions);
    mocks.getPlugin.mockResolvedValue(plugin);
    mocks.getConfiguration.mockResolvedValue({ plugin_id: plugin.id, available: false, editable: false, schema: {}, values: {}, sensitive_fields: {} });
    mocks.getContributions.mockResolvedValue([]);
}

describe('PluginManagementPage', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        mocks.route.params = {};
        mocks.getCurrentPermissions.mockResolvedValue(['view-plugin-management', 'view-audit-logs']);
        mocks.listPlugins.mockResolvedValue({ plugins: [plugin], invalid_packages: [], summary: {
            discovered: 1, installed: 0, invalid: null, untrusted: 1, dependency_blocked: 0,
            installation_failures: null, activation_status: 'disabled',
        }, meta: { current_page: 1, last_page: 1, per_page: 20, total: 1 } });
        mocks.listInstalled.mockResolvedValue([]);
        mocks.getAuditTimeline.mockResolvedValue({ plugin_id: plugin.id, events: [], meta: { current_page: 1, last_page: 1, per_page: 10, total: 0 } });
        mocks.apiError.mockReturnValue({ status: 503, message: 'The plugin catalog is unavailable.', fields: [], reasonCodes: [] });
    });

    it('renders API catalog data and reports unavailable statistics honestly', async () => {
        const wrapper = mountPage();
        await flushPromises();
        expect(mocks.configure).toHaveBeenCalledWith('/api/v1/plugins');
        expect(wrapper.text()).toContain('CRM');
        expect(wrapper.text()).toContain('unknown');
        expect(wrapper.text()).toContain('Unavailable');
        expect(wrapper.text()).toContain('Activation');
    });

    it('distinguishes an available empty package store from a search with no matches', async () => {
        mocks.listPlugins.mockResolvedValueOnce({ plugins: [], invalid_packages: [], summary: {
            discovered: 0, installed: 0, invalid: 0, untrusted: 0, dependency_blocked: 0,
            installation_failures: null, activation_status: 'disabled',
        }, meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 } });
        const empty = mountPage();
        await flushPromises();
        expect(empty.text()).toContain('No plugins have been discovered yet.');
        expect(empty.text()).not.toContain('No packages match your search.');

        mocks.listPlugins.mockResolvedValueOnce({ plugins: [], invalid_packages: [], summary: {
            discovered: 2, installed: 0, invalid: null, untrusted: 2, dependency_blocked: 0,
            installation_failures: null, activation_status: 'disabled',
        }, meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 } });
        const filtered = mountPage();
        await flushPromises();
        expect(filtered.text()).toContain('No packages match this filter.');
        expect(filtered.text()).not.toContain('no plugin packages were found in the Core package store');
    });

    it('shows classified invalid package entries with safe Core reason codes', async () => {
        mocks.listPlugins.mockResolvedValueOnce({ plugins: [], invalid_packages: [
            { package: 'acme/master-core-plugin-broken', version: '1.0.0', reason_code: 'manifest_json_invalid' },
            { package: null, version: null, reason_code: 'package_path_invalid' },
        ], summary: {
            discovered: 0, installed: 0, invalid: 2, untrusted: 0, dependency_blocked: 0,
            installation_failures: null, activation_status: 'disabled',
        }, meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 } });

        const wrapper = mountPage();
        await flushPromises();
        expect(wrapper.text()).toContain('No valid plugins have been discovered. Review the invalid package entries below.');
        expect(wrapper.text()).toContain('acme/master-core-plugin-broken');
        expect(wrapper.text()).toContain('manifest json invalid');
        expect(wrapper.text()).toContain('Package identity unavailable');
        expect(wrapper.text()).toContain('package path invalid');
        expect(wrapper.text()).not.toContain('C:\\private');
    });

    it('keeps dependency and compatibility classifications visible on valid catalog records', async () => {
        mocks.listPlugins.mockResolvedValueOnce({ plugins: [{
            ...plugin,
            dependency_status: 'blocked',
            dependency_issues: ['dependency_missing'],
            compatibility_status: 'incompatible',
            installation_blockers: ['dependency_blocked', 'core_api_incompatible'],
        }], invalid_packages: [], summary: {
            discovered: 1, installed: 0, invalid: 0, untrusted: 1, dependency_blocked: 1,
            installation_failures: null, activation_status: 'disabled',
        }, meta: { current_page: 1, last_page: 1, per_page: 20, total: 1 } });

        const wrapper = mountPage();
        await flushPromises();
        const row = wrapper.find('tbody tr');
        expect(row.text()).toContain('incompatible');
        expect(row.text()).toContain('blocked');
        expect(row.text()).toContain('dependency_missing');
    });

    it('renders structured diagnostics without package paths or secret details', async () => {
        mocks.route.params = { pluginId: 'com.example.crm' };
        mocks.getPlugin.mockResolvedValue({ ...plugin, diagnostics: { status: 'available', items: [
            { code: 'dependency_missing', severity: 'blocked', subsystem: 'dependencies', message: 'A declared dependency is not installed.' },
        ] } });
        mocks.getConfiguration.mockResolvedValue({ plugin_id: plugin.id, available: false, editable: false, schema: {}, values: {}, sensitive_fields: {} });
        mocks.getContributions.mockResolvedValue([]);
        const wrapper = mountPage();
        await flushPromises();
        await wrapper.findAll('button').find((button) => button.text() === 'Diagnostics')!.trigger('click');
        expect(wrapper.text()).toContain('dependency missing');
        expect(wrapper.text()).toContain('A declared dependency is not installed.');
        expect(wrapper.text()).not.toContain('C:\\private\\package');
    });

    it('distinguishes an available empty diagnostic result from unavailable diagnostic data', async () => {
        mocks.route.params = { pluginId: 'com.example.crm' };
        mocks.getPlugin.mockResolvedValue({ ...plugin, diagnostics: { status: 'available', items: [] } });
        mocks.getConfiguration.mockResolvedValue({ plugin_id: plugin.id, available: false, editable: false, schema: {}, values: {}, sensitive_fields: {} });
        mocks.getContributions.mockResolvedValue([]);
        const empty = mountPage();
        await flushPromises();
        await empty.findAll('button').find((button) => button.text() === 'Diagnostics')!.trigger('click');
        expect(empty.text()).toContain('No package health diagnostics were reported.');

        mocks.getPlugin.mockResolvedValue({ ...plugin, diagnostics: { status: 'unavailable', items: [] } });
        const unavailable = mountPage();
        await flushPromises();
        await unavailable.findAll('button').find((button) => button.text() === 'Diagnostics')!.trigger('click');
        expect(unavailable.text()).toContain('Diagnostic data is unavailable from the current API response.');
    });

    it('loads real audit event projections and paginates them from the API response', async () => {
        preparePluginDetail();
        const firstPage = { plugin_id: plugin.id, events: [{
            id: '01J00000000000000000000001', event_name: 'plugin.installation.completed',
            description: 'Plugin installation completed', category: 'plugin_installation', outcome: 'succeeded',
            source: 'http', occurred_at: '2026-11-27T12:00:00+00:00',
        }], meta: { current_page: 1, last_page: 2, per_page: 10, total: 11 } };
        const secondPage = { ...firstPage, events: [], meta: { ...firstPage.meta, current_page: 2 } };
        mocks.getAuditTimeline.mockResolvedValueOnce(firstPage).mockResolvedValueOnce(secondPage);

        const wrapper = mountPage();
        await flushPromises();
        await wrapper.findAll('button').find((button) => button.text() === 'History')!.trigger('click');
        await flushPromises();

        expect(mocks.getAuditTimeline).toHaveBeenNthCalledWith(1, plugin.id, { page: 1, per_page: 10 });
        expect(wrapper.text()).toContain('Plugin installation completed');
        expect(wrapper.text()).toContain('plugin.installation.completed');
        expect(wrapper.get('time').attributes('datetime')).toBe('2026-11-27T12:00:00+00:00');
        expect(wrapper.text()).toContain('Page 1 of 2');

        await wrapper.findAll('button').find((button) => button.text() === 'Next')!.trigger('click');
        await flushPromises();
        expect(mocks.getAuditTimeline).toHaveBeenNthCalledWith(2, plugin.id, { page: 2, per_page: 10 });
        expect(wrapper.text()).toContain('No Plugin audit events are recorded for this Plugin.');
    });

    it('ignores stale audit timeline pages and keeps the latest request loading', async () => {
        preparePluginDetail();
        let releaseOldPage!: (value: unknown) => void;
        let releaseLatestPage!: (value: unknown) => void;
        const firstPage = { plugin_id: plugin.id, events: [{
            id: '01J00000000000000000000001', event_name: 'plugin.audit.page_one',
            description: 'Latest page one event', category: 'plugin_installation', outcome: 'succeeded',
            source: 'http', occurred_at: '2026-11-27T12:00:00+00:00',
        }], meta: { current_page: 1, last_page: 2, per_page: 10, total: 11 } };
        const oldPage = { ...firstPage, events: [{
            ...firstPage.events[0], id: '01J00000000000000000000002',
            event_name: 'plugin.audit.stale_page', description: 'Stale page two event',
        }], meta: { ...firstPage.meta, current_page: 2 } };
        mocks.getAuditTimeline
            .mockResolvedValueOnce(firstPage)
            .mockReturnValueOnce(new Promise((resolve) => { releaseOldPage = resolve; }))
            .mockReturnValueOnce(new Promise((resolve) => { releaseLatestPage = resolve; }));

        const wrapper = mountPage();
        await flushPromises();
        const history = () => wrapper.findAll('button').find((button) => button.text() === 'History')!;
        await history().trigger('click');
        await flushPromises();
        await wrapper.findAll('button').find((button) => button.text() === 'Next')!.trigger('click');
        await history().trigger('click');
        expect(wrapper.text()).toContain('Loading Plugin audit events');

        releaseOldPage(oldPage);
        await flushPromises();
        expect(wrapper.text()).toContain('Loading Plugin audit events');
        expect(wrapper.text()).not.toContain('Stale page two event');

        releaseLatestPage(firstPage);
        await flushPromises();
        expect(wrapper.text()).toContain('Latest page one event');
        expect(wrapper.text()).not.toContain('Stale page two event');
        expect(wrapper.text()).toContain('Page 1 of 2');
    });

    it('shows timeline loading, empty, unavailable and error states distinctly', async () => {
        preparePluginDetail();
        let release!: (value: unknown) => void;
        mocks.getAuditTimeline.mockReturnValueOnce(new Promise((resolve) => { release = resolve; }));
        const loading = mountPage();
        await flushPromises();
        await loading.findAll('button').find((button) => button.text() === 'History')!.trigger('click');
        expect(loading.text()).toContain('Loading Plugin audit events');
        release({ plugin_id: plugin.id, events: [], meta: { current_page: 1, last_page: 1, per_page: 10, total: 0 } });
        await flushPromises();
        expect(loading.text()).toContain('No Plugin audit events are recorded for this Plugin.');

        preparePluginDetail();
        mocks.getAuditTimeline.mockRejectedValueOnce(new Error('storage'));
        mocks.apiError.mockReturnValueOnce({ status: 503, code: 'plugin_audit_timeline_unavailable', message: 'Plugin audit event history is unavailable from the current audit storage.', fields: [], reasonCodes: [] });
        const unavailable = mountPage();
        await flushPromises();
        await unavailable.findAll('button').find((button) => button.text() === 'History')!.trigger('click');
        await flushPromises();
        expect(unavailable.text()).toContain('Plugin audit event storage is unavailable.');

        preparePluginDetail();
        mocks.getAuditTimeline.mockRejectedValueOnce(new Error('forbidden'));
        mocks.apiError.mockReturnValueOnce({ status: 403, message: 'You do not have access to Plugin audit events.', fields: [], reasonCodes: [] });
        const error = mountPage();
        await flushPromises();
        await error.findAll('button').find((button) => button.text() === 'History')!.trigger('click');
        await flushPromises();
        expect(error.text()).toContain('You do not have access to Plugin audit events.');
    });

    it('does not request audit rows when the current user lacks audit permission', async () => {
        preparePluginDetail(['view-plugin-management']);
        const wrapper = mountPage();
        await flushPromises();
        await wrapper.findAll('button').find((button) => button.text() === 'History')!.trigger('click');
        await flushPromises();
        expect(mocks.getAuditTimeline).not.toHaveBeenCalled();
        expect(wrapper.text()).toContain('Viewing Plugin audit events requires the Audit Logs permission.');
    });

    it('shows an explicit loading state while catalog data is pending', async () => {
        let release!: (value: unknown) => void;
        mocks.listPlugins.mockReturnValue(new Promise((resolve) => { release = resolve; }));
        const wrapper = mountPage();
        expect(wrapper.get('[role="status"]').text()).toContain('Loading');
        release({ plugins: [], summary: null, meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 } });
        await flushPromises();
        expect(wrapper.text()).toContain('No packages match this filter.');
    });

    it('ignores stale catalog responses and keeps loading until the latest request finishes', async () => {
        let releaseOld!: (value: unknown) => void;
        let releaseLatest!: (value: unknown) => void;
        mocks.listPlugins
            .mockReturnValueOnce(new Promise((resolve) => { releaseOld = resolve; }))
            .mockReturnValueOnce(new Promise((resolve) => { releaseLatest = resolve; }));

        const wrapper = mountPage();
        await wrapper.get('input[type="search"]').setValue('latest');
        await flushPromises();

        const latest = { ...plugin, id: 'com.example.latest', name: 'Latest result' };
        releaseLatest({ plugins: [latest], invalid_packages: [], summary: {
            discovered: 1, installed: 0, invalid: 0, untrusted: 1, dependency_blocked: 0,
            installation_failures: null, activation_status: 'disabled',
        }, meta: { current_page: 1, last_page: 1, per_page: 20, total: 1 } });
        await flushPromises();
        expect(wrapper.text()).toContain('Latest result');

        const stale = { ...plugin, id: 'com.example.stale', name: 'Stale result' };
        releaseOld({ plugins: [stale], invalid_packages: [], summary: {
            discovered: 1, installed: 0, invalid: 0, untrusted: 1, dependency_blocked: 0,
            installation_failures: null, activation_status: 'disabled',
        }, meta: { current_page: 1, last_page: 1, per_page: 20, total: 1 } });
        await flushPromises();

        expect(wrapper.text()).toContain('Latest result');
        expect(wrapper.text()).not.toContain('Stale result');
        expect(wrapper.text()).not.toContain('Loading plugin information');
    });

    it('keeps install controls hidden when the user lacks installation permission', async () => {
        mocks.route.params = { pluginId: 'com.example.crm' };
        mocks.getCurrentPermissions.mockResolvedValue(['view-plugin-management']);
        mocks.getPlugin.mockResolvedValue({ ...plugin, installation_eligible: true, installation_blockers: [] });
        mocks.getConfiguration.mockResolvedValue({ plugin_id: plugin.id, available: false, editable: false, schema: {}, values: {}, sensitive_fields: {} });
        mocks.getContributions.mockResolvedValue([]);
        const wrapper = mountPage();
        await flushPromises();
        expect(wrapper.text()).toContain('Installation permission is required.');
        expect(wrapper.findAll('button').map((button) => button.text()).join(' ')).not.toContain('Install package');
    });

    it('renders typed configuration controls and backend validation errors', async () => {
        mocks.route.params = { pluginId: 'com.example.crm' };
        mocks.getCurrentPermissions.mockResolvedValue(['view-plugin-management', 'manage-plugin-configuration']);
        mocks.getPlugin.mockResolvedValue(plugin);
        mocks.getConfiguration.mockResolvedValue({ plugin_id: plugin.id, available: true, editable: true,
            schema: { enabled: { type: 'boolean' }, retries: { type: 'integer' }, api_key: { type: 'string', sensitive: true } },
            values: { enabled: true, retries: 3 }, sensitive_fields: { api_key: { redacted: true, configured: true } } });
        mocks.getContributions.mockResolvedValue([]);
        mocks.save.mockRejectedValue(new Error('validation'));
        mocks.apiError.mockReturnValue({ status: 422, message: 'Some configuration values need attention.',
            fields: [{ path: 'retries', reason: 'type_mismatch' }], reasonCodes: [] });
        const wrapper = mountPage();
        await flushPromises();
        await wrapper.findAll('button').find((button) => button.text() === 'Configuration')!.trigger('click');
        expect(wrapper.find('input[type="checkbox"]').exists()).toBe(true);
        expect(wrapper.find('input[type="number"]').exists()).toBe(true);
        expect(wrapper.find('input[type="password"]').exists()).toBe(true);
        expect(wrapper.text()).not.toContain('secret-value');
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(wrapper.text()).toContain('type_mismatch');
    });

    it('keeps unavailable configuration and contributions distinct from confirmed empty data', async () => {
        mocks.route.params = { pluginId: 'com.example.crm' };
        mocks.getPlugin.mockResolvedValue(plugin);
        mocks.getConfiguration.mockRejectedValue(new Error('configuration storage unavailable'));
        mocks.getContributions.mockRejectedValue(new Error('contribution source unavailable'));
        mocks.apiError.mockReturnValue({ status: 503, message: 'Configuration could not be loaded. Check the application encryption key and storage.', fields: [], reasonCodes: [] });

        const wrapper = mountPage();
        await flushPromises();
        await wrapper.findAll('button').find((button) => button.text() === 'Configuration')!.trigger('click');
        expect(wrapper.text()).toContain('Configuration could not be loaded.');
        expect(wrapper.text()).not.toContain('This package declares no available configuration schema.');

        await wrapper.findAll('button').find((button) => button.text() === 'Contributions')!.trigger('click');
        expect(wrapper.text()).toContain('Contribution information is unavailable.');
        expect(wrapper.text()).not.toContain('No validated contributions are declared.');
    });

    it('renders contribution declarations as escaped text without creating HTML elements', async () => {
        preparePluginDetail();
        mocks.getContributions.mockResolvedValue([{
            id: 'com.example.crm.notice', type: 'dashboard', owner: plugin.id, validation_status: 'validated',
            declaration: { id: 'com.example.crm.notice', type: 'dashboard', label: '<img src=x onerror=alert(1)>', description: 'Text only' },
        }]);
        const wrapper = mountPage();
        await flushPromises();
        await wrapper.findAll('button').find((button) => button.text() === 'Contributions')!.trigger('click');

        expect(wrapper.text()).toContain('<img src=x onerror=alert(1)>');
        expect(wrapper.find('img').exists()).toBe(false);
        expect(wrapper.find('script').exists()).toBe(false);
    });

    it('shows loading while configuration and contribution responses are pending', async () => {
        mocks.route.params = { pluginId: plugin.id };
        mocks.getPlugin.mockResolvedValue(plugin);
        let resolveConfiguration!: (value: unknown) => void;
        let resolveContributions!: (value: unknown) => void;
        mocks.getConfiguration.mockReturnValue(new Promise((resolve) => { resolveConfiguration = resolve; }));
        mocks.getContributions.mockReturnValue(new Promise((resolve) => { resolveContributions = resolve; }));
        const wrapper = mountPage();
        await flushPromises();
        await wrapper.findAll('button').find((button) => button.text() === 'Configuration')!.trigger('click');
        expect(wrapper.text()).toContain('Loading configuration schema…');
        await wrapper.findAll('button').find((button) => button.text() === 'Contributions')!.trigger('click');
        expect(wrapper.text()).toContain('Loading contribution declarations…');
        resolveConfiguration({ plugin_id: plugin.id, available: false, editable: false, schema: {}, values: {}, sensitive_fields: {} });
        resolveContributions([]);
        await flushPromises();
    });

    it('renders confirmed absence of configuration schema and empty contributions as empty states', async () => {
        preparePluginDetail();
        mocks.getConfiguration.mockResolvedValue({ plugin_id: plugin.id, available: false, editable: false,
            reason_code: 'configuration_schema_unavailable', schema: {}, values: {}, sensitive_fields: {} });
        const wrapper = mountPage();
        await flushPromises();
        await wrapper.findAll('button').find((button) => button.text() === 'Configuration')!.trigger('click');
        expect(wrapper.text()).toContain('This package declares no available configuration schema.');
        await wrapper.findAll('button').find((button) => button.text() === 'Contributions')!.trigger('click');
        expect(wrapper.text()).toContain('No validated contributions are declared.');
        expect(wrapper.text()).not.toContain('Contribution information is unavailable.');
    });

    it('clears unsaved secret drafts when navigating to another plugin', async () => {
        mocks.route.params = { pluginId: plugin.id };
        mocks.getCurrentPermissions.mockResolvedValue(['view-plugin-management', 'manage-plugin-configuration']);
        mocks.getPlugin.mockResolvedValue(plugin);
        const config = { plugin_id: plugin.id, available: true, editable: true,
            schema: { api_key: { type: 'string', sensitive: true } }, values: {},
            sensitive_fields: { api_key: { redacted: true, configured: true } } };
        mocks.getConfiguration.mockResolvedValue(config);
        mocks.getContributions.mockResolvedValue([]);
        mocks.save.mockResolvedValue(config);
        const wrapper = mountPage();
        await flushPromises();
        await wrapper.findAll('button').find((button) => button.text() === 'Configuration')!.trigger('click');
        await wrapper.get('input[type="password"]').setValue('first-plugin-secret');

        mocks.getPlugin.mockResolvedValue({ ...plugin, id: 'com.example.other', name: 'Other' });
        mocks.getConfiguration.mockResolvedValue({ ...config, plugin_id: 'com.example.other' });
        mocks.getContributions.mockResolvedValue([]);
        reactive(mocks.route).params = { pluginId: 'com.example.other' };
        await flushPromises();
        await wrapper.findAll('button').find((button) => button.text() === 'Configuration')!.trigger('click');
        expect((wrapper.get('input[type="password"]').element as HTMLInputElement).value).toBe('');
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(mocks.save).toHaveBeenCalledWith('com.example.other', {});
        expect(JSON.stringify(mocks.save.mock.calls)).not.toContain('first-plugin-secret');
    });

    it('shows installation success only after the API confirms completion', async () => {
        mocks.route.params = { pluginId: 'com.example.crm' };
        mocks.getCurrentPermissions.mockResolvedValue(['view-plugin-management', 'manage-plugin-installations']);
        mocks.getPlugin.mockResolvedValue({ ...plugin, installation_eligible: true, installation_blockers: [] });
        mocks.getConfiguration.mockResolvedValue({ plugin_id: plugin.id, available: false, editable: false, schema: {}, values: {}, sensitive_fields: {} });
        mocks.getContributions.mockResolvedValue([]);
        let complete!: (value: unknown) => void;
        mocks.install.mockReturnValue(new Promise((resolve) => { complete = resolve; }));
        const wrapper = mountPage();
        await flushPromises();
        await wrapper.findAll('button').find((button) => button.text() === 'Install package')!.trigger('click');
        expect(wrapper.text()).not.toContain('Installation completed.');
        complete({ operation_status: 'installed', activated: false });
        await flushPromises();
        expect(wrapper.text()).toContain('Installation completed. The plugin remains inactive.');
    });

    it('shows recovery-required installation state and safe manual recovery guidance', async () => {
        mocks.route.params = { pluginId: 'com.example.crm' };
        mocks.getCurrentPermissions.mockResolvedValue(['view-plugin-management', 'manage-plugin-installations']);
        mocks.getPlugin.mockResolvedValue({ ...plugin, installation_eligible: true, installation_blockers: [] });
        mocks.getConfiguration.mockResolvedValue({ plugin_id: plugin.id, available: false, editable: false, schema: {}, values: {}, sensitive_fields: {} });
        mocks.getContributions.mockResolvedValue([]);
        mocks.install.mockRejectedValue(new Error('recovery required'));
        mocks.apiError.mockReturnValue({ status: 503, message: 'The package was published, but its inventory could not be updated. The plugin remains inactive. Retry after storage is available so Core can verify and reconcile it.', fields: [], reasonCodes: [], installationOperation: {
            operation_status: 'recovery_required', plugin_id: plugin.id, version: plugin.version, reason_code: 'installation_inventory_write_failed',
            idempotent: false, recovery_status: 'required', activated: false,
        } });
        const wrapper = mountPage();
        await flushPromises();
        await wrapper.findAll('button').find((button) => button.text() === 'Install package')!.trigger('click');
        await flushPromises();
        await wrapper.findAll('button').find((button) => button.text() === 'History')!.trigger('click');
        expect(wrapper.text()).toContain('recovery required');
        expect(wrapper.text()).toContain('inventory write failed');
        expect(wrapper.text()).toContain('The plugin remains inactive');
    });

    it('keeps explicit rejection separate from unavailable recovery details', async () => {
        mocks.route.params = { pluginId: 'com.example.crm' };
        mocks.getCurrentPermissions.mockResolvedValue(['view-plugin-management', 'manage-plugin-installations']);
        mocks.getPlugin.mockResolvedValue({ ...plugin, installation_eligible: true, installation_blockers: [] });
        mocks.getConfiguration.mockResolvedValue({ plugin_id: plugin.id, available: false, editable: false, schema: {}, values: {}, sensitive_fields: {} });
        mocks.getContributions.mockResolvedValue([]);
        mocks.install.mockRejectedValue(new Error('blocked'));
        mocks.apiError.mockReturnValue({ status: 409, message: 'This package is not eligible for installation.', fields: [], reasonCodes: [], installationOperation: {
            operation_status: 'rejected', plugin_id: plugin.id, version: plugin.version, activated: false,
        } });

        const wrapper = mountPage();
        await flushPromises();
        await wrapper.findAll('button').find((button) => button.text() === 'Install package')!.trigger('click');
        await flushPromises();
        await wrapper.findAll('button').find((button) => button.text() === 'History')!.trigger('click');

        expect(wrapper.text()).toContain('rejected');
        expect(wrapper.text()).toContain('Not applicable');
        expect(wrapper.text()).toContain('None reported');
    });

    it('shows a known install result separately when its audit record is unavailable', async () => {
        mocks.route.params = { pluginId: 'com.example.crm' };
        mocks.getCurrentPermissions.mockResolvedValue(['view-plugin-management', 'manage-plugin-installations']);
        mocks.getPlugin.mockResolvedValue({ ...plugin, installation_eligible: true, installation_blockers: [] });
        mocks.getConfiguration.mockResolvedValue({ plugin_id: plugin.id, available: false, editable: false, schema: {}, values: {}, sensitive_fields: {} });
        mocks.getContributions.mockResolvedValue([]);
        mocks.install.mockRejectedValue(new Error('audit unavailable'));
        mocks.apiError.mockReturnValue({ status: 503, message: 'The installation result is shown, but the audit record could not be confirmed.', fields: [], reasonCodes: [], installationOperation: {
            operation_status: 'installed', plugin_id: plugin.id, version: plugin.version, reason_code: null,
            idempotent: false, recovery_status: 'not_required', audit_status: 'unavailable', activated: false,
        } });
        const wrapper = mountPage();
        await flushPromises();
        await wrapper.findAll('button').find((button) => button.text() === 'Install package')!.trigger('click');
        await flushPromises();
        await wrapper.findAll('button').find((button) => button.text() === 'History')!.trigger('click');
        expect(wrapper.text()).toContain('result is shown');
        expect(wrapper.text()).toContain('installed');
        expect(wrapper.text()).toContain('Audit record');
        expect(wrapper.text()).toContain('Unavailable');
    });

    it('shows a safe error state when catalog calls fail', async () => {
        mocks.listPlugins.mockRejectedValue(new Error('private path and secret'));
        const wrapper = mountPage();
        await flushPromises();
        expect(wrapper.get('[role="alert"]').text()).toContain('catalog is unavailable');
        expect(wrapper.text()).not.toContain('private path and secret');
    });

    it('keeps the catalog usable when the installed inventory is unavailable', async () => {
        mocks.listInstalled.mockRejectedValue(new Error('private inventory path'));
        const wrapper = mountPage();
        await flushPromises();
        expect(wrapper.text()).toContain('CRM');
        expect(wrapper.text()).toContain('Installed package information is unavailable.');
        expect(wrapper.text()).not.toContain('private inventory path');
    });
});
