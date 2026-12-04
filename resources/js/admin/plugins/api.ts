import axios from 'axios';
import type { FieldIssue, InstalledPlugin, PluginAuditEvent, PluginAuditTimelineResult, PluginConfiguration, PluginContribution, PluginInstallationOperation, PluginListResult, PluginPublicationAction, PluginPublicationPage, PluginPublicationSubmission, PluginPublicationStatus, PluginRecord } from './types';

interface ApiEnvelope<T> { success: boolean; data: T; meta?: PluginListResult['meta']; error?: { code: string; fields?: FieldIssue[]; reason_codes?: string[] } }
interface PluginFilters { search?: string; status?: 'all' | 'available' | 'installed' | 'eligible' | 'untrusted' | 'dependency_blocked' | 'incompatible'; page?: number; per_page?: number }
interface PluginAuditFilters { from?: string; to?: string; event_name?: string; outcome?: 'succeeded' | 'failed' | 'denied'; page?: number; per_page?: 10 | 25 | 50 | 100 }
interface PluginPublicationFilters { status?: PluginPublicationStatus; plugin_id?: string; page?: number; per_page?: number }

let client = axios.create({ baseURL: '/api/v1/plugins', withCredentials: true, withXSRFToken: true });

export function configurePluginManagementApi(baseUrl: string): void {
    client = axios.create({ baseURL: baseUrl, withCredentials: true, withXSRFToken: true });
}

export async function listPlugins(filters: PluginFilters = {}): Promise<PluginListResult> {
    const response = await client.get<ApiEnvelope<{ plugins: PluginRecord[]; invalid_packages: PluginListResult['invalid_packages']; summary: PluginListResult['summary'] }>>('', { params: filters });
    return { ...response.data.data, meta: response.data.meta ?? { current_page: 1, last_page: 1, per_page: 20, total: response.data.data.plugins.length } };
}

export async function listInstalledPlugins(): Promise<InstalledPlugin[]> {
    const response = await client.get<ApiEnvelope<{ plugins: InstalledPlugin[] }>>('/installed');
    return response.data.data.plugins;
}

export async function getPluginAuditEvents(id: string, filters: PluginAuditFilters = {}): Promise<PluginAuditTimelineResult> {
    const response = await client.get<ApiEnvelope<{ plugin_id: string; events: PluginAuditEvent[] }>>(`/${encodeURIComponent(id)}/audit-events`, { params: filters });
    const meta = response.data.meta;
    if (!meta || !Number.isInteger(meta.current_page) || !Number.isInteger(meta.last_page) || !Number.isInteger(meta.per_page) || !Number.isInteger(meta.total)) {
        throw new Error('The Plugin audit timeline response is incomplete.');
    }

    return { ...response.data.data, meta };
}

export async function getPlugin(id: string): Promise<PluginRecord> {
    const response = await client.get<ApiEnvelope<{ plugin: PluginRecord }>>(`/${encodeURIComponent(id)}`);
    return response.data.data.plugin;
}

export async function getPluginConfiguration(id: string): Promise<PluginConfiguration> {
    const response = await client.get<ApiEnvelope<PluginConfiguration>>(`/${encodeURIComponent(id)}/configuration`);
    return response.data.data;
}

export async function savePluginConfiguration(id: string, data: Record<string, string | number | boolean>): Promise<PluginConfiguration> {
    const response = await client.put<ApiEnvelope<{ configuration: PluginConfiguration }>>(`/${encodeURIComponent(id)}/configuration`, { data });
    return response.data.data.configuration;
}

export async function getPluginContributions(id: string): Promise<PluginContribution[]> {
    const response = await client.get<ApiEnvelope<{ contributions: PluginContribution[] }>>(`/${encodeURIComponent(id)}/contributions`);
    return response.data.data.contributions;
}

export async function requestPluginInstallation(id: string, version: string): Promise<PluginInstallationOperation> {
    const response = await client.post<ApiEnvelope<PluginInstallationOperation>>(`/${encodeURIComponent(id)}/install`, { version });
    return response.data.data;
}

export async function listPluginPublications(filters: PluginPublicationFilters = {}): Promise<PluginPublicationPage> {
    const response = await client.get<ApiEnvelope<{ submissions: PluginPublicationSubmission[] }>>('/publications', { params: filters });
    const meta = response.data.meta;
    if (!meta || !Number.isInteger(meta.current_page) || !Number.isInteger(meta.last_page) || !Number.isInteger(meta.per_page) || !Number.isInteger(meta.total)) {
        throw new Error('The publication response is incomplete.');
    }
    return { submissions: response.data.data.submissions, meta };
}

