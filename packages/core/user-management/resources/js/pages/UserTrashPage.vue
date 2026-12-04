<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { RouterLink, useRouter } from 'vue-router';
import { CoreButton, CoreConfirmDialog, CoreDataTable, CoreField, CoreTextInput, CoreToast } from '@itassistance-bd/ui';
import type { CoreDataTableColumn } from '@itassistance-bd/ui';
import { bulkUsers, getCapabilities, listUsers, permanentlyDeleteUser, userApiErrorMessage } from '../api';
import type { ManagedUser, UserCapabilities, UserPageMeta } from '../types';

const columns: CoreDataTableColumn[] = [
    { key: 'name', label: 'Name', sortable: true, required: true },
    { key: 'email', label: 'Email', sortable: true },
    { key: 'created_at', label: 'Created', sortable: true },
    { key: 'deleted_at', label: 'Deleted', sortable: true },
];
const router = useRouter();
const users = ref<ManagedUser[]>([]);
const capabilities = ref<UserCapabilities | null>(null);
const selectedIds = ref<Array<string | number>>([]);
const visibleColumnKeys = ref(columns.map((column) => column.key));
const sort = reactive({ by: 'created_at', direction: 'desc' as 'asc' | 'desc' });
const meta = ref<UserPageMeta>({ current_page: 1, per_page: 25, total: 0, last_page: 1, from: null, to: null });
const loading = ref(false);
const error = ref('');
const toast = ref('');
const pendingRestore = ref<string | number | null>(null);
const permanentUser = ref<ManagedUser | null>(null);
const confirmation = ref('');
const permanentDeleteTrigger = ref<HTMLElement | null>(null);
let appShellInertBeforeDialog: boolean | null = null;
let activeController: AbortController | null = null;
let latestRequest = 0;
let lastRequestKey = '';

function requestKey(): string {
    return JSON.stringify({ sort_by: sort.by, sort_direction: sort.direction, page: meta.value.current_page, per_page: meta.value.per_page });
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
            sort_by: sort.by,
            sort_direction: sort.direction,
            page: meta.value.current_page,
            per_page: meta.value.per_page,
        }, true, controller.signal);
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

onBeforeUnmount(() => { latestRequest++; activeController?.abort(); });

watch(permanentUser, async (user, previousUser) => {
    if (user) {
        await nextTick();
        permanentDialog.value?.querySelector<HTMLElement>('input:not(:disabled)')?.focus();
        const appShell = document.querySelector<HTMLElement>('.mc-admin');
        if (appShell && appShellInertBeforeDialog === null) {
            appShellInertBeforeDialog = appShell.inert;
            appShell.inert = true;
        }
    } else if (previousUser) {
        restorePermanentDialogBackground();
        const trigger = permanentDeleteTrigger.value;
        permanentDeleteTrigger.value = null;
        await nextTick();
        if (trigger?.isConnected) trigger.focus();
    }
}, { flush: 'post' });

const permanentDialog = ref<HTMLElement | null>(null);

function restorePermanentDialogBackground(): void {
    const appShell = document.querySelector<HTMLElement>('.mc-admin');
    if (appShell && appShellInertBeforeDialog !== null) appShell.inert = appShellInertBeforeDialog;
    appShellInertBeforeDialog = null;
}

function handlePermanentDialogKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
        event.preventDefault();
        permanentUser.value = null;
        return;
    }
    if (event.key !== 'Tab') return;

    const dialog = permanentDialog.value;
    if (!dialog) return;
    const focusable = Array.from(dialog.querySelectorAll<HTMLElement>('a[href], button:not(:disabled), input:not(:disabled), [tabindex]:not([tabindex="-1"])'));
    const first = focusable[0];
    const last = focusable.at(-1);
    if (!first || !last) {
        event.preventDefault();
        dialog.focus();
    } else if (event.shiftKey && (document.activeElement === first || !dialog.contains(document.activeElement))) {
        event.preventDefault();
        last.focus();
    } else if (!event.shiftKey && (document.activeElement === last || !dialog.contains(document.activeElement))) {
        event.preventDefault();
        first.focus();
    }
}

function openPermanentDelete(user: ManagedUser, event: MouseEvent): void {
    permanentDeleteTrigger.value = event.currentTarget instanceof HTMLElement ? event.currentTarget : null;
    permanentUser.value = user;
    confirmation.value = '';
}

onBeforeUnmount(restorePermanentDialogBackground);

onMounted(async () => {
    try { capabilities.value = await getCapabilities(); } catch { capabilities.value = null; }
    await load();
});

function changePage(page: number): void { meta.value.current_page = page; selectedIds.value = []; void load(); }
function changeSize(size: number): void { if (size === meta.value.per_page) return; meta.value.per_page = size; meta.value.current_page = 1; void load(); }
function changeSort(key: string, direction: 'asc' | 'desc'): void { if (!columns.some((column) => column.key === key && column.sortable)) return; sort.by = key; sort.direction = direction; meta.value.current_page = 1; selectedIds.value = []; void load(); }
async function restoreSelected(ids: Array<string | number>): Promise<void> {
    loading.value = true;
    try {
        const count = await bulkUsers('restore', ids);
        toast.value = `${count} user${count === 1 ? '' : 's'} restored.`;
        selectedIds.value = [];
        await load(true);
    } catch (exception) {
        error.value = userApiErrorMessage(exception);
    } finally {
        loading.value = false;
    }
}

async function restoreOne(): Promise<void> {
    if (pendingRestore.value === null) return;
    await restoreSelected([pendingRestore.value]);
    pendingRestore.value = null;
}

