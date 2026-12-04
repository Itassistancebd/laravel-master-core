<?php

namespace MasterCore\AuditLogs\Support;

/** The closed event catalog prevents request input from inventing audit event names. */
final class AuditEventCatalog
{
    /** @var list<string> */
    private const RUNTIME_METADATA = [
        'plugin_id',
        'composer_package',
        'operation_id',
        'release_id',
        'actor_type',
        'actor_id',
        'expected_generation',
        'observed_generation',
        'fence',
        'result',
        'reason_code',
    ];

    /** @var list<string> */
    private const RUNTIME_REQUIRED_METADATA = [
        'plugin_id',
        'composer_package',
        'operation_id',
        'actor_type',
        'actor_id',
        'result',
    ];

    /** @var array<string, array{category: string, metadata: list<string>, snapshots: list<string>, strict_metadata?: bool, required_metadata?: list<string>}> */
    private const EVENTS = [
        'auth.login.succeeded' => ['category' => 'authentication', 'metadata' => [], 'snapshots' => []],
        'auth.login.failed' => ['category' => 'authentication', 'metadata' => [], 'snapshots' => []],
        'auth.lockout' => ['category' => 'authentication', 'metadata' => [], 'snapshots' => []],
        'auth.logout' => ['category' => 'authentication', 'metadata' => [], 'snapshots' => []],
        'auth.password_reset.completed' => ['category' => 'authentication', 'metadata' => [], 'snapshots' => []],
        'auth.email_verified' => ['category' => 'authentication', 'metadata' => [], 'snapshots' => []],
        'auth.session.revoked' => ['category' => 'authentication', 'metadata' => ['session_count'], 'snapshots' => []],
        'user.created' => ['category' => 'user_management', 'metadata' => ['changed_fields'], 'snapshots' => []],
        'user.updated' => ['category' => 'user_management', 'metadata' => ['changed_fields'], 'snapshots' => []],
        'user.activated' => ['category' => 'user_management', 'metadata' => [], 'snapshots' => ['is_active']],
        'user.deactivated' => ['category' => 'user_management', 'metadata' => [], 'snapshots' => ['is_active']],
        'user.trashed' => ['category' => 'user_management', 'metadata' => [], 'snapshots' => []],
        'user.restored' => ['category' => 'user_management', 'metadata' => [], 'snapshots' => []],
        'user.permanently_deleted' => ['category' => 'user_management', 'metadata' => [], 'snapshots' => []],
        'user.password_reset_requested' => ['category' => 'user_management', 'metadata' => [], 'snapshots' => []],
        'user.verification_resent' => ['category' => 'user_management', 'metadata' => [], 'snapshots' => []],
        'user.exported' => ['category' => 'user_management', 'metadata' => ['record_count', 'fields', 'filter_keys'], 'snapshots' => []],
        'user.import.completed' => ['category' => 'user_management', 'metadata' => ['imported_rows', 'skipped_rows', 'failed_rows'], 'snapshots' => []],
        'role.created' => ['category' => 'roles_permissions', 'metadata' => ['role_key'], 'snapshots' => []],
        'role.renamed' => ['category' => 'roles_permissions', 'metadata' => ['role_key'], 'snapshots' => []],
        'role.deleted' => ['category' => 'roles_permissions', 'metadata' => ['role_key'], 'snapshots' => []],
        'role.trashed' => ['category' => 'roles_permissions', 'metadata' => ['role_key'], 'snapshots' => []],
        'role.restored' => ['category' => 'roles_permissions', 'metadata' => ['role_key'], 'snapshots' => []],
        'role.permissions_synced' => ['category' => 'roles_permissions', 'metadata' => ['role_key', 'granted_permissions', 'revoked_permissions'], 'snapshots' => []],
        'user.roles_synced' => ['category' => 'roles_permissions', 'metadata' => ['assigned_roles', 'removed_roles'], 'snapshots' => []],
        'permission.materialized' => ['category' => 'roles_permissions', 'metadata' => ['permission_name'], 'snapshots' => []],
        'permission.metadata_updated' => ['category' => 'roles_permissions', 'metadata' => ['permission_name', 'changed_fields'], 'snapshots' => []],
        'permission.deleted' => ['category' => 'roles_permissions', 'metadata' => ['permission_name'], 'snapshots' => []],
        'super_admin.provisioned' => ['category' => 'roles_permissions', 'metadata' => ['role_key'], 'snapshots' => []],
        'settings.group_updated' => ['category' => 'settings', 'metadata' => ['group', 'changed_keys'], 'snapshots' => []],
        'settings.group_reset' => ['category' => 'settings', 'metadata' => ['group', 'changed_keys'], 'snapshots' => []],
        'settings.brand_asset_changed' => ['category' => 'settings', 'metadata' => ['asset_type'], 'snapshots' => []],
        'plugin.installation.requested' => ['category' => 'plugin_installation', 'metadata' => ['plugin_id', 'version'], 'snapshots' => []],
        'plugin.installation.validation_rejected' => ['category' => 'plugin_installation', 'metadata' => ['plugin_id', 'version', 'reason_code'], 'snapshots' => []],
        'plugin.installation.completed' => ['category' => 'plugin_installation', 'metadata' => ['plugin_id', 'version', 'sha256'], 'snapshots' => []],
        'plugin.installation.failed' => ['category' => 'plugin_installation', 'metadata' => ['plugin_id', 'version', 'reason_code'], 'snapshots' => []],
        'plugin.installation.recovered' => ['category' => 'plugin_installation', 'metadata' => ['plugin_id', 'version', 'sha256'], 'snapshots' => []],
        'plugin.installation.duplicate' => ['category' => 'plugin_installation', 'metadata' => ['plugin_id', 'version'], 'snapshots' => []],
        'plugin.configuration.changed' => ['category' => 'plugin_configuration', 'metadata' => ['plugin_id', 'changed_keys'], 'snapshots' => []],
        'plugin.publication.submitted' => ['category' => 'plugin_publication', 'metadata' => ['submission_id', 'decision_id', 'plugin_id', 'package_identity', 'package_version', 'content_sha256', 'manifest_sha256', 'publisher_id', 'key_id', 'previous_state', 'new_state', 'reason_code'], 'snapshots' => []],
        'plugin.publication.review_started' => ['category' => 'plugin_publication', 'metadata' => ['submission_id', 'decision_id', 'plugin_id', 'package_identity', 'package_version', 'content_sha256', 'manifest_sha256', 'publisher_id', 'key_id', 'previous_state', 'new_state', 'reason_code'], 'snapshots' => []],
        'plugin.publication.approved' => ['category' => 'plugin_publication', 'metadata' => ['submission_id', 'decision_id', 'plugin_id', 'package_identity', 'package_version', 'content_sha256', 'manifest_sha256', 'publisher_id', 'key_id', 'previous_state', 'new_state', 'reason_code'], 'snapshots' => []],
        'plugin.publication.rejected' => ['category' => 'plugin_publication', 'metadata' => ['submission_id', 'decision_id', 'plugin_id', 'package_identity', 'package_version', 'content_sha256', 'manifest_sha256', 'publisher_id', 'key_id', 'previous_state', 'new_state', 'reason_code'], 'snapshots' => []],
        'plugin.publication.revoked' => ['category' => 'plugin_publication', 'metadata' => ['submission_id', 'decision_id', 'plugin_id', 'package_identity', 'package_version', 'content_sha256', 'manifest_sha256', 'publisher_id', 'key_id', 'previous_state', 'new_state', 'reason_code'], 'snapshots' => []],
        'plugin.install' => ['category' => 'plugin_runtime', 'metadata' => self::RUNTIME_METADATA, 'snapshots' => [], 'strict_metadata' => true, 'required_metadata' => self::RUNTIME_REQUIRED_METADATA],
        'plugin.activation' => ['category' => 'plugin_runtime', 'metadata' => self::RUNTIME_METADATA, 'snapshots' => [], 'strict_metadata' => true, 'required_metadata' => self::RUNTIME_REQUIRED_METADATA],
        'plugin.deactivation' => ['category' => 'plugin_runtime', 'metadata' => self::RUNTIME_METADATA, 'snapshots' => [], 'strict_metadata' => true, 'required_metadata' => self::RUNTIME_REQUIRED_METADATA],
        'plugin.upgrade' => ['category' => 'plugin_runtime', 'metadata' => self::RUNTIME_METADATA, 'snapshots' => [], 'strict_metadata' => true, 'required_metadata' => self::RUNTIME_REQUIRED_METADATA],
        'plugin.rollback' => ['category' => 'plugin_runtime', 'metadata' => self::RUNTIME_METADATA, 'snapshots' => [], 'strict_metadata' => true, 'required_metadata' => self::RUNTIME_REQUIRED_METADATA],
        'plugin.uninstall' => ['category' => 'plugin_runtime', 'metadata' => self::RUNTIME_METADATA, 'snapshots' => [], 'strict_metadata' => true, 'required_metadata' => self::RUNTIME_REQUIRED_METADATA],
        'plugin.recovery.requested' => ['category' => 'plugin_runtime', 'metadata' => self::RUNTIME_METADATA, 'snapshots' => [], 'strict_metadata' => true, 'required_metadata' => self::RUNTIME_REQUIRED_METADATA],
        'plugin.recovery.completed' => ['category' => 'plugin_runtime', 'metadata' => self::RUNTIME_METADATA, 'snapshots' => [], 'strict_metadata' => true, 'required_metadata' => self::RUNTIME_REQUIRED_METADATA],
        'plugin.recovery.failed' => ['category' => 'plugin_runtime', 'metadata' => self::RUNTIME_METADATA, 'snapshots' => [], 'strict_metadata' => true, 'required_metadata' => self::RUNTIME_REQUIRED_METADATA],
    ];

    /** @return array{category: string, metadata: list<string>, snapshots: list<string>, strict_metadata?: bool, required_metadata?: list<string>}|null */
    public function definition(string $eventName): ?array
    {
        return self::EVENTS[$eventName] ?? null;
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_keys(self::EVENTS);
    }
}
