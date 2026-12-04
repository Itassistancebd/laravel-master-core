<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { CoreButton, CoreDataTable, CoreField, CoreTextInput, CoreToast, serializeCsv } from '@itassistance-bd/ui';
import { availablePermissions, getCurrentPermissions, listPermissions, materializePermission, rolesPermissionsErrorMessage, updatePermission } from '../api';
import type { PermissionRecord, RegisteredPermission } from '../types';
import RolesPermissionsIcon from './RolesPermissionsIcon.vue';

const rows = ref<PermissionRecord[]>([]);
const available = ref<RegisteredPermission[]>([]);
const groupOptions = ref<string[]>([]);
const selected = ref('');
const loading = ref(false);
const statsLoading = ref(false);
const error = ref('');
const toast = ref('');
const toastVariant = ref<'success' | 'error' | 'info'>('info');
let toastTimeout: ReturnType<typeof window.setTimeout> | undefined;
const search = ref('');
const group = ref('');
const page = ref(1);
const perPage = ref(25);
const lastPage = ref(1);
const total = ref(0);
const sortBy = ref('group_name');
const sortDirection = ref<'asc' | 'desc'>('asc');
const selectedIds = ref<Array<string | number>>([]);
const editing = ref<PermissionRecord | null>(null);
const editGroup = ref('');
const editDescription = ref('');
const canManagePermissions = ref(false);
const exporting = ref(false);
const importing = ref(false);
const permissionImportInput = ref<HTMLInputElement | null>(null);
const totalPermissions = ref<number | null>(null);
const assignedPermissions = ref<number | null>(null);
const registeredAbilities = ref<number | null>(null);
const columns = [
    { key: 'name', label: 'Permission', sortable: true, required: true },
    { key: 'group_name', label: 'Group', sortable: true },
    { key: 'description', label: 'Description' },
    { key: 'roles_count', label: 'Roles' },
    { key: 'is_registered', label: 'Registry' },
];

const metrics = computed(() => [
    { label: 'Total Permissions', value: totalPermissions.value, detail: 'Catalog records', icon: 'key', tone: 'amber' },
    { label: 'Registered Abilities', value: registeredAbilities.value, detail: registeredAbilities.value === null ? 'Management access required' : 'Materialized and available abilities', icon: 'layers', tone: 'violet' },
    { label: 'Assigned Permissions', value: assignedPermissions.value, detail: 'Granted to one or more roles', icon: 'users', tone: 'blue' },
    { label: 'Unassigned Permissions', value: totalPermissions.value === null || assignedPermissions.value === null ? null : totalPermissions.value - assignedPermissions.value, detail: 'Not granted to any role', icon: 'shield', tone: 'green' },
] as const);

async function load(): Promise<void> {
    loading.value = true;
    error.value = '';
    try {
        const allowed = await getCurrentPermissions();
        canManagePermissions.value = allowed.includes('manage-permissions');
        if (!canManagePermissions.value) editing.value = null;
        const [results, registry] = await Promise.all([
            listPermissions({ search: search.value, group: group.value || undefined, page: page.value, per_page: perPage.value, sort_by: sortBy.value, sort_direction: sortDirection.value }),
            canManagePermissions.value ? availablePermissions() : Promise.resolve([]),
        ]);
        rows.value = results.permissions;
        lastPage.value = results.meta.last_page;
        total.value = results.meta.total;
        groupOptions.value = results.groups;
        available.value = registry;
        if (!available.value.some((item) => item.name === selected.value)) selected.value = available.value[0]?.name ?? '';
    } catch (exception) {
        error.value = rolesPermissionsErrorMessage(exception);
    } finally {
        loading.value = false;
    }
}

