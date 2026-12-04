<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use MasterCore\PluginRuntime\Bootstrap\PluginProviderMetadataGuard;

/**
 * Narrow, fail-closed schema and execution checks for the isolated Part 17.2
 * Publication recovery. This helper never writes; only the named corrective
 * migration issues the ten approved ALTER TABLE statements.
 */
final class Part172PublicationRecoverySchemaVerifier
{
    private const TARGET = 'laravel_master_core_p17_2_acceptance';
    private const ORIGINAL_MIGRATION = '2026_11_28_000000_create_master_core_plugin_publication_tables';
    private const CORRECTIVE_MIGRATION = '2026_12_03_000010_recover_master_core_plugin_publication_policy_checks';
    private const BASE_MIGRATION = '2026_11_23_000000_create_master_core_plugin_runtime_tables';
    private const ORIGINAL_SOURCE_SHA256 = '54348403AEDF4C833CDDC813AB2762F71DB3A06FA76D019164602892E5AE44E5';

    /** Check source identity, approved process mode, authenticated verifier, Guard, connections, and protected schemas. */
    public static function assertExecutionSafety(array $expectedMigrationRecords): void
    {
        if (app()->environment() !== 'local' || env('MASTER_CORE_RELEASE_VERIFICATION_MODE') !== 'development') {
            throw new RuntimeException('Publication recovery requires the approved local development verification mode.');
        }

        $result = $GLOBALS['master_core_verified_release_result'] ?? null;
        if (! defined('MASTER_CORE_RELEASE_VERIFICATION_STATUS') ||
            constant('MASTER_CORE_RELEASE_VERIFICATION_STATUS') !== 'NON_PRODUCTION_UNVERIFIED' ||
            ! $result instanceof MasterCoreReleaseIntegrityResult ||
            ! MasterCoreReleaseIntegrityVerifier::isIssuedDevelopmentResult($result, base_path())) {
            throw new RuntimeException('The current process lacks an authenticated development release result.');
        }

        $guardClass = PluginProviderMetadataGuard::class;
        $guardPath = base_path('vendor/itassistance-bd/laravel-master-core-plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php');
        $loadedGuardPath = (new ReflectionClass($guardClass))->getFileName();
        if (! defined($guardClass.'::IMPLEMENTATION_ID') ||
            $guardClass::implementationId() !== PluginProviderMetadataGuard::IMPLEMENTATION_ID ||
            PluginProviderMetadataGuard::IMPLEMENTATION_ID !== 'itassistance-bd/laravel-master-core-plugin-runtime:provider-guard-v1' ||
            ! is_string($loadedGuardPath) || realpath($loadedGuardPath) !== realpath($guardPath)) {
            throw new RuntimeException('The authenticated Provider Guard implementation is unavailable or mismatched.');
        }

        foreach (['mysql', 'plugin_runtime'] as $connectionName) {
            $identity = DB::connection($connectionName)->selectOne(
                'SELECT DATABASE() AS database_name, VERSION() AS server_version, @@SESSION.check_constraint_checks AS checks_enabled'
            );
            if (($identity->database_name ?? null) !== self::TARGET) {
                throw new RuntimeException('A Laravel connection does not select the exact Publication acceptance database.');
            }
            if (! is_string($identity->server_version ?? null) ||
                ! str_starts_with($identity->server_version, '10.11.16-MariaDB')) {
                throw new RuntimeException('The recovery target is not the approved MariaDB 10.11.16 server.');
            }
            if ((int) ($identity->checks_enabled ?? 0) !== 1) {
                throw new RuntimeException('CHECK constraint evaluation is disabled in the current session.');
            }
        }

        $connection = DB::connection('plugin_runtime');
        $protected = $connection->select(
            "SELECT s.SCHEMA_NAME, COUNT(t.TABLE_NAME) AS table_count
             FROM information_schema.SCHEMATA s
             LEFT JOIN information_schema.TABLES t
               ON t.TABLE_SCHEMA=s.SCHEMA_NAME AND t.TABLE_TYPE='BASE TABLE'
             WHERE s.SCHEMA_NAME IN ('laravel_master_core','laravel_master_core_test')
             GROUP BY s.SCHEMA_NAME ORDER BY s.SCHEMA_NAME"
        );
        $protectedCounts = [];
        foreach ($protected as $row) {
            $protectedCounts[$row->SCHEMA_NAME] = (int) $row->table_count;
        }
        ksort($protectedCounts);
        if ($protectedCounts !== ['laravel_master_core' => 16, 'laravel_master_core_test' => 16]) {
            throw new RuntimeException('A protected database is missing or its established table count changed.');
        }

        $records = DB::connection('mysql')->table('migrations')->orderBy('migration')->pluck('migration')->all();
        sort($records);
        sort($expectedMigrationRecords);
        if ($records !== $expectedMigrationRecords) {
            throw new RuntimeException('The acceptance migration repository differs from the expected recovery stage.');
        }
    }

