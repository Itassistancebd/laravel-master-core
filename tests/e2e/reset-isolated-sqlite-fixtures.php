<?php

declare(strict_types=1);

$databasePath = getenv('E2E_DATABASE_PATH');
$isolatedRoot = getenv('E2E_ISOLATED_ROOT');

if (getenv('E2E_MIGRATION_FREE') !== '1' || getenv('DB_CONNECTION') !== 'sqlite' || getenv('DB_URL') !== '' ||
    ! is_string($databasePath) || ! is_string($isolatedRoot)) {
    throw new RuntimeException('Migration-free fixture reset requires the explicit isolated SQLite runner mode.');
}

$root = realpath($isolatedRoot);
$database = realpath($databasePath);
if (! is_string($root) || ! is_string($database) || dirname($database) !== $root ||
    basename($database) !== 'browser-qa.sqlite' || is_link($databasePath)) {
    throw new RuntimeException('Fixture reset refused a database outside this unique temporary run directory.');
}

$pdo = new PDO('sqlite:'.$database, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$integrity = (string) $pdo->query('PRAGMA integrity_check')->fetchColumn();
if ($integrity !== 'ok') {
    throw new RuntimeException('Fixture reset refused an invalid SQLite schema snapshot.');
}

$tables = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")
    ->fetchAll(PDO::FETCH_COLUMN);
$required = [
    'migrations',
    'users',
    'master_core_roles',
    'master_core_permissions',
    'master_core_role_has_permissions',
    'master_core_model_has_roles',
    'master_core_audit_events',
];
$missing = array_values(array_diff($required, $tables));
if ($missing !== []) {
    throw new RuntimeException('Fixture reset refused a schema snapshot missing required test tables: '.implode(', ', $missing));
}

$pdo->exec('PRAGMA foreign_keys = OFF');
foreach ($tables as $table) {
    if ($table === 'migrations') {
        continue;
    }
    $quoted = '"'.str_replace('"', '""', (string) $table).'"';
    $pdo->exec('DELETE FROM '.$quoted);
}
$pdo->exec('PRAGMA foreign_keys = ON');

if ((string) $pdo->query('PRAGMA integrity_check')->fetchColumn() !== 'ok' ||
    $pdo->query('PRAGMA foreign_key_check')->fetch() !== false) {
    throw new RuntimeException('Fixture reset did not leave an internally consistent isolated SQLite database.');
}

fwrite(STDOUT, sprintf(
    "Migration-free schema fixture ready: %d tables checked, %d data tables reset; migration command not invoked.\n",
    count($tables),
    count(array_filter($tables, static fn (string $table): bool => $table !== 'migrations')),
));