/** Metrics count permission records, not role grants; roles_count only classifies each record. */
async function loadMetrics(): Promise<void> {
    statsLoading.value = true;
    try {
        const firstPage = await listPermissions({ page: 1, per_page: 100, sort_by: 'name', sort_direction: 'asc' });
        const allPermissions = [...firstPage.permissions];
        const remainingPages = Array.from({ length: Math.max(0, firstPage.meta.last_page - 1) }, (_, index) => index + 2);
        const remaining = await Promise.all(remainingPages.map((pageNumber) => listPermissions({ page: pageNumber, per_page: 100, sort_by: 'name', sort_direction: 'asc' })));
        for (const result of remaining) allPermissions.push(...result.permissions);

        totalPermissions.value = firstPage.meta.total;
        assignedPermissions.value = allPermissions.filter((permission) => permission.roles_count > 0).length;
        if (canManagePermissions.value) {
            const unmaterialized = await availablePermissions();
            registeredAbilities.value = allPermissions.filter((permission) => permission.is_registered).length + unmaterialized.length;
        } else {
            registeredAbilities.value = null;
        }
    } catch {
        totalPermissions.value = null;
        assignedPermissions.value = null;
        registeredAbilities.value = null;
    } finally {
        statsLoading.value = false;
    }
}

async function refresh(): Promise<void> {
    await load();
    if (!error.value) await loadMetrics();
}

function dismissToast(): void {
    toast.value = '';
    if (toastTimeout !== undefined) window.clearTimeout(toastTimeout);
    toastTimeout = undefined;
}

function showToast(message: string, variant: 'success' | 'error' | 'info' = 'success'): void {
    dismissToast();
    toastVariant.value = variant;
    toast.value = message;
    toastTimeout = window.setTimeout(dismissToast, 4000);
}

onUnmounted(() => {
    if (toastTimeout !== undefined) window.clearTimeout(toastTimeout);
});

function downloadPermissionsCsv(csv: string): void {
    const url = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
    const link = document.createElement('a');
    link.href = url;
    link.download = 'master-core-permissions.csv';
    link.click();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}

async function exportAllPermissions(): Promise<void> {
    exporting.value = true;
    dismissToast();
    try {
        const firstPage = await listPermissions({ page: 1, per_page: 100, sort_by: 'name', sort_direction: 'asc' });
        const allPermissions = [...firstPage.permissions];
        for (let pageNumber = 2; pageNumber <= firstPage.meta.last_page; pageNumber += 1) {
            const result = await listPermissions({ page: pageNumber, per_page: 100, sort_by: 'name', sort_direction: 'asc' });
            allPermissions.push(...result.permissions);
        }

        const csv = serializeCsv([
            { key: 'name', label: 'Name' },
            { key: 'group_name', label: 'Group' },
            { key: 'description', label: 'Description' },
            { key: 'roles_count', label: 'Roles' },
            { key: 'is_registered', label: 'Registered' },
        ], allPermissions);
        downloadPermissionsCsv(csv);
        showToast(`${allPermissions.length} permission${allPermissions.length === 1 ? '' : 's'} exported.`);
    } catch (exception) {
        showToast(rolesPermissionsErrorMessage(exception), 'error');
    } finally {
        exporting.value = false;
    }
}

function parsePermissionNamesCsv(source: string): string[] {
    const rows: string[][] = [];
    let row: string[] = [];
    let cell = '';
    let quoted = false;
    const csv = source.replace(/^\uFEFF/, '');

    for (let index = 0; index < csv.length; index += 1) {
        const character = csv[index];
        if (quoted) {
            if (character === '"' && csv[index + 1] === '"') { cell += '"'; index += 1; }
            else if (character === '"') quoted = false;
            else cell += character;
        } else if (character === '"' && cell.length === 0) quoted = true;
        else if (character === ',') { row.push(cell); cell = ''; }
        else if (character === '\r' || character === '\n') {
            row.push(cell);
            if (row.some((value) => value.trim() !== '')) rows.push(row);
            row = [];
            cell = '';
            if (character === '\r' && csv[index + 1] === '\n') index += 1;
        } else cell += character;
    }
    if (quoted) throw new Error('The CSV has an unclosed quoted field.');
    row.push(cell);
    if (row.some((value) => value.trim() !== '')) rows.push(row);

    const header = rows.shift()?.map((value) => value.trim().toLowerCase()) ?? [];
    const nameColumn = header.findIndex((value) => ['name', 'permission', 'ability'].includes(value));
    if (nameColumn < 0) throw new Error('Choose a CSV with a Name or Permission column.');
    return rows.map((values) => values[nameColumn]?.trim() ?? '').filter(Boolean);
}