    /** Verify every original object and that precisely the specified policy checks exist. */
    public static function assertSchemaProgress(array $completedPolicyNames, array $expectedMigrationRecords): void
    {
        self::assertExecutionSafety($expectedMigrationRecords);
        self::assertTablesColumnsIndexesAndForeignKey();
        self::assertZeroPublicationRows();
        self::assertChecks($completedPolicyNames);
    }

    /** Add the original ten rules, omitting only MariaDB-incompatible ENFORCED syntax. */
    public static function addPolicyChecks(): void
    {
        $definitions = self::originalPolicyDefinitions();
        $completed = [];
        foreach ($definitions as $name => $definition) {
            // Revalidate identity, authenticated Guard state, protected schemas,
            // repository state, and exact progress immediately before each DDL.
            self::assertSchemaProgress($completed, [self::BASE_MIGRATION]);
            if (! preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/D', $name) ||
                ! in_array($definition['table'], self::publicationTables(), true)) {
                throw new RuntimeException('An extracted Publication CHECK definition has an unsafe identifier.');
            }

            DB::connection('plugin_runtime')->statement(
                'ALTER TABLE `'.$definition['table'].'` ADD CONSTRAINT `'.$name.'` CHECK ('.$definition['expression'].')'
            );
            $completed[] = $name;
        }

        self::assertSchemaProgress(array_keys($definitions), [self::BASE_MIGRATION]);
    }

    /** Exact source expressions are anchored to the reviewed original migration digest. */
    public static function originalPolicyDefinitions(): array
    {
        $path = base_path('packages/core/plugin-runtime/database/migrations/'.self::ORIGINAL_MIGRATION.'.php');
        $source = file_get_contents($path);
        if (! is_string($source) || ! self::matchesSha256(self::ORIGINAL_SOURCE_SHA256, hash('sha256', $source))) {
            throw new RuntimeException('The original Publication migration source changed since approved preflight.');
        }

        $count = preg_match_all(
            '~\$connection->statement\("ALTER TABLE \x60([^\x60]+)\x60 ADD CONSTRAINT \x60([^\x60]+)\x60 CHECK \((.*)\) ENFORCED"\);~',
            $source,
            $matches,
            PREG_SET_ORDER,
        );
        if ($count !== 10) {
            throw new RuntimeException('The original Publication migration no longer contains exactly ten policy CHECK definitions.');
        }

        $definitions = [];
        foreach ($matches as $match) {
            if (isset($definitions[$match[2]])) {
                throw new RuntimeException('The original Publication migration contains a duplicate policy CHECK name.');
            }
            $definitions[$match[2]] = ['table' => $match[1], 'expression' => $match[3]];
        }

        return $definitions;
    }

    /** Compare only well-formed SHA-256 hex digests, independent of hex letter casing. */
    public static function matchesSha256(string $expectedHash, string $actualHash): bool
    {
        if (preg_match('/\A[0-9a-fA-F]{64}\z/', $expectedHash) !== 1 ||
            preg_match('/\A[0-9a-fA-F]{64}\z/', $actualHash) !== 1) {
            return false;
        }

        return hash_equals(strtolower($expectedHash), strtolower($actualHash));
    }

    private static function publicationTables(): array
    {
        return [
            'master_core_plugin_publication_submissions',
            'master_core_plugin_publication_decisions',
        ];
    }

