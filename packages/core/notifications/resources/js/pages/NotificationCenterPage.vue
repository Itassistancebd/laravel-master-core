<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { CoreButton, CoreDataTable } from '@itassistance-bd/ui';
import type { CoreDataTableColumn } from '@itassistance-bd/ui';
import { getUnreadCount, listNotifications, markAllNotificationsRead, notificationsApiError, setNotificationRead } from '../api';
import type { CoreNotification } from '../types';

const notifications = ref<CoreNotification[]>([]);
const unreadCount = ref(0);
const totalNotifications = ref(0);
const status = ref<'all' | 'unread' | 'read'>('all');
const perPage = ref(25);
const currentPage = ref(1);
const lastPage = ref(1);
const total = ref(0);
const loaded = ref(false);
const loading = ref(false);
const updatingId = ref<string | null>(null);
const markingAll = ref(false);
const error = ref('');
const notice = ref('');
const columns: CoreDataTableColumn[] = [
    { key: 'title', label: 'Notification', required: true },
    { key: 'event_key', label: 'Event' },
    { key: 'read_at', label: 'Status' },
    { key: 'created_at', label: 'Date' },
];
const readCount = computed(() => Math.max(0, totalNotifications.value - unreadCount.value));
const metrics = computed(() => [
    { label: 'Total Notifications', value: loaded.value ? totalNotifications.value : null, detail: 'Your account inbox', tone: 'blue', icon: 'inbox' },
    { label: 'Unread', value: loaded.value ? unreadCount.value : null, detail: 'Awaiting your review', tone: 'amber', icon: 'bell' },
    { label: 'Read', value: loaded.value ? readCount.value : null, detail: 'In your account inbox', tone: 'green', icon: 'check' },
    { label: 'On This Page', value: loaded.value ? notifications.value.length : null, detail: 'Current filter and page', tone: 'violet', icon: 'list' },
] as const);

async function loadPage(page = 1): Promise<void> {
    loading.value = true;
    error.value = '';
    notice.value = '';
    try {
        const pageRequest = listNotifications({ status: status.value, per_page: perPage.value, page });
        const totalRequest = status.value === 'all'
            ? pageRequest
            : listNotifications({ status: 'all', per_page: 10, page: 1 });
        const [result, count, allResult] = await Promise.all([pageRequest, getUnreadCount(), totalRequest]);
        notifications.value = result.items;
        currentPage.value = result.current_page;
        lastPage.value = result.last_page;
        total.value = result.total;
        totalNotifications.value = allResult.total;
        unreadCount.value = count;
        loaded.value = true;
    } catch (exception) {
        // Keep server and transport details out of the notification page.
        error.value = notificationsApiError(exception).message;
        notifications.value = [];
    } finally {
        loading.value = false;
    }
}

async function setRead(notification: CoreNotification): Promise<void> {
    updatingId.value = notification.id;
    error.value = '';
    try {
        const updated = await setNotificationRead(notification.id, notification.read_at === null);
        notification.read_at = updated.read_at;
        await refreshCount();
        notice.value = updated.read_at === null ? 'Notification marked unread.' : 'Notification marked read.';
    } catch (exception) {
        error.value = notificationsApiError(exception).message;
    } finally {
        updatingId.value = null;
    }
}

async function refreshCount(): Promise<void> {
    unreadCount.value = await getUnreadCount();
}

async function markAllRead(): Promise<void> {
    markingAll.value = true;
    error.value = '';
    try {
        const result = await markAllNotificationsRead();
        await loadPage(currentPage.value);
        notice.value = result.remaining === 0
            ? 'All notifications marked read.'
            : `${result.updated} notifications marked read; ${result.remaining} remain. Select Mark all as read again to continue.`;
    } catch (exception) {
        error.value = notificationsApiError(exception).message;
    } finally {
        markingAll.value = false;
    }
}

function changeFilter(): void { void loadPage(1); }

function changePageSize(value: number): void {
    perPage.value = value;
    void loadPage(1);
}

function formatDate(value: string): string {
    const date = new Date(value);
    return Number.isNaN(date.valueOf()) ? value : new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' }).format(date);
}

