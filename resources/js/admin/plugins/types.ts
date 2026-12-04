export interface PluginDependencySet { composer: Record<string, string>; plugins: Record<string, string> }
export interface PluginManifestField { type: 'string' | 'integer' | 'number' | 'boolean'; required?: boolean; sensitive?: boolean; max_length?: number; default?: string | number | boolean }
export interface PluginContribution { id: string; type: string; owner: string; validation_status: 'validated'; declaration: Record<string, unknown> }
export interface PluginDiagnostic {
    code: string;
    severity: 'error' | 'warning' | 'blocked';
    subsystem: 'authenticity' | 'publisher' | 'dependencies' | 'compatibility' | 'installation';
    message: string;
}
export interface PluginDiagnostics { status: 'available' | 'unavailable'; items: PluginDiagnostic[] }
export interface PluginRecord {
    id: string;
    name: string;
    description: string | null;
    version: string;
    core_api: string;
    dependencies: PluginDependencySet;
    permissions: Record<string, { group: string; description: string }>;
    contributions: Record<string, unknown>[];
    dependency_status: 'satisfied' | 'blocked';
    dependency_issues: string[];
    compatibility_status: 'compatible' | 'incompatible';
    signature: 'valid' | 'invalid' | 'missing' | 'unverifiable';
    publisher_identified: string;
    publisher_id: string | null;
    key_id: string | null;
    publisher_trust: 'trusted' | 'untrusted' | 'unknown' | 'unavailable';
    publication_status: string;
    discovery_status: string;
    validation_status: string;
    installation_eligible: boolean;
    installation_blockers: string[];
    installation_status: 'installed' | 'not_installed' | 'unavailable';
    diagnostics?: PluginDiagnostics;
    configuration_available: boolean;
    contribution_status: 'validated' | 'none';
    activation_eligibility: 'blocked_p04';
    activation_status: 'disabled';
    runtime_status: 'inactive';
    manifest?: {
        schema_version: number;
        id: string;
        name: string;
        description: string | null;
        version: string;
        core_api: string;
        dependencies: PluginDependencySet;
        permissions: Record<string, { group: string; description: string }>;
        configuration_schema: Record<string, PluginManifestField>;
        contributions: Record<string, unknown>[];
    };
}

export interface PluginSummary {
    discovered: number;
    installed: number;
    invalid: number | null;
    untrusted: number;
    dependency_blocked: number;
    installation_failures: number | null;
    activation_status: 'disabled';
}
export interface InvalidPluginPackage { package: string | null; version: string | null; reason_code: string }
export interface PluginPageMeta { current_page: number; last_page: number; per_page: number; total: number }
export interface PluginListResult { plugins: PluginRecord[]; invalid_packages: InvalidPluginPackage[] | null; summary: PluginSummary; meta: PluginPageMeta }
export interface PluginAuditEvent {
    id: string;
    event_name: string;
    description: string;
    category: 'plugin_installation' | 'plugin_configuration';
    outcome: string;
    source: string;
    occurred_at: string;
}
export interface PluginAuditTimelineResult { plugin_id: string; events: PluginAuditEvent[]; meta: PluginPageMeta }
export interface InstalledPlugin { plugin_id: string; identity: string; version: string; sha256: string; publisher_id: string; installation_status: 'installed'; activation_status: 'disabled'; activated: false }
export interface PluginConfiguration {
    plugin_id: string;
    available: boolean;
    editable: boolean;
    reason_code?: string;
    schema: Record<string, PluginManifestField>;
    values: Record<string, string | number | boolean>;
    sensitive_fields: Record<string, { redacted: true; configured: boolean }>;
}
export type PluginInstallationStatus = 'rejected' | 'installed' | 'installation_failed' | 'validation_failed' | 'trust_pending' | 'recovery_required';
export type PluginInstallationRecoveryStatus = 'not_required' | 'required' | 'recovered';
export interface PluginInstallationOperation {
    operation_status: PluginInstallationStatus;
    plugin_id: string;
    version: string;
    reason_code?: string | null;
    idempotent?: boolean;
    recovery_status?: PluginInstallationRecoveryStatus;
    audit_status?: 'unavailable';
    activated: false;
}
export type PluginPublicationStatus = 'submitted' | 'under_review' | 'approved' | 'rejected' | 'revoked';
export type PluginPublicationAction = 'submitted' | 'review_started' | 'approved' | 'rejected' | 'revoked';
export interface PluginPublicationDecision {
    id: string; request_id: string; revision: number; action: PluginPublicationAction;
    from_state: PluginPublicationStatus | null; to_state: PluginPublicationStatus;
    actor: { type: string; id: string }; reason_code: string | null; created_at: string;
}
export interface PluginPublicationSubmission {
    id: string; request_id: string; plugin_id: string; package_identity: string; package_version: string;
    content_sha256: string; manifest_sha256: string; binding_sha256: string; publisher_id: string | null; key_id: string | null;
    signature_status: string; publisher_trust_status: string; compatibility_status: string; dependency_status: string;
    manifest: Record<string, unknown>; dependencies: unknown[]; permissions: unknown[]; status: PluginPublicationStatus;
    row_version: number; submitted_by: { type: string; id: string }; submitted_at: string | null;
    review_started_at: string | null; created_at: string; updated_at: string; decisions: PluginPublicationDecision[];
}
export interface PluginPublicationPage { submissions: PluginPublicationSubmission[]; meta: PluginPageMeta }
export interface FieldIssue { path: string; reason: string }
