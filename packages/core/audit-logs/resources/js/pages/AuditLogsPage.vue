<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { CoreButton, CoreDataTable } from '@itassistance-bd/ui';
import type { CoreDataTableColumn } from '@itassistance-bd/ui';
import { auditApiError, getAuditEvent, listAuditEvents } from '../api';
import type { AuditEventRecord, AuditFilters, AuditPageMeta } from '../types';

interface AuditRow extends AuditEventRecord { actor_label: string; subject_label: string; [key: string]: unknown }
const rows = ref<AuditRow[]>([]);
const detail = ref<AuditEventRecord | null>(null);
const loading = ref(false);
const loaded = ref(false);
const error = ref('');
const forbidden = ref(false);
const meta = ref<AuditPageMeta>({ current_page: 1, last_page: 1, per_page: 25, total: 0 });
const filters = reactive<AuditFilters>({ page: 1, per_page: 25, sort: 'occurred_at', direction: 'desc' });
const columns: CoreDataTableColumn[] = [
    { key: 'occurred_at', label: 'When', sortable: true, required: true },
    { key: 'event_name', label: 'Event' },
    { key: 'category', label: 'Category' },
    { key: 'outcome', label: 'Outcome' },
    { key: 'actor_label', label: 'Actor' },
    { key: 'subject_label', label: 'Subject' },
];

const pageSucceeded = computed(() => loaded.value && !error.value && !loading.value ? rows.value.filter((row) => row.outcome === 'succeeded').length : null);
const pageAttention = computed(() => loaded.value && !error.value && !loading.value ? rows.value.filter((row) => row.outcome === 'failed' || row.outcome === 'denied').length : null);
const metrics = computed(() => [
    { label: 'Matching Events', value: loaded.value && !error.value && !loading.value ? meta.value.total : null, detail: 'Current filters · max 90 days', tone: 'blue', icon: 'list' },
    { label: 'Events on Page', value: loaded.value && !error.value && !loading.value ? rows.value.length : null, detail: 'Current results page', tone: 'violet', icon: 'clock' },
    { label: 'Succeeded on Page', value: pageSucceeded.value, detail: 'Current results page', tone: 'green', icon: 'check' },
    { label: 'Failed or Denied', value: pageAttention.value, detail: 'Current results page', tone: 'amber', icon: 'alert' },
] as const);

async function load(): Promise<void> {
    loading.value = true;
    error.value = '';
    forbidden.value = false;
    try {
        const result = await listAuditEvents(filters);
        rows.value = result.events.map((event): AuditRow => ({
            ...event,
            actor_label: event.actor?.id ?? 'System/guest',
            subject_label: event.subject?.id ?? '—',
        }));
        meta.value = result.meta;
        loaded.value = true;
    } catch (cause) {
        const failure = auditApiError(cause);
        forbidden.value = failure.status === 403;
        error.value = forbidden.value ? 'You do not have permission to view audit history.' : failure.message;
    } finally {
        loading.value = false;
    }
}

async function showDetail(id: string): Promise<void> {
    try {
        detail.value = await getAuditEvent(id);
    } catch (cause) {
        const failure = auditApiError(cause);
        forbidden.value = failure.status === 403;
        error.value = forbidden.value ? 'You do not have permission to view audit details.' : failure.message;
    }
}

function submitFilters(): void { filters.page = 1; void load(); }
function clearFilters(): void {
    Object.assign(filters, { search: '', from: '', to: '', event_name: '', category: '', outcome: '', actor_id: '', subject_id: '', correlation_id: '', page: 1 });
    void load();
}
function activeFilterCount(): number {
    return Object.entries(filters).filter(([key, value]) => !['page', 'per_page', 'sort', 'direction'].includes(key) && value !== undefined && value !== '').length;
}
function updatePage(page: number): void { filters.page = page; void load(); }
function updatePerPage(perPage: number): void { filters.per_page = perPage; filters.page = 1; void load(); }
function updateSort(key: string, direction: 'asc' | 'desc'): void {
    if (key !== 'occurred_at') return;
    filters.sort = 'occurred_at'; filters.direction = direction; filters.page = 1; void load();
}
function formatTime(value: string): string { return new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value)); }
function displayMetric(value: number | null): string { return loading.value ? '…' : value === null ? '—' : new Intl.NumberFormat().format(value); }

