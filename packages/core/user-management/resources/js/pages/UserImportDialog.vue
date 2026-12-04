<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { CoreButton, serializeCsv } from '@itassistance-bd/ui';
import { downloadUserImportTemplate, importUsers, previewUserImport, userApiErrorMessage } from '../api';
import type { UserImportPreview, UserImportResult } from '../types';

const props = defineProps<{ open: boolean }>();
const emit = defineEmits<{ close: []; complete: [result: UserImportResult] }>();
const file = ref<File | null>(null);
const preview = ref<UserImportPreview | null>(null);
const result = ref<UserImportResult | null>(null);
const busy = ref(false);
const error = ref('');
const templateError = ref('');
const dialogElement = ref<HTMLElement | null>(null);
const dialogBackdrop = ref<HTMLElement | null>(null);
const canConfirm = computed(() => Boolean(preview.value && file.value && preview.value.summary.valid > 0 && !busy.value));
const backgroundInertState = new Map<HTMLElement, boolean>();
let dialogOpener: HTMLElement | null = null;
let previousBodyOverflow = '';
let modalGeneration = 0;
let modalActive = false;

const focusableSelector = [
    'a[href]',
    'area[href]',
    'button:not(:disabled)',
    'input:not(:disabled):not([type="hidden"])',
    'select:not(:disabled)',
    'textarea:not(:disabled)',
    '[contenteditable="true"]',
    '[tabindex]:not([tabindex="-1"])',
].join(',');

watch(() => props.open, (open) => {
    if (open) activateModal();
    else {
        reset();
        deactivateModal(true);
    }
}, { flush: 'post' });

onMounted(() => {
    if (props.open) activateModal();
});

function getDialogFocusableElements(): HTMLElement[] {
    return Array.from(dialogElement.value?.querySelectorAll<HTMLElement>(focusableSelector) ?? [])
        .filter((element) => !element.hidden && !element.closest('[inert], [hidden], [aria-hidden="true"]'))
        .filter((element) => {
            const style = window.getComputedStyle(element);
            return style.display !== 'none' && style.visibility !== 'hidden';
        });
}

function handleModalKeydown(event: KeyboardEvent): void {
    if (!props.open) return;

    if (event.key === 'Escape') {
        event.preventDefault();
        event.stopPropagation();
        close();
        return;
    }
    if (event.key !== 'Tab') return;

    const dialog = dialogElement.value;
    if (!dialog) return;
    const focusable = getDialogFocusableElements();
    const first = focusable[0];
    const last = focusable.at(-1);
    const active = document.activeElement;

    if (!first || !last) {
        event.preventDefault();
        dialog.focus();
    } else if (active === dialog || !dialog.contains(active)) {
        event.preventDefault();
        (event.shiftKey ? last : first).focus();
    } else if (event.shiftKey && active === first) {
        event.preventDefault();
        last.focus();
    } else if (!event.shiftKey && active === last) {
        event.preventDefault();
        first.focus();
    }
}

function handleModalFocusIn(event: FocusEvent): void {
    const dialog = dialogElement.value;
    if (props.open && dialog && event.target instanceof Node && !dialog.contains(event.target)) {
        dialog.focus();
    }
}

function activateModal(): void {
    const backdrop = dialogBackdrop.value;
    if (!backdrop || !dialogElement.value) return;

    modalGeneration += 1;
    modalActive = true;
    dialogOpener = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    backgroundInertState.clear();
    for (const child of Array.from(document.body.children)) {
        if (!(child instanceof HTMLElement) || child === backdrop) continue;
        // Preserve each existing inert value so closing the modal restores the page exactly.
        backgroundInertState.set(child, Boolean(child.inert));
        child.inert = true;
    }

    previousBodyOverflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
    document.addEventListener('keydown', handleModalKeydown, true);
    document.addEventListener('focusin', handleModalFocusIn, true);
    void nextTick(() => dialogElement.value?.focus());
}

function deactivateModal(restoreFocus: boolean): void {
    if (!modalActive) return;

    const generation = ++modalGeneration;
    modalActive = false;
    document.removeEventListener('keydown', handleModalKeydown, true);
    document.removeEventListener('focusin', handleModalFocusIn, true);
    for (const [element, wasInert] of backgroundInertState) element.inert = wasInert;
    backgroundInertState.clear();
    document.body.style.overflow = previousBodyOverflow;
    previousBodyOverflow = '';

    const opener = dialogOpener;
    dialogOpener = null;
    if (restoreFocus && opener?.isConnected) {
        void nextTick(() => {
            if (generation === modalGeneration && !props.open && opener.isConnected) opener.focus();
        });
    }
}

