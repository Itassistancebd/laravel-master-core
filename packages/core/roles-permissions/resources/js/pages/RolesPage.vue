<script setup lang="ts">
import axios from 'axios';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { CoreButton, CoreConfirmDialog, CoreDataTable, CoreField, CoreTextInput, CoreToast, serializeCsv } from '@itassistance-bd/ui';
import { bulkDeleteRoles, availablePermissions, createRole, deleteRole, getCurrentPermissions, getRole, listPermissions, listRoles, rolesPermissionsErrorMessage, rolesPermissionsValidationErrors, syncRolePermissions, updateRole } from '../api';
import type { PermissionRecord, RoleRecord } from '../types';
import RolesPermissionsIcon from './RolesPermissionsIcon.vue';

interface DashboardMetrics {
    users: number | null;
    roles: number | null;
    permissions: number | null;
}

const roles = ref<RoleRecord[]>([]);
const permissions = ref<PermissionRecord[]>([]);
const name = ref('');
const selectedRole = ref<RoleRecord | null>(null);
const viewMode = ref(false);
const selectedPermissions = ref<number[]>([]);
const loading = ref(false);
const error = ref('');
const errors = ref<Record<string, string[]>>({});
const toast = ref('');
const toastVariant = ref<'success' | 'error'>('success');
const deleteTarget = ref<RoleRecord | null>(null);
const bulkDeleteOpen = ref(false);
const exporting = ref(false);
const importing = ref(false);
const roleImportInput = ref<HTMLInputElement | null>(null);
const search = ref('');
const page = ref(1);
const perPage = ref(25);
const lastPage = ref(1);
const total = ref(0);
const dashboardMetrics = ref<DashboardMetrics | null>(null);
const registeredAbilitiesTotal = ref<number | null>(null);
const statsLoading = ref(true);
const sortBy = ref('name');
const sortDirection = ref<'asc' | 'desc'>('asc');
const selectedIds = ref<Array<string | number>>([]);
const route = useRoute();
const router = useRouter();
const pageHeading = ref<HTMLHeadingElement | null>(null);
const capabilities = ref({ create: false, edit: false, delete: false, viewPermissions: false, managePermissions: false });
const canEditRolePermissions = () => capabilities.value.edit && capabilities.value.viewPermissions;
const isRolesListPage = computed(() => route.path === '/app/roles');
const isRoleCreatePage = computed(() => route.path === '/app/roles/create');
const isRoleEditPage = computed(() => route.path.endsWith('/edit'));
const isRoleViewPage = computed(() => Boolean(route.params.roleId) && !isRoleEditPage.value);
const rolePageHeading = computed(() => isRoleCreatePage.value ? 'Create Role' : isRoleEditPage.value ? 'Edit Role' : isRoleViewPage.value ? 'Role Details' : 'Roles & Permissions');
const rolePageDescription = computed(() => isRolesListPage.value
    ? 'Manage access roles and permissions for your application.'
    : isRoleCreatePage.value ? 'Create a role and define its access permissions.'
        : isRoleEditPage.value ? 'Update this role and its registered permission grants.'
            : 'Review this role and its registered permission grants.');
const canShowRoleEditor = computed(() => isRoleViewPage.value || (isRoleEditPage.value && capabilities.value.edit && !selectedRole.value?.is_system && selectedRole.value?.role_key !== 'core-super-admin') || (isRoleCreatePage.value && capabilities.value.create));
const roleRouteAccessError = computed(() => isRoleCreatePage.value && !capabilities.value.create
    ? 'You do not have permission to create roles.'
    : isRoleEditPage.value && !capabilities.value.edit ? 'You do not have permission to edit roles.'
        : isRoleEditPage.value && (selectedRole.value?.is_system || selectedRole.value?.role_key === 'core-super-admin') ? 'System roles cannot be edited here.' : '');
const permissionOptions = computed(() => permissions.value.map((permission) => ({ value: permission.id, label: permission.name })));
const selectedPermissionNames = computed(() => permissionOptions.value.filter((option) => selectedPermissions.value.includes(Number(option.value))).map((option) => option.label));
const permissionGroups = computed(() => {
    const grouped = new Map<string, PermissionRecord[]>();
    for (const permission of permissions.value) {
        const group = permission.group_name.trim() || 'Other';
        grouped.set(group, [...(grouped.get(group) ?? []), permission]);
    }

    return [...grouped.entries()]
        .sort(([first], [second]) => first.localeCompare(second))
        .map(([group, groupPermissions]) => ({
            name: group,
            permissions: groupPermissions,
            selectedCount: groupPermissions.filter((permission) => selectedPermissions.value.includes(permission.id)).length,
        }));
});
const metrics = computed(() => [
    { label: 'Total Roles', value: dashboardMetrics.value?.roles ?? null, detail: 'Configured access roles', icon: 'shield', tone: 'violet' },
    { label: 'Total Permissions', value: dashboardMetrics.value?.permissions ?? null, detail: 'Materialized catalog entries', icon: 'key', tone: 'amber' },
    { label: 'Total Users', value: dashboardMetrics.value?.users ?? null, detail: dashboardMetrics.value?.users == null ? 'Not available to this account' : 'Registered accounts', icon: 'users', tone: 'blue' },
    { label: 'Registered Abilities', value: registeredAbilitiesTotal.value, detail: registeredAbilitiesTotal.value == null ? 'Permission access required' : 'Available to role grants', icon: 'layers', tone: 'violet' },
] as const);
const dashboardApiBase = document.querySelector<HTMLElement>('#master-core-auth')?.dataset.dashboardApiBase ?? '/api/v1/core/dashboard';
const columns = [
    { key: 'name', label: 'Role', sortable: true, required: true },
    { key: 'role_key', label: 'Key / Slug', required: true },
    { key: 'permissions_count', label: 'Permissions', sortable: true },
    { key: 'members_count', label: 'Members', sortable: true },
];

