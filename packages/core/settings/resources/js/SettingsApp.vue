<script setup lang="ts">
import axios from 'axios';
import { computed, nextTick, onMounted, ref, toRaw, watch } from 'vue';
import {
    CoreButton,
    CoreCheckbox,
    CoreColorInput,
    CoreConfirmDialog,
    CoreField,
    CoreMultiSelect,
    CoreSearchSelect,
    CoreTextInput,
    CoreToast,
} from '@itassistance-bd/ui';
import type { ApiEnvelope, SettingField, SettingsGroup } from './types';

const props = withDefaults(defineProps<{ apiBase?: string }>(), {
    apiBase: '/api/v1/settings',
});

const groups = ref<Record<string, SettingsGroup>>({});
const activeGroupKey = ref('');
const draft = ref<Record<string, unknown>>({});
const errors = ref<Record<string, string>>({});
const loading = ref(true);
const saving = ref(false);
const resetting = ref(false);
const uploading = ref(false);
const loadError = ref('');
const toast = ref<{ message: string; variant: 'success' | 'error' | 'info' } | null>(null);
const resetDialogOpen = ref(false);

const activeGroup = computed(() => groups.value[activeGroupKey.value] ?? null);
const settingsMetrics = computed(() => {
    const allFields = Object.values(groups.value).flatMap((group) => Object.values(group.settings));
    const withDefaults = allFields.filter((field) => Object.prototype.hasOwnProperty.call(field, 'default'));
    const matchingDefaults = withDefaults.filter((field) => JSON.stringify(field.value) === JSON.stringify(field.default)).length;

    return [
        { label: 'Total settings', value: allFields.length, detail: 'Registered configuration fields' },
        { label: 'Settings groups', value: Object.keys(groups.value).length, detail: 'Available configuration sections' },
        { label: 'Matching defaults', value: matchingDefaults, detail: 'Current values equal registered defaults' },
        { label: 'Different from defaults', value: withDefaults.length - matchingDefaults, detail: 'Current values differ from registered defaults' },
    ];
});
const isDirty = computed(() => {
    if (!activeGroup.value) return false;

    return Object.entries(activeGroup.value.settings).some(([key, field]) => JSON.stringify(draft.value[key]) !== JSON.stringify(field.value));
});

// Each group gets a fresh draft so switching sections never submits stale fields from another group.
watch(activeGroup, (group) => {
    draft.value = group
        ? Object.fromEntries(Object.entries(group.settings).map(([key, field]) => [key, cloneValue(field.value)]))
        : {};
    errors.value = {};
}, { immediate: true });

onMounted(loadSettings);

function cloneValue(value: unknown): unknown {
    return value === undefined ? undefined : structuredClone(toRaw(value));
}

function showToast(message: string, variant: 'success' | 'error' | 'info' = 'success'): void {
    toast.value = { message, variant };
}

function errorFor(key: string): string {
    return errors.value[key] ?? '';
}

function valueAsText(key: string): string | number | null {
    const value = draft.value[key];
    return typeof value === 'string' || typeof value === 'number' ? value : null;
}

function valueAsArray(key: string): Array<string | number> {
    const value = draft.value[key];
    return Array.isArray(value) ? value.filter((item): item is string | number => typeof item === 'string' || typeof item === 'number') : [];
}

function setValue(key: string, value: unknown): void {
    draft.value[key] = value;
    delete errors.value[key];
}

async function loadSettings(): Promise<void> {
    loading.value = true;
    loadError.value = '';

    try {
        const response = await axios.get<ApiEnvelope<Record<string, SettingsGroup>>>(props.apiBase);
        groups.value = response.data.data;
        activeGroupKey.value = Object.keys(groups.value)[0] ?? '';
    } catch {
        loadError.value = 'Settings could not be loaded. Check your access and try again.';
    } finally {
        loading.value = false;
    }
}

function applyServerErrors(error: unknown): void {
    if (axios.isAxiosError(error)) {
        const apiErrors = error.response?.data?.errors as Record<string, string[]> | undefined;

        if (apiErrors) {
            errors.value = Object.fromEntries(Object.entries(apiErrors).map(([key, messages]) => [
                key.replace(/^settings\./, ''),
                messages[0] ?? 'This value is invalid.',
            ]));
            showToast('Review the highlighted fields.', 'error');
            return;
        }
    }

    showToast('The request could not be completed. Try again.', 'error');
}

