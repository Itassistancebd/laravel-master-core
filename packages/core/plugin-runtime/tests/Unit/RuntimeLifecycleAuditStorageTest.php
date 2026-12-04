<?php

namespace MasterCore\PluginRuntime\Tests\Unit;

use MasterCore\AuditLogs\Services\DatabaseAuditLogger;
use MasterCore\PluginRuntime\Support\RuntimeLifecycleAuditTable;
use PHPUnit\Framework\TestCase;

final class RuntimeLifecycleAuditStorageTest extends TestCase
{
    public function test_writer_and_logger_share_one_runtime_table_name(): void
    {
        self::assertSame('master_core_plugin_runtime_audit_events', DatabaseAuditLogger::RUNTIME_TABLE);
        self::assertSame(DatabaseAuditLogger::RUNTIME_TABLE, RuntimeLifecycleAuditTable::name());
    }

    public function test_general_audit_purge_source_does_not_name_runtime_table(): void
    {
        $source = file_get_contents(__DIR__.'/../../../audit-logs/src/Console/PurgeExpiredAuditEventsCommand.php');
        self::assertIsString($source);
        self::assertStringNotContainsString('master_core_plugin_runtime_audit_events', $source);
    }

    public function test_dedicated_permission_is_registered_without_an_alias_or_default_role_grant(): void
    {
        $permissions = require __DIR__.'/../../../roles-permissions/config/roles-permissions.php';
        self::assertArrayHasKey('view-plugin-runtime-audit', $permissions['abilities']);
        self::assertNotContains('view-plugin-runtime-audit', array_values($permissions['aliases']));
        self::assertArrayNotHasKey('default_grants', $permissions);
    }
}
