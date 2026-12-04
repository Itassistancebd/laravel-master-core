<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { getCurrentPermissions } from '@itassistance-bd/roles-permissions';
import {
    configurePluginManagementApi, getPlugin, getPluginAuditEvents, getPluginConfiguration, getPluginContributions, listInstalledPlugins, listPlugins,
    pluginApiError, requestPluginInstallation, savePluginConfiguration,
} from './api';
import type { FieldIssue, InstalledPlugin, InvalidPluginPackage, PluginAuditTimelineResult, PluginConfiguration, PluginContribution, PluginInstallationOperation, PluginRecord, PluginSummary } from './types';

const props = withDefaults(defineProps<{ apiBase?: string }>(), { apiBase: '/api/v1/plugins' });
const route = useRoute();
const router = useRouter();
const pluginId = computed(() => typeof route.params.pluginId === 'string' ? route.params.pluginId : '');
const detailMode = computed(() => pluginId.value.length > 0);
const plugins = ref<PluginRecord[]>([]);
const installed = ref<InstalledPlugin[]>([]);
const summary = ref<PluginSummary | null>(null);
const invalidPackages = ref<InvalidPluginPackage[] | null>(null);
const selectedPlugin = ref<PluginRecord | null>(null);
const configuration = ref<PluginConfiguration | null>(null);
const contributions = ref<PluginContribution[]>([]);
const configurationLoading = ref(false);
const configurationLoadError = ref('');
const contributionsLoading = ref(false);
const contributionsLoadError = ref('');
const contributionsUnavailable = ref(false);
const editableValues = reactive<Record<string, string | number | boolean>>({});
const secretDrafts = reactive<Record<string, string>>({});
const fieldIssues = ref<FieldIssue[]>([]);
const allowed = ref({ view: false, audit: false, install: false, configure: false });
const loading = ref(true);
const saving = ref(false);
const installing = ref(false);
const errorMessage = ref('');
const inventoryError = ref('');
const operationMessage = ref('');
const operationError = ref('');
const operationResult = ref<PluginInstallationOperation | null>(null);
const auditTimeline = ref<PluginAuditTimelineResult | null>(null);
const auditTimelineLoading = ref(false);
const auditTimelineUnavailable = ref(false);
const auditTimelineError = ref('');
const search = ref('');
const status = ref<'all' | 'available' | 'installed' | 'eligible' | 'untrusted' | 'dependency_blocked' | 'incompatible'>('all');
const activeTab = ref('overview');
const page = ref(1);
const pageMeta = ref({ current_page: 1, last_page: 1, per_page: 20, total: 0 });
let detailRequestId = 0;
let catalogRequestId = 0;
let auditTimelineRequestId = 0;

const visiblePlugins = computed(() => plugins.value);
const title = computed(() => selectedPlugin.value?.name ?? 'Plugin management');
const fieldError = (key: string) => fieldIssues.value.find((issue) => issue.path === key)?.reason;

async function loadAccess(): Promise<void> {
    try {
        const permissions = new Set(await getCurrentPermissions());
        allowed.value = {
            view: permissions.has('view-plugin-management'),
            audit: permissions.has('view-audit-logs'),
            install: permissions.has('manage-plugin-installations'),
            configure: permissions.has('manage-plugin-configuration'),
        };
    } catch { allowed.value = { view: false, audit: false, install: false, configure: false }; }
}

async function loadCatalog(): Promise<void> {
    const requestId = ++catalogRequestId;
    loading.value = true;
    errorMessage.value = '';
    inventoryError.value = '';
    invalidPackages.value = null;
    try {
        const [catalogResult, installedResult] = await Promise.allSettled([
            listPlugins({ search: search.value, status: status.value, page: page.value, per_page: 20 }),
            listInstalledPlugins(),
        ]);
        if (requestId !== catalogRequestId) return;
        if (catalogResult.status === 'rejected') throw catalogResult.reason;
        const catalog = catalogResult.value;
        plugins.value = catalog.plugins;
        invalidPackages.value = catalog.invalid_packages;
        summary.value = catalog.summary;
        pageMeta.value = catalog.meta;
        if (installedResult.status === 'fulfilled') installed.value = installedResult.value;
        else {
            installed.value = [];
            inventoryError.value = 'Installed package information is unavailable.';
        }
    } catch (error) {
        if (requestId !== catalogRequestId) return;
        const failure = pluginApiError(error);
        errorMessage.value = failure.status === 403
            ? 'Your account does not have access to plugin management.'
            : failure.message;
    } finally { if (requestId === catalogRequestId) loading.value = false; }
}

async function loadDetail(): Promise<void> {
    if (!pluginId.value) return;
    const requestId = ++detailRequestId;
    const requestedPluginId = pluginId.value;
    loading.value = true;
    errorMessage.value = '';
    configuration.value = null;
    contributions.value = [];
    configurationLoading.value = true;
    contributionsLoading.value = true;
    configurationLoadError.value = '';
    contributionsLoadError.value = '';
    contributionsUnavailable.value = false;
    Object.keys(secretDrafts).forEach((key) => delete secretDrafts[key]);
    Object.keys(editableValues).forEach((key) => delete editableValues[key]);
    selectedPlugin.value = null;
    try {
        const plugin = await getPlugin(requestedPluginId);
        if (requestId !== detailRequestId) return;
        selectedPlugin.value = plugin;
        const [configResult, contributionResult] = await Promise.allSettled([
            getPluginConfiguration(requestedPluginId),
            getPluginContributions(requestedPluginId),
        ]);
        if (requestId !== detailRequestId) return;
        if (configResult.status === 'fulfilled') {
            configuration.value = configResult.value;
            Object.assign(editableValues, configResult.value.values);
        } else {
            const failure = pluginApiError(configResult.reason);
            configurationLoadError.value = failure.message;
        }
        if (contributionResult.status === 'fulfilled') {
            contributions.value = contributionResult.value;
        } else {
            const failure = pluginApiError(contributionResult.reason);
            contributionsUnavailable.value = failure.status === 503;
            contributionsLoadError.value = contributionsUnavailable.value ? '' : failure.message;
        }
        configurationLoading.value = false;
        contributionsLoading.value = false;
    } catch (error) {
        if (requestId !== detailRequestId) return;
        const failure = pluginApiError(error);
        errorMessage.value = failure.status === 404 ? 'This package is no longer in the catalog.' : failure.message;
    } finally { if (requestId === detailRequestId) loading.value = false; }
}