async function importRegisteredPermissions(event: Event): Promise<void> {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    if (!file) return;

    importing.value = true;
    dismissToast();
    let imported = 0;
    try {
        const names = [...new Set(parsePermissionNamesCsv(await file.text()))];
        if (names.length === 0) throw new Error('The CSV does not contain any permission names.');
        const registeredNames = new Set(available.value.map((permission) => permission.name));
        const unknownNames = names.filter((name) => !registeredNames.has(name));
        if (unknownNames.length > 0) throw new Error(`Only registered, unmaterialized abilities can be imported. Not found: ${unknownNames.join(', ')}`);

        for (const name of names) {
            await materializePermission(name);
            imported += 1;
        }
        showToast(`${imported} registered permission${imported === 1 ? '' : 's'} imported.`);
    } catch (exception) {
        showToast(imported > 0
            ? `${imported} permissions imported before the remaining rows stopped: ${rolesPermissionsErrorMessage(exception)}`
            : rolesPermissionsErrorMessage(exception), 'error');
    } finally {
        if (imported > 0) await refresh();
        input.value = '';
        importing.value = false;
    }
}

onMounted(async () => {
    await load();
    if (!error.value) await loadMetrics();
});

async function updatePage(value: number): Promise<void> { page.value = value; await load(); }
async function updatePerPage(value: number): Promise<void> { perPage.value = value; page.value = 1; await load(); }
async function updateSort(key: string, direction: 'asc' | 'desc'): Promise<void> { sortBy.value = key; sortDirection.value = direction; await load(); }

async function addRegistered(): Promise<void> {
    // Only names returned by the code registry can be materialized.
    if (!selected.value) return;
    loading.value = true;
    try {
        await materializePermission(selected.value);
        showToast(`Registered permission "${selected.value}" is available for role grants.`);
        await refresh();
    } catch (exception) {
        error.value = rolesPermissionsErrorMessage(exception);
    } finally {
        loading.value = false;
    }
}

function editMetadata(permission: PermissionRecord): void {
    editing.value = permission;
    editGroup.value = permission.group_name;
    editDescription.value = permission.description ?? '';
}

