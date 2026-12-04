<script setup lang="ts">
import { onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import axios from 'axios';
import { RouterLink } from 'vue-router';
import { CoreButton, CoreConfirmDialog, CoreDataTable, CoreField, CoreTextInput, CoreToast } from '@itassistance-bd/ui';
import type { CoreDataTableColumn } from '@itassistance-bd/ui';
import { bulkUsers, exportUsers, getCapabilities, listUsers, trashUser, updateUserStatus, userApiErrorMessage } from '../api';
import type { BulkUserOperation, ManagedUser, UserCapabilities, UserPageMeta } from '../types';
import UserImportDialog from './UserImportDialog.vue';
import type { UserImportResult } from '../types';

const columns: CoreDataTableColumn[] = [
    { key: 'name', label: 'Name', sortable: true, required: true },
    { key: 'email', label: 'Email', sortable: true },
    { key: 'email_verified_at', label: 'Email verification', sortable: true },
    { key: 'is_active', label: 'Account status', sortable: true },
    { key: 'created_at', label: 'Created', sortable: true },
];

const users = ref<ManagedUser[]>([]);
const capabilities = ref<UserCapabilities | null>(null);
const selectedIds = ref<Array<string | number>>([]);
const visibleColumnKeys = ref(columns.map((column) => column.key));
const filters = reactive({ search: '', status: '', email_verified: '' });
const sort = reactive({ by: 'created_at', direction: 'desc' as 'asc' | 'desc' });
const meta = ref<UserPageMeta>({ current_page: 1, per_page: 25, total: 0, last_page: 1, from: null, to: null });
const loading = ref(false);
const error = ref('');
const toast = ref('');
const toastVariant = ref<'success' | 'error'>('success');
const pending = ref<{ operation: string; id?: string | number } | null>(null);
const confirmOpen = ref(false);
const importOpen = ref(false);
const exporting = ref(false);
const activeFilterCount = () => Number(Boolean(filters.search.trim())) + Number(Boolean(filters.status)) + Number(Boolean(filters.email_verified));
const userInitials = (name: string) => name.trim().split(/\s+/).slice(0, 2).map((part) => part[0]?.toLocaleUpperCase() ?? '').join('');
const userMetrics = ref<{ users: number | null; active_users: number | null; inactive_users: number | null; unverified_users: number | null } | null>(null);
const metricsLoading = ref(true);
const dashboardApiBase = document.querySelector<HTMLElement>('#master-core-auth')?.dataset.dashboardApiBase ?? '/api/v1/core/dashboard';
let searchTimer: ReturnType<typeof setTimeout> | undefined;
let activeController: AbortController | null = null;
let latestRequest = 0;
let lastRequestKey = '';

function requestKey(): string {
    return JSON.stringify({
        search: filters.search.trim(),
        status: filters.status,
        email_verified: filters.email_verified,
        sort_by: sort.by,
        sort_direction: sort.direction,
        page: meta.value.current_page,
        per_page: meta.value.per_page,
    });
}

async function load(force = false): Promise<void> {
    const key = requestKey();
    if (!force && key === lastRequestKey) return;
    lastRequestKey = key;
    const requestId = ++latestRequest;
    activeController?.abort();
    const controller = new AbortController();
    activeController = controller;
    loading.value = true;
    error.value = '';
    try {
        const result = await listUsers({
            search: filters.search.trim() || undefined,
            status: filters.status || undefined,
            email_verified: filters.email_verified || undefined,
            sort_by: sort.by,
            sort_direction: sort.direction,
            page: meta.value.current_page,
            per_page: meta.value.per_page,
        }, false, controller.signal);
        if (requestId !== latestRequest) return;
        users.value = result.users;
        meta.value = result.meta;
    } catch (exception) {
        if (requestId !== latestRequest) return;
        error.value = userApiErrorMessage(exception);
    } finally {
        if (requestId === latestRequest) loading.value = false;
    }
}

function clearSearchTimer(): void {
    if (searchTimer !== undefined) clearTimeout(searchTimer);
    searchTimer = undefined;
}

function applyFilters(): void {
    clearSearchTimer();
    meta.value.current_page = 1;
    selectedIds.value = [];
    void load();
}

watch(() => filters.search, () => {
    clearSearchTimer();
    searchTimer = setTimeout(applyFilters, 350);
});

watch(() => [filters.status, filters.email_verified], applyFilters);

onBeforeUnmount(() => {
    clearSearchTimer();
    latestRequest++;
    activeController?.abort();
});

onMounted(async () => {
    try { capabilities.value = await getCapabilities(); } catch { capabilities.value = null; }
    await Promise.all([load(), loadUserMetrics()]);
});

async function loadUserMetrics(): Promise<void> {
    metricsLoading.value = true;
    const [dashboard, unverified] = await Promise.allSettled([
        axios.get<{ data: { access: { users: boolean }; metrics: { users: number | null; active_users: number | null; inactive_users: number | null } } }>(dashboardApiBase),
        // The endpoint accepts its configured page sizes only; ten rows still returns the full filtered total.
        listUsers({ email_verified: 'unverified', per_page: 10 }),
    ]);
    const totals = dashboard.status === 'fulfilled' && dashboard.value.data.data.access.users
        ? dashboard.value.data.data.metrics
        : null;

    userMetrics.value = {
        users: totals?.users ?? null,
        active_users: totals?.active_users ?? null,
        inactive_users: totals?.inactive_users ?? null,
        unverified_users: unverified.status === 'fulfilled' ? unverified.value.meta.total : null,
    };
    metricsLoading.value = false;
}

const metricCards = () => [
    { label: 'Total Users', value: userMetrics.value?.users, detail: userMetrics.value?.users == null ? 'Not available to this account' : 'Registered accounts', tone: 'blue', icon: 'users' },
    { label: 'Active Users', value: userMetrics.value?.active_users, detail: userMetrics.value?.active_users == null ? 'Not available to this account' : 'Accounts enabled to sign in', tone: 'green', icon: 'active' },
    { label: 'Inactive Users', value: userMetrics.value?.inactive_users, detail: userMetrics.value?.inactive_users == null ? 'Not available to this account' : 'Accounts currently disabled', tone: 'neutral', icon: 'inactive' },
    { label: 'Unverified Users', value: userMetrics.value?.unverified_users, detail: userMetrics.value?.unverified_users == null ? 'Could not load verification total' : 'Accounts awaiting email verification', tone: 'amber', icon: 'unverified' },
] as const;

function search(): void {
    applyFilters();
}

async function refreshUsers(): Promise<void> {
    await Promise.all([load(true), loadUserMetrics()]);
}

async function exportFilteredUsers(): Promise<void> {
    exporting.value = true;
    try {
        const blob = await exportUsers({
            search: filters.search.trim() || undefined,
            status: filters.status || undefined,
            email_verified: filters.email_verified || undefined,
            sort_by: sort.by,
            sort_direction: sort.direction,
        });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = 'users.csv';
        link.click();
        window.setTimeout(() => URL.revokeObjectURL(url), 1000);
        toast.value = 'Filtered users CSV downloaded.';
        toastVariant.value = 'success';
    } catch (exception) {
        toast.value = userApiErrorMessage(exception);
        toastVariant.value = 'error';
    } finally {
        exporting.value = false;
    }
}

function importCompleted(result: UserImportResult): void {
    toast.value = `Import complete: ${result.imported} imported, ${result.skipped} skipped, ${result.failed} failed.`;
    toastVariant.value = result.failed > 0 ? 'error' : 'success';
    void load(true);
    void loadUserMetrics();
}

function clearFilters(): void {
    filters.search = '';
    filters.status = '';
    filters.email_verified = '';
    applyFilters();
}

function pageChanged(page: number): void {
    meta.value.current_page = page;
    selectedIds.value = [];
    void load();
}

function pageSizeChanged(size: number): void {
    if (size === meta.value.per_page) return;
    meta.value.per_page = size;
    meta.value.current_page = 1;
    void load();
}

function sortChanged(key: string, direction: 'asc' | 'desc'): void {
    if (!columns.some((column) => column.key === key && column.sortable)) return;
    sort.by = key;
    sort.direction = direction;
    meta.value.current_page = 1;
    void load();
}

function ask(operation: string, id?: string | number): void {
    pending.value = { operation, id };
    confirmOpen.value = true;
}

const confirmMessage = () => {
    if (!pending.value) return '';
    const bulk = pending.value.operation.startsWith('bulk:');
    const operation = pending.value.operation.replace('bulk:', '');
    const subject = bulk ? `${selectedIds.value.length} selected users` : 'this user';
    const wording: Record<string, string> = { activate: 'activate', deactivate: 'deactivate', trash: 'move to trash' };
    return `Are you sure you want to ${wording[operation] ?? operation} ${subject}?`;
};

async function confirmAction(): Promise<void> {
    if (!pending.value) return;
    loading.value = true;
    const operation = pending.value.operation.replace('bulk:', '') as BulkUserOperation;
    try {
        if (pending.value.operation.startsWith('bulk:')) {
            const count = await bulkUsers(operation, selectedIds.value);
            toast.value = `${count} users ${operation === 'trash' ? 'moved to trash' : `${operation}d`}.`;
            toastVariant.value = 'success';
            selectedIds.value = [];
        } else if (pending.value.id !== undefined && operation === 'trash') {
            await trashUser(pending.value.id);
            toast.value = 'User moved to trash.';
            toastVariant.value = 'success';
        } else if (pending.value.id !== undefined) {
            await updateUserStatus(pending.value.id, operation === 'activate');
            toast.value = `User ${operation}d.`;
            toastVariant.value = 'success';
        }
        confirmOpen.value = false;
        pending.value = null;
        await load(true);
        await loadUserMetrics();
    } catch (exception) {
        toast.value = userApiErrorMessage(exception);
        toastVariant.value = 'error';
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <section class="mc-users-page mc-users-page--list">
        <nav class="mc-users-page__breadcrumbs" aria-label="Breadcrumb">
            <RouterLink to="/app" aria-label="Workspace">
                <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
                <span>Workspace</span>
            </RouterLink>
            <span aria-hidden="true">›</span><span>User Management</span><span aria-hidden="true">›</span><span aria-current="page">Users</span>
        </nav>
        <header class="mc-users-page__page-heading">
            <span class="mc-users-page__heading-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8" r="4"/><path d="M3 20v-1a6 6 0 0 1 12 0v1M16 4a4 4 0 0 1 0 8m2 2a5 5 0 0 1 3 4.6V20"/></svg></span>
            <div><h1>Users</h1><p>Search, review, and manage application users.</p></div>
        </header>
        <section v-if="capabilities?.view" class="mc-users-page__metrics" aria-label="User summary" :aria-busy="metricsLoading">
            <article v-for="metric in metricCards()" :key="metric.label" class="mc-users-page__metric">
                <span class="mc-users-page__metric-icon" :class="`mc-users-page__metric-icon--${metric.tone}`" aria-hidden="true">
                    <svg v-if="metric.icon === 'users'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8" r="4"/><path d="M3 20v-1a6 6 0 0 1 12 0v1M16 4a4 4 0 0 1 0 8m2 2a5 5 0 0 1 3 4.6V20"/></svg>
                    <svg v-else-if="metric.icon === 'active'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8" r="4"/><path d="M3 20v-1a6 6 0 0 1 12 0v1M16 4a4 4 0 0 1 0 8m2 2a5 5 0 0 1 3 4.6V20"/><path d="m16 19 2 2 4-4"/></svg>
                    <svg v-else-if="metric.icon === 'inactive'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8" r="4"/><path d="M3 20v-1a6 6 0 0 1 12 0v1M16 4a4 4 0 0 0 0 8m2 2a5 5 0 0 1 3 4.6V20"/><path d="M16 18h5"/></svg>
                    <svg v-else viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m4 7 8 6 8-6"/><path d="M17 3v4m-2-2h4"/></svg>
                </span>
                <div class="mc-users-page__metric-copy"><h2>{{ metric.label }}</h2><strong aria-live="polite">{{ metric.value == null ? (metricsLoading ? '…' : '—') : metric.value.toLocaleString() }}</strong></div>
                <span class="mc-users-page__metric-detail">{{ metricsLoading && metric.value == null ? 'Loading account total' : metric.detail }}</span>
            </article>
        </section>
        <section v-if="capabilities?.view" class="mc-users-page__panel" aria-labelledby="users-list-title">
            <header class="mc-users-page__panel-heading">
                <div class="mc-users-page__panel-title">
                    <span class="mc-users-page__panel-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8" r="4"/><path d="M3 20v-1a6 6 0 0 1 12 0v1M16 4a4 4 0 0 0 0 8m2 2a5 5 0 0 1 3 4.6V20"/></svg></span>
                    <div><h2 id="users-list-title">Existing Users</h2><p>Search and manage application accounts.</p></div>
                </div>
                <div class="mc-users-page__actions">
                    <RouterLink v-if="capabilities.view" class="mc-users-page__trash-action" to="/app/users/trash"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16M10 11v6m4-6v6M5 7l1 14h12l1-14M9 7V4h6v3"/></svg>Trash</RouterLink>
                    <CoreButton class="mc-users-page__export-action" variant="secondary" :disabled="exporting || !capabilities.export" :loading="exporting" :aria-describedby="!capabilities.export ? 'user-csv-permission-note' : undefined" :title="!capabilities.export ? 'Requires export-users authorization' : 'Export filtered users'" @click="exportFilteredUsers"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12m0 0 4-4m-4 4-4-4M5 17v3h14v-3"/></svg>Export Users</CoreButton>
                    <CoreButton class="mc-users-page__import-action" variant="secondary" :disabled="!capabilities.import || !capabilities.create" :aria-describedby="!capabilities.import || !capabilities.create ? 'user-csv-permission-note' : undefined" :title="!capabilities.import || !capabilities.create ? 'Requires import-users and create-users authorization' : 'Import users from CSV'" @click="importOpen = true"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V4m0 0 4 4m-4-4L8 8M5 14v5h14v-5"/></svg>Import Users</CoreButton>
                    <RouterLink v-if="capabilities.create" class="mc-button mc-button--secondary mc-users-page__create-action" to="/app/users/create"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>New User</RouterLink>
                </div>
            </header>
            <p v-if="!capabilities.export || !capabilities.import || !capabilities.create" id="user-csv-permission-note" class="mc-users-page__permission-note" role="note">
                <span v-if="!capabilities.export">Export requires the <code>export-users</code> permission. </span>
                <span v-if="!capabilities.import || !capabilities.create">Import requires the <code>import-users</code> permission and <code>create-users</code> authorization.</span>
            </p>
            <form class="mc-users-page__filters" role="search" @submit.prevent="search">
                <CoreField v-slot="{ id }" label="Search users"><CoreTextInput :id="id" v-model="filters.search" placeholder="Name or email" /></CoreField>
                <CoreField v-slot="{ id }" label="Account status"><select :id="id" v-model="filters.status" class="mc-control"><option value="">All statuses</option><option value="active">Active</option><option value="inactive">Inactive</option></select></CoreField>
                <CoreField v-slot="{ id }" label="Email verification"><select :id="id" v-model="filters.email_verified" class="mc-control"><option value="">All users</option><option value="verified">Verified</option><option value="unverified">Unverified</option></select></CoreField>
                <CoreButton type="button" variant="secondary" aria-label="Refresh users" title="Refresh users" :loading="loading || metricsLoading" @click="refreshUsers">
                    <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 11a8 8 0 0 0-14.9-4L4 9"/><path d="M4 4v5h5"/><path d="M4 13a8 8 0 0 0 14.9 4L20 15"/><path d="M20 20v-5h-5"/></svg>
                    <span>Refresh users</span>
                </CoreButton>
            </form>
            <div v-if="selectedIds.length && capabilities.status" class="mc-users-page__bulk-actions" role="group" aria-label="Bulk user actions">
                <span>{{ selectedIds.length }} selected</span>
                <CoreButton variant="secondary" :loading="loading" @click="ask('bulk:activate')">Activate</CoreButton>
                <CoreButton variant="secondary" :loading="loading" @click="ask('bulk:deactivate')">Deactivate</CoreButton>
                <CoreButton v-if="capabilities.delete" variant="danger" :loading="loading" @click="ask('bulk:trash')">Move to trash</CoreButton>
            </div>
            <p class="mc-users-page__table-scroll-cue" aria-hidden="true">Scroll horizontally to view all columns.</p>
            <div class="mc-users-page__table-region">
        <CoreDataTable
            v-model:selected-ids="selectedIds"
            v-model:visible-column-keys="visibleColumnKeys"
            :columns="columns"
            :rows="users"
            :page="meta.current_page"
            :last-page="meta.last_page"
            :total="meta.total"
            :per-page="meta.per_page"
            :loading="loading"
            :retain-rows-while-loading="true"
            :error="error"
            :sort-by="sort.by"
            :sort-direction="sort.direction"
            preference-key="master-core.users"
            :active-filter-count="activeFilterCount()"
            @update:page="pageChanged"
            @update:per-page="pageSizeChanged"
            @update:sort="sortChanged"
            @reset-filters="clearFilters"
        >
            <template #error>
                <div class="mc-table__state mc-table__state--error" role="alert">
                    <p>{{ error }}</p>
                    <CoreButton variant="secondary" :loading="loading" @click="load(true)">Retry</CoreButton>
                </div>
            </template>
            <template #cell-name="{ row }">
                <span class="mc-users-page__user-cell"><span class="mc-users-page__user-avatar" aria-hidden="true">{{ userInitials(row.name) }}</span><span>{{ row.name }}</span></span>
            </template>
            <template #cell-email_verified_at="{ row }">
                <span :class="row.email_verified_at ? 'mc-users-page__status--good' : 'mc-users-page__status--warning'" class="mc-users-page__status">{{ row.email_verified_at ? 'Verified' : 'Unverified' }}</span>
            </template>
            <template #cell-is_active="{ row }">
                <span :class="row.is_active ? 'mc-users-page__status--good' : 'mc-users-page__status--neutral'" class="mc-users-page__status">{{ row.is_active ? 'Active' : 'Inactive' }}</span>
            </template>
            <template #cell-created_at="{ row }">{{ row.created_at ? new Date(row.created_at).toLocaleDateString() : '—' }}</template>
            <template #actions="{ row }">
                <div class="mc-user-actions">
                    <RouterLink class="mc-icon-action mc-icon-action--view" :to="`/app/users/${row.id}`" :aria-label="`View ${row.name}`" data-tooltip="View" title="View">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                    </RouterLink>
                    <RouterLink v-if="capabilities?.update" class="mc-icon-action mc-icon-action--edit" :to="`/app/users/${row.id}/edit`" :aria-label="`Edit ${row.name}`" data-tooltip="Edit" title="Edit">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 5 4 4M4 20l4-.8L19 8a2.1 2.1 0 0 0-3-3L5 16l-1 4Z"/></svg>
                    </RouterLink>
                    <button v-if="capabilities?.status" class="mc-icon-action" :class="row.is_active ? 'mc-icon-action--deactivate' : 'mc-icon-action--activate'" type="button" :aria-label="`${row.is_active ? 'Deactivate' : 'Activate'} ${row.name}`" :data-tooltip="row.is_active ? 'Deactivate' : 'Activate'" :title="row.is_active ? 'Deactivate' : 'Activate'" @click="ask(row.is_active ? 'deactivate' : 'activate', row.id)">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v9"/><path d="M6.1 5.9a8 8 0 1 0 11.8 0"/></svg>
                    </button>
                    <button v-if="capabilities?.delete" class="mc-icon-action mc-icon-action--danger" type="button" :aria-label="`Move ${row.name} to trash`" data-tooltip="Move to trash" title="Move to trash" @click="ask('trash', row.id)">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M10 11v6m4-6v6M5 7l1 14h12l1-14M9 7V4h6v3"/></svg>
                    </button>
                </div>
            </template>
        </CoreDataTable>
            </div>
        </section>
        <CoreToast v-if="toast" :message="toast" :variant="toastVariant" @dismiss="toast = ''" />
        <UserImportDialog :open="importOpen" @close="importOpen = false" @complete="importCompleted" />
        <CoreConfirmDialog
            :open="confirmOpen"
            title="Confirm user action"
            :message="confirmMessage()"
            :confirm-label="pending?.operation.includes('trash') || pending?.operation.includes('deactivate') ? 'Confirm' : 'Continue'"
            :destructive="Boolean(pending?.operation.includes('trash') || pending?.operation.includes('deactivate'))"
            @cancel="confirmOpen = false"
            @confirm="confirmAction"
        />
    </section>
</template>
