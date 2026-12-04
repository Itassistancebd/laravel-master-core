<?php

namespace MasterCore\PluginRuntime\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RuntimeException;

final class PublicationMigrationSourceTest extends TestCase
{
    private const MIGRATION = __DIR__.'/../../database/migrations/2026_11_28_000000_create_master_core_plugin_publication_tables.php';

    private const RUNTIME_MIGRATION = __DIR__.'/../../database/migrations/2026_11_23_000000_create_master_core_plugin_runtime_tables.php';

    public function test_migration_targets_the_named_connection_and_creates_only_the_two_approved_tables(): void
    {
        $source = $this->read(self::MIGRATION);

        self::assertStringContainsString("private const CONNECTION = 'plugin_runtime';", $source);
        self::assertStringContainsString('protected $connection = self::CONNECTION;', $source);
        self::assertStringContainsString('Schema::connection(self::CONNECTION)', $source);
        self::assertStringContainsString('DB::connection(self::CONNECTION)', $source);
        self::assertSame(2, preg_match_all('/\$schema->create\(/', $source));
        preg_match_all("/'(plugin\\.publication\\.[a-z_]+)'/", $source, $auditEvents);
        $actualEvents = array_values(array_unique($auditEvents[1]));
        sort($actualEvents);
        $expectedEvents = [
            'plugin.publication.approved',
            'plugin.publication.rejected',
            'plugin.publication.revoked',
            'plugin.publication.review_started',
            'plugin.publication.submitted',
        ];
        sort($expectedEvents);
        self::assertSame($expectedEvents, $actualEvents);

        preg_match_all('/master_core_plugin_publication_[a-z_]+/', $source, $tableNames);
        $actual = array_values(array_unique($tableNames[0]));
        sort($actual);
        self::assertSame([
            'master_core_plugin_publication_decisions',
            'master_core_plugin_publication_submissions',
        ], $actual);
        self::assertStringNotContainsString('Schema::create(', $source);
        self::assertStringNotContainsString('DB::table(', $source);
    }

    public function test_submission_columns_binding_indexes_and_closed_state_checks_match_approved_contract(): void
    {
        $source = $this->read(self::MIGRATION);
        foreach ([
            "char('submission_id', 26)", "char('request_id', 36)", "string('plugin_id', 128)",
            "string('package_identity', 191)", "string('package_version', 100)", "char('content_sha256', 64)",
            "char('manifest_sha256', 64)", "char('binding_sha256', 64)", "char('active_binding_sha256', 64)",
            "string('publisher_id', 128)", "string('key_id', 128)", "string('signature_status', 16)",
            "string('publisher_trust_status', 16)", "string('compatibility_status', 16)",
            "string('dependency_status', 16)", "json('manifest_snapshot')", "json('dependency_snapshot')",
            "json('permission_snapshot')", "unsignedBigInteger('row_version')->default(0)",
            "dateTime('submitted_at', 6)", "dateTime('review_started_at', 6)->nullable()",
        ] as $definition) {
            self::assertStringContainsString($definition, $source, $definition);
        }

        foreach ([
            'mc_pub_sub_request_uq', 'mc_pub_sub_active_binding_uq', 'mc_pub_sub_plugin_version_hash_idx',
            'mc_pub_sub_status_updated_idx', 'mc_pub_sub_publisher_status_idx', 'mc_pub_sub_digest_ck',
            'mc_pub_sub_status_ck', 'mc_pub_sub_active_ck', 'mc_pub_sub_publisher_ck',
        ] as $constraint) {
            self::assertStringContainsString($constraint, $source);
        }
        self::assertStringContainsString("->charset('ascii')->collation('ascii_bin')", $source);
        self::assertStringContainsString("->engine = 'InnoDB'", $source);
        self::assertStringContainsString("'submitted', 'under_review', 'approved', 'rejected', 'revoked'", $source);
        self::assertStringContainsString("`active_binding_sha256` IS NOT NULL AND `active_binding_sha256` = `binding_sha256`", $source);
    }

