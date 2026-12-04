import { flushPromises, mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import NotificationCenterPage from './NotificationCenterPage.vue';
import { createNotificationsRoutes } from '../routes';
import * as api from '../api';

vi.mock('../api', () => ({
    configureNotificationsApi: vi.fn(),
    listNotifications: vi.fn(),
    getUnreadCount: vi.fn(),
    setNotificationRead: vi.fn(),
    markAllNotificationsRead: vi.fn(),
    notificationsApiError: vi.fn((error: { status?: number }) => ({
        status: error.status,
        message: error.status === 401
            ? 'Your session has expired. Sign in again to view notifications.'
            : error.status === 403
                ? 'Your account cannot access notifications right now.'
                : 'Notifications could not be loaded or updated. Please try again.',
    })),
}));

const notifications = [
    { id: '01JBA7N8XK6Q8Q6W7BY8GFD63M', event_key: 'account.roles.changed', title: 'Account access updated', message: 'Your account access was updated.', read_at: null, created_at: '2026-11-15T10:00:00Z' },
    { id: '01JBA7N8XK6Q8Q6W7BY8GFD63N', event_key: 'account.roles.changed', title: 'Earlier access update', message: 'An earlier account access update.', read_at: '2026-11-14T10:00:00Z', created_at: '2026-11-14T10:00:00Z' },
    { id: '01JBA7N8XK6Q8Q6W7BY8GFD63P', event_key: 'account.roles.changed', title: 'Previous notice', message: 'A previous account notice.', read_at: '2026-11-13T10:00:00Z', created_at: '2026-11-13T10:00:00Z' },
];

const page = {
    items: [notifications[0]],
    current_page: 1, last_page: 1, per_page: 25, total: 1,
};

const buttonStubs = {
    CoreButton: { props: ['disabled', 'loading'], emits: ['click'], template: '<button v-bind="$attrs" :disabled="disabled || loading" @click="$emit(\'click\')"><slot /></button>' },
    RouterLink: { props: ['to'], template: '<a :href="typeof to === \'string\' ? to : to.path"><slot /></a>' },
};

describe('NotificationCenterPage', () => {
    it('registers an authenticated self-service route without an RBAC permission', () => {
        expect(createNotificationsRoutes('/custom/v2/notifications')).toEqual([expect.objectContaining({
            path: '/app/notifications',
            meta: { requiresAuth: true },
        })]);
        expect(api.configureNotificationsApi).toHaveBeenCalledWith('/custom/v2/notifications');
    });

    it('derives inbox metrics from the recipient list and unread-count API', async () => {
        vi.mocked(api.listNotifications).mockResolvedValue({ ...page, items: notifications, total: 3 });
        vi.mocked(api.getUnreadCount).mockResolvedValue(1);
        const wrapper = mount(NotificationCenterPage, { global: { stubs: buttonStubs } });
        await flushPromises();

        expect(wrapper.findAll('.mc-notifications-page__metric-copy strong').map((node) => node.text())).toEqual(['3', '1', '2', '3']);
        expect(wrapper.text()).toContain('Unread');
        expect(wrapper.text()).toContain('Read');
        expect(wrapper.text()).toContain('account.roles.changed');
        expect(wrapper.text()).toContain('Mark read');
        expect(wrapper.text()).toContain('Mark unread');
        expect(wrapper.text()).not.toMatch(/Archived|Delete|Export|Preferences/i);
        expect(api.listNotifications).toHaveBeenCalledWith({ status: 'all', per_page: 25, page: 1 });
    });

    it('keeps the all, unread, and read filters and page-size selection on existing APIs', async () => {
        vi.mocked(api.listNotifications).mockResolvedValue({ ...page, items: notifications, total: 3 });
        vi.mocked(api.getUnreadCount).mockResolvedValue(1);
        const wrapper = mount(NotificationCenterPage, { global: { stubs: buttonStubs } });
        await flushPromises();

        await wrapper.get('select[name="status"]').setValue('unread');
        await flushPromises();
        expect(vi.mocked(api.listNotifications).mock.calls.some(([params]) => params.status === 'unread')).toBe(true);
        expect(vi.mocked(api.listNotifications).mock.calls.some(([params]) => params.status === 'all' && params.per_page === 10)).toBe(true);

        await wrapper.get('select[name="status"]').setValue('read');
        await flushPromises();
        expect(vi.mocked(api.listNotifications).mock.calls.some(([params]) => params.status === 'read')).toBe(true);

        const pageSizeControl = wrapper.findAll('label').find((label) => label.text().includes('Rows per page'))?.get('select');
        expect(pageSizeControl).toBeDefined();
        await pageSizeControl!.setValue('10');
        await flushPromises();
        expect(pageSizeControl!.element.value).toBe('10');
        expect(vi.mocked(api.listNotifications).mock.calls.some(([params]) => params.status === 'read' && params.per_page === 10 && params.page === 1)).toBe(true);
    });

    it('marks a notification read and unread, then marks all read', async () => {
        vi.mocked(api.listNotifications).mockResolvedValue({ ...page, items: [notifications[0]], total: 1 });
        vi.mocked(api.getUnreadCount).mockResolvedValueOnce(1).mockResolvedValueOnce(0).mockResolvedValueOnce(1).mockResolvedValue(0);
        vi.mocked(api.setNotificationRead)
            .mockResolvedValueOnce({ ...notifications[0], read_at: '2026-11-15T10:01:00Z' })
            .mockResolvedValueOnce({ ...notifications[0], read_at: null });
        vi.mocked(api.markAllNotificationsRead).mockResolvedValue({ updated: 1, remaining: 0 });
        const wrapper = mount(NotificationCenterPage, { global: { stubs: buttonStubs } });
        await flushPromises();

        await wrapper.get('button[aria-label="Mark notification read"]').trigger('click');
        await flushPromises();
        expect(api.setNotificationRead).toHaveBeenNthCalledWith(1, notifications[0].id, true);
        expect(wrapper.text()).toContain('Notification marked read.');

        await wrapper.get('button[aria-label="Mark notification unread"]').trigger('click');
        await flushPromises();
        expect(api.setNotificationRead).toHaveBeenNthCalledWith(2, notifications[0].id, false);
        expect(wrapper.text()).toContain('Notification marked unread.');

        await wrapper.get('button').trigger('click');
        await flushPromises();
        expect(api.markAllNotificationsRead).toHaveBeenCalledOnce();
        expect(wrapper.text()).toContain('All notifications marked read.');
    });

    it('shows a safe 403 failure without an empty state or notification content', async () => {
        vi.mocked(api.listNotifications).mockRejectedValue({ status: 403 });
        vi.mocked(api.getUnreadCount).mockResolvedValue(0);
        const wrapper = mount(NotificationCenterPage, { global: { stubs: buttonStubs } });
        await flushPromises();

        expect(wrapper.get('[role="alert"]').text()).toContain('cannot access notifications');
        expect(wrapper.text()).not.toContain('Your account access was updated.');
        expect(wrapper.text()).not.toContain('No notifications');
        expect(wrapper.findAll('.mc-notifications-page__metric-copy strong').map((node) => node.text())).toEqual(['—', '—', '—', '—']);
    });

    it('renders the empty state and supported pagination links', async () => {
        vi.mocked(api.listNotifications).mockResolvedValue({ ...page, items: [], total: 0 });
        vi.mocked(api.getUnreadCount).mockResolvedValue(0);
        const empty = mount(NotificationCenterPage, { global: { stubs: buttonStubs } });
        await flushPromises();
        expect(empty.text()).toContain('No notifications');

        vi.mocked(api.listNotifications).mockImplementation(async (params) => ({
            ...page,
            current_page: params.page,
            last_page: 12,
            total: 300,
        }));
        const long = mount(NotificationCenterPage, { global: { stubs: buttonStubs } });
        await flushPromises();
        const pagination = long.get('nav[aria-label="Table pagination"]');
        expect(pagination.find('button[aria-label="First page"]').exists()).toBe(true);
        expect(pagination.find('button[aria-label="Previous page"]').exists()).toBe(true);
        expect(pagination.find('button[aria-label="Page 1"]').exists()).toBe(true);
        expect(pagination.find('button[aria-label="Next page"]').exists()).toBe(true);
        expect(pagination.find('button[aria-label="Last page"]').exists()).toBe(true);
        await pagination.get('button[aria-label="Next page"]').trigger('click');
        await flushPromises();
        expect(api.listNotifications).toHaveBeenLastCalledWith({ status: 'all', per_page: 25, page: 2 });
        expect(long.get('nav[aria-label="Table pagination"] button[aria-label="Page 2"]').attributes('aria-current')).toBe('page');
    });
});