function displayMetric(value: number | null): string {
    if (loading.value) return '…';
    return error.value || value === null ? '—' : new Intl.NumberFormat().format(value);
}

onMounted(() => { void loadPage(); });
</script>

<template>
    <div class="mc-notifications-page">
        <nav class="mc-notifications-page__breadcrumb" aria-label="Breadcrumb">
            <RouterLink to="/app">Workspace</RouterLink><span aria-hidden="true">›</span>
            <span>System</span><span aria-hidden="true">›</span><span aria-current="page">Notifications</span>
        </nav>

        <header class="mc-notifications-page__heading">
            <span class="mc-notifications-page__heading-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/></svg>
            </span>
            <div class="mc-notifications-page__heading-copy"><h1>Notification Center</h1><p>Review account notices and keep track of what you have read.</p></div>
            <RouterLink class="mc-notifications-page__account-link" to="/app">Account security</RouterLink>
        </header>

        <section class="mc-notifications-page__metrics" aria-label="Notification summary" :aria-busy="loading">
            <article v-for="metric in metrics" :key="metric.label" class="mc-notifications-page__metric">
                <span class="mc-notifications-page__metric-icon" :class="`mc-notifications-page__metric-icon--${metric.tone}`" aria-hidden="true">
                    <svg v-if="metric.icon === 'inbox'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 4h16v16H4z"/><path d="M4 13h4l2 3h4l2-3h4"/></svg>
                    <svg v-else-if="metric.icon === 'bell'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/></svg>
                    <svg v-else-if="metric.icon === 'check'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="m8 12 2.5 2.5L16.5 9"/></svg>
                    <svg v-else viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/></svg>
                </span>
                <div class="mc-notifications-page__metric-copy"><h2>{{ metric.label }}</h2><strong>{{ displayMetric(metric.value) }}</strong></div>
                <span class="mc-notifications-page__metric-detail">{{ metric.detail }}</span>
            </article>
        </section>

        <section class="mc-notifications-page__panel" aria-labelledby="notification-inbox-title" :aria-busy="loading">
            <header class="mc-notifications-page__panel-heading">
                <div class="mc-notifications-page__panel-title">
                    <span class="mc-notifications-page__panel-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/></svg>
                    </span>
                    <div><h2 id="notification-inbox-title">Your Notifications</h2><p>Account notices delivered to your inbox.</p></div>
                </div>
                <div class="mc-notifications-page__panel-actions">
                    <CoreButton variant="secondary" :disabled="unreadCount === 0 || markingAll" :loading="markingAll" @click="markAllRead">
                        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M5 12.5 9.5 17 19 7.5"/><path d="M21 12a9 9 0 1 1-3-6.7"/></svg>
                        <span>Mark all as read</span>
                    </CoreButton>
                </div>
            </header>

            <section class="mc-notifications-page__filters" aria-label="Notification filters">
                <label>Status
                    <select v-model="status" class="mc-control" name="status" @change="changeFilter">
                        <option value="all">All notifications</option>
                        <option value="unread">Unread</option>
                        <option value="read">Read</option>
                    </select>
                </label>
            </section>

            <p v-if="error" class="mc-notifications-page__state mc-notifications-page__state--error" role="alert">
                {{ error }} <RouterLink v-if="error.includes('session has expired')" class="mc-notifications-page__signin" :to="{ path: '/login', query: { redirect: '/app/notifications' } }">Sign in</RouterLink>
            </p>
            <p v-if="notice" class="mc-notifications-page__state mc-notifications-page__state--success" role="status" aria-live="polite">{{ notice }}</p>
            <p v-if="loading && !loaded" class="mc-notifications-page__loading" role="status" aria-live="polite">Loading notifications…</p>

            <div v-if="!loading && !error && notifications.length === 0" class="mc-notifications-page__empty" role="status">
                <span aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/></svg></span>
                <h3>No notifications</h3>
                <p>New account notices will appear here.</p>
            </div>

            <CoreDataTable
                v-if="!error && notifications.length > 0"
                class="mc-notifications-page__table"
                :columns="columns"
                :rows="notifications"
                row-key="id"
                :page="currentPage"
                :last-page="lastPage"
                :total="total"
                :per-page="perPage"
                :loading="loading"
                :retain-rows-while-loading="true"
                :selectable="false"
                empty-message="No notifications match this status."
                @update:page="loadPage"
                @update:per-page="changePageSize"
            >
                <template #cell-title="{ row }">
                    <div class="mc-notifications-page__table-title">
                        <strong>{{ row.title }}</strong>
                        <span>{{ row.message }}</span>
                    </div>
                </template>
                <template #cell-event_key="{ row }">
                    <span class="mc-notifications-page__type" translate="no">{{ row.event_key }}</span>
                </template>
                <template #cell-read_at="{ row }">
                    <span class="mc-notifications-page__status" :class="row.read_at === null ? 'mc-notifications-page__status--unread' : 'mc-notifications-page__status--read'">{{ row.read_at === null ? 'Unread' : 'Read' }}</span>
                </template>
                <template #cell-created_at="{ row }">
                    <time :datetime="row.created_at">{{ formatDate(row.created_at) }}</time>
                </template>
                <template #actions="{ row }">
                    <CoreButton variant="secondary" :disabled="updatingId !== null" :loading="updatingId === row.id" :aria-label="row.read_at === null ? 'Mark notification read' : 'Mark notification unread'" @click="setRead(row)">
                        {{ row.read_at === null ? 'Mark read' : 'Mark unread' }}
                    </CoreButton>
                </template>
            </CoreDataTable>
        </section>
    </div>