async function load(): Promise<void> {
    loading.value = true;
    error.value = '';
    try {
        const allowed = await getCurrentPermissions();
        capabilities.value = {
            create: allowed.includes('create-roles'),
            edit: allowed.includes('edit-roles'),
            delete: allowed.includes('delete-roles'),
            viewPermissions: allowed.includes('view-permissions'),
            managePermissions: allowed.includes('manage-permissions'),
        };
        const [rolePage, permissionPage] = await Promise.all([
            isRolesListPage.value ? listRoles({ search: search.value, page: page.value, per_page: perPage.value, sort_by: sortBy.value, sort_direction: sortDirection.value }) : Promise.resolve(null),
            canEditRolePermissions() ? listPermissions({ per_page: 100 }) : Promise.resolve(null),
        ]);
        if (rolePage) {
            roles.value = rolePage.roles;
            lastPage.value = rolePage.meta.last_page;
            total.value = rolePage.meta.total;
        }
        permissions.value = permissionPage?.permissions ?? [];
    } catch (exception) {
        error.value = rolesPermissionsErrorMessage(exception);
    } finally {
        loading.value = false;
    }
}

async function loadStats(): Promise<void> {
    statsLoading.value = true;
    try {
        const response = await axios.get<{ data: { metrics: DashboardMetrics } }>(dashboardApiBase);
        dashboardMetrics.value = response.data.data.metrics;
    } catch {
        dashboardMetrics.value = null;
    }

    if (!capabilities.value.viewPermissions || !capabilities.value.managePermissions) {
        registeredAbilitiesTotal.value = null;
        statsLoading.value = false;
        return;
    }

    try {
        const [available, firstPage] = await Promise.all([
            availablePermissions(),
            listPermissions({ page: 1, per_page: 100 }),
        ]);
        let materializedRegistered = firstPage.permissions.filter((permission) => permission.is_registered).length;
        for (let pageNumber = 2; pageNumber <= firstPage.meta.last_page; pageNumber += 1) {
            const pageResult = await listPermissions({ page: pageNumber, per_page: 100 });
            materializedRegistered += pageResult.permissions.filter((permission) => permission.is_registered).length;
        }
        registeredAbilitiesTotal.value = materializedRegistered + available.length;
    } catch {
        registeredAbilitiesTotal.value = null;
    } finally {
        statsLoading.value = false;
    }
}

async function loadRoleFromRoute(): Promise<void> {
    if (!route.params.roleId || isRoleCreatePage.value || isRolesListPage.value) return;
    loading.value = true;
    error.value = '';
    try {
        const roleId = Number(route.params.roleId);
        if (!Number.isInteger(roleId) || roleId <= 0) throw new Error('The requested role could not be found.');
        const detail = await getRole(roleId);
        selectedRole.value = detail;
        name.value = detail.name;
        selectedPermissions.value = [...(detail.permission_ids ?? [])];
        viewMode.value = isRoleViewPage.value;
    } catch (exception) {
        error.value = rolesPermissionsErrorMessage(exception);
    } finally {
        loading.value = false;
    }
}

async function syncRoute(): Promise<void> {
    resetRoleForm();
    await load();
    if (isRolesListPage.value) {
        await loadStats();
        return;
    }

    if (isRoleCreatePage.value) {
        await nextTick();
        document.getElementById('role-name')?.focus();
        return;
    }

    await loadRoleFromRoute();
    await nextTick();
    if (isRoleEditPage.value && canShowRoleEditor.value) document.getElementById('role-name')?.focus();
    else pageHeading.value?.focus();
}

onMounted(() => { void syncRoute(); });

async function updatePage(value: number): Promise<void> { page.value = value; await load(); }
async function updatePerPage(value: number): Promise<void> { perPage.value = value; page.value = 1; await load(); }
async function updateSort(key: string, direction: 'asc' | 'desc'): Promise<void> { sortBy.value = key; sortDirection.value = direction; await load(); }

function parseRoleNamesCsv(source: string): string[] {
    const rows: string[][] = [];
    let row: string[] = [];
    let cell = '';
    let quoted = false;
    const csv = source.replace(/^\uFEFF/, '');

    for (let index = 0; index < csv.length; index += 1) {
        const character = csv[index];
        if (quoted) {
            if (character === '"' && csv[index + 1] === '"') {
                cell += '"';
                index += 1;
            } else if (character === '"') {
                quoted = false;
            } else {
                cell += character;
            }
        } else if (character === '"' && cell.length === 0) {
            quoted = true;
        } else if (character === ',') {
            row.push(cell);
            cell = '';
        } else if (character === '\r' || character === '\n') {
            row.push(cell);
            if (row.some((value) => value.trim() !== '')) rows.push(row);
            row = [];
            cell = '';
            if (character === '\r' && csv[index + 1] === '\n') index += 1;
        } else {
            cell += character;
        }
    }

    if (quoted) throw new Error('The CSV has an unclosed quoted field.');
    row.push(cell);
    if (row.some((value) => value.trim() !== '')) rows.push(row);

    const header = rows.shift()?.map((value) => value.trim().toLowerCase()) ?? [];
    const nameColumn = header.findIndex((value) => ['name', 'role', 'role name'].includes(value));
    if (nameColumn < 0) throw new Error('Choose a CSV with a Name column.');

    return rows.map((values) => values[nameColumn]?.trim() ?? '').filter(Boolean);
}

function roleActionErrorMessage(exception: unknown): string {
    if (axios.isAxiosError(exception)) return rolesPermissionsErrorMessage(exception);
    return exception instanceof Error ? exception.message : rolesPermissionsErrorMessage(exception);
}

function downloadRolesCsv(csv: string): void {
    const url = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
    const link = document.createElement('a');
    link.href = url;
    link.download = 'master-core-roles.csv';
    link.click();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}