async function saveGroup(): Promise<void> {
    if (!activeGroup.value || saving.value) return;

    saving.value = true;
    errors.value = {};

    try {
        const response = await axios.put<ApiEnvelope<SettingsGroup>>(
            `${props.apiBase}/${encodeURIComponent(activeGroup.value.key)}`,
            { settings: draft.value },
        );
        groups.value[activeGroup.value.key] = response.data.data;
        if (activeGroup.value.key === 'general') {
            const generalSettings = response.data.data.settings;
            const applicationName = generalSettings.application_name?.value;
            const applicationDescription = generalSettings.description?.value;
            if (typeof applicationName === 'string') {
                window.dispatchEvent(new CustomEvent('master-core:application-name-updated', { detail: applicationName }));
            }
            if (typeof applicationDescription === 'string') {
                window.dispatchEvent(new CustomEvent('master-core:application-description-updated', { detail: applicationDescription }));
            }
        }
        showToast(`${activeGroup.value.label} settings saved.`);
    } catch (error) {
        applyServerErrors(error);
    } finally {
        saving.value = false;
    }
}

async function resetGroup(): Promise<void> {
    if (!activeGroup.value || resetting.value) return;

    resetting.value = true;

    try {
        const response = await axios.post<ApiEnvelope<SettingsGroup>>(
            `${props.apiBase}/${encodeURIComponent(activeGroup.value.key)}/reset`,
        );
        groups.value[activeGroup.value.key] = response.data.data;
        if (activeGroup.value.key === 'general') {
            const generalSettings = response.data.data.settings;
            const applicationName = generalSettings.application_name?.value;
            const applicationDescription = generalSettings.description?.value;
            if (typeof applicationName === 'string') {
                window.dispatchEvent(new CustomEvent('master-core:application-name-updated', { detail: applicationName }));
            }
            if (typeof applicationDescription === 'string') {
                window.dispatchEvent(new CustomEvent('master-core:application-description-updated', { detail: applicationDescription }));
            }
        }
        showToast(`${activeGroup.value.label} settings reset to their defaults.`);
    } catch (error) {
        applyServerErrors(error);
    } finally {
        resetting.value = false;
        resetDialogOpen.value = false;
    }
}

async function uploadBrandAsset(field: SettingField, event: Event): Promise<void> {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    if (!file || uploading.value) return;

    uploading.value = true;
    const form = new FormData();
    form.append('asset_type', field.key === 'logo_path' ? 'logo' : 'favicon');
    form.append('file', file);

    try {
        const response = await axios.post<ApiEnvelope<SettingsGroup>>(`${props.apiBase}/branding/assets`, form);
        groups.value.branding = response.data.data;
        window.dispatchEvent(new CustomEvent('master-core:branding-updated'));
        showToast(`${field.label} uploaded.`);
    } catch (error) {
        applyServerErrors(error);
    } finally {
        uploading.value = false;
        input.value = '';
    }
}

function isChecked(key: string): boolean {
    return draft.value[key] === true;
}

async function moveGroupTab(event: KeyboardEvent, currentIndex: number): Promise<void> {
    const tabCount = Object.keys(groups.value).length;
    if (tabCount === 0) return;

    let nextIndex = currentIndex;
    if (event.key === 'ArrowRight') nextIndex = (currentIndex + 1) % tabCount;
    else if (event.key === 'ArrowLeft') nextIndex = (currentIndex - 1 + tabCount) % tabCount;
    else if (event.key === 'Home') nextIndex = 0;
    else if (event.key === 'End') nextIndex = tabCount - 1;
    else return;

    event.preventDefault();
    const nextGroup = Object.values(groups.value)[nextIndex];
    activeGroupKey.value = nextGroup.key;
    await nextTick();
    document.getElementById(`settings-tab-${nextGroup.key}`)?.focus();
}
</script>