    private static function assertTablesColumnsIndexesAndForeignKey(): void
    {
        $connection = DB::connection('plugin_runtime');
        $tables = $connection->select(
            'SELECT TABLE_NAME, ENGINE, TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (?,?) AND TABLE_TYPE=\'BASE TABLE\' ORDER BY TABLE_NAME',
            self::publicationTables(),
        );
        if (count($tables) !== 2) {
            throw new RuntimeException('Both expected Publication tables must exist.');
        }
        foreach ($tables as $table) {
            if ($table->ENGINE !== 'InnoDB' || $table->TABLE_COLLATION !== 'utf8mb4_unicode_ci') {
                throw new RuntimeException('A Publication table engine or default collation differs from the reviewed schema.');
            }
        }

        $expectedColumns = self::expectedColumns();
        $columnRows = $connection->select(
            'SELECT TABLE_NAME, ORDINAL_POSITION, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA, GENERATION_EXPRESSION, CHARACTER_SET_NAME, COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (?,?) ORDER BY TABLE_NAME, ORDINAL_POSITION',
            self::publicationTables(),
        );
        $actualColumns = [];
        $actualOrder = [];
        foreach ($columnRows as $row) {
            $actualOrder[$row->TABLE_NAME][] = $row->COLUMN_NAME;
            $actualColumns[$row->TABLE_NAME][$row->COLUMN_NAME] = [
                'COLUMN_TYPE' => $row->COLUMN_TYPE,
                'IS_NULLABLE' => $row->IS_NULLABLE,
                'COLUMN_DEFAULT' => $row->COLUMN_DEFAULT,
                'EXTRA' => $row->EXTRA,
                'GENERATION_EXPRESSION' => $row->GENERATION_EXPRESSION,
                'CHARACTER_SET_NAME' => $row->CHARACTER_SET_NAME,
                'COLLATION_NAME' => $row->COLLATION_NAME,
            ];
        }
        foreach ($expectedColumns as $table => $expected) {
            $actual = $actualColumns[$table] ?? [];
            ksort($actual);
            $expectedByName = $expected;
            ksort($expectedByName);
            if ($actual !== $expectedByName || ($actualOrder[$table] ?? []) !== array_keys($expected)) {
                throw new RuntimeException('A Publication column definition or declared ordinal differs from the original migration.');
            }
        }

        $statColumns = $connection->select(
            "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='information_schema' AND TABLE_NAME='STATISTICS'"
        );
        $hasExpression = in_array('EXPRESSION', array_map(static fn ($row): string => $row->COLUMN_NAME, $statColumns), true);
        $expressionSelect = $hasExpression ? ', EXPRESSION' : '';
        $indexRows = $connection->select(
            'SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, INDEX_TYPE, SEQ_IN_INDEX, COLUMN_NAME, SUB_PART'.$expressionSelect.
            ' FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (?,?) ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX',
            self::publicationTables(),
        );
        $actualIndexes = [];
        foreach ($indexRows as $row) {
            $actualIndexes[$row->TABLE_NAME][$row->INDEX_NAME]['unique'] = 1 - (int) $row->NON_UNIQUE;
            $actualIndexes[$row->TABLE_NAME][$row->INDEX_NAME]['type'] = $row->INDEX_TYPE;
            $actualIndexes[$row->TABLE_NAME][$row->INDEX_NAME]['columns'][] = [
                $row->COLUMN_NAME,
                $row->SUB_PART === null ? null : (int) $row->SUB_PART,
                $hasExpression ? ($row->EXPRESSION ?? null) : null,
            ];
        }
        $expectedIndexes = self::expectedIndexes();
        foreach ($expectedIndexes as $table => $expected) {
            $actual = $actualIndexes[$table] ?? [];
            ksort($actual);
            ksort($expected);
            if ($actual !== $expected) {
                throw new RuntimeException('A Publication index definition differs from the reviewed original migration.');
            }
        }

        $fkRows = $connection->select(
            'SELECT k.CONSTRAINT_NAME, k.TABLE_NAME, k.COLUMN_NAME, k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME, k.ORDINAL_POSITION, r.UPDATE_RULE, r.DELETE_RULE FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.TABLE_NAME=k.TABLE_NAME AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME WHERE k.CONSTRAINT_SCHEMA=DATABASE() AND k.TABLE_NAME IN (?,?) AND k.REFERENCED_TABLE_NAME IS NOT NULL ORDER BY k.CONSTRAINT_NAME, k.ORDINAL_POSITION',
            self::publicationTables(),
        );
        $foreignKeys = [];
        foreach ($fkRows as $row) {
            $name = $row->CONSTRAINT_NAME;
            if (! isset($foreignKeys[$name])) {
                $foreignKeys[$name] = [
                    'table' => $row->TABLE_NAME,
                    'referenced_table' => $row->REFERENCED_TABLE_NAME,
                    'update' => $row->UPDATE_RULE,
                    'delete' => $row->DELETE_RULE,
                    'local_columns' => [],
                    'referenced_columns' => [],
                ];
            }
            $foreignKeys[$name]['local_columns'][] = $row->COLUMN_NAME;
            $foreignKeys[$name]['referenced_columns'][] = $row->REFERENCED_COLUMN_NAME;
        }
        $expectedForeignKeys = [
            'mc_pub_dec_submission_fk' => [
                'table' => 'master_core_plugin_publication_decisions',
                'referenced_table' => 'master_core_plugin_publication_submissions',
                'update' => 'RESTRICT',
                'delete' => 'RESTRICT',
                'local_columns' => ['submission_id'],
                'referenced_columns' => ['submission_id'],
            ],
        ];
        if ($foreignKeys !== $expectedForeignKeys) {
            throw new RuntimeException('The Publication foreign-key inventory or behavior differs from the reviewed migration.');
        }
    }