</template>

<style scoped>
.mc-notifications-page { color: var(--mc-ink); display: grid; gap: 18px; min-width: 0; }
.mc-notifications-page__breadcrumb { align-items: center; color: var(--mc-muted); display: flex; flex-wrap: wrap; font-size: var(--mc-type-caption); gap: 9px; }
.mc-notifications-page__breadcrumb a { color: inherit; text-decoration: none; }
.mc-notifications-page__breadcrumb a:hover { color: var(--mc-accent-dark); text-decoration: underline; text-underline-offset: 3px; }
.mc-notifications-page__breadcrumb [aria-current="page"] { color: var(--mc-ink); font-weight: 650; }
.mc-notifications-page__heading { align-items: center; display: flex; gap: 15px; min-width: 0; }
.mc-notifications-page__heading-icon { align-items: center; background: var(--mc-accent-soft); border-radius: 17px; color: var(--mc-accent); display: inline-flex; flex: 0 0 54px; height: 54px; justify-content: center; }
.mc-notifications-page__heading-icon svg { height: 29px; width: 29px; }
.mc-notifications-page__heading-copy { min-width: 0; }
.mc-notifications-page__heading h1 { color: var(--mc-ink); font-size: clamp(26px, 2.2vw, 32px); font-weight: 740; letter-spacing: -.035em; line-height: 1.12; margin: 0; text-wrap: balance; }
.mc-notifications-page__heading p { color: var(--mc-muted); font-size: var(--mc-type-body); margin: 6px 0 0; }
.mc-notifications-page__account-link { align-items: center; border: 1px solid var(--mc-line); border-radius: var(--mc-radius-control); color: var(--mc-ink); display: inline-flex; font-size: var(--mc-type-ui); font-weight: 650; justify-content: center; margin-left: auto; min-height: var(--mc-control-height); padding: 8px 14px; text-decoration: none; white-space: nowrap; }
.mc-notifications-page__account-link:hover { background: var(--mc-canvas); border-color: var(--mc-line); }
.mc-notifications-page__metrics { display: grid; gap: 14px; grid-template-columns: repeat(4, minmax(0, 1fr)); min-width: 0; }
.mc-notifications-page__metric { align-items: center; background: var(--mc-surface); border: 1px solid var(--mc-line); border-radius: 13px; box-shadow: var(--mc-shadow-card); display: grid; gap: 12px; grid-template-columns: 52px minmax(0, 1fr); min-height: 104px; min-width: 0; padding: 15px 17px; }
.mc-notifications-page__metric-icon { align-items: center; border-radius: 15px; display: inline-flex; grid-row: span 2; height: 52px; justify-content: center; width: 52px; }
.mc-notifications-page__metric-icon svg { height: 25px; width: 25px; }
.mc-notifications-page__metric-icon--blue { background: var(--mc-accent-soft); color: var(--mc-accent); }
.mc-notifications-page__metric-icon--amber { background: var(--mc-warn-soft); color: #9a5a00; }
.mc-notifications-page__metric-icon--green { background: var(--mc-good-soft); color: var(--mc-good); }
.mc-notifications-page__metric-icon--violet { background: #f0edff; color: #5b4be0; }
.mc-notifications-page__metric-copy { align-self: end; min-width: 0; }
.mc-notifications-page__metric-copy h2 { color: var(--mc-muted); font-size: 13px; font-weight: 560; line-height: 1.25; margin: 0; }
.mc-notifications-page__metric-copy strong { color: var(--mc-ink); display: block; font-size: clamp(23px, 2vw, 29px); font-variant-numeric: tabular-nums; font-weight: 730; letter-spacing: -.035em; line-height: 1.05; margin-top: 5px; }
.mc-notifications-page__metric-detail { align-self: start; color: var(--mc-muted); font-size: 11px; grid-column: 2; line-height: 1.35; min-width: 0; }
.mc-notifications-page__panel { background: var(--mc-surface); border: 1px solid var(--mc-line); border-radius: 14px; box-shadow: var(--mc-shadow-card); min-width: 0; padding: 20px; }
.mc-notifications-page__panel-heading { align-items: center; display: flex; flex-wrap: wrap; gap: 14px; justify-content: space-between; min-width: 0; }
.mc-notifications-page__panel-title { align-items: center; display: flex; gap: 11px; min-width: 0; }
.mc-notifications-page__panel-icon { align-items: center; background: var(--mc-accent-soft); border-radius: 50%; color: var(--mc-accent); display: inline-flex; flex: 0 0 30px; height: 30px; justify-content: center; }
.mc-notifications-page__panel-icon svg { height: 19px; width: 19px; }
.mc-notifications-page__panel-title h2 { color: var(--mc-ink); font-size: 19px; font-weight: 710; letter-spacing: -.025em; line-height: 1.2; margin: 0; }
.mc-notifications-page__panel-title p { color: var(--mc-muted); font-size: 13px; line-height: 1.45; margin: 4px 0 0; }
.mc-notifications-page__panel-actions { align-items: center; display: flex; flex-wrap: wrap; gap: 9px; }
.mc-notifications-page__panel-actions :deep(svg) { height: 17px; width: 17px; }
.mc-notifications-page__filters { align-items: end; border-bottom: 1px solid var(--mc-line); display: grid; gap: 12px; grid-template-columns: minmax(180px, 240px); margin: 18px 0 0; padding-bottom: 16px; }
.mc-notifications-page__filters label, .mc-notifications-page__page-size { color: var(--mc-ink); display: grid; font-size: var(--mc-type-label); font-weight: 620; gap: 6px; min-width: 0; }
.mc-notifications-page__state, .mc-notifications-page__loading { border: 1px solid var(--mc-line); border-radius: 9px; color: var(--mc-muted); margin: 16px 0 0; padding: 12px 14px; }
.mc-notifications-page__state--error { background: var(--mc-bad-soft); border-color: #f2c8c4; color: var(--mc-bad); }
.mc-notifications-page__state--success { background: var(--mc-good-soft); border-color: #b9e3cb; color: var(--mc-good); }
.mc-notifications-page__signin { color: inherit; font-weight: 700; text-underline-offset: 3px; }
.mc-notifications-page__loading { background: var(--mc-canvas); }
.mc-notifications-page__empty { align-items: center; color: var(--mc-muted); display: flex; flex-direction: column; margin: 26px auto; max-width: 34rem; padding: 20px; text-align: center; }
.mc-notifications-page__empty > span { align-items: center; background: var(--mc-accent-soft); border-radius: 14px; color: var(--mc-accent); display: inline-flex; height: 48px; justify-content: center; width: 48px; }
.mc-notifications-page__empty svg { height: 24px; width: 24px; }
.mc-notifications-page__empty h3 { color: var(--mc-ink); font-size: 17px; margin: 12px 0 0; }
.mc-notifications-page__empty p { font-size: 14px; margin: 5px 0 0; }
.mc-notifications-page__table-title { display: grid; gap: 4px; min-width: 220px; max-width: 620px; white-space: normal; }
.mc-notifications-page__table-title strong { color: var(--mc-ink); font-weight: 670; }
.mc-notifications-page__table-title span { color: var(--mc-muted); font-size: var(--mc-type-caption); line-height: 1.45; }
.mc-notifications-page__status { border-radius: 999px; font-size: 11px; font-weight: 650; padding: 3px 8px; white-space: nowrap; }
.mc-notifications-page__status--unread { background: var(--mc-accent-soft); color: var(--mc-accent-dark); }
.mc-notifications-page__status--read { background: var(--mc-canvas); color: var(--mc-muted); }
.mc-notifications-page__type { color: var(--mc-accent-dark); font-weight: 620; overflow-wrap: anywhere; }
/* Keep the notification data in a semantic list of rows while matching the Roles table treatment. */
.mc-notifications-page__panel :deep(.mc-table thead), .mc-notifications-page__panel :deep(.mc-table th) { background: var(--mc-sidebar); border-color: var(--mc-sidebar-hover); color: #fff; font-size: var(--mc-type-table, 15px); }
.mc-notifications-page__panel :deep(.mc-table th), .mc-notifications-page__panel :deep(.mc-table td) { border: 1px solid var(--mc-line); }
.mc-notifications-page__panel :deep(.mc-table th) { border-color: var(--mc-sidebar-hover); }
.mc-notifications-page__panel :deep(.mc-table__scroll) { border-color: var(--mc-line); border-radius: 9px; }

@media (max-width: 1199px) {
    .mc-notifications-page__metrics { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 700px) {
    .mc-notifications-page { gap: 15px; }
    .mc-notifications-page__heading { align-items: flex-start; display: grid; gap: 11px; grid-template-columns: 44px minmax(0, 1fr); }
    .mc-notifications-page__heading-icon { border-radius: 14px; flex-basis: 44px; height: 44px; }
    .mc-notifications-page__heading-icon svg { height: 24px; width: 24px; }
    .mc-notifications-page__heading-copy { min-width: 0; }
    .mc-notifications-page__heading h1 { font-size: 25px; }
    .mc-notifications-page__heading p { font-size: 13px; }
    .mc-notifications-page__account-link { grid-column: 2; justify-self: start; margin-left: 0; }
    .mc-notifications-page__metrics { gap: 9px; }
    .mc-notifications-page__metric { gap: 8px; grid-template-columns: 38px minmax(0, 1fr); min-height: 93px; padding: 10px; }
    .mc-notifications-page__metric-icon { border-radius: 12px; height: 38px; width: 38px; }
    .mc-notifications-page__metric-icon svg { height: 21px; width: 21px; }
    .mc-notifications-page__metric-copy h2 { font-size: 11px; }
    .mc-notifications-page__metric-copy strong { font-size: 22px; }
    .mc-notifications-page__metric-detail { font-size: 10px; }
    .mc-notifications-page__panel { border-radius: 12px; padding: 15px; }
    .mc-notifications-page__panel-heading { align-items: flex-start; }
    .mc-notifications-page__panel-actions { width: 100%; }
    .mc-notifications-page__panel-actions :deep(.mc-button) { justify-content: center; width: 100%; }
    .mc-notifications-page__filters { gap: 10px; grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 360px) {
    .mc-notifications-page__metrics { grid-template-columns: minmax(0, 1fr); }
    .mc-notifications-page__metric { grid-template-columns: 46px minmax(0, 1fr); }
    .mc-notifications-page__metric-icon { height: 44px; width: 44px; }
}
</style>
