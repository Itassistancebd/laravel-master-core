<?php

declare(strict_types=1);

namespace MasterCore\PluginRuntime\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RuntimeException;

require_once __DIR__.'/../../database/migrations/recovery/Part172PublicationRecoverySchemaVerifier.php';

final class PublicationRecoveryVerifierTest extends TestCase
{
    private const SUBMISSIONS = 'master_core_plugin_publication_submissions';

    private function policies(): array
    {
        // No Laravel bootstrap: the source hash and ten definitions are read locally.
        $source = file_get_contents(__DIR__.'/../../database/migrations/2026_11_28_000000_create_master_core_plugin_publication_tables.php');
        self::assertIsString($source);
        self::assertTrue(\Part172PublicationRecoverySchemaVerifier::matchesSha256(
            '54348403AEDF4C833CDDC813AB2762F71DB3A06FA76D019164602892E5AE44E5',
            hash('sha256', $source),
        ));
        preg_match_all('~\$connection->statement\("ALTER TABLE `([^`]+)` ADD CONSTRAINT `([^`]+)` CHECK \((.*)\) ENFORCED"\);~', $source, $matches, PREG_SET_ORDER);
        self::assertCount(10, $matches);
        $policies = [];
        foreach ($matches as $match) {
            $policies[$match[2]] = ['table' => $match[1], 'expression' => $match[3]];
        }
        return $policies;
    }

    private function rows(array $policies, array $completed): array
    {
        $rows = [];
        foreach (['dependency_snapshot', 'manifest_snapshot', 'permission_snapshot'] as $name) {
            $rows[] = $this->row($name, self::SUBMISSIONS, 'json_valid('.$name.')');
        }
        foreach ($completed as $name) {
            $rows[] = $this->row($name, $policies[$name]['table'], $policies[$name]['expression']);
        }
        return $rows;
    }

    private function row(string $name, string $table, string $expression): object
    {
        return (object) ['CONSTRAINT_NAME' => $name, 'TABLE_NAME' => $table, 'CHECK_CLAUSE' => $expression];
    }

    private function check(array $rows, array $completed, array $policies): void
    {
        \Part172PublicationRecoverySchemaVerifier::assertCheckInventory($rows, $completed, $policies);
    }

    public function test_all_ten_original_checks_and_partial_progress(): void
    {
        $policies = $this->policies();
        $names = array_keys($policies);
        self::assertSame([
            'mc_pub_sub_digest_ck', 'mc_pub_sub_status_ck', 'mc_pub_sub_active_ck', 'mc_pub_sub_publisher_ck',
            'mc_pub_dec_digest_ck', 'mc_pub_dec_revision_positive_ck', 'mc_pub_dec_reason_ck',
            'mc_pub_dec_action_ck', 'mc_pub_dec_transition_ck', 'mc_pub_dec_reason_required_ck',
        ], $names);
        foreach ([[], array_slice($names, 0, 1), array_slice($names, 0, 4), $names] as $completed) {
            $this->check($this->rows($policies, $completed), $completed, $policies);
        }
    }

    public function test_only_reviewed_formatting_changes_compare_equal(): void
    {
        $policies = ['sample' => ['table' => self::SUBMISSIONS, 'expression' => "`Status` = 'A b, (c)''d\\\\e' AND `count` >= 1"]];
        $rows = $this->rows($policies, ['sample']);
        $rows[3]->CHECK_CLAUSE = "(((status  =  'A b, (c)''d\\\\e'\n AND  `COUNT` >= 1)))";
        $this->check($rows, ['sample'], $policies);
        self::assertSame('sample', $rows[3]->CONSTRAINT_NAME);
    }

    public function test_distinct_literals_operators_and_boolean_conditions_fail_closed(): void
    {
        $policies = ['sample' => ['table' => self::SUBMISSIONS, 'expression' => "`status` = 'A b' AND `count` >= 1"]];
        foreach ([
            "status = 'Ab' AND count >= 1" => 'expression mismatch',
            "status = 'A b' AND count > 1" => 'expression mismatch',
            "status = 'A b' OR count >= 1" => 'expression mismatch',
            "status = 'A b' AND count >= 1 /* unknown */" => 'Unknown',
            "status = 'A b' AND count >= 1)" => 'Unknown',
        ] as $changed => $category) {
            $rows = $this->rows($policies, ['sample']);
            $rows[3]->CHECK_CLAUSE = $changed;
            try {
                $this->check($rows, ['sample'], $policies);
                self::fail('Changed or unknown expression was accepted.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('sample', $exception->getMessage());
                self::assertStringContainsString($category, $exception->getMessage());
            }
        }
    }

    public function test_inventory_diagnostics_are_distinct(): void
    {
        $policies = $this->policies();
        $name = array_key_first($policies);
        $cases = [
            'Missing' => array_slice($this->rows($policies, [$name]), 0, 3),
            'Unexpected' => [...$this->rows($policies, []), $this->row('unexpected', self::SUBMISSIONS, '1 = 1')],
            'Duplicate' => [...$this->rows($policies, []), $this->row('dependency_snapshot', self::SUBMISSIONS, 'json_valid(dependency_snapshot)')],
        ];
        foreach ($cases as $category => $rows) {
            try {
                $this->check($rows, $category === 'Missing' ? [$name] : [], $policies);
                self::fail($category.' was accepted.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString($category, $exception->getMessage());
            }
        }
        $rows = $this->rows($policies, [$name]);
        $rows[3]->TABLE_NAME = 'master_core_plugin_publication_decisions';
        $this->expectExceptionMessage('Wrong-table Publication CHECK constraint: '.$name);
        $this->check($rows, [$name], $policies);
    }
}
