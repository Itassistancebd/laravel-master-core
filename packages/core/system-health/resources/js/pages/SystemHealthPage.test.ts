import { flushPromises, mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import SystemHealthPage from './SystemHealthPage.vue';
import { createSystemHealthRoutes } from '../routes';
import * as api from '../api';

const RouterLinkStub = { props: ['to'], template: '<a :href="to"><slot /></a>' };

vi.mock('../api', () => ({
    configureSystemHealthApi: vi.fn(),
    getSystemHealth: vi.fn(),
    systemHealthApiError: vi.fn((error: { status?: number }) => ({
        status: error.status,
        message: error.status === 403
            ? 'You do not have permission to view system readiness.'
            : error.status === 401
                ? 'Your session has expired. Sign in again to continue.'
                : 'System readiness checks could not be loaded. Please try again.',
    })),
}));

describe('SystemHealthPage', () => {
    it('registers the page in the existing authenticated shell with the view ability', () => {
        expect(createSystemHealthRoutes('/custom/v2/system-health')).toEqual([expect.objectContaining({
            path: '/app/system-health',
            meta: { requiresAuth: true, requiresPermission: 'view-system-health' },
        })]);
    });

    it('shows healthy and failed results accurately without mutation controls', async () => {
        vi.mocked(api.getSystemHealth).mockResolvedValue({
            checked_at: '2026-11-15T10:30:00+00:00',
            overall_status: 'unavailable',
            scope: 'Only the listed request and primary database checks are reported.',
            checks: [
                { key: 'application_request', name: 'Application request', status: 'healthy', outcome: 'successful', message: 'The request was handled.' },
                { key: 'primary_database', name: 'Primary database', status: 'unavailable', outcome: 'failed', message: 'The database did not answer.' },
            ],
        });

        const wrapper = mount(SystemHealthPage, { global: { stubs: { CoreButton: { template: '<button><slot /></button>' }, RouterLink: RouterLinkStub } } });
        await flushPromises();

        expect(wrapper.text()).toContain('Overall: Failed (unavailable)');
        expect(wrapper.findAll('.mc-system-health__metric')[1].get('strong').text()).toBe('1');
        expect(wrapper.findAll('.mc-system-health__metric')[3].get('strong').text()).toBe('1');
        expect(wrapper.text()).toContain('Primary database');
        expect(wrapper.text()).toContain('Healthy · successful');
        expect(wrapper.text()).toContain('Failed · failed');
        expect(wrapper.text()).toContain('Checked at');
        expect(wrapper.text()).toContain('Only the listed request and primary database checks are reported.');
        expect(wrapper.findAll('button').map((button) => button.text())).toEqual(['Refresh checks']);
    });

    it('maps not-configured checks to warning while retaining the API outcome', async () => {
        vi.mocked(api.getSystemHealth).mockResolvedValue({
            checked_at: '2026-11-15T10:30:00+00:00', overall_status: 'not_configured',
            scope: 'Only listed checks are reported.',
            checks: [{ key: 'primary_database', name: 'Primary database', status: 'not_configured', outcome: 'not_configured', message: 'A default database connection is not configured.' }],
        });

        const wrapper = mount(SystemHealthPage, { global: { stubs: { CoreButton: true, RouterLink: RouterLinkStub } } });
        await flushPromises();

        expect(wrapper.text()).toContain('Overall: Warning (not_configured)');
        expect(wrapper.findAll('.mc-system-health__metric')[2].get('strong').text()).toBe('1');
        expect(wrapper.text()).toContain('Warning · not configured');
        expect(wrapper.text()).toContain('A default database connection is not configured.');
    });

    it('shows unknown summary values while initial checks are still loading', async () => {
        let finishRequest!: (value: {
            checked_at: string;
            overall_status: 'healthy';
            scope: string;
            checks: [];
        }) => void;
        vi.mocked(api.getSystemHealth).mockReturnValue(new Promise((resolve) => { finishRequest = resolve; }));

        const wrapper = mount(SystemHealthPage, { global: { stubs: { CoreButton: true, RouterLink: RouterLinkStub } } });
        await flushPromises();

        expect(wrapper.get('[role="status"]').text()).toContain('Running approved checks');
        expect(wrapper.find('.mc-system-health__metric-value')?.text()).toBe('Unknown');
        finishRequest({ checked_at: '2026-11-15T10:30:00+00:00', overall_status: 'healthy', scope: 'Only listed checks.', checks: [] });
        await flushPromises();
        expect(wrapper.find('.mc-system-health__metric-value')?.text()).toBe('Healthy');
    });

    it('shows a clear 403 state and clears previously loaded diagnostics', async () => {
        vi.mocked(api.getSystemHealth).mockRejectedValue({ status: 403 });

        const wrapper = mount(SystemHealthPage, { global: { stubs: { CoreButton: true, RouterLink: RouterLinkStub } } });
        await flushPromises();

        expect(wrapper.get('[role="alert"]').text()).toContain('do not have permission');
        expect(wrapper.find('.mc-system-health__metric-value')?.text()).toBe('Unknown');
        expect(wrapper.text()).not.toContain('Primary database');
    });

    it('shows a 401 state with a sign-in link', async () => {
        vi.mocked(api.getSystemHealth).mockRejectedValue({ status: 401 });

        const wrapper = mount(SystemHealthPage, { global: { stubs: { CoreButton: true, RouterLink: RouterLinkStub } } });
        await flushPromises();

        expect(wrapper.get('[role="alert"]').text()).toContain('session has expired');
        expect(wrapper.get('a[href="/login"]').text()).toBe('Sign in');
    });

    it('renders an empty result state and a generic transport error', async () => {
        vi.mocked(api.getSystemHealth).mockResolvedValue({
            checked_at: '2026-11-15T10:30:00+00:00', overall_status: 'not_configured',
            scope: 'Only listed checks are reported.', checks: [],
        });
        const wrapper = mount(SystemHealthPage, { global: { stubs: { CoreButton: true, RouterLink: RouterLinkStub } } });
        await flushPromises();
        expect(wrapper.text()).toContain('No checks are configured.');

        vi.mocked(api.getSystemHealth).mockRejectedValue(new Error('internal secret detail'));
        const failedWrapper = mount(SystemHealthPage, { global: { stubs: { CoreButton: true, RouterLink: RouterLinkStub } } });
        await flushPromises();
        expect(failedWrapper.get('[role="alert"]').text()).toContain('could not be loaded');
        expect(failedWrapper.find('.mc-system-health__metric-value')?.text()).toBe('Unknown');
        expect(failedWrapper.text()).not.toContain('internal secret detail');
    });
});
