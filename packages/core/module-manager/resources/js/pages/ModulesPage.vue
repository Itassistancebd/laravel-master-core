<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { CoreButton, CoreDataTable, CoreTextInput } from '@itassistance-bd/ui';
import type { CoreDataTableColumn } from '@itassistance-bd/ui';
import { getModule, listModules, moduleApiError } from '../api';
import type { ModuleFilters, ModulePageMeta, ModuleReadiness, ModuleRecord } from '../types';

interface ModuleRow extends ModuleRecord { installation_status: string }
interface ModuleMetrics { total: number | null; installed: number | null; notInstalled: number | null; dependencyIssues: number | null }

const rows = ref<ModuleRow[]>([]);
const detail = ref<ModuleRecord | null>(null);
const loading = ref(false);
const metricsLoading = ref(true);
const error = ref('');
const forbidden = ref(false);
const sessionExpired = ref(false);
const searchText = ref('');
const metrics = ref<ModuleMetrics>({ total: null, installed: null, notInstalled: null, dependencyIssues: null });
const meta = ref<ModulePageMeta>({ current_page: 1, last_page: 1, per_page: 10, total: 0 });
const filters = reactive<ModuleFilters>({ page: 1, per_page: 10, sort_by: 'name', sort_direction: 'asc' });
const columns: CoreDataTableColumn[] = [
    { key: 'name', label: 'Module', sortable: true },
    { key: 'key', label: 'Identifier', sortable: true },
    { key: 'composer_package', label: 'Composer package', sortable: true },
    { key: 'installation_status', label: 'Installation' },
    { key: 'readiness_status', label: 'Readiness', sortable: true },
];

const metricItems = [
    { key: 'total', label: 'Total Modules', detail: 'Approved Core registry entries', icon: 'layers', tone: 'blue' },
    { key: 'installed', label: 'Installed', detail: 'Packages present in Composer', icon: 'check', tone: 'green' },
    { key: 'notInstalled', label: 'Not Installed', detail: 'Packages absent from Composer', icon: 'package', tone: 'amber' },
    { key: 'dependencyIssues', label: 'Dependency Issues', detail: 'Declared dependencies missing', icon: 'warning', tone: 'violet' },
] as const;

async function load(): Promise<void> {
    loading.value = true;
    error.value = '';
    forbidden.value = false;
    sessionExpired.value = false;

    try {
        const result = await listModules(filters);
        rows.value = result.modules.map((module) => ({
            ...module,
            installation_status: module.installation.installed
                ? module.installation.version ?? 'Installed; version unavailable'
                : 'Not installed',
        }));
        meta.value = result.meta;
    } catch (cause) {
        const failure = moduleApiError(cause);
        forbidden.value = failure.status === 403;
        sessionExpired.value = failure.status === 401;
        if (forbidden.value || sessionExpired.value) {
            rows.value = [];
            detail.value = null;
        }
        error.value = forbidden.value ? 'You do not have permission to view Core modules.' : failure.message;
    } finally {
        loading.value = false;
    }
}

// Metrics use the unfiltered registry and follow API pagination so they describe the full catalog.
async function loadMetrics(): Promise<void> {
    metricsLoading.value = true;
    try {
        const firstPage = await listModules({ page: 1, per_page: 100 });
        const allModules = [...firstPage.modules];
        for (let page = 2; page <= firstPage.meta.last_page; page += 1) {
            const result = await listModules({ page, per_page: 100 });
            allModules.push(...result.modules);
        }

        metrics.value = {
            total: firstPage.meta.total,
            installed: allModules.filter((module) => module.installation.installed).length,
            notInstalled: allModules.filter((module) => !module.installation.installed).length,
            dependencyIssues: allModules.filter((module) => module.readiness_status === 'dependency_missing').length,
        };
    } catch {
        // Keep unavailable statistics neutral while leaving the main registry usable.
        metrics.value = { total: null, installed: null, notInstalled: null, dependencyIssues: null };
    } finally {
        metricsLoading.value = false;
    }
}

function metricValue(key: keyof ModuleMetrics): string {
    if (metrics.value[key] !== null) return String(metrics.value[key]);
    return metricsLoading.value ? '…' : '—';
}