    private static function assertZeroPublicationRows(): void
    {
        $connection = DB::connection('plugin_runtime');
        foreach (self::publicationTables() as $table) {
            if ((int) $connection->table($table)->count() !== 0) {
                throw new RuntimeException('Publication tables must remain empty during this acceptance recovery.');
            }
        }
    }

    private static function assertChecks(array $completedPolicyNames): void
    {
        $connection = DB::connection('plugin_runtime');
        $rows = $connection->select(
            "SELECT tc.TABLE_NAME, tc.CONSTRAINT_NAME, cc.CHECK_CLAUSE
             FROM information_schema.TABLE_CONSTRAINTS tc
             JOIN information_schema.CHECK_CONSTRAINTS cc
               ON cc.CONSTRAINT_SCHEMA=tc.CONSTRAINT_SCHEMA AND cc.TABLE_NAME=tc.TABLE_NAME AND cc.CONSTRAINT_NAME=tc.CONSTRAINT_NAME
             WHERE tc.CONSTRAINT_SCHEMA=DATABASE() AND tc.TABLE_NAME IN (?,?) AND tc.CONSTRAINT_TYPE='CHECK'
             ORDER BY tc.TABLE_NAME, tc.CONSTRAINT_NAME",
            self::publicationTables(),
        );
        self::assertCheckInventory($rows, $completedPolicyNames, self::originalPolicyDefinitions());
    }

    /** Compare a supplied metadata snapshot without a database connection. */
    public static function assertCheckInventory(array $rows, array $completedPolicyNames, array $policies): void
    {
        $expected = [
            'dependency_snapshot' => ['table' => self::publicationTables()[0], 'expression' => 'json_valid(dependency_snapshot)'],
            'manifest_snapshot' => ['table' => self::publicationTables()[0], 'expression' => 'json_valid(manifest_snapshot)'],
            'permission_snapshot' => ['table' => self::publicationTables()[0], 'expression' => 'json_valid(permission_snapshot)'],
        ];
        $actual = [];
        foreach ($rows as $row) {
            $name = $row->CONSTRAINT_NAME;
            if (isset($actual[$name])) {
                throw new RuntimeException('Duplicate Publication CHECK constraint: '.$name);
            }
            $actual[$name] = ['table' => $row->TABLE_NAME, 'expression' => $row->CHECK_CLAUSE];
        }
        foreach ($policies as $name => $definition) {
            if (in_array($name, $completedPolicyNames, true)) {
                $expected[$name] = $definition;
            }
        }
        foreach (array_diff(array_keys($expected), array_keys($actual)) as $name) {
            throw new RuntimeException('Missing Publication CHECK constraint: '.$name);
        }
        foreach (array_diff(array_keys($actual), array_keys($expected)) as $name) {
            throw new RuntimeException('Unexpected Publication CHECK constraint: '.$name);
        }
        foreach ($expected as $name => $definition) {
            if ($actual[$name]['table'] !== $definition['table']) {
                throw new RuntimeException('Wrong-table Publication CHECK constraint: '.$name);
            }
            try {
                $stored = self::canonicalCheckExpression($actual[$name]['expression']);
                $source = self::canonicalCheckExpression($definition['expression']);
            } catch (RuntimeException $exception) {
                throw new RuntimeException('Unknown Publication CHECK expression representation: '.$name, 0, $exception);
            }
            if ($stored !== $source) {
                throw new RuntimeException('Publication CHECK expression mismatch: '.$name);
            }
        }
    }