onBeforeUnmount(() => deactivateModal(true));

function reset(): void {
    file.value = null;
    preview.value = null;
    result.value = null;
    busy.value = false;
    error.value = '';
    templateError.value = '';
}

function close(): void { emit('close'); }

async function downloadTemplate(): Promise<void> {
    templateError.value = '';
    try {
        const blob = await downloadUserImportTemplate();
        downloadBlob(blob, 'users-import-template.csv');
    } catch (exception) {
        templateError.value = userApiErrorMessage(exception);
    }
}

async function runPreview(): Promise<void> {
    if (!file.value) return;
    busy.value = true;
    error.value = '';
    result.value = null;
    try {
        preview.value = await previewUserImport(file.value);
    } catch (exception) {
        preview.value = null;
        error.value = userApiErrorMessage(exception);
    } finally {
        busy.value = false;
    }
}

async function confirmImport(): Promise<void> {
    if (!canConfirm.value || !file.value || !preview.value) return;
    busy.value = true;
    error.value = '';
    try {
        result.value = await importUsers(file.value, preview.value.preview_token);
        emit('complete', result.value);
    } catch (exception) {
        error.value = userApiErrorMessage(exception);
    } finally {
        busy.value = false;
    }
}

function downloadErrorReport(): void {
    const rows = result.value?.rows.filter((row) => row.errors.length > 0) ?? [];
    if (rows.length === 0) return;
    const csv = serializeCsv(
        [{ key: 'row', label: 'CSV row' }, { key: 'email', label: 'Email' }, { key: 'status', label: 'Status' }, { key: 'errors', label: 'Errors' }],
        rows.map((row) => ({ row: row.row, email: row.email, status: row.status, errors: row.errors.join('; ') })),
    );
    downloadBlob(new Blob([csv], { type: 'text/csv;charset=utf-8' }), 'users-import-errors.csv');
}

function downloadBlob(blob: Blob, filename: string): void {
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    link.click();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}
</script>

<template>
    <Teleport to="body">
        <div v-if="open" ref="dialogBackdrop" class="mc-dialog-backdrop" @click.self="close">
            <section ref="dialogElement" class="mc-dialog mc-user-import" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="mc-user-import-title" aria-describedby="mc-user-import-description">
                <header class="mc-user-import__header">
                    <div>
                        <h2 id="mc-user-import-title" class="mc-dialog__title">Import users</h2>
                        <p id="mc-user-import-description" class="mc-dialog__message">Upload a UTF-8 CSV with the columns name and email. Accounts will be inactive; no setup emails or roles are assigned.</p>
                    </div>
                    <button type="button" class="mc-icon-action mc-user-import__close" aria-label="Close import dialog" title="Close" @click="close">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18" /></svg>
                    </button>
                </header>

                <div class="mc-user-import__actions">
                    <CoreButton variant="secondary" :loading="busy" @click="downloadTemplate">Download CSV template</CoreButton>
                    <label class="mc-user-import__file">
                        <span>CSV file</span>
                        <input type="file" accept=".csv,text/csv" :disabled="busy || Boolean(result)" @change="file = ($event.target as HTMLInputElement).files?.[0] ?? null; preview = null; error = ''">
                    </label>
                    <CoreButton variant="primary" :disabled="!file || busy || Boolean(result)" :loading="busy" @click="runPreview">Preview and validate</CoreButton>
                </div>
                <p v-if="file" class="mc-user-import__filename" role="status">Selected: {{ file.name }}</p>
                <p v-if="templateError" class="mc-user-import__error" role="alert">{{ templateError }}</p>
                <p v-if="error" class="mc-user-import__error" role="alert">{{ error }}</p>

                <section v-if="preview" class="mc-user-import__result" aria-live="polite">
                    <h3>Validation preview</h3>
                    <p>{{ preview.summary.total_rows }} rows · {{ preview.summary.valid }} valid · {{ preview.summary.skipped }} skipped · {{ preview.summary.failed }} failed</p>
                    <p class="mc-user-import__note">Preview expires {{ new Date(preview.expires_at).toLocaleTimeString() }}. Confirming uploads the same file again for server-side revalidation.</p>
                    <!-- Keep the full preview table available without widening the dialog on phones. -->
                    <p class="mc-user-import__scroll-hint">Scroll horizontally to view all columns.</p>
                    <div class="mc-user-import__rows" tabindex="0" role="region" aria-label="Import preview rows; scroll horizontally to view all columns">
                        <table>
                            <thead><tr><th scope="col">Row</th><th scope="col">Name</th><th scope="col">Email</th><th scope="col">Status / errors</th></tr></thead>
                            <tbody>
                                <tr v-for="row in preview.rows" :key="row.row">
                                    <td>{{ row.row }}</td><td>{{ row.name }}</td><td>{{ row.email }}</td>
                                    <td><strong>{{ row.status }}</strong><span v-if="row.errors.length"> — {{ row.errors.join('; ') }}</span></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="mc-user-import__footer">
                        <CoreButton variant="secondary" :disabled="busy || preview.summary.valid === 0" :loading="busy" @click="confirmImport">Confirm import of {{ preview.summary.valid }} valid user{{ preview.summary.valid === 1 ? '' : 's' }}</CoreButton>
                    </div>
                </section>

                <section v-if="result" class="mc-user-import__result" role="status" aria-live="polite">
                    <h3>Import results</h3>
                    <p>{{ result.imported }} imported · {{ result.skipped }} skipped · {{ result.failed }} failed</p>
                    <!-- The error report uses the same bounded, keyboard-scrollable table region. -->
                    <p v-if="result.rows.some((row) => row.errors.length)" class="mc-user-import__scroll-hint">Scroll horizontally to view all columns.</p>
                    <div v-if="result.rows.some((row) => row.errors.length)" class="mc-user-import__rows" tabindex="0" role="region" aria-label="Import error rows; scroll horizontally to view all columns">
                        <table>
                            <thead><tr><th scope="col">Row</th><th scope="col">Email</th><th scope="col">Status</th><th scope="col">Errors</th></tr></thead>
                            <tbody><tr v-for="row in result.rows.filter((item) => item.errors.length)" :key="row.row"><td>{{ row.row }}</td><td>{{ row.email }}</td><td>{{ row.status }}</td><td>{{ row.errors.join('; ') }}</td></tr></tbody>
                        </table>
                    </div>
                    <div class="mc-user-import__footer">
                        <CoreButton v-if="result.rows.some((row) => row.errors.length)" variant="secondary" @click="downloadErrorReport">Download error CSV</CoreButton>
                        <CoreButton variant="primary" @click="close">Done</CoreButton>
                    </div>
                </section>

                <footer v-if="!result" class="mc-user-import__footer"><CoreButton variant="secondary" @click="close">Close</CoreButton></footer>
            </section>
        </div>
    </Teleport>