async function showDetails(key: string): Promise<void> {
    detail.value = null;
    error.value = '';
    forbidden.value = false;
    sessionExpired.value = false;
    try {
        detail.value = await getModule(key);
    } catch (cause) {
        const failure = moduleApiError(cause);
        forbidden.value = failure.status === 403;
        sessionExpired.value = failure.status === 401;
        if (forbidden.value || sessionExpired.value) rows.value = [];
        error.value = forbidden.value ? 'You do not have permission to view Core module details.' : failure.message;
    }
}

function submitSearch(): void {
    filters.search = searchText.value.trim() || undefined;
    filters.page = 1;
    void load();
}

function updatePage(page: number): void { filters.page = page; void load(); }
function updatePerPage(perPage: number): void { filters.per_page = perPage; filters.page = 1; void load(); }
function updateSort(key: string, direction: 'asc' | 'desc'): void {
    const allowed = ['name', 'key', 'composer_package', 'readiness_status'];
    if (!allowed.includes(key)) return;
    filters.sort_by = key as NonNullable<ModuleFilters['sort_by']>;
    filters.sort_direction = direction;
    void load();
}

function readinessLabel(status: ModuleReadiness): string {
    const labels: Record<ModuleReadiness, string> = {
        not_installed: 'Not installed',
        dependency_missing: 'Dependency missing',
        provider_not_loaded: 'Provider not loaded',
        runtime_not_verified: 'Runtime not verified',
    };
    return labels[status];
}

onMounted(() => { void load(); void loadMetrics(); });
</script>