    /** Tokenize only the SQL forms used by the reviewed checks; leave literal bytes intact. */
    private static function canonicalCheckExpression(string $expression): array
    {
        $tokens = [];
        $offset = 0;
        while ($offset < strlen($expression)) {
            if (preg_match('/\G\s+/A', $expression, $match, 0, $offset)) {
                $offset += strlen($match[0]);
                continue;
            }
            if (! preg_match('/\G(?:`(?:``|[^`])*`|\x27(?:\x27\x27|\\\\.|[^\x27\\\\])*\x27|[A-Za-z_][A-Za-z_0-9]*|[0-9]+|>=|<=|<>|!=|[(),=><+*-])/A', $expression, $match, 0, $offset)) {
                throw new RuntimeException('Unsupported CHECK expression token.');
            }
            $token = $match[0];
            if ($token[0] === '`') {
                $identifier = str_replace('``', '`', substr($token, 1, -1));
                if (! preg_match('/\A[A-Za-z_][A-Za-z_0-9]*\z/D', $identifier)) {
                    throw new RuntimeException('Unsupported quoted identifier.');
                }
                $tokens[] = ['identifier', strtolower($identifier)];
            } elseif ($token[0] === "'") {
                $tokens[] = ['literal', $token];
            } elseif (preg_match('/\A[A-Za-z_]/', $token)) {
                $tokens[] = ['identifier', strtolower($token)];
            } else {
                $tokens[] = ['operator', $token];
            }
            $offset += strlen($token);
        }
        if ($tokens === []) {
            throw new RuntimeException('Empty CHECK expression.');
        }
        $depth = 0;
        foreach ($tokens as $token) {
            if ($token === ['operator', '(']) {
                $depth++;
            } elseif ($token === ['operator', ')'] && --$depth < 0) {
                throw new RuntimeException('Unbalanced CHECK parentheses.');
            }
        }
        if ($depth !== 0) {
            throw new RuntimeException('Unbalanced CHECK parentheses.');
        }
        // MariaDB may wrap the entire clause, or an already grouped term, in
        // extra parentheses. Remove only such redundant whole-group layers.
        return self::stripWholeGroupLayers($tokens);
    }

    private static function stripWholeGroupLayers(array $tokens): array
    {
        while (count($tokens) >= 3 && $tokens[0] === ['operator', '('] && end($tokens) === ['operator', ')']) {
            $depth = 0;
            foreach ($tokens as $index => $token) {
                if ($token === ['operator', '(']) {
                    $depth++;
                } elseif ($token === ['operator', ')'] && --$depth === 0 && $index !== count($tokens) - 1) {
                    return $tokens;
                }
            }
            if ($depth !== 0) {
                throw new RuntimeException('Unbalanced CHECK parentheses.');
            }
            $tokens = array_slice($tokens, 1, -1);
        }
        return $tokens;
    }