</template>

<style scoped>
.mc-user-import { max-height: min(90dvh, 56rem); overflow: auto; width: min(100%, 68rem); }
.mc-user-import__header, .mc-user-import__actions, .mc-user-import__footer { display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap; }
.mc-user-import__header { margin-bottom: 1.25rem; position: relative; }
.mc-user-import__header > div { min-width: 0; padding-right: 3rem; }
.mc-user-import__close { position: absolute; right: 0; top: 0; }
.mc-user-import__actions { justify-content: flex-start; }
.mc-user-import__file { color: var(--mc-ink); display: grid; font-size: var(--mc-type-label); font-weight: 600; gap: .35rem; min-width: min(100%, 18rem); }
.mc-user-import__file input { max-width: 100%; }
.mc-user-import__filename, .mc-user-import__note { color: var(--mc-muted); font-size: var(--mc-type-ui); margin-top: .75rem; }
.mc-user-import__error { color: var(--mc-bad); margin-top: .75rem; }
.mc-user-import__result { margin-top: 1.25rem; }
.mc-user-import__result h3 { color: var(--mc-ink); font-size: var(--mc-type-card-title); font-weight: 700; }
.mc-user-import__scroll-hint { display: none; }
/* A bounded region with an explicit table width keeps narrow dialogs from growing sideways. */
.mc-user-import__rows { border: 1px solid var(--mc-line); border-radius: var(--mc-radius-compact); margin-top: .75rem; max-height: 22rem; overflow: auto; overscroll-behavior: contain; }
.mc-user-import__rows:focus-visible { outline: 3px solid var(--mc-control-focus); outline-offset: 2px; }
.mc-user-import__rows table { border-collapse: collapse; font-size: var(--mc-type-table); min-width: 40rem; text-align: left; width: 100%; }
.mc-user-import__rows th, .mc-user-import__rows td { border-bottom: 1px solid var(--mc-line); color: var(--mc-ink); padding: .625rem .75rem; vertical-align: top; }
.mc-user-import__rows th { background: var(--mc-canvas); position: sticky; top: 0; }
.mc-user-import__footer { justify-content: flex-end; margin-top: 1.25rem; }
@media (max-width: 640px) {
    .mc-user-import__scroll-hint { color: var(--mc-muted); display: block; font-size: var(--mc-type-caption); margin: .5rem 0 0; }
    .mc-user-import__rows { max-width: 100%; }
    .mc-user-import__footer button { max-width: 100%; white-space: normal; }
}
</style>