<template>
    <div class="mc-modules-page">
        <nav class="mc-modules-page__breadcrumb" aria-label="Breadcrumb">
            <RouterLink to="/app" aria-label="Workspace">
                <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
                <span>Workspace</span>
            </RouterLink>
            <span aria-hidden="true">›</span>
            <span>System</span>
            <span aria-hidden="true">›</span>
            <span aria-current="page">Core Modules</span>
        </nav>

        <header class="mc-modules-page__heading">
            <span class="mc-modules-page__heading-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="m3 12 9 5 9-5M3 16l9 5 9-5"/></svg>
            </span>
            <div>
                <h1>Core Modules</h1>
                <p>Review approved Core packages, installation status, and dependency readiness.</p>
            </div>
        </header>

        <section class="mc-modules-page__metrics" aria-label="Core module metrics" :aria-busy="metricsLoading">
            <article v-for="metric in metricItems" :key="metric.key" class="mc-modules-page__metric">
                <span class="mc-modules-page__metric-icon" :class="`tone-${metric.tone}`" aria-hidden="true">
                    <svg v-if="metric.icon === 'layers'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="m3 12 9 5 9-5M3 16l9 5 9-5"/></svg>
                    <svg v-else-if="metric.icon === 'check'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 4 4L19 6"/><circle cx="12" cy="12" r="9"/></svg>
                    <svg v-else-if="metric.icon === 'package'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m12 3 9 5v8l-9 5-9-5V8l9-5Z"/><path d="m3.3 8.2 8.7 5 8.7-5M12 13v8"/></svg>
                    <svg v-else viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 22 21H2L12 3Z"/><path d="M12 9v5m0 3h.01"/></svg>
                </span>
                <div class="mc-modules-page__metric-copy">
                    <h2>{{ metric.label }}</h2>
                    <strong class="mc-modules-page__metric-value" aria-live="polite">{{ metricValue(metric.key) }}</strong>
                </div>
                <span class="mc-modules-page__metric-detail">{{ metric.detail }}</span>
            </article>
        </section>

        <section class="mc-modules-page__panel" aria-labelledby="modules-panel-title">
            <header class="mc-modules-page__panel-heading">
                <span class="mc-modules-page__panel-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="m3 12 9 5 9-5M3 16l9 5 9-5"/></svg>
                </span>
                <div>
                    <h2 id="modules-panel-title">Registered Core Modules</h2>
                    <p>Read-only inventory of the modules approved for this application.</p>
                </div>
            </header>

            <form class="mc-modules-page__filters" role="search" @submit.prevent="submitSearch">
                <CoreTextInput id="module-search" v-model="searchText" type="text" aria-label="Search Core modules" placeholder="Search modules or packages" />
                <label class="mc-modules-page__filter" for="module-readiness">
                    <span>Readiness</span>
                    <select id="module-readiness" v-model="filters.readiness" class="mc-control">
                        <option value="">All readiness states</option>
                        <option value="not_installed">Not installed</option>
                        <option value="dependency_missing">Dependency missing</option>
                        <option value="provider_not_loaded">Provider not loaded</option>
                        <option value="runtime_not_verified">Runtime not verified</option>
                    </select>
                </label>
                <CoreButton type="submit" variant="secondary" :loading="loading">Search</CoreButton>
            </form>

            <p v-if="forbidden" class="mc-modules-page__state mc-modules-page__state--error" role="alert">{{ error }}</p>
            <p v-else-if="sessionExpired" class="mc-modules-page__state mc-modules-page__state--error" role="alert">{{ error }} <a href="/login">Sign in</a></p>
            <p v-else-if="error" class="mc-modules-page__state mc-modules-page__state--error" role="alert">{{ error }}</p>
            <p v-else-if="loading" class="mc-modules-page__state" role="status">Loading Core modules...</p>

            <CoreDataTable
                v-if="!loading && !error"
                class="mc-modules-page__table"
                :columns="columns"
                :rows="rows"
                row-key="key"
                :page="meta.current_page"
                :last-page="meta.last_page"
                :total="meta.total"
                :per-page="meta.per_page"
                :loading="loading"
                :selectable="false"
                :sort-by="filters.sort_by"
                :sort-direction="filters.sort_direction"
                preference-key="master-core.modules"
                :export-enabled="true"
                export-filename="master-core-modules.csv"
                :active-filter-count="Number(Boolean(searchText.trim())) + Number(Boolean(filters.readiness))"
                empty-message="No Core modules match this search."
                @update:page="updatePage"
                @update:per-page="updatePerPage"
                @update:sort="updateSort"
                @reset-filters="searchText = ''; filters.search = undefined; filters.readiness = undefined; filters.page = 1; load()"
            >
                <template #cell-readiness_status="{ row }">{{ readinessLabel(row.readiness_status) }}</template>
                <template #actions="{ row }"><CoreButton variant="text" @click="showDetails(row.key)">View</CoreButton></template>
            </CoreDataTable>

            <section v-if="detail" class="mc-modules-page__detail" aria-labelledby="module-detail-title">
                <div class="mc-modules-page__detail-heading">
                    <div><h3 id="module-detail-title">{{ detail.name }}</h3><p>{{ detail.description }}</p></div>
                    <CoreButton variant="secondary" @click="detail = null">Close</CoreButton>
                </div>
                <dl>
                    <dt>Identifier</dt><dd>{{ detail.key }}</dd>
                    <dt>Composer package</dt><dd>{{ detail.composer_package }}</dd>
                    <dt>Installation</dt><dd>{{ detail.installation.installed ? `Installed (${detail.installation.version ?? 'version unavailable'})` : 'Not installed' }}</dd>
                    <dt>Provider</dt><dd>{{ detail.provider_loaded ? 'Loaded by Laravel' : 'Not loaded by Laravel' }}</dd>
                    <dt>Readiness</dt><dd>{{ readinessLabel(detail.readiness_status) }}. Package presence does not verify migrations, host setup, or feature operation.</dd>
                    <dt>Documentation</dt><dd><code>{{ detail.documentation }}</code></dd>
                </dl>
                <h4>Declared dependencies</h4>
                <ul>
                    <li v-for="dependency in detail.dependencies" :key="dependency.package_name">
                        {{ dependency.package_name }} — {{ dependency.installed ? 'available' : 'missing' }}
                    </li>
                    <li v-if="detail.dependencies.length === 0">No declared Composer dependencies.</li>
                </ul>
            </section>
        </section>
    </div>
</template>