    private static function expectedColumns(): array
    {
        $column = static fn (string $type, string $nullable = 'NO', ?string $default = null, ?string $charset = null, ?string $collation = null): array => [
            'COLUMN_TYPE' => $type,
            'IS_NULLABLE' => $nullable,
            'COLUMN_DEFAULT' => $default,
            'EXTRA' => '',
            'GENERATION_EXPRESSION' => null,
            'CHARACTER_SET_NAME' => $charset,
            'COLLATION_NAME' => $collation,
        ];
        $ascii = ['ascii', 'ascii_bin'];
        $text = ['utf8mb4', 'utf8mb4_unicode_ci'];
        $json = ['utf8mb4', 'utf8mb4_bin'];

        return [
            'master_core_plugin_publication_submissions' => [
                'submission_id' => $column('char(26)', 'NO', null, ...$ascii),
                'request_id' => $column('char(36)', 'NO', null, ...$ascii),
                'plugin_id' => $column('varchar(128)', 'NO', null, ...$ascii),
                'package_identity' => $column('varchar(191)', 'NO', null, ...$ascii),
                'package_version' => $column('varchar(100)', 'NO', null, ...$ascii),
                'content_sha256' => $column('char(64)', 'NO', null, ...$ascii),
                'manifest_sha256' => $column('char(64)', 'NO', null, ...$ascii),
                'binding_sha256' => $column('char(64)', 'NO', null, ...$ascii),
                'active_binding_sha256' => $column('char(64)', 'YES', 'NULL', ...$ascii),
                'publisher_id' => $column('varchar(128)', 'YES', 'NULL', ...$ascii),
                'key_id' => $column('varchar(128)', 'YES', 'NULL', ...$ascii),
                'signature_status' => $column('varchar(16)', 'NO', null, ...$ascii),
                'publisher_trust_status' => $column('varchar(16)', 'NO', null, ...$ascii),
                'compatibility_status' => $column('varchar(16)', 'NO', null, ...$ascii),
                'dependency_status' => $column('varchar(16)', 'NO', null, ...$ascii),
                'manifest_snapshot' => $column('longtext', 'NO', null, ...$json),
                'dependency_snapshot' => $column('longtext', 'NO', null, ...$json),
                'permission_snapshot' => $column('longtext', 'NO', null, ...$json),
                'status' => $column('varchar(16)', 'NO', null, ...$ascii),
                'row_version' => $column('bigint(20) unsigned', 'NO', '0'),
                'submitted_by_type' => $column('varchar(191)', 'NO', null, ...$text),
                'submitted_by_id' => $column('varchar(191)', 'NO', null, ...$text),
                'reviewer_type' => $column('varchar(191)', 'YES', 'NULL', ...$text),
                'reviewer_id' => $column('varchar(191)', 'YES', 'NULL', ...$text),
                'submitted_at' => $column('datetime(6)'),
                'review_started_at' => $column('datetime(6)', 'YES', 'NULL'),
                'created_at' => $column('datetime(6)'),
                'updated_at' => $column('datetime(6)'),
            ],
            'master_core_plugin_publication_decisions' => [
                'decision_id' => $column('char(26)', 'NO', null, ...$ascii),
                'request_id' => $column('char(36)', 'NO', null, ...$ascii),
                'submission_id' => $column('char(26)', 'NO', null, ...$ascii),
                'revision' => $column('bigint(20) unsigned'),
                'action' => $column('varchar(16)', 'NO', null, ...$ascii),
                'from_state' => $column('varchar(16)', 'YES', 'NULL', ...$ascii),
                'to_state' => $column('varchar(16)', 'NO', null, ...$ascii),
                'plugin_id' => $column('varchar(128)', 'NO', null, ...$ascii),
                'package_identity' => $column('varchar(191)', 'NO', null, ...$ascii),
                'package_version' => $column('varchar(100)', 'NO', null, ...$ascii),
                'content_sha256' => $column('char(64)', 'NO', null, ...$ascii),
                'binding_sha256' => $column('char(64)', 'NO', null, ...$ascii),
                'publisher_id' => $column('varchar(128)', 'YES', 'NULL', ...$ascii),
                'key_id' => $column('varchar(128)', 'YES', 'NULL', ...$ascii),
                'actor_type' => $column('varchar(191)', 'NO', null, ...$text),
                'actor_id' => $column('varchar(191)', 'NO', null, ...$text),
                'reason_code' => $column('varchar(64)', 'YES', 'NULL', ...$ascii),
                'reason_text' => $column('varchar(1000)', 'YES', 'NULL', ...$text),
                'evidence_ref' => $column('varchar(191)', 'YES', 'NULL', ...$ascii),
                'created_at' => $column('datetime(6)'),
            ],
        ];
    }

    private static function expectedIndexes(): array
    {
        $index = static fn (int $unique, array $columns): array => [
            'unique' => $unique,
            'type' => 'BTREE',
            'columns' => array_map(static fn (string $name): array => [$name, null, null], $columns),
        ];

        return [
            'master_core_plugin_publication_submissions' => [
                'PRIMARY' => $index(1, ['submission_id']),
                'mc_pub_sub_request_uq' => $index(1, ['request_id']),
                'mc_pub_sub_active_binding_uq' => $index(1, ['active_binding_sha256']),
                'mc_pub_sub_plugin_version_hash_idx' => $index(0, ['plugin_id', 'package_version', 'content_sha256']),
                'mc_pub_sub_status_updated_idx' => $index(0, ['status', 'updated_at']),
                'mc_pub_sub_publisher_status_idx' => $index(0, ['publisher_id', 'status']),
            ],
            'master_core_plugin_publication_decisions' => [
                'PRIMARY' => $index(1, ['decision_id']),
                'mc_pub_dec_request_uq' => $index(1, ['request_id']),
                'mc_pub_dec_revision_uq' => $index(1, ['submission_id', 'revision']),
                'mc_pub_dec_submission_time_idx' => $index(0, ['submission_id', 'created_at', 'decision_id']),
                'mc_pub_dec_plugin_binding_time_idx' => $index(0, ['plugin_id', 'package_version', 'content_sha256', 'created_at']),
                'mc_pub_dec_actor_time_idx' => $index(0, ['actor_type', 'actor_id', 'created_at']),
            ],
        ];
    }
}