<template>
    <div class="mc-settings-page">
        <nav class="mc-settings-page__breadcrumb" aria-label="Breadcrumb">
            <span>Workspace</span><span aria-hidden="true">/</span><strong>Application Settings</strong>
        </nav>

        <header class="mc-settings-page__header">
            <div class="mc-settings-page__title-wrap">
                <span class="mc-settings-page__title-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="12" r="3" /><path d="M19.4 15a1.7 1.7 0 0 0 .34 1.88l.06.06-1.7 2.94-.08-.02a1.7 1.7 0 0 0-1.78.42l-.06.06h-3.4l-.04-.08a1.7 1.7 0 0 0-1.45-1.02 1.7 1.7 0 0 0-1.47.75l-.05.07-3.28-.85-.01-.08a1.7 1.7 0 0 0-.91-1.53l-.08-.04v-3.4l.08-.04a1.7 1.7 0 0 0 1.02-1.45 1.7 1.7 0 0 0-.75-1.47l-.07-.05.85-3.28.08-.01a1.7 1.7 0 0 0 1.53-.91l.04-.08h3.4l.04.08a1.7 1.7 0 0 0 1.45 1.02 1.7 1.7 0 0 0 1.47-.75l.05-.07 3.28.85.01.08a1.7 1.7 0 0 0 .91 1.53l.08.04v3.4z" /></svg>
                </span>
                <div>
                    <h1>Application Settings</h1>
                    <p>Manage application-wide preferences, branding, and display formats.</p>
                </div>
            </div>
        </header>

        <section class="mc-settings-page__metrics" aria-label="Settings summary">
            <article v-for="metric in settingsMetrics" :key="metric.label" class="mc-settings-page__metric">
                <span class="mc-settings-page__metric-label">{{ metric.label }}</span>
                <strong>{{ loading || loadError ? '—' : metric.value }}</strong>
                <span class="mc-settings-page__metric-detail">{{ metric.detail }}</span>
            </article>
        </section>

        <section class="mc-settings-page__panel" aria-labelledby="settings-panel-heading">
            <header class="mc-settings-page__panel-heading">
                <div>
                    <h2 id="settings-panel-heading">Configuration</h2>
                    <p>Choose a settings group to review and update its registered options.</p>
                </div>
            </header>

            <div v-if="loading" class="mc-settings-page__state" role="status" aria-live="polite">Loading settings…</div>

            <div v-else-if="loadError" class="mc-settings-page__state mc-settings-page__state--error" role="alert">
                <p>{{ loadError }}</p>
                <CoreButton variant="secondary" @click="loadSettings">Try again</CoreButton>
            </div>

            <div v-else-if="Object.keys(groups).length === 0" class="mc-settings-page__state" role="status">
                <h3>No settings are available</h3>
                <p>The Settings package has no registered setting groups.</p>
            </div>

            <template v-else>
                <!-- Keep category navigation and its active form in one shared settings surface. -->
                <nav class="mc-settings-page__tabs" role="tablist" aria-label="Settings sections" aria-orientation="horizontal">
                    <button
                        v-for="(group, index) in Object.values(groups)"
                        :id="`settings-tab-${group.key}`"
                        :key="group.key"
                        type="button"
                        role="tab"
                        class="mc-settings-page__tab"
                        :class="{ 'is-active': activeGroupKey === group.key }"
                        :aria-selected="activeGroupKey === group.key"
                        :aria-controls="`settings-panel-${group.key}`"
                        :tabindex="activeGroupKey === group.key ? 0 : -1"
                        @click="activeGroupKey = group.key"
                        @keydown="moveGroupTab($event, index)"
                    >
                        {{ group.label }}
                    </button>
                </nav>

                <div v-if="activeGroup" class="mc-settings-page__content">
                    <div class="mc-settings-page__group-heading">
                        <div>
                            <h3>{{ activeGroup.label }}</h3>
                            <p>Changes apply to this application.</p>
                        </div>
                        <div class="mc-settings-page__actions">
                            <CoreButton variant="secondary" :disabled="saving || resetting || uploading" @click="resetDialogOpen = true">
                                Reset to defaults
                            </CoreButton>
                            <CoreButton type="button" variant="primary" :loading="saving" :disabled="!isDirty || uploading" @click="saveGroup">
                                Save changes
                            </CoreButton>
                        </div>
                    </div>

                    <section :id="`settings-panel-${activeGroup.key}`" class="mc-settings-page__form-region" role="tabpanel" :aria-labelledby="`settings-tab-${activeGroup.key}`" tabindex="0">
                        <form id="settings-form" class="mc-settings-page__fields" @submit.prevent="saveGroup">
                            <CoreField
                                v-for="field in Object.values(activeGroup.settings)"
                                :key="field.key"
                                :label="field.label"
                                :help="field.description ?? ''"
                                :error="errorFor(field.key)"
                                :required="field.required"
                            >
                                <template #default="{ id, describedBy }">
                                    <CoreTextInput
                                        v-if="['text', 'email', 'number'].includes(field.type)"
                                        :id="id"
                                        :type="field.type as 'text' | 'email' | 'number'"
                                        :model-value="valueAsText(field.key)"
                                        :aria-describedby="describedBy"
                                        :invalid="Boolean(errorFor(field.key))"
                                        @update:model-value="setValue(field.key, field.type === 'number' ? Number($event) : $event)"
                                    />
                                    <textarea
                                        v-else-if="field.type === 'textarea'"
                                        :id="id"
                                        :value="valueAsText(field.key) ?? ''"
                                        class="mc-control mc-settings-page__textarea"
                                        :class="{ 'mc-control--invalid': Boolean(errorFor(field.key)) }"
                                        :aria-describedby="describedBy"
                                        :aria-invalid="Boolean(errorFor(field.key)) || undefined"
                                        @input="setValue(field.key, ($event.target as HTMLTextAreaElement).value)"
                                    />
                                    <CoreSearchSelect
                                        v-else-if="field.type === 'searchable_select'"
                                        :id="id"
                                        :model-value="valueAsText(field.key)"
                                        :options="field.options ?? []"
                                        :described-by="describedBy"
                                        :invalid="Boolean(errorFor(field.key))"
                                        @update:model-value="setValue(field.key, $event)"
                                    />
                                    <CoreMultiSelect
                                        v-else-if="field.type === 'searchable_multiselect'"
                                        :id="id"
                                        :model-value="valueAsArray(field.key)"
                                        :options="field.options ?? []"
                                        :described-by="describedBy"
                                        :invalid="Boolean(errorFor(field.key))"
                                        @update:model-value="setValue(field.key, $event)"
                                    />
                                    <CoreColorInput
                                        v-else-if="field.type === 'color'"
                                        :id="id"
                                        :model-value="String(draft[field.key] ?? '#000000')"
                                        :aria-describedby="describedBy"
                                        @update:model-value="setValue(field.key, $event)"
                                    />
                                    <CoreCheckbox
                                        v-else-if="field.type === 'boolean'"
                                        :id="id"
                                        :model-value="isChecked(field.key)"
                                        :aria-describedby="describedBy"
                                        @update:model-value="setValue(field.key, $event)"
                                    />
                                    <template v-else-if="field.type === 'image_path'">
                                        <img v-if="field.url" class="mc-settings-page__asset-preview" :class="{ 'mc-settings-page__asset-preview--favicon': field.key === 'favicon_path' }" :src="field.url" :alt="`${field.label} preview`">
                                        <p v-if="draft[field.key]" class="mc-settings-page__file-value">Current file: {{ draft[field.key] }}</p>
                                        <input
                                            :id="id"
                                            type="file"
                                            accept="image/png,image/jpeg,image/webp"
                                            class="mc-control mc-settings-page__file-input"
                                            :aria-describedby="describedBy"
                                            :disabled="uploading"
                                            @change="uploadBrandAsset(field, $event)"
                                        >
                                    </template>
                                    <p v-else class="mc-settings-page__unsupported">Unsupported setting control: {{ field.type }}</p>
                                </template>
                            </CoreField>
                        </form>
                    </section>
                </div>
            </template>
        </section>

        <CoreToast
            v-if="toast"
            class="mc-settings-page__toast"
            :message="toast.message"
            :variant="toast.variant"
            @dismiss="toast = null"
        />

        <CoreConfirmDialog
            :open="resetDialogOpen"
            title="Reset this settings group?"
            :message="`Saved overrides for ${activeGroup?.label ?? 'this group'} will be removed. Values will return to their defaults.`"
            confirm-label="Reset settings"
            :destructive="true"
            @cancel="resetDialogOpen = false"
            @confirm="resetGroup"
        />
    </div>