async function forceDelete(): Promise<void> {
    if (!permanentUser.value) return;
    loading.value = true;
    error.value = '';
    try {
        await permanentlyDeleteUser(permanentUser.value.id, confirmation.value);
        toast.value = 'User permanently deleted.';
        permanentUser.value = null;
        confirmation.value = '';
        await load(true);
    } catch (exception) {
        if (typeof exception === 'object' && exception !== null && 'response' in exception && (exception as { response?: { status?: number } }).response?.status === 423) {
            await router.push({ path: '/user/confirm-password', query: { redirect: '/app/users/trash' } });
            return;
        }
        error.value = userApiErrorMessage(exception);
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <section class="mc-users-page mc-users-page--trash">
        <header class="mc-users-page__header">
            <div><h1 class="mc-users-page__heading">Trash</h1><p class="mc-users-page__description">Restore accounts or permanently remove one after confirmation.</p></div>
            <RouterLink class="mc-button mc-button--secondary inline-flex items-center gap-2" to="/app/users">
                <svg viewBox="0 0 24 24" aria-hidden="true" class="size-4 fill-none stroke-current" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5m7 7-7-7 7-7" /></svg>
                <span>Back to users</span>
            </RouterLink>
        </header>
        <div v-if="selectedIds.length && capabilities?.restore" class="mc-users-page__bulk-actions">
            <span class="text-sm text-blue-900">{{ selectedIds.length }} selected</span>
            <CoreButton variant="secondary" :loading="loading" @click="restoreSelected(selectedIds)">Restore selected</CoreButton>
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
            :error="error"
            :sort-by="sort.by"
            :sort-direction="sort.direction"
            preference-key="master-core.users-trash"
            empty-message="Trash is empty."
            @update:page="changePage"
            @update:per-page="changeSize"
            @update:sort="changeSort"
        >
            <template #error>
                <div class="mc-table__state mc-table__state--error" role="alert">
                    <p>{{ error }}</p>
                    <CoreButton variant="secondary" :loading="loading" @click="load(true)">Retry</CoreButton>
                </div>
            </template>
            <template #cell-created_at="{ row }">{{ row.created_at ? new Date(row.created_at).toLocaleDateString() : '—' }}</template>
            <template #cell-deleted_at="{ row }">{{ row.deleted_at ? new Date(row.deleted_at).toLocaleDateString() : '—' }}</template>
            <template #actions="{ row }">
                <div class="mc-user-actions">
                    <button v-if="capabilities?.restore" class="mc-icon-action" type="button" :aria-label="`Restore ${row.name}`" data-tooltip="Restore" title="Restore" @click="pendingRestore = row.id">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 11a9 9 0 1 1 2.6 6.4M3 4v7h7"/><path d="M12 7v5l3 2"/></svg>
                    </button>
                    <button v-if="capabilities?.force_delete" class="text-red-700 hover:underline" type="button" @click="openPermanentDelete(row, $event)">Delete permanently</button>
                </div>
            </template>
        </CoreDataTable>
        </div>
        <CoreToast v-if="toast" :message="toast" @dismiss="toast = ''" />
        <CoreConfirmDialog :open="pendingRestore !== null" title="Restore this user?" message="The account will return to the active user list with its previous active or inactive status." confirm-label="Restore" @cancel="pendingRestore = null" @confirm="restoreOne" />
        <Teleport to="body">
            <div v-if="permanentUser" class="fixed inset-0 z-50 grid place-items-center bg-slate-950/50 p-4" @click.self="permanentUser = null">
                <section ref="permanentDialog" class="mc-force-delete-dialog" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="force-delete-title" @keydown="handlePermanentDialogKeydown">
                    <h3 id="force-delete-title" class="text-lg font-semibold text-slate-900">Permanently delete this user?</h3>
                    <p class="mt-2 text-sm text-slate-600">This cannot be undone. Enter <strong>{{ permanentUser.email }}</strong> to confirm. Recent password confirmation is also required.</p>
                    <div class="mt-5"><CoreField v-slot="{ id }" label="Confirm email address" required><CoreTextInput :id="id" v-model="confirmation" autocomplete="off" /></CoreField></div>
                    <p v-if="error" class="mt-3 text-sm text-red-800" role="alert">{{ error }}</p>
                    <div class="mc-force-delete-dialog__actions"><CoreButton variant="secondary" @click="permanentUser = null">Cancel</CoreButton><CoreButton variant="danger" :loading="loading" :disabled="confirmation !== permanentUser.email" @click="forceDelete">Delete permanently</CoreButton></div>
                </section>
            </div>
        </Teleport>
    </section>
</template>

<style scoped>
/* The dialog is teleported to body, so its component owns the token styling directly. */
.mc-force-delete-dialog {
    background: var(--mc-surface);
    border: 1px solid var(--mc-line);
    border-radius: var(--mc-radius-card);
    box-shadow: var(--mc-shadow-float);
    max-height: min(90vh, 42rem);
    max-width: 32rem;
    overflow: auto;
    padding: clamp(20px, 4vw, 28px);
    width: 100%;
}

.mc-force-delete-dialog h3 {
    color: var(--mc-ink);
    font-size: var(--mc-type-card-title);
    line-height: 1.35;
    margin: 0;
}

.mc-force-delete-dialog > p {
    color: var(--mc-muted);
    font-size: var(--mc-type-body);
    margin: var(--mc-space-3) 0 0;
}

.mc-force-delete-dialog__actions {
    display: flex;
    flex-wrap: wrap;
    gap: var(--mc-space-2);
    justify-content: flex-end;
    margin-top: var(--mc-space-5);
}
</style>
