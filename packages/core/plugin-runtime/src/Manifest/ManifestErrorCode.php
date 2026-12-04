<?php

namespace MasterCore\PluginRuntime\Manifest;

final class ManifestErrorCode
{
    public const MANIFEST_JSON_INVALID = 'manifest_json_invalid';
    public const MANIFEST_MISSING = 'manifest_missing';
    public const MANIFEST_TOO_LARGE = 'manifest_too_large';
    public const MANIFEST_SCHEMA_UNSUPPORTED = 'manifest_schema_unsupported';
    public const MANIFEST_UNKNOWN_FIELD = 'manifest_unknown_field';
    public const MANIFEST_FIELD_INVALID = 'manifest_field_invalid';
    public const PLUGIN_ID_INVALID = 'plugin_id_invalid';
    public const PACKAGE_TYPE_INVALID = 'package_type_invalid';
    public const PACKAGE_NAME_INVALID = 'package_name_invalid';
    public const PACKAGE_IDENTITY_MISMATCH = 'package_identity_mismatch';
    public const PROVIDER_INVALID = 'provider_invalid';
    public const PROVIDER_AUTODISCOVERY_FORBIDDEN = 'provider_autodiscovery_forbidden';
    public const VERSION_INVALID = 'version_invalid';
    public const CONSTRAINT_INVALID = 'constraint_invalid';
    public const API_INCOMPATIBLE = 'api_incompatible';
    public const PERMISSION_INVALID = 'permission_invalid';
    public const PERMISSION_NAMESPACE_MISMATCH = 'permission_namespace_mismatch';
    public const DEPENDENCY_INVALID = 'dependency_invalid';
    public const DEPENDENCY_MISSING = 'dependency_missing';
    public const DEPENDENCY_INCOMPATIBLE = 'dependency_incompatible';
    public const RESOURCE_PATH_INVALID = 'resource_path_invalid';
    public const RESOURCE_PATH_MISSING = 'resource_path_missing';
    public const PACKAGE_METADATA_INVALID = 'package_metadata_invalid';
    public const PACKAGE_PATH_INVALID = 'package_path_invalid';
    public const PACKAGE_EXECUTABLE_METADATA_FORBIDDEN = 'package_executable_metadata_forbidden';
    public const PACKAGE_CONTENT_LIMIT_EXCEEDED = 'package_content_limit_exceeded';
    public const JSON_DUPLICATE_KEY = 'json_duplicate_key';
    public const CONFIGURATION_INVALID = 'configuration_invalid';
    public const DUPLICATE_PLUGIN_ID = 'duplicate_plugin_id';
    public const DUPLICATE_COMPOSER_PACKAGE = 'duplicate_composer_package';
    public const DEPENDENCY_CYCLE = 'dependency_cycle';
    public const DEPENDENCY_NOT_ELIGIBLE = 'dependency_not_eligible';
    public const CONTRIBUTION_INVALID = 'contribution_invalid';

    /** @return list<string> */
    public static function all(): array
    {
        return [
            self::MANIFEST_JSON_INVALID, self::MANIFEST_MISSING, self::MANIFEST_TOO_LARGE, self::MANIFEST_SCHEMA_UNSUPPORTED,
            self::MANIFEST_UNKNOWN_FIELD, self::MANIFEST_FIELD_INVALID, self::PLUGIN_ID_INVALID,
            self::PACKAGE_TYPE_INVALID, self::PACKAGE_NAME_INVALID, self::PACKAGE_IDENTITY_MISMATCH,
            self::PROVIDER_INVALID, self::PROVIDER_AUTODISCOVERY_FORBIDDEN, self::VERSION_INVALID,
            self::CONSTRAINT_INVALID, self::API_INCOMPATIBLE, self::PERMISSION_INVALID,
            self::PERMISSION_NAMESPACE_MISMATCH, self::DEPENDENCY_INVALID, self::DEPENDENCY_MISSING,
            self::DEPENDENCY_INCOMPATIBLE, self::RESOURCE_PATH_INVALID,
            self::RESOURCE_PATH_MISSING, self::PACKAGE_METADATA_INVALID, self::PACKAGE_PATH_INVALID,
            self::PACKAGE_EXECUTABLE_METADATA_FORBIDDEN, self::PACKAGE_CONTENT_LIMIT_EXCEEDED,
            self::JSON_DUPLICATE_KEY, self::CONFIGURATION_INVALID, self::DUPLICATE_PLUGIN_ID,
            self::DUPLICATE_COMPOSER_PACKAGE,
            self::DEPENDENCY_CYCLE,
            self::DEPENDENCY_NOT_ELIGIBLE,
            self::CONTRIBUTION_INVALID,
        ];
    }
}
