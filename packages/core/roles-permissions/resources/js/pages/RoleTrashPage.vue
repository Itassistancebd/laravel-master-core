<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { CoreButton, CoreDataTable, CoreField, CoreTextInput, CoreToast } from '@itassistance-bd/ui';
import { getCurrentPermissions, listTrashedRoles, restoreRole, rolesPermissionsErrorMessage } from '../api';
import type { RoleRecord } from '../types';
import RolesPermissionsIcon from './RolesPermissionsIcon.vue';

const roles = ref<RoleRecord[]>([]);
const page = ref(1);
const perPage = ref(25);
const lastPage = ref(1);
const total = ref(0);
const search = ref('');
const loading = ref(false);
const canManageTrash = ref(false);
const error = ref('');
const toast = ref('');
const selectedIds = ref<Array<string | number>>([]);
const columns = [
    { key: 'name', label: 'Role', sortable: true, required: true },
    { key: 'role_key', label: 'Key / Slug', required: true },
    { key: 'deleted_at', label: 'Moved to trash' },
];

async function load(): Promise<void> {
    loading.value = true;
    error.value = '';
    try {
        canManageTrash.value = (await getCurrentPermissions()).includes('delete-roles');
        if (!canManageTrash.value) {
            roles.value = [];
            total.value = 0;
            return;
        }
        const result = await listTrashedRoles({ search: search.value, page: page.value, per_page: perPage.value, sort_by: 'name', sort_direction: 'asc' });
        roles.value = result.roles;
        lastPage.value = result.meta.last_page;
        total.value = result.meta.total;
        selectedIds.value = [];
    } catch (exception) {
        error.value = rolesPermissionsErrorMessage(exception);
    } finally {
        loading.value = false;
    }
}

onMounted(() => { void load(); });

async function changePage(value: number): Promise<void> { page.value = value; await load(); }
async function changePerPage(value: number): Promise<void> { perPage.value = value; page.value = 1; await load(); }

function formatDate(value: string | null | undefined): string {
    if (!value) return 'Date unavailable';
    const date = new Date(value);
    return Number.isNaN(date.getTime()) ? 'Date unavailable' : new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' }).format(date);
}