async function refresh(): Promise<void> {
    if (detailMode.value) await loadDetail();
    else await loadCatalog();
}

async function installPlugin(): Promise<void> {
    const plugin = selectedPlugin.value;
    if (!plugin || !allowed.value.install || !plugin.installation_eligible || installing.value) return;
    installing.value = true;
    operationMessage.value = '';
    operationError.value = '';
    operationResult.value = null;
    try {
        const result = await requestPluginInstallation(plugin.id, plugin.version);
        operationResult.value = result;
        if (result.operation_status === 'installed') {
            operationMessage.value = result.recovery_status === 'recovered'
                ? 'Core verified the existing package and reconciled its inventory. The plugin remains inactive.'
                : 'Installation completed. The plugin remains inactive.';
            await loadDetail();
        } else {
            operationError.value = result.operation_status === 'recovery_required'
                ? 'Core published the package but could not update its inventory. The plugin remains inactive. Retry after storage is available to reconcile the verified package.'
                : 'Core did not complete the installation.';
        }
    } catch (error) {
        const failure = pluginApiError(error);
        operationResult.value = failure.installationOperation ?? null;
        operationError.value = [failure.message, ...failure.reasonCodes].join(' ');
    } finally { installing.value = false; }
}

async function saveConfiguration(): Promise<void> {
    if (!configuration.value || !allowed.value.configure || saving.value) return;
    const requestedPluginId = pluginId.value;
    const requestId = detailRequestId;
    saving.value = true;
    fieldIssues.value = [];
    operationMessage.value = '';
    operationError.value = '';
    const data = { ...editableValues };
    for (const [key, value] of Object.entries(secretDrafts)) if (value !== '') data[key] = value;
    try {
        const result = await savePluginConfiguration(requestedPluginId, data);
        if (requestId !== detailRequestId) return;
        configuration.value = result;
        Object.keys(secretDrafts).forEach((key) => { secretDrafts[key] = ''; });
        Object.keys(editableValues).forEach((key) => delete editableValues[key]);
        Object.assign(editableValues, configuration.value.values);
        operationMessage.value = 'Configuration saved and audited.';
    } catch (error) {
        if (requestId !== detailRequestId) return;
        const failure = pluginApiError(error);
        fieldIssues.value = failure.fields;
        operationError.value = failure.message;
    } finally { if (requestId === detailRequestId) saving.value = false; }
}

function selectStatus(value: typeof status.value): void { status.value = value; page.value = 1; void loadCatalog(); }
function changePage(value: number): void { page.value = value; void loadCatalog(); }
function setTab(value: string): void {
    activeTab.value = value;
    if (value === 'history') void loadAuditTimeline(1);
}
async function loadAuditTimeline(targetPage = 1): Promise<void> {
    if (!allowed.value.audit || !pluginId.value) return;
    const requestId = ++auditTimelineRequestId;
    const requestedPluginId = pluginId.value;
    auditTimelineLoading.value = true;
    auditTimelineUnavailable.value = false;
    auditTimelineError.value = '';
    try {
        const result = await getPluginAuditEvents(requestedPluginId, { page: targetPage, per_page: 10 });
        if (requestId !== auditTimelineRequestId) return;
        if (result.plugin_id !== requestedPluginId) throw new Error('The Plugin audit timeline returned a different plugin identity.');
        auditTimeline.value = result;
    } catch (error) {
        if (requestId !== auditTimelineRequestId) return;
        const failure = pluginApiError(error);
        auditTimelineUnavailable.value = failure.code === 'plugin_audit_timeline_unavailable' || failure.status === 503;
        auditTimelineError.value = auditTimelineUnavailable.value ? '' : failure.message;
    } finally { if (requestId === auditTimelineRequestId) auditTimelineLoading.value = false; }
}
function displayTimestamp(value: string): string {
    const date = new Date(value);
    return Number.isNaN(date.getTime()) ? value : date.toLocaleString();
}
function backToCatalog(): void { void router.push('/app/plugins'); }
function labelStatus(value: string): string { return value.replaceAll('_', ' '); }
function pretty(value: unknown): string { return JSON.stringify(value, null, 2); }
function installedFeatures(id: string): { configuration: string; contributions: string; dependencies: string } {
    const plugin = plugins.value.find((candidate) => candidate.id === id);
    if (!plugin) return { configuration: 'Unavailable', contributions: 'Unavailable', dependencies: 'Unavailable' };
    return {
        configuration: plugin.configuration_available ? 'Available' : 'None',
        contributions: plugin.contribution_status === 'validated' ? 'Validated' : 'None',
        dependencies: plugin.dependency_status === 'satisfied' ? 'Healthy' : 'Blocked',
    };
}