async function saveMetadata(): Promise<void> {
    if (!editing.value) return;
    loading.value = true;
    try {
        await updatePermission(editing.value.id, editGroup.value.trim(), editDescription.value.trim());
        showToast('Permission display details updated.');
        editing.value = null;
        await refresh();
    } catch (exception) {
        error.value = rolesPermissionsErrorMessage(exception);
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <div class="mc-permissions-page">
        <nav class="mc-permissions-page__breadcrumb" aria-label="Breadcrumb">
            <RouterLink to="/app" aria-label="Workspace"><RolesPermissionsIcon name="grid" /><span>Workspace</span></RouterLink>
            <span aria-hidden="true">›</span>
            <span>User Management</span>
            <span aria-hidden="true">›</span>
            <span aria-current="page">Permissions</span>
        </nav>

        <header class="mc-permissions-page__heading">
            <span class="mc-permissions-page__heading-icon" aria-hidden="true"><RolesPermissionsIcon name="key" /></span>
            <div>
                <h1>Permissions</h1>
                <p>View and manage the application's registered permissions and access capabilities.</p>
            </div>
        </header>

        <section class="mc-permissions-page__metrics" aria-label="Permission metrics" :aria-busy="statsLoading">
            <p v-if="statsLoading" class="mc-permissions-page__sr-only" role="status" aria-live="polite">Loading permission statistics...</p>
            <article v-for="metric in metrics" :key="metric.label" class="mc-permissions-page__metric">
                <span class="mc-permissions-page__metric-icon" :class="`tone-${metric.tone}`" aria-hidden="true"><RolesPermissionsIcon :name="metric.icon" /></span>
                <div class="mc-permissions-page__metric-copy">
                    <h2>{{ metric.label }}</h2>
                    <strong class="mc-permissions-page__metric-value" aria-live="polite">{{ metric.value === null ? (statsLoading ? '...' : '—') : new Intl.NumberFormat().format(metric.value) }}</strong>
                </div>
                <span class="mc-permissions-page__metric-detail">{{ metric.detail }}</span>
            </article>
        </section>

        <section class="mc-permissions-page__panel" aria-labelledby="permissions-panel-title">
            <header class="mc-permissions-page__panel-heading">
                <div class="mc-permissions-page__panel-title">
                    <span class="mc-permissions-page__panel-icon" aria-hidden="true"><RolesPermissionsIcon name="layers" /></span>
                    <div>
                        <h2 id="permissions-panel-title">Existing Permissions</h2>
                        <p>Review registered abilities and manage permission catalog details.</p>
                    </div>
                </div>
                <div class="mc-permissions-page__header-actions">
                    <CoreButton type="button" :loading="exporting" :disabled="exporting || loading" @click="exportAllPermissions"><RolesPermissionsIcon name="download" />Export All</CoreButton>
                    <template v-if="canManagePermissions">
                        <CoreButton type="button" :loading="importing" :disabled="available.length === 0 || importing || loading" title="Import registered permissions from CSV" @click="permissionImportInput?.click()"><RolesPermissionsIcon name="upload" />Import new</CoreButton>
                        <input ref="permissionImportInput" class="mc-permissions-page__file-input" type="file" accept=".csv,text/csv" aria-label="Choose a permissions CSV file" @change="importRegisteredPermissions">
                        <div class="mc-permissions-page__catalog-actions">
                            <CoreField id="registered-ability" label="Registered ability">
                                <select id="registered-ability" v-model="selected" class="mc-control" :disabled="available.length === 0 || loading">
                                    <option v-for="permission in available" :key="permission.name" :value="permission.name">{{ permission.name }} — {{ permission.group_name }}</option>
                                </select>
                            </CoreField>
                            <CoreButton :loading="loading" :disabled="!selected || loading" @click="addRegistered"><RolesPermissionsIcon name="plus" />Add to permission catalog</CoreButton>
                        </div>
                    </template>
                </div>
            </header>

            <p v-if="canManagePermissions && available.length === 0" class="mc-permissions-page__catalog-note">All registered code abilities are already in the permission catalog.</p>
            <p v-else-if="canManagePermissions" class="mc-permissions-page__catalog-note">Only abilities registered in application code can be added to the catalog.</p>

            <form class="mc-permissions-page__filters" role="search" @submit.prevent="page = 1; load()">
                <CoreField id="permission-search" label="Search permissions">
                    <CoreTextInput id="permission-search" v-model="search" name="permission-search" placeholder="Search permissions by name or description..." autocomplete="off" />
                </CoreField>
                <CoreField id="permission-group" label="Group">
                    <select id="permission-group" v-model="group" class="mc-control" @change="page = 1; load()">
                        <option value="">All groups</option>
                        <option v-for="item in groupOptions" :key="item" :value="item">{{ item }}</option>
                    </select>
                </CoreField>
                <CoreButton type="submit" variant="secondary" :loading="loading">Search</CoreButton>
                <CoreButton type="button" variant="secondary" aria-label="Refresh permissions" title="Refresh permissions" :loading="loading || statsLoading" @click="refresh"><RolesPermissionsIcon name="refresh" /><span>Refresh permissions</span></CoreButton>
            </form>

            <form v-if="editing" class="mc-permissions-page__edit" aria-labelledby="permission-edit-title" @submit.prevent="saveMetadata">
                <div class="mc-permissions-page__edit-heading">
                    <div>
                        <h3 id="permission-edit-title">Edit permission details</h3>
                        <p>The ability key is managed by its code registration and cannot be changed here.</p>
                    </div>
                    <span class="mc-permissions-page__permission-key">{{ editing.name }}</span>
                </div>
                <div class="mc-permissions-page__edit-fields">
                    <CoreField id="permission-group-edit" label="Group">
                        <CoreTextInput id="permission-group-edit" v-model="editGroup" required maxlength="100" />
                    </CoreField>
                    <CoreField id="permission-description-edit" label="Description">
                        <CoreTextInput id="permission-description-edit" v-model="editDescription" maxlength="255" />
                    </CoreField>
                    <div class="mc-permissions-page__edit-actions">
                        <CoreButton type="submit" :loading="loading">Save details</CoreButton>
                        <CoreButton type="button" variant="secondary" @click="editing = null">Cancel</CoreButton>
                    </div>
                </div>
            </form>

            <CoreDataTable
                class="mc-permissions-page__table"
                :columns="columns"
                :rows="rows"
                :page="page"
                :last-page="lastPage"
                :total="total"
                :per-page="perPage"
                :selected-ids="selectedIds"
                :loading="loading"
                :error="error"
                :sort-by="sortBy"
                :sort-direction="sortDirection"
                preference-key="master-core.permissions"
                :export-enabled="false"
                export-filename="master-core-permissions.csv"
                :active-filter-count="Number(Boolean(search.trim())) + Number(Boolean(group))"
                empty-message="No permission catalog records match your filters. Try another search or clear the filters."
                @update:page="updatePage"
                @update:per-page="updatePerPage"
                @update:sort="updateSort"
                @update:selected-ids="selectedIds = $event"
                @reset-filters="search = ''; group = ''; page = 1; selectedIds = []; load()"
            >
                <template #cell-name="{ row }">
                    <span class="mc-permissions-page__ability-name" translate="no">{{ row.name }}</span>
                </template>
                <template #cell-group_name="{ row }">
                    <span class="mc-permissions-page__group-badge">{{ row.group_name }}</span>
                </template>
                <template #cell-description="{ row }">
                    <span class="mc-permissions-page__description-cell">{{ row.description || 'No description provided.' }}</span>
                </template>
                <template #cell-roles_count="{ row }">
                    <span class="mc-permissions-page__count-badge"><RolesPermissionsIcon name="users" />{{ row.roles_count }}</span>
                </template>
                <template #cell-is_registered="{ row }">
                    <span class="mc-permissions-page__status" :class="row.is_registered ? 'mc-permissions-page__status--registered' : 'mc-permissions-page__status--unregistered'">
                        <span aria-hidden="true"></span>{{ row.is_registered ? 'Registered' : 'Not registered' }}
                    </span>
                </template>
                <template #actions="{ row }">
                    <div v-if="canManagePermissions" class="mc-user-actions mc-permissions-page__row-actions">
                        <button class="mc-icon-action mc-icon-action--edit" type="button" :aria-label="`Edit details for ${row.name}`" title="Edit details" data-tooltip="Edit details" @click="editMetadata(row)">
                            <RolesPermissionsIcon name="edit" /><span class="mc-permissions-page__sr-only">Edit details</span>
                        </button>
                    </div>
                </template>
            </CoreDataTable>
        </section>

        <div class="mc-permissions-page__toast-region"><CoreToast v-if="toast" :message="toast" :variant="toastVariant" @dismiss="dismissToast" /></div>
    </div>
</template>

<style scoped>
.mc-permissions-page { color: var(--mc-ink); display: grid; gap: 18px; min-width: 0; }
/* Keep short feedback visible at the top edge without pushing the permission table down. */
.mc-permissions-page__toast-region { inset-inline-end: max(16px, env(safe-area-inset-right)); max-width: min(420px, calc(100vw - 32px)); pointer-events: none; position: fixed; top: calc(var(--mc-topbar-height, 66px) + 12px); z-index: 40; }
.mc-permissions-page__toast-region :deep(.mc-toast) { pointer-events: auto; }
.mc-permissions-page__breadcrumb { align-items: center; color: var(--mc-muted); display: flex; flex-wrap: wrap; font-size: var(--mc-type-caption); gap: 9px; }
.mc-permissions-page__breadcrumb a { align-items: center; color: var(--mc-muted); display: inline-flex; gap: 7px; text-decoration: none; }
.mc-permissions-page__breadcrumb a:hover { color: var(--mc-accent-dark); text-decoration: underline; text-underline-offset: 3px; }
.mc-permissions-page__breadcrumb svg { height: 15px; width: 15px; }
.mc-permissions-page__breadcrumb [aria-current="page"] { color: var(--mc-ink); font-weight: 650; }
.mc-permissions-page__heading { align-items: center; display: flex; gap: 15px; min-width: 0; }
.mc-permissions-page__heading-icon { align-items: center; background: #e6efff; border-radius: 17px; color: var(--mc-accent); display: inline-flex; flex: 0 0 54px; height: 54px; justify-content: center; }
.mc-permissions-page__heading-icon svg { height: 29px; width: 29px; }
.mc-permissions-page__heading h1 { color: var(--mc-ink); font-size: clamp(26px, 2.2vw, 32px); font-weight: 740; letter-spacing: -.035em; line-height: 1.12; margin: 0; text-wrap: balance; }
.mc-permissions-page__heading p { color: var(--mc-muted); font-size: 14px; margin: 6px 0 0; }
.mc-permissions-page__metrics { display: grid; gap: 14px; grid-template-columns: repeat(4, minmax(0, 1fr)); min-width: 0; }
.mc-permissions-page__metric { align-items: center; background: var(--mc-surface); border: 1px solid var(--mc-line); border-radius: 13px; box-shadow: var(--mc-shadow-card); display: grid; gap: 12px; grid-template-columns: 52px minmax(0, 1fr); min-height: 104px; min-width: 0; padding: 15px 17px; }
.mc-permissions-page__metric-icon { align-items: center; border-radius: 15px; display: inline-flex; grid-row: span 2; height: 52px; justify-content: center; width: 52px; }
.mc-permissions-page__metric-icon svg { height: 26px; width: 26px; }
.mc-permissions-page__metric-icon.tone-amber { background: #fff6e4; color: #a56a00; }
.mc-permissions-page__metric-icon.tone-violet { background: #f0edff; color: #5c4ad1; }
.mc-permissions-page__metric-icon.tone-blue { background: #eaf2ff; color: var(--mc-accent); }
.mc-permissions-page__metric-icon.tone-green { background: #e8f7ef; color: #16834b; }
.mc-permissions-page__metric-copy { align-self: end; min-width: 0; }
.mc-permissions-page__metric-copy h2 { color: var(--mc-muted); font-size: 13px; font-weight: 560; line-height: 1.25; margin: 0; }
.mc-permissions-page__metric-value { color: var(--mc-ink); display: block; font-size: clamp(23px, 2vw, 29px); font-variant-numeric: tabular-nums; font-weight: 730; letter-spacing: -.035em; line-height: 1.05; margin-top: 5px; }
.mc-permissions-page__metric-detail { align-self: start; color: var(--mc-subtle); font-size: 11px; grid-column: 2; line-height: 1.3; min-width: 0; }
.mc-permissions-page__panel { background: var(--mc-surface); border: 1px solid var(--mc-line); border-radius: 14px; box-shadow: var(--mc-shadow-card); min-width: 0; padding: 20px; }
.mc-permissions-page__panel-heading, .mc-permissions-page__panel-title { align-items: center; display: flex; gap: 11px; min-width: 0; }
.mc-permissions-page__panel-heading { flex-wrap: nowrap; justify-content: space-between; }
.mc-permissions-page__panel-icon { align-items: center; background: var(--mc-accent-soft); border-radius: 50%; color: var(--mc-accent); display: inline-flex; flex: 0 0 28px; height: 28px; justify-content: center; width: 28px; }
.mc-permissions-page__panel-icon svg { height: 19px; width: 19px; }
.mc-permissions-page__panel-title h2 { color: var(--mc-ink); font-size: 19px; font-weight: 710; letter-spacing: -.025em; line-height: 1.2; margin: 0; }
.mc-permissions-page__panel-title p { color: var(--mc-muted); font-size: 13px; line-height: 1.45; margin: 4px 0 0; }
.mc-permissions-page__header-actions { align-items: center; display: flex; flex: 0 0 auto; flex-wrap: nowrap; gap: 9px; justify-content: flex-end; min-width: 0; }
.mc-permissions-page__catalog-actions { align-items: center; display: flex; flex-wrap: nowrap; gap: 9px; }
.mc-permissions-page__catalog-actions :deep(.mc-field) { min-width: 0; width: 260px; }
.mc-permissions-page__file-input { display: none; }
.mc-permissions-page__catalog-actions :deep(.mc-field__label) { clip: rect(0, 0, 0, 0); clip-path: inset(50%); height: 1px; overflow: hidden; position: absolute; white-space: nowrap; width: 1px; }
.mc-permissions-page__header-actions :deep(.mc-button), .mc-permissions-page__catalog-actions :deep(.mc-button), .mc-permissions-page__filters :deep(.mc-button) { min-height: 42px; }
.mc-permissions-page__header-actions :deep(svg), .mc-permissions-page__catalog-actions :deep(svg), .mc-permissions-page__filters :deep(svg) { height: 17px; width: 17px; }
.mc-permissions-page__catalog-note { color: var(--mc-muted); font-size: var(--mc-type-caption); line-height: 1.45; margin: 10px 0 0; }
.mc-permissions-page__filters { align-items: end; display: grid; gap: 10px; grid-template-columns: minmax(180px, 1fr) minmax(150px, .55fr) auto auto; margin: 20px 0 16px; }
.mc-permissions-page__filters :deep(.mc-field) { min-width: 0; }
.mc-permissions-page__filters :deep(.mc-field__label) { clip: rect(0, 0, 0, 0); clip-path: inset(50%); height: 1px; overflow: hidden; position: absolute; white-space: nowrap; width: 1px; }
.mc-permissions-page__filters :deep(.mc-control) { min-width: 0; }
.mc-permissions-page__filters :deep(.mc-button[aria-label="Refresh permissions"]) { align-items: center; display: inline-flex; gap: 7px; padding-inline: 12px; white-space: nowrap; }
.mc-permissions-page__edit { border-top: 1px solid var(--mc-line); display: grid; gap: 14px; margin: 0 0 16px; padding: 16px 0 0; }
.mc-permissions-page__edit-heading { align-items: center; display: flex; flex-wrap: wrap; gap: 12px; justify-content: space-between; }
.mc-permissions-page__edit-heading h3 { color: var(--mc-ink); font-size: 16px; font-weight: 700; margin: 0; }
.mc-permissions-page__edit-heading p { color: var(--mc-muted); font-size: 13px; margin: 3px 0 0; }
.mc-permissions-page__permission-key { background: #eff5ff; border: 1px solid #d2e1fb; border-radius: 999px; color: #194a9b; font-size: 12px; font-weight: 650; max-width: 100%; overflow-wrap: anywhere; padding: 5px 9px; }
.mc-permissions-page__edit-fields { align-items: end; display: grid; gap: 12px; grid-template-columns: repeat(2, minmax(0, 1fr)); }
.mc-permissions-page__edit-actions { display: flex; flex-wrap: wrap; gap: 8px; grid-column: 1 / -1; }
.mc-permissions-page__table { min-width: 0; }
.mc-permissions-page__ability-name { color: var(--mc-ink); font-size: 14px; font-weight: 650; overflow-wrap: anywhere; }
.mc-permissions-page__group-badge { background: #eff5ff; border: 1px solid #d2e1fb; border-radius: 999px; color: #194a9b; display: inline-block; font-size: 12px; font-weight: 620; max-width: 190px; overflow-wrap: anywhere; padding: 4px 8px; }
.mc-permissions-page__description-cell { color: var(--mc-muted); display: block; max-width: 48ch; overflow-wrap: anywhere; }
.mc-permissions-page__count-badge { align-items: center; background: #f1f4f9; border-radius: 999px; color: var(--mc-ink); display: inline-flex; font-size: 12px; font-variant-numeric: tabular-nums; font-weight: 620; gap: 6px; min-height: 28px; padding: 4px 9px; white-space: nowrap; }
.mc-permissions-page__count-badge svg { height: 14px; width: 14px; }
.mc-permissions-page__status { align-items: center; border-radius: 999px; display: inline-flex; font-size: 12px; font-weight: 620; gap: 7px; min-height: 28px; padding: 4px 9px; white-space: nowrap; }
.mc-permissions-page__status > span { background: currentColor; border-radius: 50%; height: 7px; width: 7px; }
.mc-permissions-page__status--registered { background: #e8f7ef; color: #137847; }
.mc-permissions-page__status--unregistered { background: #f1f4f9; color: var(--mc-muted); }
/* Match the Roles table's navy header, separators, and keyboard-accessible action styling. */
.mc-permissions-page :deep(.mc-table thead), .mc-permissions-page :deep(.mc-table th) { background: var(--mc-sidebar); border-color: var(--mc-sidebar-hover); color: #fff; font-size: var(--mc-type-table, 15px); }
.mc-permissions-page :deep(.mc-table th .mc-table__sort), .mc-permissions-page :deep(.mc-table th .mc-table__sort-indicator) { color: #fff; }
.mc-permissions-page :deep(.mc-table th .mc-table__sort:hover) { background: transparent; text-decoration: none; }
.mc-permissions-page :deep(.mc-table th), .mc-permissions-page :deep(.mc-table td) { border: 1px solid var(--mc-line); }
.mc-permissions-page :deep(.mc-table th) { border-color: var(--mc-sidebar-hover); }
.mc-permissions-page :deep(.mc-permissions-page__row-actions .mc-icon-action--edit) { color: var(--mc-accent-dark); }
.mc-permissions-page :deep(.mc-permissions-page__row-actions .mc-icon-action--edit:hover) { background: var(--mc-accent-dark); border-color: var(--mc-accent-dark); color: #fff; }
.mc-permissions-page :deep(.mc-permissions-page__row-actions .mc-icon-action svg) { height: 16px; width: 16px; }
.mc-permissions-page__sr-only { clip: rect(0, 0, 0, 0); clip-path: inset(50%); height: 1px; overflow: hidden; position: absolute; white-space: nowrap; width: 1px; }

@media (max-width: 1199px) {
    .mc-permissions-page__metrics { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .mc-permissions-page__panel-heading { flex-wrap: wrap; }
    /* Give wrapping action groups the panel width so their intrinsic controls cannot widen the page. */
    .mc-permissions-page__header-actions { flex: 1 1 100%; flex-wrap: wrap; justify-content: flex-start; max-width: 100%; width: 100%; }
    .mc-permissions-page__catalog-actions { flex-wrap: wrap; max-width: 100%; min-width: 0; width: 100%; }
    .mc-permissions-page__catalog-actions :deep(.mc-field) { max-width: 100%; }
}
@media (max-width: 900px) {
    .mc-permissions-page__filters { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .mc-permissions-page__filters :deep(.mc-field) { grid-column: 1 / -1; }
    .mc-permissions-page__filters :deep(.mc-button[aria-label="Refresh permissions"]) { justify-self: start; }
}
@media (max-width: 520px) {
    .mc-permissions-page { gap: 15px; }
    .mc-permissions-page__heading { align-items: flex-start; gap: 11px; }
    .mc-permissions-page__heading-icon { border-radius: 14px; flex-basis: 44px; height: 44px; }
    .mc-permissions-page__heading-icon svg { height: 24px; width: 24px; }
    .mc-permissions-page__heading h1 { font-size: 25px; }
    .mc-permissions-page__heading p { font-size: 13px; }
    .mc-permissions-page__metrics { gap: 9px; grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .mc-permissions-page__metric { gap: 8px; grid-template-columns: 38px minmax(0, 1fr); min-height: 93px; padding: 10px; }
    .mc-permissions-page__metric-icon { border-radius: 12px; height: 38px; width: 38px; }
    .mc-permissions-page__metric-icon svg { height: 21px; width: 21px; }
    .mc-permissions-page__metric-copy h2 { font-size: 11px; }
    .mc-permissions-page__metric-value { font-size: 22px; }
    .mc-permissions-page__metric-detail { font-size: 10px; }
    .mc-permissions-page__panel { border-radius: 12px; padding: 15px; }
    .mc-permissions-page__panel-heading { align-items: flex-start; }
    .mc-permissions-page__header-actions { width: 100%; }
    .mc-permissions-page__header-actions > :deep(.mc-button), .mc-permissions-page__catalog-actions > :deep(.mc-button) { flex: 1 1 100%; min-width: 0; }
    .mc-permissions-page__catalog-actions { width: 100%; }
    .mc-permissions-page__catalog-actions :deep(.mc-field) { min-width: 0; width: 100%; }
    .mc-permissions-page__catalog-actions :deep(.mc-control) { min-width: 0; }
    .mc-permissions-page__filters { grid-template-columns: minmax(0, 1fr); }
    .mc-permissions-page__filters :deep(.mc-field), .mc-permissions-page__filters :deep(.mc-button[aria-label="Refresh permissions"]) { grid-column: auto; }
    .mc-permissions-page__edit-fields { grid-template-columns: minmax(0, 1fr); }
    .mc-permissions-page__edit-actions { grid-column: auto; }
}
@media (max-width: 360px) {
    .mc-permissions-page__metrics { grid-template-columns: minmax(0, 1fr); }
    .mc-permissions-page__metric { grid-template-columns: 46px minmax(0, 1fr); }
    .mc-permissions-page__metric-icon { height: 44px; width: 44px; }
}
</style>