async function restore(record: RoleRecord): Promise<void> {
    loading.value = true;
    error.value = '';
    toast.value = '';
    try {
        await restoreRole(record.id);
        toast.value = `${record.name} restored.`;
        if (roles.value.length === 1 && page.value > 1) page.value -= 1;
        await load();
    } catch (exception) {
        error.value = rolesPermissionsErrorMessage(exception);
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <section class="mc-role-trash">
        <nav class="mc-role-trash__breadcrumb" aria-label="Breadcrumb">
            <RouterLink to="/app"><RolesPermissionsIcon name="grid" />Workspace</RouterLink>
            <span aria-hidden="true">›</span>
            <span>User Management</span>
            <span aria-hidden="true">›</span>
            <RouterLink to="/app/roles">Roles &amp; Permissions</RouterLink>
            <span aria-hidden="true">›</span>
            <span aria-current="page">Trash</span>
        </nav>

        <header class="mc-role-trash__heading">
            <span class="mc-role-trash__heading-icon"><RolesPermissionsIcon name="trash" /></span>
            <div>
                <h1>Role Trash</h1>
                <p>Review deleted roles and restore them when needed.</p>
            </div>
            <RouterLink class="mc-role-trash__back" to="/app/roles"><RolesPermissionsIcon name="layers" />All roles</RouterLink>
        </header>

        <section class="mc-role-trash__panel" aria-labelledby="role-trash-title" :aria-busy="loading">
            <header class="mc-role-trash__panel-heading">
                <div>
                    <h2 id="role-trash-title">Trashed roles</h2>
                    <p>Restored roles return to the active roles list.</p>
                </div>
                <span class="mc-role-trash__count" aria-live="polite">{{ total }} {{ total === 1 ? 'role' : 'roles' }}</span>
            </header>

            <p v-if="!canManageTrash && !loading" class="mc-role-trash__error" role="alert">You do not have permission to manage role trash.</p>
            <p v-if="error" class="mc-role-trash__error" role="alert">{{ error }}</p>

            <form v-if="canManageTrash" class="mc-role-trash__filters" role="search" @submit.prevent="page = 1; load()">
                <CoreField id="role-trash-search" label="Search trashed roles">
                    <CoreTextInput id="role-trash-search" v-model="search" name="search" placeholder="Search roles by name…" autocomplete="off" />
                </CoreField>
                <CoreButton type="submit" variant="secondary" :loading="loading">Search</CoreButton>
                <CoreButton type="button" variant="secondary" aria-label="Refresh role trash" :loading="loading" @click="load"><RolesPermissionsIcon name="refresh" /><span>Refresh</span></CoreButton>
            </form>

            <CoreDataTable
                v-if="canManageTrash"
                class="mc-role-trash__table"
                :columns="columns"
                :rows="roles"
                :page="page"
                :last-page="lastPage"
                :total="total"
                :per-page="perPage"
                :selected-ids="selectedIds"
                :loading="loading"
                :sort-by="'name'"
                sort-direction="asc"
                preference-key="master-core.roles-trash"
                :active-filter-count="Number(Boolean(search.trim()))"
                empty-message="Trash is empty. Deleted roles will appear here when they are eligible for removal."
                @update:page="changePage"
                @update:per-page="changePerPage"
                @update:selected-ids="selectedIds = $event"
                @reset-filters="search = ''; page = 1; load()"
            >
                <template #cell-name="{ row }">
                    <div class="mc-role-trash__role-name"><strong>{{ row.name }}</strong><small>{{ row.is_system ? 'System role' : 'Custom role' }}</small></div>
                </template>
                <template #cell-role_key="{ row }"><span class="mc-role-trash__role-key" translate="no">{{ row.role_key }}</span></template>
                <template #cell-deleted_at="{ row }"><time :datetime="row.deleted_at ?? undefined">{{ formatDate(row.deleted_at) }}</time></template>
                <template #actions="{ row }">
                    <button class="mc-role-trash__restore" type="button" :disabled="loading" :aria-label="`Restore ${row.name}`" :title="`Restore ${row.name}`" @click="restore(row)">
                        <RolesPermissionsIcon name="restore" /><span>Restore</span>
                    </button>
                </template>
            </CoreDataTable>
        </section>

        <CoreToast v-if="toast" :message="toast" variant="success" @dismiss="toast = ''" />
    </section>
</template>

<style scoped>
.mc-role-trash { color: var(--mc-ink); display: grid; gap: 18px; min-width: 0; }
.mc-role-trash__breadcrumb { align-items: center; color: var(--mc-muted); display: flex; flex-wrap: wrap; font-size: var(--mc-type-caption); gap: 9px; }
.mc-role-trash__breadcrumb a { align-items: center; color: var(--mc-muted); display: inline-flex; gap: 7px; text-decoration: none; }
.mc-role-trash__breadcrumb a:hover { color: var(--mc-accent-dark); text-decoration: underline; text-underline-offset: 3px; }
.mc-role-trash__breadcrumb svg { height: 15px; width: 15px; }
.mc-role-trash__breadcrumb [aria-current="page"] { color: var(--mc-ink); font-weight: 650; }
.mc-role-trash__heading { align-items: center; display: flex; gap: 14px; min-width: 0; }
.mc-role-trash__heading-icon { align-items: center; background: #fff0ef; border-radius: 15px; color: var(--mc-bad); display: inline-flex; flex: 0 0 50px; height: 50px; justify-content: center; }
.mc-role-trash__heading-icon svg { height: 25px; width: 25px; }
.mc-role-trash__heading h1 { color: var(--mc-ink); font-size: 28px; letter-spacing: -.025em; line-height: 1.2; margin: 0; }
.mc-role-trash__heading p, .mc-role-trash__panel-heading p { color: var(--mc-muted); font-size: 14px; line-height: 1.5; margin: 5px 0 0; }
.mc-role-trash__back { align-items: center; border: 1px solid var(--mc-line); border-radius: 8px; color: var(--mc-ink); display: inline-flex; font-size: 13px; font-weight: 620; gap: 7px; margin-left: auto; min-height: 40px; padding: 0 12px; text-decoration: none; }
.mc-role-trash__back:hover { background: #f6f8fc; border-color: #bccce4; }
.mc-role-trash__back svg { height: 16px; width: 16px; }
.mc-role-trash__panel { background: #fff; border: 1px solid var(--mc-line); border-radius: 14px; box-shadow: 0 5px 16px rgb(20 42 75 / 6%); min-width: 0; padding: 20px; }
.mc-role-trash__panel-heading { align-items: center; display: flex; justify-content: space-between; margin-bottom: 17px; }
.mc-role-trash__panel-heading h2 { color: var(--mc-ink); font-size: 18px; letter-spacing: -.015em; line-height: 1.3; margin: 0; }
.mc-role-trash__count { background: #f1f4f9; border-radius: 999px; color: var(--mc-ink); font-size: 13px; font-variant-numeric: tabular-nums; font-weight: 620; padding: 6px 10px; }
.mc-role-trash__filters { align-items: end; display: grid; gap: 10px; grid-template-columns: minmax(0, 1fr) auto auto; margin-bottom: 16px; }
.mc-role-trash__filters > * { min-width: 0; }
.mc-role-trash__filters :deep(.mc-field__label) { clip: rect(0, 0, 0, 0); clip-path: inset(50%); height: 1px; overflow: hidden; position: absolute; white-space: nowrap; width: 1px; }
.mc-role-trash__filters :deep(.mc-button) { min-height: 42px; }
.mc-role-trash__filters :deep(.mc-button svg) { height: 16px; width: 16px; }
.mc-role-trash__table { min-width: 0; }
.mc-role-trash__role-name { display: grid; gap: 4px; min-width: 110px; }
.mc-role-trash__role-name strong { color: var(--mc-ink); font-size: 14px; font-weight: 670; }
.mc-role-trash__role-name small { color: var(--mc-muted); font-size: 12px; }
.mc-role-trash__role-key { background: #eff5ff; border: 1px solid #d2e1fb; border-radius: 999px; color: #194a9b; display: inline-block; font-size: 11px; font-weight: 650; max-width: 190px; overflow-wrap: anywhere; padding: 4px 8px; white-space: normal; }
.mc-role-trash__restore { align-items: center; background: #fff; border: 1px solid #b8dfcc; border-radius: 8px; color: #137743; cursor: pointer; display: inline-flex; font: inherit; font-size: 13px; font-weight: 620; gap: 7px; min-height: 38px; padding: 0 10px; }
.mc-role-trash__restore:hover:not(:disabled) { background: #137743; border-color: #137743; color: #fff; }
.mc-role-trash__restore:focus-visible, .mc-role-trash__back:focus-visible { outline: 3px solid rgb(37 99 235 / 40%); outline-offset: 2px; }
.mc-role-trash__restore:disabled { cursor: wait; opacity: .65; }
.mc-role-trash__restore svg { height: 16px; width: 16px; }
.mc-role-trash__error { background: #fff1f0; border: 1px solid #f2c8c4; border-radius: 9px; color: #a62920; margin: 0 0 14px; padding: 11px 13px; }
@media (max-width: 767px) {
    .mc-role-trash { gap: 15px; }
    .mc-role-trash__heading { align-items: flex-start; flex-wrap: wrap; }
    .mc-role-trash__heading h1 { font-size: 24px; }
    .mc-role-trash__back { margin-left: 0; }
    .mc-role-trash__panel { border-radius: 12px; padding: 14px; }
    .mc-role-trash__filters { grid-template-columns: minmax(0, 1fr) auto; }
    .mc-role-trash__filters :deep(.mc-field) { grid-column: 1 / -1; }
}
@media (prefers-reduced-motion: reduce) {
    .mc-role-trash *, .mc-role-trash *::before, .mc-role-trash *::after { scroll-behavior: auto !important; transition-duration: .01ms !important; }
}
</style>