<style scoped>
.mc-modules-page { color: var(--mc-ink); display: grid; gap: 18px; min-width: 0; }
.mc-modules-page__breadcrumb { align-items: center; color: var(--mc-muted); display: flex; flex-wrap: wrap; font-size: var(--mc-type-caption); gap: 9px; }
.mc-modules-page__breadcrumb a { align-items: center; color: var(--mc-muted); display: inline-flex; gap: 7px; text-decoration: none; }
.mc-modules-page__breadcrumb a:hover { color: var(--mc-accent-dark); text-decoration: underline; text-underline-offset: 3px; }
.mc-modules-page__breadcrumb svg { height: 15px; width: 15px; }
.mc-modules-page__breadcrumb [aria-current="page"] { color: var(--mc-ink); font-weight: 650; }
.mc-modules-page__heading { align-items: center; display: flex; gap: 15px; min-width: 0; }
.mc-modules-page__heading-icon { align-items: center; background: var(--mc-accent-soft); border-radius: 17px; color: var(--mc-accent); display: inline-flex; flex: 0 0 54px; height: 54px; justify-content: center; width: 54px; }
.mc-modules-page__heading-icon svg { height: 30px; width: 30px; }
.mc-modules-page__heading h1 { color: var(--mc-ink); font-size: clamp(27px, 2vw, 32px); font-weight: 720; letter-spacing: -.03em; line-height: 1.15; margin: 0; }
.mc-modules-page__heading p { color: var(--mc-muted); font-size: 14px; line-height: 1.5; margin: 5px 0 0; }
.mc-modules-page__metrics { display: grid; gap: 14px; grid-template-columns: repeat(4, minmax(0, 1fr)); min-width: 0; }
.mc-modules-page__metric { align-items: center; background: var(--mc-surface); border: 1px solid var(--mc-line); border-radius: 13px; box-shadow: var(--mc-shadow-card); display: grid; gap: 12px; grid-template-columns: 52px minmax(0, 1fr); min-height: 104px; min-width: 0; padding: 15px 17px; }
.mc-modules-page__metric-icon { align-items: center; border-radius: 15px; display: inline-flex; grid-row: span 2; height: 52px; justify-content: center; width: 52px; }
.mc-modules-page__metric-icon svg { height: 26px; width: 26px; }
.mc-modules-page__metric-icon.tone-blue { background: #eaf2ff; color: var(--mc-accent); }
.mc-modules-page__metric-icon.tone-green { background: #e7f7ef; color: #087a48; }
.mc-modules-page__metric-icon.tone-amber { background: #fff5df; color: #a76100; }
.mc-modules-page__metric-icon.tone-violet { background: #f0ecff; color: #6046cc; }
.mc-modules-page__metric-copy { align-self: end; min-width: 0; }
.mc-modules-page__metric-copy h2 { color: var(--mc-muted); font-size: 13px; font-weight: 560; line-height: 1.25; margin: 0; }
.mc-modules-page__metric-value { color: var(--mc-ink); display: block; font-size: clamp(23px, 2vw, 29px); font-variant-numeric: tabular-nums; font-weight: 730; letter-spacing: -.035em; line-height: 1.05; margin-top: 5px; }
.mc-modules-page__metric-detail { align-self: start; color: var(--mc-subtle); font-size: 11px; grid-column: 2; line-height: 1.3; min-width: 0; }
.mc-modules-page__panel { background: var(--mc-surface); border: 1px solid var(--mc-line); border-radius: 14px; box-shadow: var(--mc-shadow-card); display: grid; gap: 16px; min-width: 0; padding: 20px; }
.mc-modules-page__panel-heading { align-items: center; display: flex; gap: 11px; min-width: 0; }
.mc-modules-page__panel-icon { align-items: center; background: var(--mc-accent-soft); border-radius: 50%; color: var(--mc-accent); display: inline-flex; flex: 0 0 32px; height: 32px; justify-content: center; width: 32px; }
.mc-modules-page__panel-icon svg { height: 19px; width: 19px; }
.mc-modules-page__panel-heading h2 { color: var(--mc-ink); font-size: 19px; font-weight: 710; letter-spacing: -.025em; line-height: 1.2; margin: 0; }
.mc-modules-page__panel-heading p { color: var(--mc-muted); font-size: 13px; line-height: 1.45; margin: 4px 0 0; }
.mc-modules-page__filters { align-items: end; display: grid; gap: 12px; grid-template-columns: minmax(0, 1fr) minmax(220px, .6fr) auto; min-width: 0; }
.mc-modules-page__filters > :deep(.mc-field), .mc-modules-page__filters > :deep(.mc-text-input), .mc-modules-page__filters > :deep(input) { min-width: 0; }
.mc-modules-page__filter { color: var(--mc-ink); display: grid; font-size: var(--mc-type-label); font-weight: 650; gap: 6px; min-width: 0; }
.mc-modules-page__filter select { min-width: 0; width: 100%; }
.mc-modules-page__state { background: var(--mc-canvas); border: 1px solid var(--mc-line); border-radius: 9px; color: var(--mc-muted); font-size: 14px; margin: 0; padding: 14px 16px; }
.mc-modules-page__state--error { background: #fff1f1; color: #9a2525; }
.mc-modules-page__state a { color: var(--mc-accent-dark); text-decoration: underline; text-underline-offset: 3px; }
.mc-modules-page__detail { border-top: 1px solid var(--mc-line); display: grid; gap: 14px; min-width: 0; padding-top: 18px; }
.mc-modules-page__detail-heading { align-items: flex-start; display: flex; gap: 16px; justify-content: space-between; min-width: 0; }
.mc-modules-page__detail-heading h3, .mc-modules-page__detail h4 { color: var(--mc-ink); font-size: 17px; font-weight: 700; margin: 0; }
.mc-modules-page__detail-heading p { color: var(--mc-muted); font-size: 14px; margin: 5px 0 0; overflow-wrap: anywhere; }
.mc-modules-page__detail dl { display: grid; gap: 10px 16px; grid-template-columns: minmax(130px, .35fr) minmax(0, 1fr); margin: 0; }
.mc-modules-page__detail dt { color: var(--mc-muted); font-size: var(--mc-type-label); font-weight: 650; }
.mc-modules-page__detail dd { color: var(--mc-ink); margin: 0; min-width: 0; overflow-wrap: anywhere; }
.mc-modules-page__detail code { overflow-wrap: anywhere; }
.mc-modules-page__detail ul { color: var(--mc-ink); margin: 0; padding-left: 22px; }
.mc-modules-page__detail li { overflow-wrap: anywhere; padding: 2px 0; }
@media (max-width: 1199px) { .mc-modules-page__metrics { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 767px) {
    .mc-modules-page { gap: 14px; }
    .mc-modules-page__heading { align-items: flex-start; }
    .mc-modules-page__heading-icon { flex-basis: 46px; height: 46px; width: 46px; }
    .mc-modules-page__heading-icon svg { height: 25px; width: 25px; }
    .mc-modules-page__heading h1 { font-size: 25px; }
    .mc-modules-page__metrics { gap: 9px; grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .mc-modules-page__metric { gap: 8px; grid-template-columns: 38px minmax(0, 1fr); min-height: 93px; padding: 10px; }
    .mc-modules-page__metric-icon { border-radius: 12px; height: 38px; width: 38px; }
    .mc-modules-page__metric-icon svg { height: 21px; width: 21px; }
    .mc-modules-page__metric-copy h2 { font-size: 11px; }
    .mc-modules-page__metric-value { font-size: 22px; }
    .mc-modules-page__metric-detail { font-size: 10px; }
    .mc-modules-page__panel { border-radius: 12px; padding: 15px; }
    .mc-modules-page__filters { grid-template-columns: minmax(0, 1fr); }
    .mc-modules-page__filters > :deep(button) { justify-self: start; }
    .mc-modules-page__detail dl { grid-template-columns: minmax(0, 1fr); gap: 4px; }
    .mc-modules-page__detail dd { margin-bottom: 8px; }
}
@media (max-width: 359px) {
    .mc-modules-page__metrics { grid-template-columns: minmax(0, 1fr); }
    .mc-modules-page__metric { grid-template-columns: 46px minmax(0, 1fr); }
    .mc-modules-page__metric-icon { height: 44px; width: 44px; }
}
</style>