    public function test_decision_history_keys_transition_checks_and_restrict_foreign_key_are_present(): void
    {
        $source = $this->read(self::MIGRATION);
        foreach ([
            "char('decision_id', 26)", "char('request_id', 36)", "char('submission_id', 26)",
            "unsignedBigInteger('revision')", "string('action', 16)", "string('from_state', 16)",
            "string('to_state', 16)", "string('actor_type', 191)", "string('actor_id', 191)",
            "string('reason_code', 64)", "string('reason_text', 1000)", "string('evidence_ref', 191)",
            'mc_pub_dec_revision_uq', 'mc_pub_dec_submission_fk', 'mc_pub_dec_submission_time_idx',
            'mc_pub_dec_plugin_binding_time_idx', 'mc_pub_dec_actor_time_idx', 'mc_pub_dec_transition_ck',
            'mc_pub_dec_reason_required_ck', 'mc_pub_dec_revision_positive_ck',
        ] as $definition) {
            self::assertStringContainsString($definition, $source, $definition);
        }

        self::assertStringContainsString('->references(\'submission_id\')', $source);
        self::assertStringContainsString('->on(self::SUBMISSIONS)', $source);
        self::assertStringContainsString('->restrictOnDelete()', $source);
        self::assertStringContainsString('->restrictOnUpdate()', $source);
        self::assertStringNotContainsString('cascadeOnDelete', $source);
        self::assertStringNotContainsString('->drop(', substr($source, 0, (int) strpos($source, 'public function down')));
    }

    public function test_down_refuses_partial_schema_or_any_publication_or_audit_evidence_before_dropping(): void
    {
        $source = $this->read(self::MIGRATION);
        $down = substr($source, (int) strpos($source, 'public function down'));
        $decisionDrop = strpos($down, '$schema->drop(self::DECISIONS)');
        $submissionDrop = strpos($down, '$schema->drop(self::SUBMISSIONS)');

        self::assertStringContainsString('$hasSubmissions !== $hasDecisions', $down);
        self::assertStringContainsString("'master_core_audit_events'", $down);
        self::assertStringContainsString("whereIn('event_name', self::AUDIT_EVENTS)->exists()", $down);
        self::assertStringContainsString("table(self::SUBMISSIONS)->exists()", $down);
        self::assertStringContainsString("table(self::DECISIONS)->exists()", $down);
        self::assertNotFalse($decisionDrop);
        self::assertNotFalse($submissionDrop);
        self::assertLessThan($decisionDrop, strpos($down, 'Publication records exist; preserve them'));
        self::assertLessThan($decisionDrop, strpos($down, 'Publication audit evidence exists; preserve it'));
        self::assertLessThan($submissionDrop, $decisionDrop);
        self::assertStringContainsString('requiring forward recovery', $down);
    }

    public function test_existing_runtime_migration_still_declares_exactly_its_ten_existing_tables(): void
    {
        $source = $this->read(self::RUNTIME_MIGRATION);
        self::assertSame(1, preg_match('/private const TABLES = \[(.*?)\];/s', $source, $match));
        preg_match_all("/'(master_core_plugin(?:_[a-z_]+|s))'/", $match[1], $tables);
        $actual = $tables[1];
        sort($actual);

        $expected = [
            'master_core_plugin_activations',
            'master_core_plugin_artifact_sets',
            'master_core_plugin_contributions',
            'master_core_plugin_deployment_lease',
            'master_core_plugin_handlers',
            'master_core_plugin_node_caches',
            'master_core_plugin_operations',
            'master_core_plugin_releases',
            'master_core_plugin_runtime',
            'master_core_plugins',
        ];
        sort($expected);
        self::assertSame($expected, $actual);
        self::assertStringNotContainsString('master_core_plugin_publication_', $match[1]);
    }

    private function read(string $path): string
    {
        $contents = file_get_contents($path);
        if (! is_string($contents)) {
            throw new RuntimeException('Could not read migration source for static inspection.');
        }

        return $contents;
    }
}
