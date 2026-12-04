import { flushPromises, mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import AuditLogsPage from './AuditLogsPage.vue';
import { createAuditLogRoutes } from '../routes';

const api = vi.hoisted(() => ({ listAuditEvents: vi.fn(), getAuditEvent: vi.fn(), configureAuditLogsApi: vi.fn() }));
vi.mock('../api', () => ({ ...api, auditApiError: (error: { status?: number }) => ({ status: error.status, message: 'Could not load audit history.' }) }));

function event(overrides: Record<string, unknown> = {}) {
    return {
        id: '01J00000000000000000000000', event_name: 'auth.login.succeeded', category: 'authentication',
        outcome: 'succeeded', source: 'http', actor: null, subject: null, correlation_id: null,
        request_method: 'POST', route_name: 'login', ip_address: null, user_agent: null,
        before_values: null, after_values: null, metadata: null,
        occurred_at: '2026-11-16T00:00:00Z', created_at: '2026-11-16T00:00:00Z', ...overrides,
    };
}

function page(events = [event()], total = events.length) {
    return { events, meta: { current_page: 1, last_page: 1, per_page: 25, total } };
}

function mountPage() {
    return mount(AuditLogsPage, { global: { stubs: {
        RouterLink: { props: ['to'], template: '<a :href="to"><slot /></a>' },
        CoreButton: { props: ['disabled'], emits: ['click'], template: '<button :disabled="disabled" @click="$emit(\'click\')"><slot /></button>' },
        CoreDataTable: {
            props: ['rows', 'columns', 'page', 'lastPage', 'total', 'perPage', 'sortBy', 'sortDirection'],
            emits: ['update:page', 'update:perPage', 'update:sort', 'reset-filters'],
            template: '<section aria-label="Data table"><span data-testid="columns">{{ columns.map((column) => column.label).join(", ") }}</span><button type="button" @click="$emit(\'update:sort\', \'occurred_at\', \'asc\')">Sort When</button><button type="button" @click="$emit(\'update:page\', 2)">Next page</button><span v-for="row in rows" :key="row.id">{{ row.event_name }}<slot name="actions" :row="row" /></span></section>',
        },
    } } });
}

describe('Audit Logs page', () => {
    it('registers a permission-protected read-only route', () => {
        const route = createAuditLogRoutes('/api/v1/audit-logs')[0];
        expect(route.meta).toMatchObject({ requiresAuth: true, requiresPermission: 'view-audit-logs' });
        expect(api.configureAuditLogsApi).toHaveBeenCalledWith('/api/v1/audit-logs');
    });

    it('shows accurate API-derived metrics, supported filters, sorting, and read-only details', async () => {
        const events = [
            event({ ip_address: '192.0.2.1' }),
            event({ id: '01J00000000000000000000001', event_name: 'auth.login.failed', outcome: 'failed' }),
            event({ id: '01J00000000000000000000002', event_name: 'auth.login.denied', outcome: 'denied' }),
        ];
        api.listAuditEvents.mockResolvedValue(page(events, 8));
        api.getAuditEvent.mockResolvedValue(events[0]);
        const wrapper = mountPage();
        await flushPromises();

        expect(wrapper.get('h1').text()).toBe('Audit Logs');
        expect(wrapper.text()).toContain('Matching Events');
        expect(wrapper.text()).toContain('Current filters · max 90 days');
        expect(wrapper.text()).toContain('Succeeded on Page');
        expect(wrapper.text()).toContain('Failed or Denied');
        expect(wrapper.findAll('.mc-audit-page__metric-copy strong').map((node) => node.text())).toEqual(['8', '3', '1', '2']);
        expect(wrapper.get('input[name="search"]').attributes('aria-label')).toBeUndefined();
        expect(wrapper.get('label').text()).toContain('Search events or IDs');
        expect(wrapper.text()).toContain('More filters');
        expect(wrapper.get('[data-testid="columns"]').text()).not.toContain('IP address');
        expect(wrapper.text()).not.toMatch(/Export|Delete|Edit/);

        await wrapper.get('button[aria-label="View details for auth.login.succeeded"]').trigger('click');
        await flushPromises();
        expect(api.getAuditEvent).toHaveBeenCalledWith(events[0].id);
        expect(wrapper.text()).toContain('Event details');
        expect(wrapper.text()).toContain('Change summary');
        expect(wrapper.text()).toContain('192.0.2.1');

        await wrapper.findAll('button').find((button) => button.text() === 'Sort When')!.trigger('click');
        await flushPromises();
        expect(api.listAuditEvents).toHaveBeenCalledTimes(2);
        expect(api.listAuditEvents.mock.calls.at(-1)?.[0]).toMatchObject({ sort: 'occurred_at', direction: 'asc' });
    });

    it('keeps search and pagination on the existing server-filtered API', async () => {
        api.listAuditEvents.mockResolvedValue(page([event()], 40));
        const wrapper = mountPage();
        await flushPromises();
        await wrapper.get('input[name="search"]').setValue('auth.login');
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(api.listAuditEvents.mock.calls.at(-1)?.[0]).toMatchObject({ search: 'auth.login', page: 1 });

        await wrapper.findAll('button').find((button) => button.text() === 'Next page')!.trigger('click');
        await flushPromises();
        expect(api.listAuditEvents.mock.calls.at(-1)?.[0]).toMatchObject({ search: 'auth.login', page: 2 });
    });

    it('shows a clear 403 state without data or export actions', async () => {
        api.listAuditEvents.mockRejectedValue({ status: 403 });
        const wrapper = mount(AuditLogsPage, { global: { stubs: { RouterLink: { props: ['to'], template: '<a :href="to"><slot /></a>' } } } });
        await flushPromises();
        expect(wrapper.text()).toContain('You do not have permission to view audit history.');
        expect(wrapper.text()).not.toContain('Export');
    });
});