async function exportAllRoles(): Promise<void> {
    exporting.value = true;
    toast.value = '';
    try {
        const firstPage = await listRoles({ page: 1, per_page: 100, sort_by: 'name', sort_direction: 'asc' });
        const allRoles = [...firstPage.roles];
        for (let pageNumber = 2; pageNumber <= firstPage.meta.last_page; pageNumber += 1) {
            const result = await listRoles({ page: pageNumber, per_page: 100, sort_by: 'name', sort_direction: 'asc' });
            allRoles.push(...result.roles);
        }

        const csv = serializeCsv([
            { key: 'name', label: 'Name' },
            { key: 'role_key', label: 'Role key' },
            { key: 'permissions_count', label: 'Permissions' },
            { key: 'members_count', label: 'Members' },
            { key: 'is_system', label: 'System role' },
        ], allRoles);
        downloadRolesCsv(csv);
        toastVariant.value = 'success';
        toast.value = `${allRoles.length} role${allRoles.length === 1 ? '' : 's'} exported.`;
    } catch (exception) {
        toastVariant.value = 'error';
        toast.value = roleActionErrorMessage(exception);
    } finally {
        exporting.value = false;
    }
}

async function importRoleCsv(event: Event): Promise<void> {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    if (!file) return;

    importing.value = true;
    toast.value = '';
    let imported = 0;
    try {
        const names = parseRoleNamesCsv(await file.text());
        if (names.length === 0) throw new Error('The CSV does not contain any role names.');
        const uniqueNames = [...new Map(names.map((value) => [value.toLowerCase(), value])).values()];
        for (const roleName of uniqueNames) {
            await createRole(roleName);
            imported += 1;
        }

        toastVariant.value = 'success';
        toast.value = `${imported} role${imported === 1 ? '' : 's'} imported without permission grants.`;
    } catch (exception) {
        toastVariant.value = 'error';
        toast.value = imported > 0
            ? `${imported} roles imported before the remaining rows stopped: ${roleActionErrorMessage(exception)}`
            : roleActionErrorMessage(exception);
    } finally {
        if (imported > 0) {
            await load();
            void loadStats();
        }
        input.value = '';
        importing.value = false;
    }
}

async function saveRole(): Promise<void> {
    // The API rechecks every grant against the operator's effective permissions before persisting it.
    error.value = '';
    errors.value = {};
    loading.value = true;
    try {
        if (selectedRole.value) {
            const updated = await updateRole(selectedRole.value.id, name.value.trim());
            if (canEditRolePermissions()) await syncRolePermissions(updated.id, selectedPermissions.value);
            toastVariant.value = 'success';
            toast.value = 'Role updated.';
        } else {
            const created = await createRole(name.value.trim());
            selectedRole.value = created;
            if (canEditRolePermissions() && selectedPermissions.value.length > 0) {
                await syncRolePermissions(created.id, selectedPermissions.value);
            }
            toastVariant.value = 'success';
            toast.value = 'Role created.';
        }
        await router.push('/app/roles');
    } catch (exception) {
        error.value = rolesPermissionsErrorMessage(exception);
        errors.value = rolesPermissionsValidationErrors(exception);
    } finally {
        loading.value = false;
    }
}

function updatePermissionSelection(permissionId: number, event: Event): void {
    const checkbox = event.currentTarget as HTMLInputElement;
    selectedPermissions.value = checkbox.checked
        ? [...new Set([...selectedPermissions.value, permissionId])]
        : selectedPermissions.value.filter((id) => id !== permissionId);
}

function resetRoleForm(): void {
    name.value = '';
    selectedRole.value = null;
    viewMode.value = false;
    selectedPermissions.value = [];
    errors.value = {};
    error.value = '';
}

async function startNewRole(): Promise<void> {
    await router.push('/app/roles/create');
}

async function removeRole(): Promise<void> {
    if (!deleteTarget.value) return;
    loading.value = true;
    try {
        await deleteRole(deleteTarget.value.id);
        toastVariant.value = 'success';
        toast.value = 'Role moved to trash.';
        deleteTarget.value = null;
        await load();
        void loadStats();
    } catch (exception) {
        error.value = rolesPermissionsErrorMessage(exception);
    } finally {
        loading.value = false;
    }
}

async function removeSelectedRoles(): Promise<void> {
    const ids = selectedIds.value.map(Number);
    if (ids.length === 0) return;
    loading.value = true;
    try {
        const deleted = await bulkDeleteRoles(ids);
        toastVariant.value = 'success';
        toast.value = `${deleted} role${deleted === 1 ? '' : 's'} moved to trash.`;
        selectedIds.value = [];
        bulkDeleteOpen.value = false;
        await load();
        void loadStats();
    } catch (exception) { error.value = rolesPermissionsErrorMessage(exception); }
    finally { loading.value = false; }
}

watch(() => route.fullPath, async (path, previousPath) => {
    await syncRoute();
    if (path === '/app/roles' && previousPath.startsWith('/app/roles/')) {
        await nextTick();
        pageHeading.value?.focus();
    }
});

function formatMetric(value: number | null): string {
    if (value === null) return statsLoading.value ? '…' : '—';
    return new Intl.NumberFormat().format(value);
}
</script>