</template>

<style scoped>
.mc-settings-page {
    color: var(--mc-ink, #17233b);
    display: grid;
    gap: var(--mc-space-6, 24px);
    min-width: 0;
}

.mc-settings-page__breadcrumb {
    align-items: center;
    color: var(--mc-muted, #526175);
    display: flex;
    flex-wrap: wrap;
    font-size: var(--mc-type-caption, 13px);
    gap: var(--mc-space-2, 8px);
}

.mc-settings-page__breadcrumb strong { color: var(--mc-ink, #17233b); font-weight: 650; }
.mc-settings-page__header, .mc-settings-page__title-wrap { align-items: center; display: flex; gap: var(--mc-space-4, 16px); }
.mc-settings-page__header { justify-content: space-between; }
.mc-settings-page__title-icon { align-items: center; background: var(--mc-accent-soft, #eaf1ff); border-radius: 14px; color: var(--mc-accent, #2563eb); display: inline-flex; flex: 0 0 52px; height: 52px; justify-content: center; }
.mc-settings-page__title-icon svg { height: 25px; width: 25px; }
.mc-settings-page h1 { color: var(--mc-ink, #17233b); font-size: clamp(1.55rem, 2.4vw, 2rem); font-weight: 720; letter-spacing: -.025em; line-height: 1.2; margin: 0; }
.mc-settings-page__header p, .mc-settings-page__panel-heading p, .mc-settings-page__group-heading p { color: var(--mc-muted, #526175); font-size: var(--mc-type-body, 14px); line-height: 1.5; margin: 5px 0 0; }

.mc-settings-page__metrics { display: grid; gap: var(--mc-space-4, 16px); grid-template-columns: repeat(4, minmax(0, 1fr)); }
.mc-settings-page__metric { background: var(--mc-surface, #fff); border: 1px solid var(--mc-line, #dce3ec); border-radius: var(--mc-radius-card, 12px); box-shadow: var(--mc-shadow-card, 0 1px 3px rgb(15 23 42 / 5%), 0 6px 18px rgb(15 23 42 / 4%)); display: grid; gap: 5px; min-width: 0; padding: 16px 18px; }
.mc-settings-page__metric-label { color: var(--mc-muted, #526175); font-size: var(--mc-type-ui, 14px); font-weight: 600; }
.mc-settings-page__metric strong { color: var(--mc-ink, #17233b); font-size: 1.75rem; font-variant-numeric: tabular-nums; line-height: 1.1; }
.mc-settings-page__metric-detail { color: var(--mc-muted, #526175); font-size: var(--mc-type-caption, 13px); line-height: 1.4; }

.mc-settings-page__panel { background: var(--mc-surface, #fff); border: 1px solid var(--mc-line, #dce3ec); border-radius: var(--mc-radius-card, 12px); box-shadow: var(--mc-shadow-card, 0 1px 3px rgb(15 23 42 / 5%), 0 6px 18px rgb(15 23 42 / 4%)); min-width: 0; overflow: visible; }
.mc-settings-page__panel-heading { padding: 21px 22px 17px; }
.mc-settings-page__panel-heading h2, .mc-settings-page__group-heading h3, .mc-settings-page__state h3 { color: var(--mc-ink, #17233b); font-size: 1.15rem; font-weight: 680; line-height: 1.3; margin: 0; }
.mc-settings-page__tabs { border-bottom: 1px solid var(--mc-line, #dce3ec); display: flex; gap: 5px; overflow-x: auto; overscroll-behavior-x: contain; padding: 0 18px; scrollbar-color: var(--mc-muted, #526175) var(--mc-canvas, #f4f6fa); scrollbar-width: thin; }
.mc-settings-page__tab { background: transparent; border: 0; border-bottom: 2px solid transparent; color: var(--mc-muted, #526175); cursor: pointer; flex: 0 0 auto; font: inherit; font-size: var(--mc-type-ui, 14px); font-weight: 600; min-height: 46px; padding: 0 12px; white-space: nowrap; }
.mc-settings-page__tab:hover { background: var(--mc-canvas, #f4f6fa); color: var(--mc-ink, #17233b); }
.mc-settings-page__tab.is-active { border-bottom-color: var(--mc-accent, #2563eb); color: var(--mc-accent-dark, #1d4ed8); }
.mc-settings-page__tab:focus-visible { border-radius: 5px 5px 0 0; outline: 3px solid var(--mc-focus, #2563eb); outline-offset: -3px; }

.mc-settings-page__content { padding: 22px; }
.mc-settings-page__group-heading { align-items: flex-start; border-bottom: 1px solid var(--mc-line, #dce3ec); display: flex; flex-wrap: wrap; gap: 14px; justify-content: space-between; padding-bottom: 18px; }
.mc-settings-page__actions { display: flex; flex-wrap: wrap; gap: var(--mc-space-2, 8px); }
.mc-settings-page__form-region { background: transparent; border: 0; border-radius: 0; box-shadow: none; padding-top: 20px; }
.mc-settings-page .mc-settings-page__form-region[role="tabpanel"] { border: 0; border-radius: 0; box-shadow: none; }
.mc-settings-page__fields { display: grid; gap: 18px 20px; grid-template-columns: repeat(3, minmax(0, 1fr)); }
.mc-settings-page__fields input.mc-control, .mc-settings-page__textarea { box-sizing: border-box; height: var(--mc-control-height, 44px); min-height: var(--mc-control-height, 44px); }
.mc-settings-page__textarea { resize: none; }
.mc-settings-page__file-input { padding: 7px; }
.mc-settings-page__asset-preview { background: var(--mc-canvas, #f4f6fa); border: 1px solid var(--mc-line, #dce3ec); border-radius: var(--mc-radius-control, 9px); display: block; height: 56px; margin: 0 0 8px; object-fit: contain; padding: 6px; width: min(100%, 220px); }
.mc-settings-page__asset-preview--favicon { height: 48px; width: 48px; }
.mc-settings-page__file-value { color: var(--mc-muted, #526175); font-size: var(--mc-type-ui, 14px); margin: 0 0 8px; overflow-wrap: anywhere; }
.mc-settings-page__unsupported { color: #b42318; font-size: var(--mc-type-ui, 14px); }
.mc-settings-page__state { align-items: flex-start; color: var(--mc-muted, #526175); display: flex; flex-wrap: wrap; gap: 14px; justify-content: space-between; padding: 24px 22px; }
.mc-settings-page__state--error { align-items: center; background: var(--mc-danger-soft, #fff1f0); color: var(--mc-danger-dark, #912018); }
.mc-settings-page__state p { margin: 0; }
.mc-settings-page__state h3 { width: 100%; }
.mc-settings-page__toast { position: fixed; right: 24px; top: 24px; z-index: 50; }

@media (max-width: 1200px) {
    .mc-settings-page__metrics { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .mc-settings-page__tabs { flex-wrap: wrap; overflow: visible; }
    .mc-settings-page__fields { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}

@media (max-width: 600px) {
    .mc-settings-page { gap: var(--mc-space-4, 16px); }
    .mc-settings-page__header, .mc-settings-page__title-wrap { align-items: flex-start; }
    .mc-settings-page__title-icon { flex-basis: 44px; height: 44px; }
    .mc-settings-page__title-icon svg { height: 22px; width: 22px; }
    .mc-settings-page__metrics { gap: 10px; }
    .mc-settings-page__metric { padding: 13px; }
    .mc-settings-page__metric strong { font-size: 1.5rem; }
    .mc-settings-page__metric-detail { font-size: var(--mc-type-caption, 13px); }
    .mc-settings-page__panel-heading { padding: 18px 16px 14px; }
    .mc-settings-page__tabs { flex-wrap: nowrap; overflow-x: auto; padding: 0 10px; }
    .mc-settings-page__content { padding: 17px 16px; }
    .mc-settings-page__actions { width: 100%; }
    .mc-settings-page__actions :deep(.mc-button) { flex: 1 1 auto; }
    .mc-settings-page__fields { grid-template-columns: minmax(0, 1fr); }
    .mc-settings-page__toast { left: 12px; right: 12px; top: 12px; }
}
</style>