onMounted(() => { void load(); });
</script>

<template>
    <div class="mc-audit-page">
        <nav class="mc-audit-page__breadcrumb" aria-label="Breadcrumb">
            <RouterLink to="/app">Workspace</RouterLink><span aria-hidden="true">›</span>
            <span>System</span><span aria-hidden="true">›</span><span aria-current="page">Audit Logs</span>
        </nav>

        <header class="mc-audit-page__heading">
            <span class="mc-audit-page__heading-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
            </span>
            <div class="mc-audit-page__heading-copy"><h1>Audit Logs</h1><p>Review read-only security and administration history.</p></div>
        </header>

        <section class="mc-audit-page__metrics" aria-label="Audit event summary" :aria-busy="loading">
            <article v-for="metric in metrics" :key="metric.label" class="mc-audit-page__metric">
                <span class="mc-audit-page__metric-icon" :class="`mc-audit-page__metric-icon--${metric.tone}`" aria-hidden="true">
                    <svg v-if="metric.icon === 'list'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/></svg>
                    <svg v-else-if="metric.icon === 'clock'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                    <svg v-else-if="metric.icon === 'check'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="m5 12 4 4L19 6"/><circle cx="12" cy="12" r="9"/></svg>
                    <svg v-else viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 8v5m0 3h.01"/><path d="m10.3 3.9-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.7-3.1l-8-14a2 2 0 0 0-3.4 0Z"/></svg>
                </span>
                <div class="mc-audit-page__metric-copy"><h2>{{ metric.label }}</h2><strong>{{ displayMetric(metric.value) }}</strong></div>
                <span class="mc-audit-page__metric-detail">{{ metric.detail }}</span>
            </article>
        </section>

        <section class="mc-audit-page__panel" aria-labelledby="audit-history-title">
            <header class="mc-audit-page__panel-heading">
                <div class="mc-audit-page__panel-title">
                    <span class="mc-audit-page__panel-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M5 4h14v16l-4-2-3 2-3-2-4 2V4Z"/><path d="M8 8h8M8 12h8"/></svg>
                    </span>
                    <div><h2 id="audit-history-title">Audit Event History</h2><p>Search and review recorded events. Audit records are read-only.</p></div>
                </div>
                <div class="mc-audit-page__panel-actions">
                    <!-- V1 has no export endpoint; refresh uses the existing authorized read API. -->
                    <CoreButton variant="secondary" :disabled="loading" aria-label="Refresh audit logs" @click="load">
                        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 7v5h-5M4 17v-5h5"/><path d="M5.6 9A7 7 0 0 1 18 6l2 6M4 12l2 6a7 7 0 0 0 12.4-3"/></svg>
                        <span>{{ loading ? 'Refreshing…' : 'Refresh logs' }}</span>
                    </CoreButton>
                </div>
            </header>

            <form class="mc-audit-page__filters" aria-label="Filter audit events" @submit.prevent="submitFilters">
                <label class="mc-audit-page__search">Search events or IDs<input v-model="filters.search" class="mc-control" type="search" name="search" maxlength="120" placeholder="Search events or IDs…" autocomplete="off"></label>
                <label>From<input v-model="filters.from" class="mc-control" type="date" name="from"></label>
                <label>To<input v-model="filters.to" class="mc-control" type="date" name="to"></label>
                <label>Category<select v-model="filters.category" class="mc-control" name="category"><option value="">All categories</option><option value="authentication">Authentication</option><option value="user_management">User Management</option><option value="roles_permissions">Roles &amp; Permissions</option><option value="settings">Settings</option></select></label>
                <label>Outcome<select v-model="filters.outcome" class="mc-control" name="outcome"><option value="">All outcomes</option><option value="succeeded">Succeeded</option><option value="failed">Failed</option><option value="denied">Denied</option></select></label>
                <CoreButton variant="primary" type="submit" :disabled="loading">Search</CoreButton>
                <details class="mc-audit-page__more-filters">
                    <summary>More filters</summary>
                    <div class="mc-audit-page__more-grid">
                        <label>Event name<input v-model="filters.event_name" class="mc-control" type="text" name="event_name" maxlength="120" autocomplete="off"></label>
                        <label>Actor ID<input v-model="filters.actor_id" class="mc-control" type="text" name="actor_id" maxlength="191" autocomplete="off"></label>
                        <label>Subject ID<input v-model="filters.subject_id" class="mc-control" type="text" name="subject_id" maxlength="191" autocomplete="off"></label>
                        <label>Correlation ID<input v-model="filters.correlation_id" class="mc-control" type="text" name="correlation_id" maxlength="64" autocomplete="off"></label>
                    </div>
                </details>
            </form>

            <p v-if="forbidden" class="mc-audit-page__state mc-audit-page__state--error" role="alert">{{ error }}</p>
            <p v-else-if="error" class="mc-audit-page__state mc-audit-page__state--error" role="alert">{{ error }}</p>
            <p v-if="loading && rows.length === 0 && !forbidden" class="mc-audit-page__state" role="status" aria-live="polite">Loading audit history…</p>

            <CoreDataTable
                v-if="!forbidden && !error"
                :columns="columns"
                :rows="rows"
                row-key="id"
                :page="meta.current_page"
                :last-page="meta.last_page"
                :total="meta.total"
                :per-page="meta.per_page"
                :loading="loading"
                :retain-rows-while-loading="true"
                :selectable="false"
                sort-by="occurred_at"
                :sort-direction="filters.direction"
                preference-key="master-core.audit-logs"
                :active-filter-count="activeFilterCount()"
                empty-message="No audit events match these filters."
                @update:page="updatePage"
                @update:per-page="updatePerPage"
                @update:sort="updateSort"
                @reset-filters="clearFilters"
            >
                <template #cell-occurred_at="{ row }">{{ formatTime(row.occurred_at) }}</template>
                <template #cell-event_name="{ row }"><span class="mc-audit-page__event-name" translate="no">{{ row.event_name }}</span></template>
                <template #cell-category="{ row }">{{ row.category.replaceAll('_', ' ') }}</template>
                <template #cell-outcome="{ row }"><span class="mc-audit-page__outcome" :class="`mc-audit-page__outcome--${row.outcome}`">{{ row.outcome }}</span></template>
                <template #cell-actor_label="{ row }">{{ row.actor_label }}</template>
                <template #cell-subject_label="{ row }">{{ row.subject_label }}</template>
                <template #actions="{ row }"><button type="button" class="mc-button mc-button--secondary mc-audit-page__view-button" :aria-label="`View details for ${row.event_name}`" @click="showDetail(row.id)">View details</button></template>
            </CoreDataTable>

            <section v-if="detail && !forbidden" class="mc-audit-page__detail" aria-labelledby="audit-detail-title">
                <div class="mc-audit-page__detail-heading"><div><h3 id="audit-detail-title">Event details</h3><p>Read-only event record</p></div><button class="mc-button mc-button--secondary" type="button" @click="detail = null">Close details</button></div>
                <dl>
                    <dt>Event</dt><dd class="mc-audit-page__event-name" translate="no">{{ detail.event_name }}</dd>
                    <dt>Category</dt><dd>{{ detail.category.replaceAll('_', ' ') }}</dd>
                    <dt>Outcome</dt><dd>{{ detail.outcome }}</dd>
                    <dt>Occurred</dt><dd>{{ formatTime(detail.occurred_at) }}</dd>
                    <dt>Source</dt><dd>{{ detail.source }}</dd>
                    <dt>Actor</dt><dd>{{ detail.actor?.id ?? 'System/guest' }}</dd>
                    <dt>Subject</dt><dd>{{ detail.subject?.id ?? '—' }}</dd>
                    <dt>Correlation ID</dt><dd>{{ detail.correlation_id ?? '—' }}</dd>
                    <dt>Request</dt><dd>{{ [detail.request_method, detail.route_name].filter(Boolean).join(' · ') || 'Not recorded' }}</dd>
                    <dt>IP address</dt><dd>{{ detail.ip_address ?? 'Not recorded' }}</dd>
                    <dt>User-Agent</dt><dd class="mc-audit-page__long-value">{{ detail.user_agent ?? 'Not recorded' }}</dd>
                </dl>
                <h4>Change summary</h4>
                <pre>{{ JSON.stringify({ before: detail.before_values, after: detail.after_values, metadata: detail.metadata }, null, 2) }}</pre>
            </section>
        </section>
    </div>