watch(() => route.params.pluginId, () => {
    detailRequestId++;
    auditTimelineRequestId++;
    saving.value = false;
    Object.keys(secretDrafts).forEach((key) => delete secretDrafts[key]);
    Object.keys(editableValues).forEach((key) => delete editableValues[key]);
    configuration.value = null;
    contributions.value = [];
    configurationLoading.value = true;
    contributionsLoading.value = true;
    configurationLoadError.value = '';
    contributionsLoadError.value = '';
    contributionsUnavailable.value = false;
    selectedPlugin.value = null;
    activeTab.value = 'overview'; operationMessage.value = ''; operationError.value = ''; operationResult.value = null;
    auditTimeline.value = null; auditTimelineUnavailable.value = false; auditTimelineError.value = '';
    void refresh();
});
watch(search, () => { if (!detailMode.value) { page.value = 1; void loadCatalog(); } });
watch(status, () => { if (!detailMode.value) { page.value = 1; void loadCatalog(); } });
onMounted(async () => { configurePluginManagementApi(props.apiBase); await loadAccess(); await refresh(); });
</script>

<template>
    <section class="mc-plugin-page" aria-labelledby="plugin-page-title">
        <header class="mc-plugin-page__heading">
            <div>
                <h1 id="plugin-page-title">{{ detailMode ? title : 'Plugin management' }}</h1>
                <p>{{ detailMode ? 'Review package metadata, safety checks, settings, and declared contributions.' : 'Review discovered packages and their eligibility in the Core runtime.' }}</p>
            </div>
            <button v-if="detailMode" class="mc-plugin-button mc-plugin-button--quiet" type="button" @click="backToCatalog">Back to plugins</button>
        </header>

        <p v-if="errorMessage" class="mc-plugin-state mc-plugin-state--error" role="alert">{{ errorMessage }}</p>
        <p v-if="operationMessage" class="mc-plugin-state mc-plugin-state--success" role="status">{{ operationMessage }}</p>
        <p v-if="operationError" class="mc-plugin-state mc-plugin-state--error" role="alert">{{ operationError }}</p>
        <p v-if="loading" class="mc-plugin-state" role="status">Loading plugin information…</p>

        <template v-if="!detailMode">
            <div class="mc-plugin-metrics" aria-label="Plugin summary">
                <article><span>Discovered</span><strong>{{ summary?.discovered ?? '—' }}</strong></article>
                <article><span>Installed</span><strong>{{ summary?.installed ?? '—' }}</strong></article>
                <article><span>Invalid packages</span><strong>{{ summary?.invalid ?? 'Unavailable' }}</strong></article>
                <article><span>Untrusted</span><strong>{{ summary?.untrusted ?? '—' }}</strong></article>
                <article><span>Dependency blocked</span><strong>{{ summary?.dependency_blocked ?? '—' }}</strong></article>
                <article><span>Installation failures</span><strong>{{ summary?.installation_failures ?? 'Unavailable' }}</strong></article>
                <article><span>Activation</span><strong>{{ summary?.activation_status === 'disabled' ? 'Disabled' : '—' }}</strong></article>
            </div>

            <section class="mc-plugin-panel" aria-labelledby="plugin-catalog-heading">
                <div class="mc-plugin-panel__heading"><div><h2 id="plugin-catalog-heading">Plugin catalog</h2><p>{{ pageMeta.total }} package{{ pageMeta.total === 1 ? '' : 's' }} found</p></div></div>
                <div class="mc-plugin-filters">
                    <label class="mc-plugin-field mc-plugin-field--search">Search packages<input v-model="search" type="search" placeholder="Name, identifier, publisher" aria-label="Search plugins"></label>
                    <label class="mc-plugin-field">Filter by status<select v-model="status"><option value="all">All packages</option><option value="available">Not installed</option><option value="installed">Installed</option><option value="eligible">Eligible to install</option><option value="untrusted">Untrusted or unknown</option><option value="dependency_blocked">Dependency blocked</option><option value="incompatible">Incompatible</option></select></label>
                </div>
                <div v-if="!loading && visiblePlugins.length" class="mc-plugin-table-wrap">
                    <table class="mc-plugin-table"><thead><tr><th>Plugin</th><th>Version</th><th>Publisher</th><th>Signature / trust</th><th>Compatibility</th><th>Dependencies</th><th>Installation</th></tr></thead>
                        <tbody><tr v-for="plugin in visiblePlugins" :key="plugin.id">
                            <td><RouterLink :to="`/app/plugins/${encodeURIComponent(plugin.id)}`" class="mc-plugin-name">{{ plugin.name }}<small>{{ plugin.id }}</small></RouterLink></td>
                            <td>{{ plugin.version }}</td><td>{{ plugin.publisher_id ?? 'Not identified' }}</td>
                            <td><span>{{ labelStatus(plugin.signature) }}</span><small>{{ labelStatus(plugin.publisher_trust) }}</small></td>
                            <td><span class="mc-plugin-badge" :class="`mc-plugin-badge--${plugin.compatibility_status}`">{{ labelStatus(plugin.compatibility_status) }}</span></td>
                            <td><span>{{ labelStatus(plugin.dependency_status) }}</span><small v-if="plugin.dependency_issues.length">{{ plugin.dependency_issues.join(', ') }}</small></td>
                            <td><span class="mc-plugin-badge" :class="plugin.installation_eligible ? 'mc-plugin-badge--good' : 'mc-plugin-badge--blocked'">{{ plugin.installation_eligible ? 'Eligible' : 'Blocked' }}</span><small>{{ labelStatus(plugin.installation_status) }}</small></td>
                        </tr></tbody>
                    </table>
                </div>
                <p v-else-if="!loading && !errorMessage && summary?.discovered === 0 && summary.invalid === 0 && !search.trim() && status === 'all'" class="mc-plugin-empty">No plugins have been discovered yet.</p>
                <p v-else-if="!loading && !errorMessage && summary?.discovered === 0 && (invalidPackages?.length ?? 0) > 0 && !search.trim() && status === 'all'" class="mc-plugin-empty">No valid plugins have been discovered. Review the invalid package entries below.</p>
                <p v-else-if="!loading && !errorMessage && summary?.discovered === 0 && summary.invalid === null && !search.trim() && status === 'all'" class="mc-plugin-empty">No valid plugins are available to display; invalid package classification is unavailable.</p>
                <p v-else-if="!loading && !errorMessage" class="mc-plugin-empty">{{ search.trim() ? 'No packages match your search.' : 'No packages match this filter.' }}</p>
                <div v-if="!loading && invalidPackages?.length" class="mc-plugin-invalid" aria-labelledby="invalid-plugin-heading"><h3 id="invalid-plugin-heading">Invalid packages</h3><ul><li v-for="(item, index) in invalidPackages" :key="`${item.package ?? 'unknown'}@${item.version ?? 'unknown'}:${item.reason_code}:${index}`"><span>{{ item.package ?? 'Package identity unavailable' }}<template v-if="item.version"> · {{ item.version }}</template></span><strong>{{ labelStatus(item.reason_code) }}</strong></li></ul></div>
                <div v-if="pageMeta.last_page > 1" class="mc-plugin-pagination"><span>Page {{ pageMeta.current_page }} of {{ pageMeta.last_page }}</span><div><button class="mc-plugin-button mc-plugin-button--quiet" :disabled="page <= 1" @click="changePage(page - 1)">Previous</button><button class="mc-plugin-button mc-plugin-button--quiet" :disabled="page >= pageMeta.last_page" @click="changePage(page + 1)">Next</button></div></div>
            </section>
            <section class="mc-plugin-panel"><div class="mc-plugin-panel__heading"><div><h2>Installed packages</h2><p>Core data-only inventory; every package remains inactive.</p></div></div>
                <ul v-if="installed.length" class="mc-plugin-installed-list"><li v-for="item in installed" :key="`${item.identity}@${item.version}`"><RouterLink :to="`/app/plugins/${encodeURIComponent(item.plugin_id)}`"><strong>{{ item.plugin_id }}</strong><span>{{ item.identity }} · {{ item.version }}</span></RouterLink><span class="mc-plugin-badge mc-plugin-badge--good">Installed · {{ item.installation_status }}</span><span class="mc-plugin-installed-meta">Dependencies {{ installedFeatures(item.plugin_id).dependencies }}</span><span class="mc-plugin-installed-meta">Config {{ installedFeatures(item.plugin_id).configuration }}</span><span class="mc-plugin-installed-meta">Contributions {{ installedFeatures(item.plugin_id).contributions }}</span><span class="mc-plugin-badge mc-plugin-badge--blocked">{{ item.activation_status === 'disabled' ? 'Inactive' : 'Unknown' }}</span></li></ul>
                <p v-if="inventoryError" class="mc-plugin-state mc-plugin-state--error" role="alert">{{ inventoryError }}</p>
                <p v-else-if="!installed.length && !loading && !errorMessage" class="mc-plugin-empty">No packages are installed.</p>
            </section>
        </template>

        <template v-else-if="selectedPlugin">
            <section class="mc-plugin-detail-intro mc-plugin-panel">
                <div><p>{{ selectedPlugin.id }}</p><h2>{{ selectedPlugin.name }} <span>v{{ selectedPlugin.version }}</span></h2><p>{{ selectedPlugin.description || 'No description provided.' }}</p></div>
                <div class="mc-plugin-detail-status"><span class="mc-plugin-badge mc-plugin-badge--blocked">{{ selectedPlugin.installation_eligible ? 'Eligible to install' : 'Installation blocked' }}</span><span class="mc-plugin-badge mc-plugin-badge--blocked">Activation disabled</span>
                    <button v-if="allowed.install && selectedPlugin.installation_eligible" class="mc-plugin-button" type="button" :disabled="installing" @click="installPlugin">{{ installing ? 'Installing…' : 'Install package' }}</button>
                    <p v-else-if="!allowed.install" class="mc-plugin-action-note">Installation permission is required.</p>
                    <p v-else class="mc-plugin-action-note">Installation is available only after all Core checks pass.</p>
                </div>
            </section>
            <section v-if="!selectedPlugin.installation_eligible" class="mc-plugin-panel mc-plugin-blockers"><h2>Installation checks</h2><p>This package cannot be installed under the current trust and publication policy.</p><ul><li v-for="reason in selectedPlugin.installation_blockers" :key="reason">{{ labelStatus(reason) }}</li></ul></section>
            <nav class="mc-plugin-tabs" aria-label="Plugin detail sections">
                <button v-for="tab in ['overview', 'manifest', 'dependencies', 'publisher', 'permissions', 'configuration', 'contributions', 'history', 'diagnostics']" :key="tab" type="button" :aria-current="activeTab === tab ? 'page' : undefined" :class="{ 'is-active': activeTab === tab }" @click="setTab(tab)">{{ tab[0].toUpperCase() + tab.slice(1) }}</button>
            </nav>
            <section v-if="activeTab === 'overview'" class="mc-plugin-panel"><h2>Package overview</h2><dl class="mc-plugin-facts"><dt>Installation</dt><dd>{{ labelStatus(selectedPlugin.installation_status) }}</dd><dt>Runtime</dt><dd>Inactive</dd><dt>Activation</dt><dd>Disabled under P-04</dd><dt>Publication</dt><dd>{{ labelStatus(selectedPlugin.publication_status) }}</dd><dt>Discovery</dt><dd>{{ labelStatus(selectedPlugin.discovery_status) }}</dd><dt>Validation</dt><dd>{{ labelStatus(selectedPlugin.validation_status) }}</dd></dl></section>
            <section v-else-if="activeTab === 'manifest'" class="mc-plugin-panel"><h2>Manifest metadata</h2><pre>{{ pretty(selectedPlugin.manifest ?? selectedPlugin) }}</pre></section>
            <section v-else-if="activeTab === 'dependencies'" class="mc-plugin-panel"><h2>Dependencies</h2><p>Status: {{ labelStatus(selectedPlugin.dependency_status) }}</p><pre>{{ pretty(selectedPlugin.dependencies) }}</pre><ul v-if="selectedPlugin.dependency_issues.length"><li v-for="issue in selectedPlugin.dependency_issues" :key="issue">{{ labelStatus(issue) }}</li></ul></section>
            <section v-else-if="activeTab === 'publisher'" class="mc-plugin-panel"><h2>Publisher and signature</h2><dl class="mc-plugin-facts"><dt>Publisher</dt><dd>{{ selectedPlugin.publisher_id ?? 'Not identified' }}</dd><dt>Identity</dt><dd>{{ selectedPlugin.publisher_identified }}</dd><dt>Key ID</dt><dd>{{ selectedPlugin.key_id ?? 'Unavailable' }}</dd><dt>Signature</dt><dd>{{ labelStatus(selectedPlugin.signature) }}</dd><dt>Trust</dt><dd>{{ labelStatus(selectedPlugin.publisher_trust) }}</dd></dl><p>Production publisher trust is unavailable; this package cannot be installed.</p></section>
            <section v-else-if="activeTab === 'permissions'" class="mc-plugin-panel"><h2>Declared permissions</h2><ul v-if="Object.keys(selectedPlugin.permissions).length" class="mc-plugin-declaration-list"><li v-for="(permission, id) in selectedPlugin.permissions" :key="id"><strong>{{ id }}</strong><span>{{ permission.group }} · {{ permission.description }}</span></li></ul><p v-else class="mc-plugin-empty">No permissions are declared.</p></section>
            <section v-else-if="activeTab === 'configuration'" class="mc-plugin-panel"><h2>Configuration schema</h2><p v-if="configurationLoading" class="mc-plugin-state" role="status">Loading configuration schema…</p><p v-else-if="configurationLoadError" class="mc-plugin-state mc-plugin-state--error" role="alert">{{ configurationLoadError }}</p><p v-else-if="!configuration" class="mc-plugin-state mc-plugin-state--error" role="alert">Configuration data is unavailable.</p><template v-else-if="configuration.available"><p v-if="!allowed.configure" class="mc-plugin-action-note">You can view this schema. Configuration updates require the Core management permission.</p><form class="mc-plugin-config" @submit.prevent="saveConfiguration"><label v-for="(field, key) in configuration.schema" :key="key" class="mc-plugin-field"><span>{{ key }}<small>{{ field.required ? 'Required' : 'Optional' }}<template v-if="field.sensitive"> · secret value is redacted</template></small></span>
                    <input v-if="field.sensitive" v-model="secretDrafts[key]" :type="'password'" :autocomplete="'new-password'" :disabled="!allowed.configure" :required="field.required && !configuration.sensitive_fields[key]?.configured" :aria-describedby="fieldError(key) ? `plugin-field-error-${key}` : undefined">
                    <input v-else-if="field.type === 'boolean'" v-model="editableValues[key]" type="checkbox" :disabled="!allowed.configure">
                    <input v-else v-model="editableValues[key]" :type="field.type === 'integer' || field.type === 'number' ? 'number' : 'text'" :step="field.type === 'integer' ? '1' : field.type === 'number' ? 'any' : undefined" :maxlength="field.max_length" :required="field.required" :disabled="!allowed.configure" :aria-describedby="fieldError(key) ? `plugin-field-error-${key}` : undefined">
                    <small v-if="fieldError(key)" :id="`plugin-field-error-${key}`" class="mc-plugin-field-error">{{ fieldError(key) }}</small></label>
                    <button v-if="allowed.configure" class="mc-plugin-button" type="submit" :disabled="saving">{{ saving ? 'Saving…' : 'Save configuration' }}</button></form></template><p v-else-if="configuration.reason_code === 'configuration_schema_unavailable'" class="mc-plugin-empty">This package declares no available configuration schema.</p><p v-else>{{ labelStatus(configuration.reason_code || 'configuration_unavailable') }}</p></section>
            <section v-else-if="activeTab === 'contributions'" class="mc-plugin-panel"><h2>Validated declarations</h2><p>Core displays declarations as data; plugin-supplied content and callbacks are never executed here.</p><p v-if="contributionsLoading" class="mc-plugin-state" role="status">Loading contribution declarations…</p><p v-else-if="contributionsLoadError" class="mc-plugin-state mc-plugin-state--error" role="alert">{{ contributionsLoadError }}</p><p v-else-if="contributionsUnavailable" class="mc-plugin-state mc-plugin-state--error" role="alert">Contribution information is unavailable.</p><ul v-else-if="contributions.length" class="mc-plugin-declaration-list"><li v-for="item in contributions" :key="item.id"><strong>{{ item.id }}</strong><span>{{ item.type }} · {{ item.owner }} · {{ item.validation_status }}</span><pre>{{ pretty(item.declaration) }}</pre></li></ul><p v-else class="mc-plugin-empty">No validated contributions are declared.</p></section>
            <section v-else-if="activeTab === 'history'" class="mc-plugin-panel">
                <h2>Plugin audit events</h2>
                <p>Recorded Core Audit Logs events for this Plugin. This timeline shows audit events, not a durable operation ledger.</p>
                <p v-if="!allowed.audit" class="mc-plugin-state mc-plugin-state--error" role="alert">Viewing Plugin audit events requires the Audit Logs permission.</p>
                <p v-else-if="auditTimelineLoading" class="mc-plugin-state" role="status">Loading Plugin audit events…</p>
                <p v-else-if="auditTimelineUnavailable" class="mc-plugin-state mc-plugin-state--error" role="alert">Plugin audit event storage is unavailable.</p>
                <p v-else-if="auditTimelineError" class="mc-plugin-state mc-plugin-state--error" role="alert">{{ auditTimelineError }}</p>
                <template v-else-if="auditTimeline && auditTimeline.events.length">
                    <ul class="mc-plugin-audit-list" aria-label="Recorded Plugin audit events">
                        <li v-for="event in auditTimeline.events" :key="event.id">
                            <div><strong>{{ event.description }}</strong><code>{{ event.event_name }}</code></div>
                            <span>{{ labelStatus(event.outcome) }} · {{ labelStatus(event.source) }}</span>
                            <time :datetime="event.occurred_at">{{ displayTimestamp(event.occurred_at) }}</time>
                        </li>
                    </ul>
                    <div v-if="auditTimeline.meta.last_page > 1" class="mc-plugin-pagination" aria-label="Plugin audit event pages">
                        <span>Page {{ auditTimeline.meta.current_page }} of {{ auditTimeline.meta.last_page }}</span>
                        <div>
                            <button class="mc-plugin-button mc-plugin-button--quiet" type="button" :disabled="auditTimelineLoading || auditTimeline.meta.current_page <= 1" @click="loadAuditTimeline(auditTimeline.meta.current_page - 1)">Previous</button>
                            <button class="mc-plugin-button mc-plugin-button--quiet" type="button" :disabled="auditTimelineLoading || auditTimeline.meta.current_page >= auditTimeline.meta.last_page" @click="loadAuditTimeline(auditTimeline.meta.current_page + 1)">Next</button>
                        </div>
                    </div>
                </template>
                <p v-else-if="auditTimeline" class="mc-plugin-empty">No Plugin audit events are recorded for this Plugin.</p>
                <p v-else class="mc-plugin-empty">The Plugin audit timeline has not been requested in this session.</p>

                <h2 class="mc-plugin-subheading">Latest request in this session</h2>
                <p>The request summary below is held only in this browser session.</p>
                <p v-if="operationMessage" role="status">{{ operationMessage }}</p>
                <p v-if="operationError" role="alert">{{ operationError }}</p>
                <dl v-if="operationResult" class="mc-plugin-facts"><dt>Result</dt><dd>{{ labelStatus(operationResult.operation_status) }}</dd><dt>Recovery</dt><dd>{{ operationResult.recovery_status ? labelStatus(operationResult.recovery_status) : 'Not applicable' }}</dd><dt>Audit record</dt><dd>{{ operationResult.audit_status === 'unavailable' ? 'Unavailable' : 'No separate status reported' }}</dd><dt>Reason</dt><dd>{{ operationResult.reason_code ? labelStatus(operationResult.reason_code) : 'None reported' }}</dd><dt>Activation</dt><dd>Disabled</dd></dl>
                <p v-if="!operationResult && !operationMessage && !operationError" class="mc-plugin-empty">No installation request has been made in this session.</p>
            </section>
            <section v-else class="mc-plugin-panel"><h2>Package diagnostics</h2><p v-if="!selectedPlugin.diagnostics || selectedPlugin.diagnostics.status === 'unavailable'" role="status">Diagnostic data is unavailable from the current API response.</p><template v-else-if="selectedPlugin.diagnostics.items.length"><ul class="mc-plugin-diagnostic-list"><li v-for="item in selectedPlugin.diagnostics.items" :key="item.code" :class="`mc-plugin-diagnostic--${item.severity}`"><span>{{ labelStatus(item.severity) }} · {{ labelStatus(item.subsystem) }}</span><strong>{{ labelStatus(item.code) }}</strong><p>{{ item.message }}</p></li></ul><p>Diagnostic messages use Core-generated text. Package paths and sensitive values are not included.</p></template><p v-else class="mc-plugin-empty">No package health diagnostics were reported. Publication and activation eligibility are shown separately.</p></section>
        </template>
    </section>