export async function submitPluginPublication(pluginId: string, requestId: string): Promise<PluginPublicationSubmission> {
    const response = await client.post<ApiEnvelope<{ submission: PluginPublicationSubmission }>>('/publications', { plugin_id: pluginId, request_id: requestId });
    return response.data.data.submission;
}

export async function transitionPluginPublication(
    id: string,
    action: Exclude<PluginPublicationAction, 'submitted'>,
    requestId: string,
    expectedRowVersion: number,
    reasonCode?: string,
): Promise<PluginPublicationSubmission> {
    const response = await client.post<ApiEnvelope<{ submission: PluginPublicationSubmission }>>(
        `/publications/${encodeURIComponent(id)}/${action === 'review_started' ? 'review' : action}`,
        { request_id: requestId, expected_row_version: expectedRowVersion, ...(reasonCode ? { reason_code: reasonCode } : {}) },
    );
    return response.data.data.submission;
}

export interface PluginApiFailure { status?: number; code?: string; message: string; fields: FieldIssue[]; reasonCodes: string[]; installationOperation?: PluginInstallationOperation }

function isInstallationOperation(value: unknown): value is PluginInstallationOperation {
    if (!value || typeof value !== 'object') return false;
    const result = value as Partial<PluginInstallationOperation>;
    if (!['rejected', 'installed', 'installation_failed', 'validation_failed', 'trust_pending', 'recovery_required'].includes(result.operation_status ?? '') ||
        typeof result.plugin_id !== 'string' || typeof result.version !== 'string' || result.activated !== false ||
        !(result.reason_code === undefined || result.reason_code === null || typeof result.reason_code === 'string')) return false;

    if (result.operation_status === 'rejected') {
        return (result.idempotent === undefined || typeof result.idempotent === 'boolean') &&
            (result.recovery_status === undefined || ['not_required', 'required', 'recovered'].includes(result.recovery_status));
    }

    return typeof result.idempotent === 'boolean' && ['not_required', 'required', 'recovered'].includes(result.recovery_status ?? '');
}

export function pluginApiError(error: unknown): PluginApiFailure {
    if (axios.isAxiosError<ApiEnvelope<unknown>>(error)) {
        const status = error.response?.status;
        const code = error.response?.data?.error?.code;
        const messages: Record<string, string> = {
            plugin_catalog_unavailable: 'The plugin catalog is unavailable. Check its package store and try again.',
            plugin_installation_inventory_unavailable: 'Installed plugin information is unavailable.',
            plugin_audit_timeline_unavailable: 'Plugin audit event history is unavailable from the current audit storage.',
            plugin_configuration_unavailable: 'Configuration could not be loaded. Check the application encryption key and storage.',
            plugin_configuration_audit_unavailable: 'The change was not saved because its audit record could not be stored.',
            plugin_installation_blocked: 'This package is not eligible for installation.',
            plugin_installation_recovery_required: 'The package was published, but its inventory could not be updated. The plugin remains inactive. Retry after storage is available so Core can verify and reconcile it.',
            plugin_installation_trust_pending: 'The publisher trust status is not available, so installation was not completed.',
            plugin_installation_validation_failed: 'The package failed Core validation and was not installed.',
            plugin_installation_failed: 'Core could not complete the installation.',
            plugin_audit_unavailable: 'The installation result is shown, but the audit record could not be confirmed.',
            plugin_configuration_invalid: 'Some configuration values need attention.',
            plugin_publication_unavailable: 'Publication records are unavailable from the configured Plugin Runtime storage.',
            plugin_publication_conflict: 'This publication has changed or the requested transition is not valid for its current state. Refresh the record and try again.',
            plugin_publication_not_found: 'The publication submission could not be found.',
            plugin_publication_package_unavailable: 'The current package could not be verified, so the publication action was not completed.',
            plugin_not_found: 'The selected package is no longer available in the Core catalog.',
        };
        const responseOperation = error.response?.data?.data;
        const installationOperation = isInstallationOperation(responseOperation) ? responseOperation : undefined;
        return {
            status,
            code,
            message: code === 'plugin_audit_unavailable'
                ? installationOperation
                    ? 'The installation result is shown, but the audit record could not be confirmed.'
                    : 'The installation could not start because its audit record could not be confirmed.'
                : messages[code ?? ''] ?? (status === 401 ? 'Your session has expired. Sign in again.' : 'The plugin request could not be completed.'),
            fields: error.response?.data?.error?.fields ?? [],
            reasonCodes: error.response?.data?.error?.reason_codes ?? [],
            installationOperation,
        };
    }
    return { message: 'The plugin request could not be completed.', fields: [], reasonCodes: [] };
}