</template>

<style scoped>
.mc-audit-page { color: var(--mc-ink); display: grid; gap: 18px; min-width: 0; }
.mc-audit-page__breadcrumb { align-items: center; color: var(--mc-muted); display: flex; flex-wrap: wrap; font-size: var(--mc-type-caption); gap: 9px; }
.mc-audit-page__breadcrumb a { color: inherit; text-decoration: none; }
.mc-audit-page__breadcrumb a:hover { color: var(--mc-accent-dark); text-decoration: underline; text-underline-offset: 3px; }
.mc-audit-page__breadcrumb [aria-current="page"] { color: var(--mc-ink); font-weight: 650; }
.mc-audit-page__heading { align-items: center; display: flex; gap: 15px; min-width: 0; }
.mc-audit-page__heading-icon { align-items: center; background: var(--mc-accent-soft); border-radius: 17px; color: var(--mc-accent); display: inline-flex; flex: 0 0 54px; height: 54px; justify-content: center; }
.mc-audit-page__heading-icon svg { height: 29px; width: 29px; }
.mc-audit-page__heading-copy { min-width: 0; }
.mc-audit-page__heading h1 { color: var(--mc-ink); font-size: clamp(26px, 2.2vw, 32px); font-weight: 740; letter-spacing: -.035em; line-height: 1.12; margin: 0; text-wrap: balance; }
.mc-audit-page__heading p { color: var(--mc-muted); font-size: var(--mc-type-body); margin: 6px 0 0; }
.mc-audit-page__metrics { display: grid; gap: 14px; grid-template-columns: repeat(4, minmax(0, 1fr)); min-width: 0; }
.mc-audit-page__metric { align-items: center; background: var(--mc-surface); border: 1px solid var(--mc-line); border-radius: 13px; box-shadow: var(--mc-shadow-card); display: grid; gap: 12px; grid-template-columns: 52px minmax(0, 1fr); min-height: 104px; min-width: 0; padding: 15px 17px; }
.mc-audit-page__metric-icon { align-items: center; border-radius: 15px; display: inline-flex; grid-row: span 2; height: 52px; justify-content: center; width: 52px; }
.mc-audit-page__metric-icon svg { height: 25px; width: 25px; }
.mc-audit-page__metric-icon--blue { background: var(--mc-accent-soft); color: var(--mc-accent); }
.mc-audit-page__metric-icon--violet { background: #f0edff; color: #5b4be0; }
.mc-audit-page__metric-icon--green { background: var(--mc-good-soft); color: var(--mc-good); }
.mc-audit-page__metric-icon--amber { background: var(--mc-warn-soft); color: #9a5a00; }
.mc-audit-page__metric-copy { align-self: end; min-width: 0; }
.mc-audit-page__metric-copy h2 { color: var(--mc-muted); font-size: 13px; font-weight: 560; line-height: 1.25; margin: 0; }
.mc-audit-page__metric-copy strong { color: var(--mc-ink); display: block; font-size: clamp(23px, 2vw, 29px); font-variant-numeric: tabular-nums; font-weight: 730; letter-spacing: -.035em; line-height: 1.05; margin-top: 5px; }
.mc-audit-page__metric-detail { align-self: start; color: var(--mc-muted); font-size: 11px; grid-column: 2; line-height: 1.35; min-width: 0; }
.mc-audit-page__panel { background: var(--mc-surface); border: 1px solid var(--mc-line); border-radius: 14px; box-shadow: var(--mc-shadow-card); min-width: 0; padding: 20px; }
.mc-audit-page__panel-heading { align-items: center; display: flex; flex-wrap: wrap; gap: 14px; justify-content: space-between; min-width: 0; }
.mc-audit-page__panel-title { align-items: center; display: flex; gap: 11px; min-width: 0; }
.mc-audit-page__panel-icon { align-items: center; background: var(--mc-accent-soft); border-radius: 50%; color: var(--mc-accent); display: inline-flex; flex: 0 0 30px; height: 30px; justify-content: center; }
.mc-audit-page__panel-icon svg { height: 19px; width: 19px; }
.mc-audit-page__panel-title h2 { color: var(--mc-ink); font-size: 19px; font-weight: 710; letter-spacing: -.025em; line-height: 1.2; margin: 0; }
.mc-audit-page__panel-title p { color: var(--mc-muted); font-size: 13px; line-height: 1.45; margin: 4px 0 0; }
.mc-audit-page__panel-actions { align-items: center; display: flex; flex-wrap: wrap; gap: 9px; }
.mc-audit-page__panel-actions :deep(svg) { height: 17px; width: 17px; }
.mc-audit-page__filters { align-items: end; display: grid; gap: 10px; grid-template-columns: minmax(220px, 1.4fr) repeat(4, minmax(120px, .75fr)) auto; margin: 20px 0 16px; min-width: 0; }
.mc-audit-page__filters label, .mc-audit-page__more-grid label { color: var(--mc-ink); display: grid; font-size: var(--mc-type-label); font-weight: 620; gap: 6px; min-width: 0; }
.mc-audit-page__filters .mc-control, .mc-audit-page__more-grid .mc-control { min-width: 0; }
.mc-audit-page__filters :deep(.mc-button) { min-height: var(--mc-control-height); white-space: nowrap; }
.mc-audit-page__more-filters { align-self: center; grid-column: 1 / -1; }
.mc-audit-page__more-filters summary { color: var(--mc-accent-dark); cursor: pointer; font-size: 13px; font-weight: 650; list-style-position: inside; width: fit-content; }
.mc-audit-page__more-filters summary:focus-visible { border-radius: 4px; outline: 2px solid var(--mc-control-focus); outline-offset: 3px; }
.mc-audit-page__more-grid { display: grid; gap: 10px; grid-template-columns: repeat(4, minmax(0, 1fr)); margin-top: 12px; }
.mc-audit-page__state { background: var(--mc-canvas); border: 1px solid var(--mc-line); border-radius: 9px; color: var(--mc-muted); margin: 0 0 12px; padding: 12px 14px; }
.mc-audit-page__state--error { background: var(--mc-bad-soft); border-color: #f2c8c4; color: var(--mc-bad); }
.mc-audit-page__event-name { font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
.mc-audit-page__outcome { border-radius: 999px; display: inline-flex; font-size: 12px; font-weight: 650; padding: 4px 9px; text-transform: capitalize; white-space: nowrap; }
.mc-audit-page__outcome--succeeded { background: var(--mc-good-soft); color: var(--mc-good); }
.mc-audit-page__outcome--failed, .mc-audit-page__outcome--denied { background: var(--mc-bad-soft); color: var(--mc-bad); }
.mc-audit-page__view-button { min-height: 36px; white-space: nowrap; }
.mc-audit-page__detail { border: 1px solid var(--mc-line); border-radius: 12px; margin-top: 16px; min-width: 0; padding: 17px; }
.mc-audit-page__detail-heading { align-items: center; display: flex; flex-wrap: wrap; gap: 12px; justify-content: space-between; margin-bottom: 14px; }
.mc-audit-page__detail-heading h3, .mc-audit-page__detail h4 { color: var(--mc-ink); font-size: 16px; margin: 0; }
.mc-audit-page__detail-heading p { color: var(--mc-muted); font-size: 13px; margin: 3px 0 0; }
.mc-audit-page__detail dl { display: grid; gap: 8px 16px; grid-template-columns: minmax(110px, .3fr) minmax(0, 1fr); margin: 0; }
.mc-audit-page__detail dt { color: var(--mc-muted); font-size: var(--mc-type-caption); font-weight: 650; }
.mc-audit-page__detail dd { color: var(--mc-ink); font-size: var(--mc-type-body); margin: 0; min-width: 0; overflow-wrap: anywhere; }
.mc-audit-page__detail h4 { margin-top: 16px; }
.mc-audit-page__detail pre { background: var(--mc-canvas); border: 1px solid var(--mc-line); border-radius: 9px; font-size: 13px; max-height: 24rem; overflow: auto; padding: 13px; white-space: pre-wrap; overflow-wrap: anywhere; }
.mc-audit-page__long-value { max-height: 8rem; overflow: auto; }

@media (max-width: 1199px) {
    .mc-audit-page__metrics { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .mc-audit-page__filters { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .mc-audit-page__search { grid-column: span 2; }
    .mc-audit-page__more-filters { grid-column: 1 / -1; }
}
@media (max-width: 700px) {
    .mc-audit-page { gap: 15px; }
    .mc-audit-page__heading { align-items: flex-start; gap: 11px; }
    .mc-audit-page__heading-icon { border-radius: 14px; flex-basis: 44px; height: 44px; }
    .mc-audit-page__heading-icon svg { height: 24px; width: 24px; }
    .mc-audit-page__heading h1 { font-size: 25px; }
    .mc-audit-page__heading p { font-size: 13px; }
    .mc-audit-page__metrics { gap: 9px; }
    .mc-audit-page__metric { gap: 8px; grid-template-columns: 38px minmax(0, 1fr); min-height: 93px; padding: 10px; }
    .mc-audit-page__metric-icon { border-radius: 12px; height: 38px; width: 38px; }
    .mc-audit-page__metric-icon svg { height: 21px; width: 21px; }
    .mc-audit-page__metric-copy h2 { font-size: 11px; }
    .mc-audit-page__metric-copy strong { font-size: 22px; }
    .mc-audit-page__metric-detail { font-size: 10px; }
    .mc-audit-page__panel { border-radius: 12px; padding: 15px; }
    .mc-audit-page__panel-heading { align-items: flex-start; }
    .mc-audit-page__panel-actions { width: 100%; }
    .mc-audit-page__panel-actions :deep(.mc-button) { justify-content: center; width: 100%; }
    .mc-audit-page__filters { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .mc-audit-page__search { grid-column: 1 / -1; }
    .mc-audit-page__filters :deep(.mc-button) { width: 100%; }
    .mc-audit-page__more-filters { grid-column: 1 / -1; }
    .mc-audit-page__more-grid { grid-template-columns: minmax(0, 1fr); }
    .mc-audit-page__detail dl { grid-template-columns: minmax(0, 1fr); gap: 3px; }
    .mc-audit-page__detail dd { margin-bottom: 8px; }
}
@media (max-width: 360px) {
    .mc-audit-page__metrics { grid-template-columns: minmax(0, 1fr); }
    .mc-audit-page__metric { grid-template-columns: 46px minmax(0, 1fr); }
    .mc-audit-page__metric-icon { height: 44px; width: 44px; }
}
</style>