<template>
    <div class="mc-roles-page">
        <nav class="mc-roles-page__breadcrumb" aria-label="Breadcrumb">
            <RouterLink to="/app" aria-label="Workspace"><RolesPermissionsIcon name="grid" /><span>Workspace</span></RouterLink>
            <span aria-hidden="true">›</span>
            <span>User Management</span>
            <span aria-hidden="true">›</span>
            <span aria-current="page">{{ isRolesListPage ? 'Roles & Permissions' : rolePageHeading }}</span>
        </nav>

        <header class="mc-roles-page__heading" :class="{ 'mc-roles-page__heading--form': !isRolesListPage }">
            <span class="mc-roles-page__heading-icon"><RolesPermissionsIcon name="shield" /></span>
            <div>
                <h1 ref="pageHeading" tabindex="-1">{{ rolePageHeading }}</h1>
                <p>{{ rolePageDescription }}</p>
            </div>
            <RouterLink v-if="!isRolesListPage" class="mc-roles-page__back-link" to="/app/roles">
                <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5m7 7-7-7 7-7" /></svg>
                <span>Back to Roles</span>
            </RouterLink>
        </header>

        <section v-if="isRolesListPage" class="mc-roles-page__metrics" aria-label="Roles and permissions metrics" :aria-busy="statsLoading">
            <p v-if="statsLoading" class="mc-roles-page__sr-only" role="status" aria-live="polite">Loading role statistics…</p>
            <article v-for="metric in metrics" :key="metric.label" class="mc-roles-page__metric">
                <span class="mc-roles-page__metric-icon" :class="`tone-${metric.tone}`"><RolesPermissionsIcon :name="metric.icon" /></span>
                <div class="mc-roles-page__metric-copy">
                    <h2>{{ metric.label }}</h2>
                    <strong class="mc-roles-page__metric-value" aria-live="polite">{{ formatMetric(metric.value) }}</strong>
                </div>
                <span class="mc-roles-page__metric-detail">{{ metric.detail }}</span>
            </article>
        </section>

        <div class="mc-roles-page__workspace" :class="{ 'mc-roles-page__workspace--list': isRolesListPage, 'mc-roles-page__workspace--form': !isRolesListPage }">
            <section v-if="!isRolesListPage && canShowRoleEditor" class="mc-roles-page__panel mc-roles-page__create-panel">
                <header class="mc-roles-page__panel-heading">
                    <span class="mc-roles-page__panel-icon"><RolesPermissionsIcon :name="selectedRole ? 'shield' : 'plus'" /></span>
                    <div>
                        <h2>{{ selectedRole ? (viewMode ? 'Role Details' : 'Edit Role') : 'Create Role' }}</h2>
                        <p>{{ selectedRole ? 'Review or update this role’s registered permission grants.' : 'Create a new role and define its access permissions.' }}</p>
                    </div>
                </header>

                <form class="mc-roles-page__form" @submit.prevent="saveRole">
                    <section class="mc-roles-page__form-section mc-roles-page__form-section--role-name" aria-labelledby="role-name-section-title">
                        <header class="mc-roles-page__form-section-heading">
                            <h3 id="role-name-section-title">Role Name</h3>
                            <p>Choose a clear name that explains this role.</p>
                        </header>
                        <CoreField id="role-name" label="Name" :error="errors.name?.[0]" :required="true">
                            <CoreTextInput id="role-name" v-model="name" name="role-name" :disabled="viewMode" required maxlength="120" autocomplete="off" placeholder="e.g. Editor, Manager, Accountant" />
                        </CoreField>
                    </section>

                    <section v-if="canEditRolePermissions()" class="mc-roles-page__form-section mc-roles-page__permissions-section" aria-labelledby="role-permissions-section-title" :aria-busy="loading">
                        <header class="mc-roles-page__form-section-heading">
                            <div>
                                <h3 id="role-permissions-section-title">Permissions</h3>
                                <p>Choose access permissions by group. You can manage detailed permissions later.</p>
                            </div>
                            <span class="mc-roles-page__permission-total" aria-live="polite">{{ selectedPermissions.length }} selected</span>
                        </header>
                        <p v-if="loading && permissionGroups.length === 0" class="mc-roles-page__permission-state" role="status">Loading permissions…</p>
                        <p v-else-if="permissionGroups.length === 0" class="mc-roles-page__permission-state">No permissions are available to assign.</p>
                        <div v-else class="mc-roles-page__permission-groups">
                            <fieldset v-for="group in permissionGroups" :key="group.name" class="mc-roles-page__permission-group" :disabled="viewMode || loading">
                                <legend>
                                    <span>{{ group.name }}</span>
                                    <small>{{ group.selectedCount }} of {{ group.permissions.length }} selected</small>
                                </legend>
                                <div class="mc-roles-page__permission-options">
                                    <label v-for="permission in group.permissions" :key="permission.id" class="mc-roles-page__permission-option" :for="`role-permission-${permission.id}`">
                                        <input
                                            :id="`role-permission-${permission.id}`"
                                            type="checkbox"
                                            :value="permission.id"
                                            :checked="selectedPermissions.includes(permission.id)"
                                            :disabled="viewMode || loading"
                                            :aria-label="permission.name"
                                            @change="updatePermissionSelection(permission.id, $event)"
                                        >
                                        <span class="mc-roles-page__permission-copy">
                                            <strong>{{ permission.name }}</strong>
                                            <small>{{ permission.description || 'No description provided.' }}</small>
                                        </span>
                                    </label>
                                </div>
                            </fieldset>
                        </div>
                        <p class="mc-roles-page__selected-summary" aria-live="polite">
                            <template v-if="selectedPermissionNames.length">{{ selectedPermissionNames.join(', ') }}</template>
                            <template v-else>No permissions selected</template>
                        </p>
                    </section>
                    <p v-else-if="!selectedRole" class="mc-roles-page__permission-note">Permission grants can be assigned by an authorized role editor after creation.</p>

                    <div class="mc-roles-page__form-actions">
                        <CoreButton v-if="!viewMode && (selectedRole ? capabilities.edit : capabilities.create)" type="submit" :loading="loading" class="mc-roles-page__create-button">
                            <RolesPermissionsIcon :name="selectedRole ? 'check' : 'plus'" />{{ selectedRole ? 'Save Role' : 'Create Role' }}
                        </CoreButton>
                        <CoreButton v-if="isRoleCreatePage" type="button" variant="secondary" @click="resetRoleForm">Reset</CoreButton>
                    </div>
                </form>
            </section>
            <p v-if="roleRouteAccessError" class="mc-roles-page__error" role="alert">{{ roleRouteAccessError }} <RouterLink to="/app/roles">Return to roles.</RouterLink></p>
            <p v-else-if="!isRolesListPage && loading && !selectedRole" class="mc-roles-page__loading" role="status">{{ isRoleCreatePage ? 'Preparing role form…' : 'Loading role details…' }}</p>
            <p v-else-if="!isRolesListPage && error" class="mc-roles-page__error" role="alert">{{ error }} <RouterLink to="/app/roles">Return to roles.</RouterLink></p>

            <section v-if="isRolesListPage" class="mc-roles-page__panel mc-roles-page__roles-panel">
                <header class="mc-roles-page__roles-heading">
                    <div class="mc-roles-page__roles-title">
                        <span class="mc-roles-page__roles-icon"><RolesPermissionsIcon name="users" /></span>
                        <div>
                            <h2>Existing Roles</h2>
                            <p>View, search and manage all roles in the system.</p>
                        </div>
                    </div>
                    <div class="mc-roles-page__header-actions">
                        <RouterLink class="mc-roles-page__catalog-link" to="/app/permissions"><RolesPermissionsIcon name="book" />Permission Catalog</RouterLink>
                        <RouterLink v-if="capabilities.delete" class="mc-roles-page__catalog-link mc-roles-page__trash-link" to="/app/roles/trash"><RolesPermissionsIcon name="trash" />Trash</RouterLink>
                        <CoreButton type="button" :loading="exporting" :disabled="exporting || loading" @click="exportAllRoles"><RolesPermissionsIcon name="download" />Export All</CoreButton>
                        <CoreButton type="button" :loading="importing" :disabled="!capabilities.create || importing || loading" :aria-describedby="!capabilities.create ? 'role-import-permission-note' : undefined" :title="!capabilities.create ? 'Requires create-roles authorization' : 'Import new roles from CSV'" @click="roleImportInput?.click()"><RolesPermissionsIcon name="upload" />Import new</CoreButton>
                        <CoreButton v-if="capabilities.create" type="button" @click="startNewRole"><RolesPermissionsIcon name="plus" />New Role</CoreButton>
                        <input ref="roleImportInput" class="mc-roles-page__file-input" type="file" accept=".csv,text/csv" aria-label="Choose a roles CSV file" @change="importRoleCsv">
                    </div>
                </header>
                <p v-if="capabilities.create" class="mc-roles-page__import-note">Import a CSV with a Name column. Imported roles start without permission grants.</p>
                <p v-else id="role-import-permission-note" class="mc-roles-page__import-note" role="note">Importing roles requires the create-roles permission.</p>

                <form class="mc-roles-page__filters" role="search" @submit.prevent="page = 1; load()">
                    <CoreField id="role-search" label="Search roles by name">
                        <CoreTextInput id="role-search" v-model="search" name="role-search" placeholder="Search roles by name…" autocomplete="off" />
                    </CoreField>
                    <CoreButton type="submit" variant="secondary" :loading="loading">Search</CoreButton>
                    <CoreButton type="button" variant="secondary" aria-label="Refresh roles" title="Refresh roles" :loading="loading" @click="load"><RolesPermissionsIcon name="refresh" /><span>Refresh roles</span></CoreButton>
                </form>

                <div v-if="selectedIds.length" class="mc-roles-page__selection" aria-live="polite">
                    <span>{{ selectedIds.length }} roles selected</span>
                    <CoreButton v-if="capabilities.delete" variant="danger" :loading="loading" @click="bulkDeleteOpen = true"><RolesPermissionsIcon name="trash" />Move to Trash</CoreButton>
                </div>
                <p v-if="error" class="mc-roles-page__error" role="alert">{{ error }}</p>

                <CoreDataTable
                    v-else
                    class="mc-roles-page__table"
                    :columns="columns"
                    :rows="roles"
                    :page="page"
                    :last-page="lastPage"
                    :total="total"
                    :per-page="perPage"
                    :selected-ids="selectedIds"
                    :loading="loading"
                    :sort-by="sortBy"
                    :sort-direction="sortDirection"
                    preference-key="master-core.roles"
                    :active-filter-count="Number(Boolean(search.trim()))"
                    empty-message="No roles match your search. Try a different name or clear the search."
                    @update:page="updatePage"
                    @update:per-page="updatePerPage"
                    @update:sort="updateSort"
                    @update:selected-ids="selectedIds = $event"
                    @reset-filters="search = ''; page = 1; selectedIds = []; load()"
                >
                    <template #cell-name="{ row }">
                        <div class="mc-roles-page__role-name">
                            <strong>{{ row.name }}</strong>
                            <small>{{ row.is_system ? 'System role' : 'Custom role' }}</small>
                        </div>
                    </template>
                    <template #cell-role_key="{ row }">
                        <span class="mc-roles-page__role-key" translate="no">{{ row.role_key }}</span>
                    </template>
                    <template #cell-permissions_count="{ row }">
                        <span class="mc-roles-page__count-badge mc-roles-page__count-badge--permissions"><RolesPermissionsIcon name="key" />{{ formatMetric(row.permissions_count) }}</span>
                    </template>
                    <template #cell-members_count="{ row }">
                        <span class="mc-roles-page__count-badge"><RolesPermissionsIcon name="users" />{{ formatMetric(row.members_count) }}</span>
                    </template>
                    <template #actions="{ row }">
                        <div class="mc-user-actions mc-roles-page__row-actions">
                            <RouterLink class="mc-icon-action mc-icon-action--view" :to="`/app/roles/${row.id}`" :aria-label="`View ${row.name}`" data-tooltip="View" title="View">
                                <RolesPermissionsIcon name="eye" />
                            </RouterLink>
                            <RouterLink v-if="capabilities.edit && !row.is_system && row.role_key !== 'core-super-admin'" class="mc-icon-action mc-icon-action--edit" :to="`/app/roles/${row.id}/edit`" :aria-label="`Edit ${row.name}`" data-tooltip="Edit" title="Edit">
                                <RolesPermissionsIcon name="edit" />
                            </RouterLink>
                            <button v-if="capabilities.delete && !row.is_system" class="mc-icon-action mc-icon-action--danger" type="button" :aria-label="`Move ${row.name} to trash`" data-tooltip="Move to trash" title="Move to trash" @click="deleteTarget = row">
                                <RolesPermissionsIcon name="trash" />
                            </button>
                        </div>
                    </template>
                </CoreDataTable>
            </section>
        </div>

        <CoreToast v-if="toast" :message="toast" :variant="toastVariant" @dismiss="toast = ''" />
        <CoreConfirmDialog :open="deleteTarget !== null" title="Move role to trash" message="Only unassigned roles without permissions can be moved to trash. You can restore a role from Trash." confirm-label="Move to Trash" :destructive="true" @cancel="deleteTarget = null" @confirm="removeRole" />
        <CoreConfirmDialog :open="bulkDeleteOpen" title="Move selected roles to trash" :message="`Move ${selectedIds.length} selected roles to trash? All selected roles must be unassigned and have no permissions. You can restore them later.`" confirm-label="Move to Trash" :destructive="true" @cancel="bulkDeleteOpen = false" @confirm="removeSelectedRoles" />
    </div>