</template>

<style scoped>
.mc-plugin-page{--plug-ink:#18283c;--plug-muted:#52657a;--plug-line:#dce4ec;--plug-canvas:#f2f6fa;--plug-blue:#2159a8;--plug-blue-soft:#eaf1fb;--plug-good:#176044;--plug-good-soft:#e7f4ed;--plug-bad:#9d3c32;--plug-bad-soft:#fbefed;display:grid;gap:20px;color:var(--plug-ink);min-width:0}.mc-plugin-page *{box-sizing:border-box}.mc-plugin-page__heading,.mc-plugin-panel__heading{align-items:center;display:flex;gap:16px;justify-content:space-between}.mc-plugin-page__heading h1{font-size:28px;letter-spacing:-.025em;margin:0}.mc-plugin-page__heading p,.mc-plugin-panel__heading p{color:var(--plug-muted);font-size:14px;margin:6px 0 0}.mc-plugin-page h2{font-size:18px;letter-spacing:-.015em;margin:0 0 10px}.mc-plugin-metrics{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}.mc-plugin-metrics article{background:#fff;border:1px solid var(--plug-line);border-radius:12px;display:grid;gap:8px;min-height:86px;padding:15px}.mc-plugin-metrics span{color:var(--plug-muted);font-size:13px}.mc-plugin-metrics strong{font-size:20px;font-variant-numeric:tabular-nums}.mc-plugin-panel{background:#fff;border:1px solid var(--plug-line);border-radius:13px;min-width:0;padding:20px}.mc-plugin-filters{display:grid;gap:12px;grid-template-columns:minmax(220px,1.2fr) minmax(180px,.6fr);margin:18px 0}.mc-plugin-field{color:var(--plug-ink);display:grid;font-size:13px;font-weight:620;gap:7px;min-width:0}.mc-plugin-field input:not([type=checkbox]),.mc-plugin-field select{background:#fff;border:1px solid #bdcad8;border-radius:8px;color:var(--plug-ink);font:inherit;font-weight:450;min-height:38px;padding:8px 10px;width:100%}.mc-plugin-field input:focus-visible,.mc-plugin-field select:focus-visible,.mc-plugin-button:focus-visible,.mc-plugin-tabs button:focus-visible{outline:3px solid #86ace0;outline-offset:2px}.mc-plugin-table-wrap{overflow:auto}.mc-plugin-table{border-collapse:collapse;min-width:850px;text-align:left;width:100%}.mc-plugin-table th{background:#f6f8fb;color:var(--plug-muted);font-size:12px;font-weight:650;padding:11px 12px;white-space:nowrap}.mc-plugin-table td{border-top:1px solid var(--plug-line);font-size:13px;padding:12px;vertical-align:top}.mc-plugin-table td small,.mc-plugin-name small{color:var(--plug-muted);display:block;font-size:12px;margin-top:4px;overflow-wrap:anywhere}.mc-plugin-name{color:var(--plug-blue);font-weight:650;text-decoration:none}.mc-plugin-name:hover{text-decoration:underline;text-underline-offset:3px}.mc-plugin-badge{border-radius:999px;display:inline-flex;font-size:11px;font-weight:650;padding:4px 8px;text-transform:capitalize;white-space:nowrap}.mc-plugin-badge--good{background:var(--plug-good-soft);color:var(--plug-good)}.mc-plugin-badge--blocked,.mc-plugin-badge--incompatible{background:var(--plug-bad-soft);color:var(--plug-bad)}.mc-plugin-badge--compatible{background:var(--plug-blue-soft);color:var(--plug-blue)}.mc-plugin-installed-list,.mc-plugin-declaration-list{display:grid;list-style:none;margin:14px 0 0;padding:0}.mc-plugin-installed-list li{align-items:center;border-top:1px solid var(--plug-line);display:grid;gap:12px;grid-template-columns:minmax(0,1fr) auto auto;padding:12px 0}.mc-plugin-installed-list a{color:var(--plug-blue);display:grid;gap:4px;text-decoration:none}.mc-plugin-installed-list a span,.mc-plugin-declaration-list li span{color:var(--plug-muted);font-size:12px}.mc-plugin-empty{background:var(--plug-canvas);border-radius:9px;color:var(--plug-muted);margin:14px 0 0;padding:15px}.mc-plugin-state{background:var(--plug-canvas);border:1px solid var(--plug-line);border-radius:9px;color:var(--plug-muted);margin:0;padding:12px 14px}.mc-plugin-state--error{background:var(--plug-bad-soft);border-color:#edc9c5;color:var(--plug-bad)}.mc-plugin-state--success{background:var(--plug-good-soft);border-color:#c6e4d2;color:var(--plug-good)}.mc-plugin-button{background:var(--plug-blue);border:1px solid var(--plug-blue);border-radius:8px;color:#fff;cursor:pointer;font:inherit;font-size:13px;font-weight:650;min-height:38px;padding:8px 13px}.mc-plugin-button:hover:not(:disabled){background:#174986}.mc-plugin-button:disabled{cursor:not-allowed;opacity:.58}.mc-plugin-button--quiet{background:#fff;border-color:var(--plug-line);color:var(--plug-ink)}.mc-plugin-button--quiet:hover:not(:disabled){background:var(--plug-canvas)}.mc-plugin-pagination{align-items:center;border-top:1px solid var(--plug-line);color:var(--plug-muted);display:flex;font-size:13px;justify-content:space-between;margin-top:15px;padding-top:14px}.mc-plugin-pagination div{display:flex;gap:8px}.mc-plugin-detail-intro{align-items:flex-start;display:flex;gap:20px;justify-content:space-between}.mc-plugin-detail-intro>div:first-child{min-width:0}.mc-plugin-detail-intro>div:first-child>p:first-child{color:var(--plug-muted);font-size:12px;margin:0 0 6px;overflow-wrap:anywhere}.mc-plugin-detail-intro h2{font-size:22px}.mc-plugin-detail-intro h2 span{color:var(--plug-muted);font-size:14px;font-weight:500}.mc-plugin-detail-intro h2+p{color:var(--plug-muted);font-size:14px;margin:0}.mc-plugin-detail-status{align-items:flex-end;display:flex;flex-direction:column;gap:9px}.mc-plugin-action-note{color:var(--plug-muted);font-size:12px;margin:0}.mc-plugin-blockers{background:#fffafa}.mc-plugin-blockers p,.mc-plugin-panel>p{color:var(--plug-muted);font-size:13px;line-height:1.55}.mc-plugin-blockers ul{color:var(--plug-bad);display:flex;flex-wrap:wrap;gap:7px 20px;margin-bottom:0;padding-left:20px}.mc-plugin-tabs{border-bottom:1px solid var(--plug-line);display:flex;gap:3px;overflow:auto}.mc-plugin-tabs button{background:transparent;border:0;border-bottom:2px solid transparent;color:var(--plug-muted);cursor:pointer;font:inherit;font-size:13px;padding:10px 12px;white-space:nowrap}.mc-plugin-tabs button.is-active{border-color:var(--plug-blue);color:var(--plug-blue);font-weight:650}.mc-plugin-facts{display:grid;gap:11px 20px;grid-template-columns:minmax(130px,.32fr) minmax(0,1fr);margin:14px 0 0}.mc-plugin-facts dt{color:var(--plug-muted);font-size:13px}.mc-plugin-facts dd{font-size:13px;margin:0;overflow-wrap:anywhere}.mc-plugin-panel pre{background:var(--plug-canvas);border:1px solid var(--plug-line);border-radius:8px;font:12px/1.55 ui-monospace,Consolas,monospace;max-height:28rem;overflow:auto;padding:14px;white-space:pre-wrap;overflow-wrap:anywhere}.mc-plugin-declaration-list{gap:0}.mc-plugin-declaration-list li{border-top:1px solid var(--plug-line);display:grid;gap:5px;padding:13px 0}.mc-plugin-declaration-list li pre{grid-column:1/-1;margin:6px 0 0}.mc-plugin-config{display:grid;gap:16px;margin-top:16px;max-width:620px}.mc-plugin-config .mc-plugin-field>span small{color:var(--plug-muted);display:block;font-weight:450;margin-top:3px}.mc-plugin-config input[type=checkbox]{accent-color:var(--plug-blue);height:18px;width:18px}.mc-plugin-field-error{color:var(--plug-bad);font-size:12px}.mc-plugin-panel>p[role=alert],.mc-plugin-panel>p[role=status]{border-radius:8px;padding:10px}.mc-plugin-panel>p[role=alert]{background:var(--plug-bad-soft);color:var(--plug-bad)}.mc-plugin-panel>p[role=status]{background:var(--plug-good-soft);color:var(--plug-good)}@media(max-width:900px){.mc-plugin-metrics{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:600px){.mc-plugin-page{gap:15px}.mc-plugin-page__heading{align-items:flex-start}.mc-plugin-page__heading h1{font-size:24px}.mc-plugin-metrics{gap:8px}.mc-plugin-metrics article{min-height:76px;padding:11px}.mc-plugin-metrics strong{font-size:18px}.mc-plugin-panel{padding:14px}.mc-plugin-filters{grid-template-columns:minmax(0,1fr)}.mc-plugin-detail-intro{align-items:stretch;flex-direction:column}.mc-plugin-detail-status{align-items:flex-start}.mc-plugin-facts{grid-template-columns:minmax(0,1fr);gap:3px}.mc-plugin-facts dd{margin-bottom:9px}.mc-plugin-installed-list li{grid-template-columns:minmax(0,1fr) auto}.mc-plugin-installed-list li .mc-plugin-badge:last-child{grid-column:2}.mc-plugin-pagination{align-items:flex-start;flex-direction:column;gap:10px}}
</style>

<style scoped>
.mc-plugin-installed-list li{grid-template-columns:minmax(0,1fr) auto auto auto auto}
.mc-plugin-invalid{border-top:1px solid var(--plug-line);margin-top:18px;padding-top:16px}
.mc-plugin-invalid h3{font-size:14px;margin:0 0 10px}
.mc-plugin-invalid ul{list-style:none;margin:0;padding:0}
.mc-plugin-invalid li{border-top:1px solid var(--plug-line);display:flex;flex-wrap:wrap;gap:6px 16px;justify-content:space-between;padding:10px 0}
.mc-plugin-invalid li span{overflow-wrap:anywhere}
.mc-plugin-invalid li strong{color:var(--plug-bad);font-size:13px}
.mc-plugin-installed-meta{color:var(--plug-muted);font-size:12px}
.mc-plugin-diagnostic-list{display:grid;list-style:none;margin:16px 0;padding:0}
.mc-plugin-diagnostic-list li{border-top:1px solid var(--plug-line);display:grid;gap:5px;padding:13px 0}
.mc-plugin-diagnostic-list li>span{color:var(--plug-muted);font-size:12px;text-transform:capitalize}
.mc-plugin-diagnostic-list li>strong{font-size:14px;overflow-wrap:anywhere}
.mc-plugin-diagnostic-list li>p{color:var(--plug-muted);font-size:13px;line-height:1.5;margin:0}
.mc-plugin-diagnostic--error>strong,.mc-plugin-diagnostic--blocked>strong{color:var(--plug-bad)}
.mc-plugin-diagnostic--warning>strong{color:var(--plug-blue)}
.mc-plugin-subheading{border-top:1px solid var(--plug-line);margin-top:24px!important;padding-top:20px}
.mc-plugin-audit-list{display:grid;list-style:none;margin:14px 0 0;padding:0}
.mc-plugin-audit-list li{border-top:1px solid var(--plug-line);display:grid;gap:6px;padding:13px 0}
.mc-plugin-audit-list li>div{align-items:baseline;display:flex;flex-wrap:wrap;gap:6px 12px}
.mc-plugin-audit-list li strong{font-size:14px}
.mc-plugin-audit-list li code{color:var(--plug-muted);font-size:12px;overflow-wrap:anywhere}
.mc-plugin-audit-list li>span{color:var(--plug-muted);font-size:12px;text-transform:capitalize}
.mc-plugin-audit-list li time{font-size:13px;font-variant-numeric:tabular-nums}
@media(max-width:760px){.mc-plugin-installed-list li{grid-template-columns:minmax(0,1fr) auto}.mc-plugin-installed-list li>*:nth-child(n+3){grid-column:2}.mc-plugin-installed-list li>*:last-child{justify-self:start}}
</style>
