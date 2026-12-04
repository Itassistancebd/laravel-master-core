<?php

declare(strict_types=1);

/**
 * Isolated SQLite assessment of the proposed activation snapshot shape.
 * This is not production code or an approved migration contract.
 */

$runDirectory = __DIR__.DIRECTORY_SEPARATOR.'run-'.bin2hex(random_bytes(6));
if (! mkdir($runDirectory, 0700)) {
    throw new RuntimeException('Unable to create unique assessment fixture directory.');
}

$databasePath = $runDirectory.DIRECTORY_SEPARATOR.'activation.sqlite';
$missingDatabasePath = $runDirectory.DIRECTORY_SEPARATOR.'missing-runtime-row.sqlite';
$results = [];

$record = static function (string $id, string $name, callable $check) use (&$results): void {
    try {
        $detail = $check();
        $results[] = ['id' => $id, 'name' => $name, 'status' => 'PASS', 'detail' => (string) $detail];
    } catch (Throwable $error) {
        $results[] = ['id' => $id, 'name' => $name, 'status' => 'FAIL', 'detail' => $error::class.': '.$error->getMessage()];
    }
};

$assert = static function (bool $condition, string $message): void {
    if (! $condition) {
        throw new RuntimeException($message);
    }
};

$connect = static function (string $path): PDO {
    $pdo = new PDO('sqlite:'.$path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('PRAGMA busy_timeout = 3000');
    $pdo->exec('PRAGMA foreign_keys = ON');

    return $pdo;
};

$schema = static function (PDO $pdo): void {
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec(<<<'SQL'
        CREATE TABLE master_core_plugin_runtime (
            id INTEGER PRIMARY KEY CHECK (id = 1),
            generation INTEGER NOT NULL CHECK (generation >= 0),
            deployment_lock_fencing_token INTEGER NOT NULL DEFAULT 0 CHECK (deployment_lock_fencing_token >= 0),
            updated_at TEXT NOT NULL
        )
        SQL);
    $pdo->exec(<<<'SQL'
        CREATE TABLE master_core_plugins (
            plugin_id TEXT PRIMARY KEY COLLATE BINARY,
            composer_package TEXT NOT NULL COLLATE BINARY UNIQUE,
            desired_state TEXT NOT NULL DEFAULT 'inactive' CHECK (desired_state IN ('active', 'inactive')),
            resolved_version TEXT NOT NULL,
            manifest_sha256 TEXT NOT NULL CHECK (length(manifest_sha256) = 64),
            state_generation INTEGER NOT NULL CHECK (state_generation >= 0),
            last_operation_id TEXT UNIQUE,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        )
        SQL);
    $pdo->exec("INSERT INTO master_core_plugin_runtime (id, generation, deployment_lock_fencing_token, updated_at) VALUES (1, 0, 0, '2026-11-23T00:00:00Z')");
};

$readSnapshot = static function (PDO $pdo, array $trustedPackages): array {
    $runtime = $pdo->query('SELECT id, generation FROM master_core_plugin_runtime')->fetch(PDO::FETCH_ASSOC);
    if ($runtime === false || (int) $runtime['id'] !== 1 || ! ctype_digit((string) $runtime['generation'])) {
        throw new RuntimeException('activation_snapshot_untrusted');
    }

    $rows = $pdo->query('SELECT plugin_id, composer_package, desired_state, state_generation FROM master_core_plugins ORDER BY plugin_id')->fetchAll(PDO::FETCH_ASSOC);
    $plugins = [];
    foreach ($rows as $row) {
        if (! in_array($row['desired_state'], ['active', 'inactive'], true) || (int) $row['state_generation'] > (int) $runtime['generation']) {
            throw new RuntimeException('activation_record_untrusted');
        }
        if (($trustedPackages[$row['plugin_id']] ?? null) !== $row['composer_package']) {
            continue;
        }
        $plugins[$row['plugin_id']] = $row['desired_state'];
    }

    return ['generation' => (int) $runtime['generation'], 'plugins' => $plugins];
};

$pdo = $connect($databasePath);
$schema($pdo);
$now = '2026-11-23T00:00:01Z';
$alpha = ['org.example.alpha', 'example/plugin-alpha'];
$beta = ['org.example.beta', 'example/plugin-beta'];
$trusted = [$alpha[0] => $alpha[1], $beta[0] => $beta[1]];
$insert = $pdo->prepare('INSERT INTO master_core_plugins (plugin_id, composer_package, desired_state, resolved_version, manifest_sha256, state_generation, last_operation_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');

$record('DB-SQL-01', 'Singleton generation initializes once at zero', static function () use ($assert, $pdo): string {
    $rows = $pdo->query('SELECT id, generation FROM master_core_plugin_runtime')->fetchAll(PDO::FETCH_ASSOC);
    $assert(count($rows) === 1 && (int) $rows[0]['id'] === 1 && (int) $rows[0]['generation'] === 0, 'Singleton generation initial state incorrect.');
    return 'one authoritative fixture row initialized at generation 0';
});

$record('DB-SQL-02', 'Activation and global generation commit atomically', static function () use ($assert, $pdo, $insert, $alpha, $now): string {
    $pdo->beginTransaction();
    $pdo->exec("UPDATE master_core_plugin_runtime SET generation = 1, updated_at = '2026-11-23T00:00:01Z' WHERE id = 1");
    $insert->execute([$alpha[0], $alpha[1], 'active', '1.2.3', str_repeat('a', 64), 1, '01JTESTOPERATION000000000001', $now, $now]);
    $pdo->commit();
    $snapshot = $pdo->query('SELECT r.generation, p.state_generation, p.desired_state FROM master_core_plugin_runtime r JOIN master_core_plugins p ON p.plugin_id = "org.example.alpha" WHERE r.id = 1')->fetch(PDO::FETCH_ASSOC);
    $assert((int) $snapshot['generation'] === 1 && (int) $snapshot['state_generation'] === 1 && $snapshot['desired_state'] === 'active', 'Committed state/generation mismatch.');
    return 'generation and plugin state committed together';
});

$record('DB-SQL-03', 'Several plugin state changes share one generation', static function () use ($assert, $pdo, $insert, $alpha, $beta): string {
    $pdo->beginTransaction();
    $pdo->exec("UPDATE master_core_plugin_runtime SET generation = 2, updated_at = '2026-11-23T00:00:02Z' WHERE id = 1");
    $pdo->exec("UPDATE master_core_plugins SET desired_state = 'inactive', state_generation = 2, updated_at = '2026-11-23T00:00:02Z' WHERE plugin_id = 'org.example.alpha'");
    $insert->execute([$beta[0], $beta[1], 'active', '2.0.0', str_repeat('b', 64), 2, '01JTESTOPERATION000000000002', '2026-11-23T00:00:02Z', '2026-11-23T00:00:02Z']);
    $pdo->commit();
    $rows = $pdo->query('SELECT desired_state, state_generation FROM master_core_plugins ORDER BY plugin_id')->fetchAll(PDO::FETCH_ASSOC);
    $assert(count($rows) === 2 && (int) $rows[0]['state_generation'] === 2 && (int) $rows[1]['state_generation'] === 2, 'Rows were not changed in the same global generation.');
    return 'two plugin records reflect the same committed generation 2';
});

$record('DB-SQL-04', 'Reader snapshot starting before writer commit stays on one revision', static function () use ($assert, $connect, $databasePath, $pdo, $trusted, $readSnapshot): string {
    $reader = $connect($databasePath);
    $reader->beginTransaction();
    $before = $readSnapshot($reader, $trusted); // First read pins SQLite WAL snapshot.
    $writer = $connect($databasePath);
    $writer->beginTransaction();
    $writer->exec("UPDATE master_core_plugin_runtime SET generation = 3, updated_at = '2026-11-23T00:00:03Z' WHERE id = 1");
    $writer->exec("UPDATE master_core_plugins SET desired_state = 'active', state_generation = 3, updated_at = '2026-11-23T00:00:03Z' WHERE plugin_id = 'org.example.alpha'");
    $writer->exec("UPDATE master_core_plugins SET desired_state = 'inactive', state_generation = 3, updated_at = '2026-11-23T00:00:03Z' WHERE plugin_id = 'org.example.beta'");
    $writer->commit();
    $sameRead = $readSnapshot($reader, $trusted);
    $reader->commit();
    $after = $readSnapshot($pdo, $trusted);
    $assert($before === $sameRead && $before['generation'] === 2 && $before['plugins'] === ['org.example.alpha' => 'inactive', 'org.example.beta' => 'active'], 'Reader observed a mixed/new revision before ending its transaction.');
    $assert($after['generation'] === 3 && $after['plugins'] === ['org.example.alpha' => 'active', 'org.example.beta' => 'inactive'], 'Fresh snapshot did not observe committed revision 3.');
    return 'two SQLite connections: pinned reader saw complete generation 2; fresh read saw complete generation 3';
});

$record('DB-SQL-05', 'Snapshot starting after commit observes the new complete revision', static function () use ($assert, $pdo, $trusted, $readSnapshot): string {
    $pdo->beginTransaction();
    $snapshot = $readSnapshot($pdo, $trusted);
    $pdo->commit();
    $assert($snapshot['generation'] === 3 && $snapshot['plugins'] === ['org.example.alpha' => 'active', 'org.example.beta' => 'inactive'], 'Post-commit snapshot was inconsistent.');
    return 'snapshot begun after commit returned generation 3 and both matching plugin rows';
});

$record('DB-SQL-06', 'Injected lifecycle failure rolls back generation and plugin rows', static function () use ($assert, $pdo, $trusted, $readSnapshot): string {
    $before = $readSnapshot($pdo, $trusted);
    $pdo->beginTransaction();
    $pdo->exec("UPDATE master_core_plugin_runtime SET generation = 4 WHERE id = 1");
    $pdo->exec("UPDATE master_core_plugins SET desired_state = 'active', state_generation = 4 WHERE plugin_id = 'org.example.beta'");
    $pdo->rollBack();
    $after = $readSnapshot($pdo, $trusted);
    $assert($after === $before, 'Rollback left partial state or generation change.');
    return 'injected pre-commit failure left generation 3 and all state unchanged';
});

$record('DB-SQL-07', 'Duplicate and invalid activation records fail closed', static function () use ($assert, $pdo, $alpha, $trusted, $readSnapshot): string {
    $duplicateRejected = false;
    try {
        $pdo->exec("INSERT INTO master_core_plugins (plugin_id, composer_package, desired_state, resolved_version, manifest_sha256, state_generation, created_at, updated_at) VALUES ('org.example.alpha', 'example/other', 'active', '1.0.0', '".str_repeat('c', 64)."', 3, 'now', 'now')");
    } catch (PDOException) { $duplicateRejected = true; }
    $assert($duplicateRejected, 'Primary/unique constraints allowed duplicate identity.');
    $pdo->exec('PRAGMA ignore_check_constraints = ON');
    $pdo->exec("UPDATE master_core_plugins SET desired_state = 'enabled' WHERE plugin_id = 'org.example.alpha'");
    $pdo->exec('PRAGMA ignore_check_constraints = OFF');
    $invalidRejected = false;
    try { $readSnapshot($pdo, $trusted); } catch (RuntimeException $error) { $invalidRejected = $error->getMessage() === 'activation_record_untrusted'; }
    $assert($invalidRejected, 'Malformed activation state did not fail closed.');
    $pdo->exec("UPDATE master_core_plugins SET desired_state = 'inactive' WHERE plugin_id = 'org.example.alpha'");
    return 'duplicate plugin identity blocked by constraints; malformed state rejected by snapshot validator';
});

$record('DB-SQL-08', 'Unknown plugin and package-mismatched identity remain inactive', static function () use ($assert, $pdo, $trusted, $readSnapshot): string {
    $pdo->exec("UPDATE master_core_plugins SET composer_package = 'example/forged-package' WHERE plugin_id = 'org.example.alpha'");
    $mismatch = $readSnapshot($pdo, $trusted);
    $assert(! isset($mismatch['plugins']['org.example.alpha']), 'Package-mismatched plugin was treated as active.');
    $pdo->exec("UPDATE master_core_plugins SET composer_package = 'example/plugin-alpha' WHERE plugin_id = 'org.example.alpha'");
    $pdo->exec("INSERT INTO master_core_plugins (plugin_id, composer_package, desired_state, resolved_version, manifest_sha256, state_generation, created_at, updated_at) VALUES ('org.unknown.plugin', 'vendor/unknown-plugin', 'active', '1.0.0', '".str_repeat('d', 64)."', 3, 'now', 'now')");
    $snapshot = $readSnapshot($pdo, $trusted);
    $assert(! isset($snapshot['plugins']['org.unknown.plugin']), 'Unknown plugin identity was eligible for execution.');
    $pdo->exec("DELETE FROM master_core_plugins WHERE plugin_id = 'org.unknown.plugin'");
    return 'package mismatch and undiscovered plugin ID were excluded from executable snapshot';
});

$record('DB-SQL-09', 'Stale row generation and missing singleton fail closed', static function () use ($assert, $connect, $missingDatabasePath, $schema, $pdo, $trusted, $readSnapshot): string {
    $pdo->exec("UPDATE master_core_plugins SET state_generation = 4 WHERE plugin_id = 'org.example.alpha'");
    $staleRejected = false;
    try { $readSnapshot($pdo, $trusted); } catch (RuntimeException $error) { $staleRejected = $error->getMessage() === 'activation_record_untrusted'; }
    $pdo->exec("UPDATE master_core_plugins SET state_generation = 3 WHERE plugin_id = 'org.example.alpha'");
    $assert($staleRejected, 'Stale future-generation activation row did not fail closed.');

    $missingDb = $connect($missingDatabasePath);
    $schema($missingDb);
    $missingDb->exec('DELETE FROM master_core_plugin_runtime WHERE id = 1');
    $missingRejected = false;
    try { $readSnapshot($missingDb, $trusted); }
    catch (RuntimeException $error) { $missingRejected = $error->getMessage() === 'activation_snapshot_untrusted'; }
    $assert($missingRejected, 'Snapshot must fail closed when singleton row is missing.');
    return 'future-generation row and missing singleton both fail closed';
});

$record('DB-SQL-10', 'Uncommitted transaction is discarded after connection interruption', static function () use ($assert, $connect, $databasePath, $trusted, $readSnapshot): string {
    $before = $readSnapshot($connect($databasePath), $trusted);
    $interrupted = $connect($databasePath);
    $interrupted->beginTransaction();
    $interrupted->exec("UPDATE master_core_plugin_runtime SET generation = 9 WHERE id = 1");
    $interrupted->exec("UPDATE master_core_plugins SET desired_state = 'active', state_generation = 9 WHERE plugin_id = 'org.example.beta'");
    unset($interrupted); // Closing PDO rolls back the uncommitted SQLite transaction.
    $after = $readSnapshot($connect($databasePath), $trusted);
    $assert($after === $before, 'Interrupted transaction leaked uncommitted state.');
    return 'closing a connection with uncommitted work rolled back both generation and plugin state';
});

$passed = count(array_filter($results, static fn (array $r): bool => $r['status'] === 'PASS'));
$failed = count($results) - $passed;
foreach ($results as $result) {
    echo $result['status'].' '.$result['id'].' '.$result['name'].' — '.$result['detail'].PHP_EOL;
}
echo 'RESULT '.$passed.' PASS, '.$failed.' FAIL, '.count($results).' SQLite persistence checks'.PHP_EOL;
echo 'DATABASE '.$databasePath.PHP_EOL;
echo 'MISSING_ROW_DATABASE '.$missingDatabasePath.PHP_EOL;

exit($failed === 0 ? 0 : 1);