</template>

<style scoped>
.mc-roles-page { color: var(--mc-ink); display: grid; gap: 18px; min-width: 0; }
.mc-roles-page__breadcrumb { align-items: center; color: var(--mc-muted); display: flex; flex-wrap: wrap; font-size: var(--mc-type-caption); gap: 9px; }
.mc-roles-page__breadcrumb a { align-items: center; color: var(--mc-muted); display: inline-flex; gap: 7px; text-decoration: none; }
.mc-roles-page__breadcrumb a:hover { color: var(--mc-accent-dark); text-decoration: underline; text-underline-offset: 3px; }
.mc-roles-page__breadcrumb svg { height: 15px; width: 15px; }
.mc-roles-page__breadcrumb [aria-current="page"] { color: var(--mc-ink); font-weight: 650; }
.mc-roles-page__heading { align-items: center; display: flex; gap: 15px; min-width: 0; }
.mc-roles-page__heading--form { flex-wrap: wrap; }
.mc-roles-page__back-link { align-items: center; background: var(--mc-surface); border: 1px solid var(--mc-control-border); border-radius: var(--mc-radius-control); color: var(--mc-ink); display: inline-flex; font-size: var(--mc-type-ui); font-weight: 650; gap: 8px; justify-content: center; margin-left: auto; min-height: var(--mc-control-height); padding: 8px 14px; text-decoration: none; }
.mc-roles-page__back-link:hover { background: var(--mc-canvas); border-color: var(--mc-line); }
.mc-roles-page__back-link svg { height: 17px; width: 17px; }
.mc-roles-page__heading-icon { align-items: center; background: #e6efff; border-radius: 17px; color: var(--mc-accent); display: inline-flex; flex: 0 0 54px; height: 54px; justify-content: center; }
.mc-roles-page__heading-icon svg { height: 29px; width: 29px; }
.mc-roles-page__heading h1 { color: var(--mc-ink); font-size: clamp(26px, 2.2vw, 32px); font-weight: 740; letter-spacing: -.035em; line-height: 1.12; margin: 0; text-wrap: balance; }
.mc-roles-page__heading p { color: var(--mc-muted); font-size: 14px; margin: 6px 0 0; }
.mc-roles-page__metrics { display: grid; gap: 14px; grid-template-columns: repeat(4, minmax(0, 1fr)); min-width: 0; }
.mc-roles-page__metric { align-items: center; background: var(--mc-surface); border: 1px solid var(--mc-line); border-radius: 13px; box-shadow: var(--mc-shadow-card); display: grid; gap: 12px; grid-template-columns: 52px minmax(0, 1fr); min-height: 104px; min-width: 0; padding: 15px 17px; }
.mc-roles-page__metric-icon { align-items: center; border-radius: 15px; display: inline-flex; grid-row: span 2; height: 52px; justify-content: center; width: 52px; }
.mc-roles-page__metric-icon svg { height: 26px; width: 26px; }
.mc-roles-page__metric-copy { align-self: end; min-width: 0; }
.mc-roles-page__metric-copy h2 { color: var(--mc-muted); font-size: 13px; font-weight: 560; line-height: 1.25; margin: 0; }
.mc-roles-page__metric-value { color: var(--mc-ink); display: block; font-size: clamp(23px, 2vw, 29px); font-variant-numeric: tabular-nums; font-weight: 730; letter-spacing: -.035em; line-height: 1.05; margin-top: 5px; }
.mc-roles-page__metric-detail { align-self: start; color: var(--mc-subtle); font-size: 11px; grid-column: 2; line-height: 1.3; min-width: 0; }
.mc-roles-page__workspace { align-items: stretch; display: grid; gap: 14px; grid-template-columns: minmax(300px, .45fr) minmax(0, 1fr); min-width: 0; }
/* Keep the role index table on its own full-width row; form routes render a single focused surface. */
.mc-roles-page__workspace--list, .mc-roles-page__workspace--form { grid-template-columns: minmax(0, 1fr); }
.mc-roles-page__workspace--form .mc-roles-page__create-panel { max-width: none; width: 100%; }
.mc-roles-page__panel { background: var(--mc-surface); border: 1px solid var(--mc-line); border-radius: 14px; box-shadow: var(--mc-shadow-card); min-width: 0; padding: 20px; }
.mc-roles-page__create-panel { display: flex; flex-direction: column; }
.mc-roles-page__panel-heading, .mc-roles-page__roles-title { align-items: center; display: flex; gap: 11px; min-width: 0; }
.mc-roles-page__panel-icon, .mc-roles-page__roles-icon { align-items: center; background: var(--mc-accent-soft); border-radius: 50%; color: var(--mc-accent); display: inline-flex; flex: 0 0 28px; height: 28px; justify-content: center; width: 28px; }
.mc-roles-page__panel-icon svg, .mc-roles-page__roles-icon svg { height: 19px; width: 19px; }
.mc-roles-page__panel-heading h2, .mc-roles-page__roles-heading h2 { color: var(--mc-ink); font-size: 19px; font-weight: 710; letter-spacing: -.025em; line-height: 1.2; margin: 0; }
.mc-roles-page__panel-heading p, .mc-roles-page__roles-heading p { color: var(--mc-muted); font-size: 13px; line-height: 1.45; margin: 4px 0 0; }
.mc-roles-page__form { align-items: start; display: grid; gap: 15px; grid-template-columns: minmax(260px, .8fr) minmax(0, 1.7fr); margin-top: 18px; min-width: 0; }
.mc-roles-page__form-section { background: var(--mc-surface); border: 1px solid var(--mc-line); border-radius: 12px; box-shadow: var(--mc-shadow-card); min-width: 0; padding: 16px; }
.mc-roles-page__form-section-heading { align-items: flex-start; display: flex; gap: 12px; justify-content: space-between; margin-bottom: 13px; min-width: 0; }
.mc-roles-page__form-section--role-name .mc-roles-page__form-section-heading { display: block; }
.mc-roles-page__form-section-heading h3 { color: var(--mc-ink); font-size: 16px; font-weight: 700; line-height: 1.3; margin: 0; }
.mc-roles-page__form-section-heading p { color: var(--mc-muted); font-size: 13px; line-height: 1.45; margin: 3px 0 0; }
.mc-roles-page__form :deep(.mc-field__label) { color: var(--mc-ink); font-size: 14px; font-weight: 650; }
.mc-roles-page__form :deep(.mc-field__help) { color: var(--mc-muted); font-size: 12px; line-height: 1.45; }
.mc-roles-page__permissions-section { display: grid; gap: 12px; }
.mc-roles-page__permission-total { background: var(--mc-accent-soft); border-radius: 999px; color: var(--mc-accent-dark); flex: 0 0 auto; font-size: 13px; font-weight: 650; padding: 5px 10px; }
.mc-roles-page__permission-groups { display: grid; gap: 12px; grid-template-columns: repeat(2, minmax(0, 1fr)); min-width: 0; }
.mc-roles-page__permission-group { border: 1px solid var(--mc-line); border-radius: 10px; margin: 0; min-width: 0; padding: 11px; }
.mc-roles-page__permission-group legend { align-items: center; color: var(--mc-ink); display: flex; flex-wrap: wrap; font-size: 14px; font-weight: 680; gap: 8px; max-width: 100%; padding: 0 5px; }
.mc-roles-page__permission-group legend small { color: var(--mc-subtle); font-size: 12px; font-weight: 500; }
.mc-roles-page__permission-options { display: grid; gap: 5px; }
.mc-roles-page__permission-option { align-items: flex-start; border: 1px solid transparent; border-radius: 8px; cursor: pointer; display: flex; gap: 10px; min-width: 0; padding: 9px 7px; }
.mc-roles-page__permission-option:hover { background: var(--mc-canvas); }
.mc-roles-page__permission-option:focus-within { outline: 2px solid var(--mc-control-focus); outline-offset: 2px; }
.mc-roles-page__permission-option input { accent-color: var(--mc-accent); flex: 0 0 auto; height: 17px; margin: 2px 0 0; width: 17px; }
.mc-roles-page__permission-copy { display: grid; gap: 2px; min-width: 0; }
.mc-roles-page__permission-copy strong { color: var(--mc-ink); font-size: 13px; font-weight: 650; overflow-wrap: anywhere; }
.mc-roles-page__permission-copy small { color: var(--mc-muted); font-size: 12px; line-height: 1.4; overflow-wrap: anywhere; }
.mc-roles-page__permission-group:disabled .mc-roles-page__permission-option { cursor: not-allowed; }
.mc-roles-page__permission-state { background: var(--mc-canvas); border-radius: 8px; color: var(--mc-muted); font-size: 14px; margin: 0; padding: 12px; }
.mc-roles-page__selected-summary { background: #f5f7fb; border: 1px solid #e7ebf2; border-radius: 8px; color: var(--mc-muted); font-size: 12px; line-height: 1.45; margin: 0; min-height: 38px; overflow-wrap: anywhere; padding: 10px 12px; }
.mc-roles-page__permission-note { color: var(--mc-muted); font-size: 12px; line-height: 1.45; margin: -7px 0 0; }
.mc-roles-page__form-actions { align-items: center; border-top: 1px solid #e9edf3; display: flex; flex-wrap: wrap; gap: 10px; grid-column: 1 / -1; margin-top: 1px; padding-top: 15px; }
.mc-roles-page__form-actions :deep(.mc-roles-page__create-button) { min-width: min(190px, 100%); }
.mc-roles-page__create-button :deep(svg), .mc-roles-page__header-actions :deep(svg) { height: 17px; width: 17px; }
.mc-roles-page__close-button { align-self: start; }
.mc-roles-page__roles-panel { display: flex; flex-direction: column; }
.mc-roles-page__roles-heading { align-items: center; display: flex; flex-wrap: wrap; gap: 14px; justify-content: space-between; min-width: 0; }
.mc-roles-page__header-actions { align-items: center; display: flex; flex-wrap: wrap; gap: 9px; }
.mc-roles-page__file-input { display: none; }
.mc-roles-page__import-note { color: var(--mc-muted); font-size: var(--mc-type-caption); line-height: 1.45; margin: 10px 0 0; }
.mc-roles-page__catalog-link { align-items: center; border: 1px solid var(--mc-line); border-radius: 8px; color: var(--mc-ink); display: inline-flex; font-size: 13px; font-weight: 620; gap: 7px; min-height: 40px; padding: 0 12px; text-decoration: none; }
.mc-roles-page__catalog-link:hover { background: #f6f8fc; border-color: #bccce4; }
.mc-roles-page__catalog-link svg { height: 17px; width: 17px; }
.mc-roles-page__filters { align-items: end; display: grid; gap: 10px; grid-template-columns: minmax(180px, 1fr) auto auto; margin: 20px 0 16px; }
.mc-roles-page__filters :deep(.mc-field) { min-width: 0; }
.mc-roles-page__filters :deep(.mc-field__label) { clip: rect(0, 0, 0, 0); clip-path: inset(50%); height: 1px; overflow: hidden; position: absolute; white-space: nowrap; width: 1px; }
.mc-roles-page__filters :deep(.mc-control) { min-width: 0; }
.mc-roles-page__filters :deep(.mc-button) { min-height: 42px; }
.mc-roles-page__filters :deep(.mc-button[aria-label="Refresh roles"]) { align-items: center; display: inline-flex; gap: 7px; padding-inline: 12px; white-space: nowrap; }
.mc-roles-page__selection { align-items: center; display: flex; flex-wrap: wrap; gap: 10px; margin: -3px 0 12px; }
.mc-roles-page__selection span { color: var(--mc-muted); font-size: 13px; }
.mc-roles-page__error { background: var(--mc-bad-soft); border: 1px solid #f2c8c4; border-radius: 9px; color: var(--mc-bad); font-size: 13px; margin: 0 0 12px; padding: 11px 13px; }
.mc-roles-page__table { min-width: 0; }
.mc-roles-page__role-name { display: grid; gap: 4px; min-width: 110px; }
.mc-roles-page__role-name strong { color: var(--mc-ink); font-size: 14px; font-weight: 670; }
.mc-roles-page__role-name small { color: var(--mc-muted); font-size: 11px; }
.mc-roles-page__role-key { background: #eff5ff; border: 1px solid #d2e1fb; border-radius: 999px; color: #194a9b; display: inline-block; font-size: 11px; font-weight: 650; max-width: 190px; overflow-wrap: anywhere; padding: 4px 8px; }
.mc-roles-page__count-badge { align-items: center; background: #f1f4f9; border-radius: 999px; color: var(--mc-ink); display: inline-flex; font-size: 12px; font-variant-numeric: tabular-nums; font-weight: 620; gap: 6px; min-height: 28px; padding: 4px 9px; white-space: nowrap; }
.mc-roles-page__count-badge svg { height: 14px; width: 14px; }
.mc-roles-page__count-badge--permissions { background: #fff6e4; color: #8a5b05; }
/* Keep roles table headers, cell borders, and action colors aligned with the Users table. */
.mc-roles-page__roles-panel :deep(.mc-table thead), .mc-roles-page__roles-panel :deep(.mc-table th) { background: var(--mc-sidebar); border-color: var(--mc-sidebar-hover); color: #fff; font-size: var(--mc-type-table, 15px); }
.mc-roles-page__roles-panel :deep(.mc-table th .mc-table__sort), .mc-roles-page__roles-panel :deep(.mc-table th .mc-table__sort-indicator) { color: #fff; }
.mc-roles-page__roles-panel :deep(.mc-table th .mc-table__sort:hover) { background: transparent; text-decoration: none; }
.mc-roles-page__roles-panel :deep(.mc-table th), .mc-roles-page__roles-panel :deep(.mc-table td) { border: 1px solid var(--mc-line); }
.mc-roles-page__roles-panel :deep(.mc-table th) { border-color: var(--mc-sidebar-hover); }
.mc-roles-page :deep(.mc-roles-page__row-actions .mc-icon-action--view) { color: var(--mc-muted); }
.mc-roles-page :deep(.mc-roles-page__row-actions .mc-icon-action--view:hover) { background: var(--mc-sidebar); border-color: var(--mc-sidebar); color: #fff; }
.mc-roles-page :deep(.mc-roles-page__row-actions .mc-icon-action--edit) { color: var(--mc-accent-dark); }
.mc-roles-page :deep(.mc-roles-page__row-actions .mc-icon-action--edit:hover) { background: var(--mc-accent-dark); border-color: var(--mc-accent-dark); color: #fff; }
.mc-roles-page :deep(.mc-roles-page__row-actions .mc-icon-action--danger) { color: var(--mc-bad); }
.mc-roles-page :deep(.mc-roles-page__row-actions .mc-icon-action--danger:hover) { background: var(--mc-bad); border-color: var(--mc-bad); color: #fff; }
.mc-roles-page :deep(.mc-roles-page__row-actions .mc-icon-action svg) { height: 16px; width: 16px; }
.mc-roles-page__sr-only { clip: rect(0, 0, 0, 0); clip-path: inset(50%); height: 1px; overflow: hidden; position: absolute; white-space: nowrap; width: 1px; }

@media (max-width: 1199px) {
    .mc-roles-page__metrics { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .mc-roles-page__workspace { grid-template-columns: minmax(0, 1fr); }
}
@media (max-width: 900px) {
    .mc-roles-page__form { grid-template-columns: minmax(0, 1fr); }
    .mc-roles-page__form-actions { grid-column: auto; }
}
@media (max-width: 520px) {
    .mc-roles-page { gap: 15px; }
    .mc-roles-page__heading { align-items: flex-start; gap: 11px; }
    .mc-roles-page__heading-icon { border-radius: 14px; flex-basis: 44px; height: 44px; }
    .mc-roles-page__heading-icon svg { height: 24px; width: 24px; }
    .mc-roles-page__heading h1 { font-size: 25px; }
    .mc-roles-page__heading p { font-size: 13px; }
    .mc-roles-page__metrics { gap: 9px; grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .mc-roles-page__metric { gap: 8px; grid-template-columns: 38px minmax(0, 1fr); min-height: 93px; padding: 10px; }
    .mc-roles-page__metric-icon { border-radius: 12px; height: 38px; width: 38px; }
    .mc-roles-page__metric-icon svg { height: 21px; width: 21px; }
    .mc-roles-page__metric-copy h2 { font-size: 11px; }
    .mc-roles-page__metric-value { font-size: 22px; }
    .mc-roles-page__metric-detail { font-size: 10px; }
    .mc-roles-page__panel { border-radius: 12px; padding: 15px; }
    .mc-roles-page__roles-heading { align-items: flex-start; }
    .mc-roles-page__header-actions { width: 100%; }
    .mc-roles-page__header-actions > * { flex: 1; justify-content: center; }
    .mc-roles-page__permission-groups { grid-template-columns: minmax(0, 1fr); }
    .mc-roles-page__form-section-heading { align-items: flex-start; }
    .mc-roles-page__filters { grid-template-columns: minmax(0, 1fr) auto; }
    .mc-roles-page__filters :deep(.mc-field) { grid-column: 1 / -1; }
    .mc-roles-page__filters :deep(.mc-button) { padding-inline: 9px; }
}
@media (max-width: 360px) {
    .mc-roles-page__metrics { grid-template-columns: minmax(0, 1fr); }
    .mc-roles-page__metric { grid-template-columns: 46px minmax(0, 1fr); }
    .mc-roles-page__metric-icon { height: 44px; width: 44px; }
}
</style>
